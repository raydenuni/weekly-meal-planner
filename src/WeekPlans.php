<?php

declare(strict_types=1);

namespace MealPlanner;

use PDO;
use Random\Randomizer;

/** The saved week plans. There is at most one for each week, shared by everyone. */
final readonly class WeekPlans
{
    public function __construct(private PDO $database, private Meals $meals, private Allergies $allergies)
    {
    }

    /** @return ?array<string, ?Meal> the dinner for each date, or null for a day without one; null if the week has no plan */
    public function dinners(Week $week): ?array
    {
        $days = $this->days($week);
        return $days === null ? null : array_map(static fn (array $day) => $day['meal'], $days);
    }

    /** @return ?array<string, array{meal: ?Meal, pinned: bool}> by date; null if the week has no plan */
    public function days(Week $week): ?array
    {
        $saved = $this->saved($week);
        return $saved === null ? null : array_map(
            fn (array $day) => [
                'meal' => $day['meal'] === null ? null : $this->meals->get($day['meal']['kind'], $day['meal']['id']),
                'pinned' => $day['pinned'],
            ],
            $saved,
        );
    }

    /**
     * What a page shows of one day, sent back with a change so that a page from before someone else's change
     * can't overwrite it.
     */
    public static function dayState(?string $mealKey, bool $pinned): string
    {
        return ($mealKey ?? '') . ($pinned ? ':pinned' : '');
    }

    /** The same for a whole week. @param list<string> $days what dayState() gives for Monday to Sunday */
    public static function weekState(array $days): string
    {
        return hash('sha256', implode(',', $days));
    }

    /**
     * Makes the week's plan if there is none. Days that were left empty because no meal was allowed are filled
     * once one is. A meal that is already planned never changes here.
     */
    public function draft(Week $week, Randomizer $random): void
    {
        $saved = $this->saved($week);
        if ($saved !== null && !in_array(null, array_column($saved, 'meal'), true)) {
            return;
        }
        // Read before the lock, because looking at recipes can start a transaction of its own.
        $meals = $this->allowed();

        $this->database->beginTransaction();
        try {
            // Whoever gets here second waits for the first to finish, then finds their plan. It must be the
            // transaction's first statement, so that what is read next includes that plan.
            $this->run('INSERT INTO week_plans (monday) VALUES (?) ON DUPLICATE KEY UPDATE monday = monday', $week->key());
            $saved = $this->saved($week);
            $kept = self::keys($saved ?? []);
            $empty = array_keys(array_diff_key($week->days(), $kept));
            $chosen = Planner::fill($empty, $kept, $meals, $random);
            foreach ($empty as $day) {
                $this->put($week, $day, $chosen[$day] ?? null);
            }
            $this->database->commit();
        } catch (\Throwable $e) {
            $this->database->rollBack();
            throw $e;
        }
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

    public function reroll(Week $week, string $day, string $seen, Randomizer $random, \DateTimeImmutable $now): ?PlanNote
    {
        $meals = $this->allowed();
        return $this->change($week, function (array $saved) use ($week, $day, $seen, $random, $now, $meals) {
            if ($seen !== self::stateIn($saved, $day)) {
                return PlanNote::Stale;
            }
            if ($saved[$day]['pinned'] ?? false) {
                return PlanNote::Pinned;
            }
            return $this->replace($week, $saved, [$day], $meals, $random, $now, false) ? null : PlanNote::NoOtherMeal;
        });
    }

    /**
     * Rerolls every unpinned day from $from on.
     *
     * @param string $seen what weekState() gave for the page the change came from
     * @param string $from a date; earlier days are left as they are
     */
    public function rerollWeek(Week $week, string $seen, string $from, Randomizer $random, \DateTimeImmutable $now): ?PlanNote
    {
        $meals = $this->allowed();
        return $this->change($week, function (array $saved) use ($week, $seen, $from, $random, $now, $meals) {
            if ($seen !== self::stateOfWeek($week, $saved)) {
                return PlanNote::Stale;
            }
            $days = array_values(array_filter(
                array_keys($week->days()),
                static fn (string $day) => $day >= $from && !($saved[$day]['pinned'] ?? false),
            ));
            $changed = $this->replace($week, $saved, $days, $meals, $random, $now, true);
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
     * Swaps what two days of one week hold, pins included.
     *
     * @param string $seen what weekState() gave for the page the change came from
     */
    public function move(Week $week, string $from, string $to, string $seen): ?PlanNote
    {
        return $this->change($week, function (array $saved) use ($week, $from, $to, $seen) {
            if ($seen !== self::stateOfWeek($week, $saved)) {
                return PlanNote::Stale;
            }
            foreach ([$from => $saved[$to], $to => $saved[$from]] as $day => ['meal' => $meal, 'pinned' => $pinned]) {
                $this->run(
                    'UPDATE week_plan_dinners SET meal_kind = ?, meal_id = ?, pinned = ? WHERE day = ?',
                    $meal['kind']->value ?? null,
                    $meal['id'] ?? null,
                    (int) $pinned,
                    $day,
                );
            }
            return null;
        });
    }

    /**
     * Gives each of the days another meal where there is one, and records each meal that was replaced.
     *
     * @param array<string, array{meal: ?array{kind: MealKind, id: int}, pinned: bool}> $saved
     * @param list<string> $days
     * @param list<Meal> $meals
     * @return int how many days got a different meal
     */
    private function replace(Week $week, array $saved, array $days, array $meals, Randomizer $random, \DateTimeImmutable $now, bool $wholeWeek): int
    {
        $keys = self::keys($saved);
        $rerolled = array_flip($days);
        $chosen = Planner::replace($days, array_diff_key($keys, $rerolled), $meals, $random, array_intersect_key($keys, $rerolled));

        $changed = 0;
        foreach ($chosen as $day => $meal) {
            $old = $saved[$day]['meal'] ?? null;
            if ($meal->key() === ($keys[$day] ?? null)) {
                continue;
            }
            $this->put($week, $day, $meal);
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

    /** Leaves whether the day is pinned as it was. */
    private function put(Week $week, string $day, ?Meal $meal): void
    {
        $this->run(
            'INSERT INTO week_plan_dinners (day, monday, meal_kind, meal_id) VALUES (?, ?, ?, ?) AS new
             ON DUPLICATE KEY UPDATE meal_kind = new.meal_kind, meal_id = new.meal_id',
            $day,
            $week->key(),
            $meal?->kind->value,
            $meal?->id,
        );
    }

    /**
     * Makes one change to a saved plan while no one else can.
     *
     * @param \Closure(array<string, array{meal: ?array{kind: MealKind, id: int}, pinned: bool}>): ?PlanNote $change
     *     given the plan as it is now
     */
    private function change(Week $week, \Closure $change): ?PlanNote
    {
        $this->database->beginTransaction();
        try {
            // It must be the transaction's first statement, so that what is read next is up to date.
            if ($this->run('SELECT monday FROM week_plans WHERE monday = ? FOR UPDATE', $week->key())->fetch() === false) {
                throw new NotFound("No plan for {$week->key()}.");
            }
            $note = $change($this->saved($week) ?? []);
            $this->database->commit();
            return $note;
        } catch (\Throwable $e) {
            $this->database->rollBack();
            throw $e;
        }
    }

    /** @param array<string, array{meal: ?array{kind: MealKind, id: int}, pinned: bool}> $saved */
    private static function stateIn(array $saved, string $day): string
    {
        return self::dayState(self::keys($saved)[$day] ?? null, $saved[$day]['pinned'] ?? false);
    }

    /** @param array<string, array{meal: ?array{kind: MealKind, id: int}, pinned: bool}> $saved */
    private static function stateOfWeek(Week $week, array $saved): string
    {
        return self::weekState(array_map(
            static fn (string $day) => self::stateIn($saved, $day),
            array_keys($week->days()),
        ));
    }

    /**
     * @param array<string, array{meal: ?array{kind: MealKind, id: int}, pinned: bool}> $saved
     * @return array<string, string> the key of each day's meal, by date, without the empty days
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

    /** @return ?array<string, array{meal: ?array{kind: MealKind, id: int}, pinned: bool}> by date */
    private function saved(Week $week): ?array
    {
        $rows = $this->run('SELECT day, meal_kind, meal_id, pinned FROM week_plan_dinners WHERE monday = ? ORDER BY day', $week->key());
        $days = [];
        foreach ($rows as $row) {
            $days[$row['day']] = [
                'meal' => $row['meal_id'] === null
                    ? null
                    : ['kind' => MealKind::from($row['meal_kind']), 'id' => (int) $row['meal_id']],
                'pinned' => (bool) $row['pinned'],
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
