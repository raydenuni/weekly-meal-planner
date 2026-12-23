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
        $saved = $this->saved($week);
        return $saved === null ? null : array_map(
            fn (?array $meal) => $meal === null ? null : $this->meals->get($meal['kind'], $meal['id']),
            $saved,
        );
    }

    /**
     * Makes the week's plan if there is none. Days that were left empty because no meal was allowed are filled
     * once one is. A meal that is already planned never changes here.
     */
    public function draft(Week $week, Randomizer $random): void
    {
        $saved = $this->saved($week);
        if ($saved !== null && !in_array(null, $saved, true)) {
            return;
        }
        // Read before the lock, because looking at recipes can start a transaction of its own.
        $meals = array_values(array_filter(
            $this->meals->available(),
            fn (Meal $meal) => !$this->allergies->in($meal->foods),
        ));

        $this->database->beginTransaction();
        try {
            // Whoever gets here second waits for the first to finish, then finds their plan. It must be the
            // transaction's first statement, so that what is read next includes that plan.
            $this->run('INSERT INTO week_plans (monday) VALUES (?) ON DUPLICATE KEY UPDATE monday = monday', $week->key());
            $saved = $this->saved($week);
            $empty = array_keys(array_filter($saved ?? $week->days(), static fn (mixed $meal) => !is_array($meal)));
            $kept = array_map(
                static fn (array $meal) => $meal['kind']->key($meal['id']),
                array_filter($saved ?? []),
            );
            $chosen = Planner::fill($empty, $kept, $meals, $random);
            foreach ($empty as $day) {
                $meal = $chosen[$day] ?? null;
                $this->run(
                    'INSERT INTO week_plan_dinners (day, monday, meal_kind, meal_id) VALUES (?, ?, ?, ?) AS new
                     ON DUPLICATE KEY UPDATE meal_kind = new.meal_kind, meal_id = new.meal_id',
                    $day,
                    $week->key(),
                    $meal?->kind->value,
                    $meal?->id,
                );
            }
            $this->database->commit();
        } catch (\Throwable $e) {
            $this->database->rollBack();
            throw $e;
        }
    }

    /** @return ?array<string, ?array{kind: MealKind, id: int}> by date */
    private function saved(Week $week): ?array
    {
        $rows = $this->run('SELECT day, meal_kind, meal_id FROM week_plan_dinners WHERE monday = ? ORDER BY day', $week->key());
        $dinners = [];
        foreach ($rows as $row) {
            $dinners[$row['day']] = $row['meal_id'] === null
                ? null
                : ['kind' => MealKind::from($row['meal_kind']), 'id' => (int) $row['meal_id']];
        }
        return $dinners ?: null;
    }

    private function run(string $sql, string|int|null ...$values): \PDOStatement
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($values);
        return $statement;
    }
}
