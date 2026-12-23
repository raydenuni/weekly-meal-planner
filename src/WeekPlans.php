<?php

declare(strict_types=1);

namespace MealPlanner;

use PDO;
use Random\Randomizer;

/** The saved week plans. There is at most one for each week, shared by everyone. */
final readonly class WeekPlans
{
    public function __construct(private PDO $database, private Meals $meals, private Allergies $allergies, private Suggestions $suggestions)
    {
    }

    /** @return ?array<string, ?Meal> the dinner for each date, or null for a day without one, marked or not; null if the week has no plan */
    public function dinners(Week $week): ?array
    {
        $days = $this->days($week);
        return $days === null ? null : array_map(static fn (array $day) => $day['meal'], $days);
    }

    /** @return ?array<string, array{kind: DayKind, meal: ?Meal, pinned: bool, side: ?Meal, reason: ?string}> by date; null if the week has no plan */
    public function days(Week $week): ?array
    {
        $saved = $this->saved($week);
        return $saved === null ? null : array_map(
            fn (array $day) => [
                'kind' => $day['kind'],
                'meal' => $day['meal'] === null ? null : $this->meals->get($day['meal']['kind'], $day['meal']['id']),
                'pinned' => $day['pinned'],
                'side' => $day['side'] === null ? null : $this->meals->get(MealKind::Recipe, $day['side']),
                // Why the app suggested the meal. It can hold what people typed.
                'reason' => $day['reason'],
            ],
            $saved,
        );
    }

    /**
     * The sides that can be added to a main: those that are available and that everyone can eat.
     *
     * @return array{offered: list<Meal>, leftOut: int} leftOut is how many someone's allergy keeps off the list
     */
    public function sides(): array
    {
        $sides = $this->meals->sides();
        $offered = array_values(array_filter($sides, fn (Meal $side) => !$this->allergies->in($side->foods)));
        return ['offered' => $offered, 'leftOut' => count($sides) - count($offered)];
    }

    /**
     * What a page shows of one day, sent back with a change so that a page from before someone else's change
     * can't overwrite it.
     */
    public static function dayState(DayKind $kind, ?string $mealKey, bool $pinned, ?int $sideId): string
    {
        // The meal comes first, which is all that pinning looks at.
        return implode(':', [$mealKey ?? '', $kind->value, (int) $pinned, $sideId ?? '']);
    }

    /** The same for a whole week. @param list<string> $days what dayState() gives for Monday to Sunday */
    public static function weekState(array $days): string
    {
        return hash('sha256', implode(',', $days));
    }

    /**
     * Makes the week's plan if there is none. Days that were left empty because no meal was allowed are filled
     * once one is. A meal that is already planned never changes here, marked days are left as they are, and an
     * approved plan is left alone.
     *
     * @param string $today the date where the household lives
     */
    public function draft(Week $week, Randomizer $random, string $today): void
    {
        $saved = $this->saved($week);
        if ($saved !== null && (!array_filter($saved, self::isWaiting(...)) || $this->isApproved($week))) {
            return;
        }
        // Read before the lock, because looking at recipes can start a transaction of its own.
        $meals = $this->allowed();
        $facts = $this->suggestions->facts($week, $meals, $today);

        $this->database->beginTransaction();
        try {
            // Whoever gets here second waits for the first to finish, then finds their plan. It must be the
            // transaction's first statement, so that what is read next includes that plan.
            $this->run('INSERT INTO week_plans (monday) VALUES (?) ON DUPLICATE KEY UPDATE monday = monday', $week->key());
            $saved = $this->saved($week);
            $kept = self::keys($saved ?? []);
            // Someone may have approved it while this waited.
            $empty = $this->isApproved($week) ? [] : array_keys(array_diff_key($week->days(), $kept, self::marked($saved ?? [])));
            $chosen = Planner::fill($empty, $kept, $meals, $random, $facts);
            foreach ($empty as $day) {
                $this->suggest($week, $day, $chosen[$day] ?? null);
            }
            $this->database->commit();
        } catch (\Throwable $e) {
            $this->database->rollBack();
            throw $e;
        }
    }

    public function isApproved(Week $week): bool
    {
        return $this->run('SELECT approved_at FROM week_plans WHERE monday = ?', $week->key())->fetchColumn() !== null
            && $this->saved($week) !== null;
    }

    /** What weekState() gives for the saved week now, or null if it has no plan. */
    public function savedState(Week $week): ?string
    {
        $saved = $this->saved($week);
        return $saved === null ? null : self::stateOfWeek($week, $saved);
    }

    /**
     * Marks the plan as final. It can still be changed, and stays approved. Days without a dinner are allowed, and
     * aren't filled by the app afterwards.
     *
     * @param string $seen what weekState() gave for the page the approval came from
     * @param \Closure(): bool $restUnchanged whether the rest of the week is still as that page showed it, asked
     *     while no one else can change the week
     */
    public function approve(Week $week, string $seen, \Closure $restUnchanged, \DateTimeImmutable $now): ?PlanNote
    {
        return $this->change($week, function (array $saved) use ($week, $seen, $restUnchanged, $now) {
            if ($seen !== self::stateOfWeek($week, $saved) || !$restUnchanged()) {
                return PlanNote::Stale;
            }
            $this->run(
                'UPDATE week_plans SET approved_at = COALESCE(approved_at, ?) WHERE monday = ?',
                $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                $week->key(),
            );
            return null;
        });
    }

    /** @return list<array{week: Week, approved: bool}> the weeks before this one that have a plan, newest first */
    public function before(Week $week): array
    {
        $rows = $this->run('SELECT monday, approved_at FROM week_plans WHERE monday < ? ORDER BY monday DESC', $week->key());
        $weeks = [];
        foreach ($rows as $row) {
            $weeks[] = ['week' => Week::withDate($row['monday']), 'approved' => $row['approved_at'] !== null];
        }
        return $weeks;
    }

    /**
     * Pins or unpins a day's dinner. Like every change below, it gives null when done, or says why it wasn't.
     *
     * @param string $seen what dayState() gave for the day on the page the change came from
     */
    public function pin(Week $week, string $day, bool $pinned, string $seen): ?PlanNote
    {
        return $this->change($week, function (array $saved) use ($day, $pinned, $seen) {
            // Only the meal matters: two people pinning the same one don't get in each other's way.
            $key = self::keys($saved)[$day] ?? null;
            if ($key === null || $key !== explode(':', $seen)[0]) {
                return PlanNote::Stale;
            }
            $this->run('UPDATE week_plan_dinners SET pinned = ? WHERE day = ?', (int) $pinned, $day);
            return null;
        });
    }

    public function reroll(Week $week, string $day, string $seen, Randomizer $random, \DateTimeImmutable $now, string $today): ?PlanNote
    {
        $meals = $this->allowed();
        $facts = $this->suggestions->facts($week, $meals, $today);
        return $this->change($week, function (array $saved) use ($week, $day, $seen, $random, $now, $meals, $facts) {
            if ($seen !== self::stateIn($saved, $day)) {
                return PlanNote::Stale;
            }
            if (isset(self::marked($saved)[$day])) {
                return PlanNote::Marked;
            }
            if ($saved[$day]['pinned'] ?? false) {
                return PlanNote::Pinned;
            }
            return $this->replace($week, $saved, [$day], $meals, $facts, $random, $now, false) ? null : PlanNote::NoOtherMeal;
        });
    }

    /**
     * Rerolls every unpinned day from $from on, leaving alone marked days and days with a record of what was eaten.
     *
     * @param string $seen what weekState() gave for the page the change came from
     * @param string $from a date; earlier days are left as they are
     * @param string $today the date where the household lives
     */
    public function rerollWeek(Week $week, string $seen, string $from, Randomizer $random, \DateTimeImmutable $now, string $today): ?PlanNote
    {
        $meals = $this->allowed();
        $facts = $this->suggestions->facts($week, $meals, $today);
        return $this->change($week, function (array $saved) use ($week, $seen, $from, $random, $now, $meals, $facts) {
            if ($seen !== self::stateOfWeek($week, $saved)) {
                return PlanNote::Stale;
            }
            $recorded = array_flip($this->run('SELECT day FROM dinner_records WHERE monday = ?', $week->key())->fetchAll(PDO::FETCH_COLUMN));
            $days = array_values(array_filter(
                array_keys($week->days()),
                static fn (string $day) => $day >= $from && !($saved[$day]['pinned'] ?? false)
                    && !isset(self::marked($saved)[$day]) && !isset($recorded[$day]),
            ));
            $changed = $this->replace($week, $saved, $days, $meals, $facts, $random, $now, true);
            return match (true) {
                !$changed => PlanNote::NothingRerolled,
                $changed < count($days) => PlanNote::SomeKept,
                default => null,
            };
        });
    }

    /**
     * Puts a meal of someone's choosing on a day and pins it. It may have an allergen: the page it was chosen on
     * says so.
     *
     * @param string $mealKey as Meal::key() gives it
     */
    public function choose(Week $week, string $day, string $mealKey, string $seen): ?PlanNote
    {
        $meals = array_values(array_filter($this->meals->available(), static fn (Meal $meal) => $meal->key() === $mealKey));
        if (!$meals) {
            return PlanNote::Unavailable;
        }
        return $this->change($week, function (array $saved) use ($week, $day, $seen, $meals) {
            if ($seen !== self::stateIn($saved, $day)) {
                return PlanNote::Stale;
            }
            $this->put($week, $day, $meals[0]);
            $this->run('UPDATE week_plan_dinners SET pinned = TRUE WHERE day = ?', $day);
            return null;
        });
    }

    /**
     * Marks a day as eating out, leftovers or empty, which drops its dinner and pin. DayKind::Meal unmarks it
     * and suggests a dinner, if there is one that everyone can eat.
     */
    public function mark(Week $week, string $day, DayKind $kind, string $seen, Randomizer $random, string $today): ?PlanNote
    {
        $meals = $this->allowed();
        $facts = $this->suggestions->facts($week, $meals, $today);
        return $this->change($week, function (array $saved) use ($week, $day, $kind, $seen, $random, $meals, $facts) {
            if ($seen !== self::stateIn($saved, $day)) {
                return PlanNote::Stale;
            }
            // Nothing to do, and unmarking a day that isn't marked mustn't replace its dinner.
            if (($saved[$day]['kind'] ?? DayKind::Meal) === $kind) {
                return null;
            }
            $this->put($week, $day, null);
            $this->run('UPDATE week_plan_dinners SET kind = ?, pinned = FALSE WHERE day = ?', $kind->value, $day);
            if ($kind === DayKind::Meal) {
                $chosen = Planner::fill([$day], self::keys($saved), $meals, $random, $facts);
                $this->suggest($week, $day, $chosen[$day] ?? null);
            }
            return null;
        });
    }

    /**
     * Adds, changes or removes the side that goes with a day's main.
     *
     * @param ?int $sideId the recipe of one of sides(), or null for no side
     */
    public function side(Week $week, string $day, ?int $sideId, string $seen): ?PlanNote
    {
        // Looked at before the lock, like the meals in draft().
        $offered = array_column($this->sides()['offered'], 'id');
        $mains = $this->meals->mainIds();
        return $this->change($week, function (array $saved) use ($day, $sideId, $seen, $offered, $mains) {
            if ($seen !== self::stateIn($saved, $day)) {
                return PlanNote::Stale;
            }
            $meal = $saved[$day]['meal'] ?? null;
            if ($sideId !== null) {
                if (($meal['kind'] ?? null) !== MealKind::Recipe || !in_array($meal['id'], $mains, true)) {
                    return PlanNote::NoSideHere;
                }
                if (!in_array($sideId, $offered, true)) {
                    return PlanNote::SideUnavailable;
                }
            }
            $this->run('UPDATE week_plan_dinners SET side_id = ? WHERE day = ?', $sideId, $day);
            return null;
        });
    }

    /**
     * Swaps what two days of one week hold, pins, sides, marks and reasons included.
     *
     * @param string $seen what weekState() gave for the page the change came from
     */
    public function move(Week $week, string $from, string $to, string $seen): ?PlanNote
    {
        return $this->change($week, function (array $saved) use ($week, $from, $to, $seen) {
            if ($seen !== self::stateOfWeek($week, $saved)) {
                return PlanNote::Stale;
            }
            foreach ([$from => $saved[$to], $to => $saved[$from]] as $day => ['kind' => $kind, 'meal' => $meal, 'pinned' => $pinned, 'side' => $side, 'reason' => $reason]) {
                $this->run(
                    'UPDATE week_plan_dinners SET kind = ?, meal_kind = ?, meal_id = ?, side_id = ?, pinned = ?, reason = ? WHERE day = ?',
                    $kind->value,
                    $meal['kind']->value ?? null,
                    $meal['id'] ?? null,
                    $side,
                    (int) $pinned,
                    $reason,
                    $day,
                );
            }
            return null;
        });
    }

    /**
     * Gives each of the days another meal where there is one, and records each meal that was replaced.
     *
     * @param array<string, array{kind: DayKind, meal: ?array{kind: MealKind, id: int}, pinned: bool, side: ?int, reason: ?string}> $saved
     * @param list<string> $days
     * @param list<Meal> $meals
     * @return int how many days got a different meal
     */
    private function replace(Week $week, array $saved, array $days, array $meals, SuggestionFacts $facts, Randomizer $random, \DateTimeImmutable $now, bool $wholeWeek): int
    {
        $keys = self::keys($saved);
        $rerolled = array_flip($days);
        $chosen = Planner::replace($days, array_diff_key($keys, $rerolled), $meals, $random, array_intersect_key($keys, $rerolled), $facts);

        $changed = 0;
        foreach ($chosen as $day => $suggestion) {
            $old = $saved[$day]['meal'] ?? null;
            if ($suggestion->meal->key() === ($keys[$day] ?? null)) {
                continue;
            }
            $this->suggest($week, $day, $suggestion);
            $changed++;
            if ($old !== null) {
                $this->run(
                    'INSERT INTO rerolls (day, meal_kind, meal_id, whole_week, rerolled_at) VALUES (?, ?, ?, ?, ?)',
                    $day,
                    $old['kind']->value,
                    $old['id'],
                    (int) $wholeWeek,
                    $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                );
            }
        }
        return $changed;
    }

    /** @return list<Meal> what may be suggested: available, and without anyone's allergen */
    private function allowed(): array
    {
        return array_values(array_filter(
            $this->meals->available(),
            fn (Meal $meal) => !$this->allergies->in($meal->foods),
        ));
    }

    /** Puts a meal that the planner picked on the day, or nothing if there was none. */
    private function suggest(Week $week, string $day, ?Suggestion $suggestion): void
    {
        $this->put($week, $day, $suggestion?->meal, $suggestion?->reason);
    }

    /**
     * Unmarks the day, and drops its side if the meal changes. Leaves whether it is pinned as it was.
     *
     * @param ?string $reason why the app suggested the meal, or null if a person chose it
     */
    private function put(Week $week, string $day, ?Meal $meal, ?string $reason = null): void
    {
        $this->run(
            'INSERT INTO week_plan_dinners (day, monday, meal_kind, meal_id, reason) VALUES (?, ?, ?, ?, ?) AS new
             ON DUPLICATE KEY UPDATE
                 -- First, while the columns still hold the old meal.
                 side_id = IF(week_plan_dinners.meal_kind <=> new.meal_kind AND week_plan_dinners.meal_id <=> new.meal_id,
                     week_plan_dinners.side_id, NULL),
                 kind = \'meal\', meal_kind = new.meal_kind, meal_id = new.meal_id, reason = new.reason',
            $day,
            $week->key(),
            $meal?->kind->value,
            $meal?->id,
            $reason,
        );
    }

    /**
     * Makes one change to a saved plan while no one else can.
     *
     * @param \Closure(array<string, array{kind: DayKind, meal: ?array{kind: MealKind, id: int}, pinned: bool, side: ?int, reason: ?string}>): ?PlanNote $change
     *     given the plan as it is now
     */
    private function change(Week $week, \Closure $change): ?PlanNote
    {
        return (new WeekLock($this->database))->during($week, fn () => $change($this->saved($week) ?? []));
    }

    /** @param array<string, array{kind: DayKind, meal: ?array{kind: MealKind, id: int}, pinned: bool, side: ?int, reason: ?string}> $saved */
    private static function stateIn(array $saved, string $day): string
    {
        return self::dayState(
            $saved[$day]['kind'] ?? DayKind::Meal,
            self::keys($saved)[$day] ?? null,
            $saved[$day]['pinned'] ?? false,
            $saved[$day]['side'] ?? null,
        );
    }

    /** @param array{kind: DayKind, meal: ?array{kind: MealKind, id: int}} $day whether a dinner is still to be suggested */
    private static function isWaiting(array $day): bool
    {
        return $day['kind'] === DayKind::Meal && $day['meal'] === null;
    }

    /**
     * @param array<string, array{kind: DayKind, meal: ?array{kind: MealKind, id: int}, pinned: bool, side: ?int, reason: ?string}> $saved
     * @return array<string, array{kind: DayKind, meal: ?array{kind: MealKind, id: int}, pinned: bool, side: ?int, reason: ?string}> the days that a person marked
     */
    private static function marked(array $saved): array
    {
        return array_filter($saved, static fn (array $day) => $day['kind'] !== DayKind::Meal);
    }

    /** @param array<string, array{kind: DayKind, meal: ?array{kind: MealKind, id: int}, pinned: bool, side: ?int, reason: ?string}> $saved */
    private static function stateOfWeek(Week $week, array $saved): string
    {
        return self::weekState(array_map(
            static fn (string $day) => self::stateIn($saved, $day),
            array_keys($week->days()),
        ));
    }

    /**
     * @param array<string, array{kind: DayKind, meal: ?array{kind: MealKind, id: int}, pinned: bool, side: ?int, reason: ?string}> $saved
     * @return array<string, string> the key of each day's meal, by date, without the days that have none
     */
    private static function keys(array $saved): array
    {
        $keys = [];
        foreach ($saved as $day => ['meal' => $meal]) {
            if ($meal !== null) {
                $keys[$day] = $meal['kind']->key($meal['id']);
            }
        }
        return $keys;
    }

    /** @return ?array<string, array{kind: DayKind, meal: ?array{kind: MealKind, id: int}, pinned: bool, side: ?int, reason: ?string}> by date */
    private function saved(Week $week): ?array
    {
        $rows = $this->run('SELECT day, kind, meal_kind, meal_id, side_id, pinned, reason FROM week_plan_dinners WHERE monday = ? ORDER BY day', $week->key());
        $days = [];
        foreach ($rows as $row) {
            $days[$row['day']] = [
                'kind' => DayKind::from($row['kind']),
                'side' => $row['side_id'] === null ? null : (int) $row['side_id'],
                'meal' => $row['meal_id'] === null
                    ? null
                    : ['kind' => MealKind::from($row['meal_kind']), 'id' => (int) $row['meal_id']],
                'pinned' => (bool) $row['pinned'],
                'reason' => $row['reason'],
            ];
        }
        return $days ?: null;
    }

    private function run(string $sql, string|int|null ...$values): \PDOStatement
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($values);
        return $statement;
    }
}
