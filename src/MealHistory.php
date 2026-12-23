<?php

declare(strict_types=1);

namespace MealPlanner;

use PDO;

/**
 * What the household ate for dinner. It isn't saved as a list of its own: it's worked out each time from the
 * approved plans and what people record about single nights, so it can't drift from them.
 *
 * A date counts as eaten once it's over where the household lives, so every method that looks back is told what
 * date it is there now, as "2026-03-09". Kids' lunches aren't part of it.
 */
final readonly class MealHistory
{
    public function __construct(private PDO $database, private Meals $meals)
    {
    }

    /**
     * When each meal was last eaten. Sides are included.
     *
     * @return array<string, string> the date, by Meal::key(); a meal never eaten isn't in it
     */
    public function lastEaten(string $today): array
    {
        $last = [];
        foreach ($this->eaten('0000-01-01', $today) as ['day' => $day, 'key' => $key]) {
            $last[$key] = $day; // oldest first, so the latest date wins
        }
        return $last;
    }

    /**
     * How often each meal was eaten on the $days days before today.
     *
     * @return array<string, int> by Meal::key(); a meal not eaten then isn't in it
     */
    public function timesEaten(string $today, int $days): array
    {
        $from = self::date($today)->modify("-$days days")->format('Y-m-d');
        return array_count_values(array_column($this->eaten($from, $today), 'key'));
    }

    /**
     * What is cooked for dinner on a date, which may be still to come. A record wins over the plan: a skipped
     * dinner wasn't cooked, and neither was one that a note replaced, as far as the app can tell. A meal eaten
     * instead counts as cooked, without a side. The plan counts whether or not it's approved.
     *
     * @return array{meal: ?Meal, side: ?Meal, why: ?string} why says what happened instead when meal is null
     */
    public function cookedOn(string $day): array
    {
        $none = static fn (string $why) => ['meal' => null, 'side' => null, 'why' => $why];
        $record = $this->recorded(Week::withDate($day))[$day] ?? null;
        if ($record !== null) {
            return match (true) {
                $record->meal !== null => ['meal' => $record->meal, 'side' => null, 'why' => null],
                $record->isSkip() => $none('its dinner was skipped'),
                default => $none('something else was eaten'),
            };
        }
        $row = $this->run('SELECT kind, meal_kind, meal_id, side_id FROM week_plan_dinners WHERE day = ?', $day)->fetch();
        if ($row === false) {
            return $none("there's no plan for it");
        }
        return match (DayKind::from($row['kind'])) {
            DayKind::Meal => $row['meal_id'] === null ? $none('it has no dinner yet') : [
                'meal' => $this->meals->get(MealKind::from($row['meal_kind']), (int) $row['meal_id']),
                'side' => $row['side_id'] === null ? null : $this->meals->get(MealKind::Recipe, (int) $row['side_id']),
                'why' => null,
            ],
            DayKind::EatingOut => $none("it's eating out"),
            DayKind::Leftovers => $none("it's leftovers too"),
            DayKind::Empty => $none('no dinner is planned'),
        };
    }

    /** @return array<string, DinnerRecord> what was recorded for the week, by date */
    public function recorded(Week $week): array
    {
        $rows = $this->run('SELECT day, meal_kind, meal_id, note FROM dinner_records WHERE monday = ?', $week->key())->fetchAll();
        $records = [];
        foreach ($rows as $row) {
            $records[$row['day']] = new DinnerRecord(
                $row['meal_id'] === null ? null : $this->meals->get(MealKind::from($row['meal_kind']), (int) $row['meal_id']),
                $row['note'],
            );
        }
        return $records;
    }

    public function skip(Week $week, string $day, string $seen): ?PlanNote
    {
        return $this->change($week, $day, $seen, function (array $planned) use ($week, $day) {
            if ($planned['meal_id'] === null) {
                return PlanNote::NothingToSkip;
            }
            $this->save($week, $day, null, null);
            return null;
        });
    }

    /** @param string $mealKey as Meal::key() gives it, of a meal that is available now */
    public function replaceWithMeal(Week $week, string $day, string $mealKey, string $seen): ?PlanNote
    {
        // Looked at before the lock, because looking at recipes can start a transaction of its own.
        $meals = array_values(array_filter($this->meals->available(), static fn (Meal $meal) => $meal->key() === $mealKey));
        if (!$meals) {
            return PlanNote::Unavailable;
        }
        return $this->change($week, $day, $seen, function () use ($week, $day, $meals) {
            $this->save($week, $day, $meals[0], null);
            return null;
        });
    }

    public function replaceWithNote(Week $week, string $day, string $note, string $seen): ?PlanNote
    {
        $note = Text::tidy($note);
        if ($note === '' || mb_strlen($note) > 200) {
            return PlanNote::BadNote;
        }
        return $this->change($week, $day, $seen, function () use ($week, $day, $note) {
            $this->save($week, $day, null, $note);
            return null;
        });
    }

    /** Goes back to what was planned. */
    public function undo(Week $week, string $day, string $seen): ?PlanNote
    {
        return $this->change($week, $day, $seen, function () use ($day) {
            $this->run('DELETE FROM dinner_records WHERE day = ?', $day);
            return null;
        });
    }

    /**
     * What a page shows of a night, sent back with a new record so that a page from before someone else changed
     * the plan or the record can't say something about a dinner its reader didn't see.
     */
    public function state(Week $week, string $day): string
    {
        $planned = $this->planned($day);
        return implode(':', [
            $planned['kind'],
            $planned['meal_kind'],
            $planned['meal_id'],
            $planned['side_id'],
            DinnerRecord::state($this->recorded($week)[$day] ?? null),
        ]);
    }

    /**
     * Every meal and side eaten from $from up to but not including $today, oldest first.
     *
     * @return list<array{day: string, key: string}>
     */
    private function eaten(string $from, string $today): array
    {
        // A record replaces the whole planned dinner, side and all.
        $rows = $this->run(
            "SELECT d.day, d.meal_kind, d.meal_id, d.side_id FROM week_plan_dinners d
                 JOIN week_plans w ON w.monday = d.monday
                 LEFT JOIN dinner_records r ON r.day = d.day
                 WHERE w.approved_at IS NOT NULL AND r.day IS NULL AND d.kind = 'meal' AND d.meal_id IS NOT NULL
                     AND d.day >= ? AND d.day < ?
             UNION ALL
             SELECT r.day, r.meal_kind, r.meal_id, NULL FROM dinner_records r
                 JOIN week_plans w ON w.monday = r.monday
                 WHERE w.approved_at IS NOT NULL AND r.meal_id IS NOT NULL AND r.day >= ? AND r.day < ?
             ORDER BY day",
            $from,
            $today,
            $from,
            $today,
        );
        $eaten = [];
        foreach ($rows as $row) {
            $eaten[] = ['day' => $row['day'], 'key' => MealKind::from($row['meal_kind'])->key((int) $row['meal_id'])];
            if ($row['side_id'] !== null) {
                $eaten[] = ['day' => $row['day'], 'key' => MealKind::Recipe->key((int) $row['side_id'])];
            }
        }
        return $eaten;
    }

    /**
     * @param \Closure(array{kind: string, meal_kind: ?string, meal_id: int|string|null, side_id: int|string|null}): ?PlanNote $change
     *     given what is planned for the night
     */
    private function change(Week $week, string $day, string $seen, \Closure $change): ?PlanNote
    {
        return (new WeekLock($this->database))->during(
            $week,
            fn () => $seen === $this->state($week, $day) ? $change($this->planned($day)) : PlanNote::Stale,
        );
    }

    /** @return array{kind: string, meal_kind: ?string, meal_id: int|string|null, side_id: int|string|null} */
    private function planned(string $day): array
    {
        return $this->run('SELECT kind, meal_kind, meal_id, side_id FROM week_plan_dinners WHERE day = ?', $day)->fetch(PDO::FETCH_ASSOC)
            ?: ['kind' => DayKind::Meal->value, 'meal_kind' => null, 'meal_id' => null, 'side_id' => null];
    }

    private function save(Week $week, string $day, ?Meal $meal, ?string $note): void
    {
        $this->run(
            'INSERT INTO dinner_records (day, monday, meal_kind, meal_id, note) VALUES (?, ?, ?, ?, ?) AS new
             ON DUPLICATE KEY UPDATE meal_kind = new.meal_kind, meal_id = new.meal_id, note = new.note',
            $day,
            $week->key(),
            $meal?->kind->value,
            $meal?->id,
            $note,
        );
    }

    private static function date(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date, new \DateTimeZone('UTC'));
    }

    private function run(string $sql, string|int|null ...$values): \PDOStatement
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($values);
        return $statement;
    }
}
