<?php

declare(strict_types=1);

namespace MealPlanner;

use PDO;
use Random\Randomizer;

/**
 * The kids' lunches of the saved week plans, one for each weekday. The week's dinner plan must exist first, because
 * changes to either lock the same week.
 *
 * @phpstan-type Lunch array{items: array<string, ?int>, pinned: bool}
 */
final readonly class LunchPlans
{
    public function __construct(private PDO $database, private LunchItems $items, private Allergies $allergies)
    {
    }

    /** @return array<string, \DateTimeImmutable> Monday to Friday of the week, by date */
    public static function weekdays(Week $week): array
    {
        return array_slice($week->days(), 0, 5, preserve_keys: true);
    }

    /**
     * What a page shows of one lunch, sent back with a change so that a page from before someone else's change can't
     * overwrite it.
     *
     * @param ?Lunch $lunch
     */
    public static function state(?array $lunch): string
    {
        return implode('.', array_map(static fn (LunchGroup $group) => $lunch['items'][$group->value] ?? '', LunchGroup::cases()))
            . (($lunch['pinned'] ?? false) ? ':pinned' : '');
    }

    /** The same for the whole week. @param array<string, Lunch> $lunches */
    public static function weekState(Week $week, array $lunches): string
    {
        return hash('sha256', implode(',', array_map(
            static fn (string $day) => self::state($lunches[$day] ?? null),
            array_keys(self::weekdays($week)),
        )));
    }

    /** @return array<string, Lunch> item ids by group, by date. A day, or a part of one, may have nothing. */
    public function saved(Week $week): array
    {
        $lunches = [];
        foreach ($this->run('SELECT * FROM week_plan_lunches WHERE monday = ? ORDER BY day', $week->key()) as $row) {
            $items = [];
            foreach (LunchGroup::cases() as $group) {
                $items[$group->value] = $row[$group->column()] === null ? null : (int) $row[$group->column()];
            }
            $lunches[$row['day']] = ['items' => $items, 'pinned' => (bool) $row['pinned']];
        }
        return $lunches;
    }

    /**
     * Fills every weekday part that has nothing, where there's something to suggest. A part that is already planned
     * never changes here, and an approved plan is left alone.
     */
    public function draft(Week $week, Randomizer $random): void
    {
        $allowed = $this->allowed();
        if ($this->isApproved($week) || !$this->gaps($week, $this->saved($week), $allowed)) {
            return;
        }
        (new WeekLock($this->database))->during($week, function () use ($week, $allowed, $random) {
            // Someone may have approved the week, or filled them, while we waited.
            if ($this->isApproved($week)) {
                return;
            }
            $saved = $this->saved($week);
            $chosen = LunchPlanner::fill(
                array_map(static fn (array $lunch) => $lunch['items'], $saved),
                $this->gaps($week, $saved, $allowed),
                $allowed,
                $random,
            );
            $this->putChanged($week, $saved, $chosen);
        });
    }

    public function isApproved(Week $week): bool
    {
        return $this->run('SELECT approved_at FROM week_plans WHERE monday = ?', $week->key())->fetchColumn() !== null;
    }

    /**
     * Pins or unpins a lunch. Like every change below, it gives null when done, or says why it wasn't.
     *
     * @param string $seen what state() gave for the lunch on the page the change came from
     */
    public function pin(Week $week, string $day, bool $pinned, string $seen): ?LunchNote
    {
        return $this->change($week, function (array $saved) use ($day, $pinned, $seen) {
            // Only the items matter: two people pinning the same lunch don't get in each other's way.
            $items = explode(':', self::state($saved[$day] ?? null))[0];
            if (!isset($saved[$day]) || $items !== explode(':', $seen)[0]) {
                return LunchNote::Stale;
            }
            $this->run('UPDATE week_plan_lunches SET pinned = ? WHERE day = ?', (int) $pinned, $day);
            return null;
        });
    }

    /** Gives every part of a lunch another item where there is one. */
    public function reroll(Week $week, string $day, string $seen, Randomizer $random): ?LunchNote
    {
        return $this->change($week, function (array $saved) use ($week, $day, $seen, $random) {
            if ($seen !== self::state($saved[$day] ?? null)) {
                return LunchNote::Stale;
            }
            if ($saved[$day]['pinned'] ?? false) {
                return LunchNote::Pinned;
            }
            return $this->replace($week, $saved, [$day], $random) ? null : LunchNote::NoOtherItem;
        });
    }

    /**
     * Rerolls every unpinned lunch from $from on.
     *
     * @param string $seen what weekState() gave for the page the change came from
     * @param string $from a date; earlier days are left as they are
     */
    public function rerollWeek(Week $week, string $seen, string $from, Randomizer $random): ?LunchNote
    {
        return $this->change($week, function (array $saved) use ($week, $seen, $from, $random) {
            if ($seen !== self::weekState($week, $saved)) {
                return LunchNote::Stale;
            }
            $days = array_values(array_filter(
                array_keys(self::weekdays($week)),
                static fn (string $day) => $day >= $from && !($saved[$day]['pinned'] ?? false),
            ));
            return $this->replace($week, $saved, $days, $random) ? null : LunchNote::NothingRerolled;
        });
    }

    /**
     * Puts an item of someone's choosing in its part of a lunch, leaving the other parts, and pins the lunch. It may
     * have an allergen: the page it was chosen on says so.
     */
    public function choose(Week $week, string $day, int $itemId, string $seen): ?LunchNote
    {
        $item = $this->items->all()[$itemId] ?? null;
        if ($item === null || $item['retired']) {
            return LunchNote::Unavailable;
        }
        return $this->change($week, function (array $saved) use ($week, $day, $seen, $item) {
            if ($seen !== self::state($saved[$day] ?? null)) {
                return LunchNote::Stale;
            }
            $parts = $saved[$day]['items'] ?? [];
            $parts[$item['group']->value] = $item['id'];
            $this->put($week, $day, $parts);
            $this->run('UPDATE week_plan_lunches SET pinned = TRUE WHERE day = ?', $day);
            return null;
        });
    }

    /**
     * @param array<string, Lunch> $saved
     * @param list<string> $days
     * @return int how many days got a different lunch
     */
    private function replace(Week $week, array $saved, array $days, Randomizer $random): int
    {
        $groups = array_column(LunchGroup::cases(), 'value');
        return $this->putChanged($week, $saved, LunchPlanner::fill(
            array_map(static fn (array $lunch) => $lunch['items'], $saved),
            array_fill_keys($days, $groups),
            $this->allowed(),
            $random,
        ));
    }

    /**
     * @param array<string, Lunch> $saved
     * @param array<string, array<string, ?int>> $chosen
     * @return int how many days changed
     */
    private function putChanged(Week $week, array $saved, array $chosen): int
    {
        $changed = 0;
        foreach ($chosen as $day => $parts) {
            $before = self::state(['items' => $saved[$day]['items'] ?? [], 'pinned' => false]);
            if (self::state(['items' => $parts, 'pinned' => false]) !== $before) {
                $this->put($week, $day, $parts);
                $changed++;
            }
        }
        return $changed;
    }

    /**
     * @param array<string, Lunch> $saved
     * @param array<string, list<int>> $allowed
     * @return array<string, list<string>> the groups that could be filled but aren't, by date
     */
    private function gaps(Week $week, array $saved, array $allowed): array
    {
        $gaps = [];
        foreach (array_keys(self::weekdays($week)) as $day) {
            foreach ($allowed as $group => $ids) {
                if ($ids && ($saved[$day]['items'][$group] ?? null) === null) {
                    $gaps[$day][] = $group;
                }
            }
        }
        return $gaps;
    }

    /** @return array<string, list<int>> what may be suggested in each group: not retired, and without any allergen */
    private function allowed(): array
    {
        $allowed = array_fill_keys(array_column(LunchGroup::cases(), 'value'), []);
        foreach ($this->items->all() as $item) {
            if (!$item['retired'] && !$this->allergies->in(LunchItems::foods($item))) {
                $allowed[$item['group']->value][] = $item['id'];
            }
        }
        return $allowed;
    }

    /**
     * Leaves whether the lunch is pinned as it was.
     *
     * @param array<string, ?int> $parts item ids by group
     */
    private function put(Week $week, string $day, array $parts): void
    {
        $this->run(
            'INSERT INTO week_plan_lunches (day, monday, main_id, fruit_veg_id, snack_id) VALUES (?, ?, ?, ?, ?) AS new
             ON DUPLICATE KEY UPDATE main_id = new.main_id, fruit_veg_id = new.fruit_veg_id, snack_id = new.snack_id',
            $day,
            $week->key(),
            ...array_map(static fn (LunchGroup $group) => $parts[$group->value] ?? null, LunchGroup::cases()),
        );
    }

    /**
     * Makes one change to a saved week while no one else can.
     *
     * @param \Closure(array<string, Lunch>): ?LunchNote $change given the lunches as they are now
     */
    private function change(Week $week, \Closure $change): ?LunchNote
    {
        return (new WeekLock($this->database))->during($week, fn () => $change($this->saved($week)));
    }

    private function run(string $sql, string|int|null ...$values): \PDOStatement
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($values);
        return $statement;
    }
}
