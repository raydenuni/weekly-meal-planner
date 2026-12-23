<?php

declare(strict_types=1);

namespace MealPlanner;

use PDO;

/**
 * The weekday lunches of the adults who eat leftovers. Only what a person chose instead of leftovers is saved. The
 * week's dinner plan must exist first, because changes to either lock the same week.
 *
 * @phpstan-type Choice array{name: string, kind: ?MealKind, id: ?int, note: ?string}
 */
final readonly class AdultLunches
{
    public function __construct(private PDO $database)
    {
    }

    /** @return array<int, string> the names of those who eat leftovers, by profile id, in name order */
    public function eaters(): array
    {
        return $this->run('SELECT id, name FROM profiles WHERE eats_leftovers ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /**
     * What people chose, including those who have since stopped eating leftovers.
     *
     * @return array<string, array<int, Choice>> by date, then profile id in name order
     */
    public function saved(Week $week): array
    {
        $rows = $this->run(
            'SELECT a.*, p.name FROM adult_lunches a JOIN profiles p ON p.id = a.profile_id
             WHERE a.monday = ? ORDER BY a.day, p.name',
            $week->key(),
        );
        $saved = [];
        foreach ($rows as $row) {
            $saved[$row['day']][(int) $row['profile_id']] = [
                'name' => $row['name'],
                'kind' => $row['meal_kind'] === null ? null : MealKind::from($row['meal_kind']),
                'id' => $row['meal_id'] === null ? null : (int) $row['meal_id'],
                'note' => $row['note'],
            ];
        }
        return $saved;
    }

    /**
     * What a page shows of one person's choice, sent back with a change so that a page from before someone else's
     * change can't overwrite it. Empty means that nothing was chosen.
     *
     * @param ?Choice $choice
     */
    public static function state(?array $choice): string
    {
        return $choice === null ? '' : substr(hash('sha256', json_encode(
            [$choice['kind']?->value, $choice['id'], $choice['note']],
            JSON_THROW_ON_ERROR,
        )), 0, 16);
    }

    /** The same for the whole week and who eats leftovers, sent back when the week is approved. */
    public function weekState(Week $week): string
    {
        $choices = array_map(
            static fn (array $day) => array_map(self::state(...), $day),
            $this->saved($week),
        );
        return hash('sha256', json_encode([array_keys($this->eaters()), $choices], JSON_THROW_ON_ERROR));
    }

    /**
     * Saves what a person will eat instead of leftovers: a meal or else a note. With neither, they go back to
     * leftovers. It gives null when done, or says why it wasn't.
     *
     * @param string $seen what state() gave for the choice on the page the change came from
     */
    public function choose(Week $week, string $day, int $profileId, ?Meal $meal, ?string $note, string $seen): ?AdultLunchNote
    {
        return (new WeekLock($this->database))->during($week, function () use ($week, $day, $profileId, $meal, $note, $seen) {
            if (!isset($this->eaters()[$profileId]) || $seen !== self::state($this->saved($week)[$day][$profileId] ?? null)) {
                return AdultLunchNote::Stale;
            }
            if ($meal === null && $note === null) {
                $this->run('DELETE FROM adult_lunches WHERE day = ? AND profile_id = ?', $day, $profileId);
                return null;
            }
            $this->run(
                'INSERT INTO adult_lunches (day, monday, profile_id, meal_kind, meal_id, note) VALUES (?, ?, ?, ?, ?, ?) AS new
                 ON DUPLICATE KEY UPDATE meal_kind = new.meal_kind, meal_id = new.meal_id, note = new.note',
                $day,
                $week->key(),
                $profileId,
                $meal?->kind->value,
                $meal?->id,
                $note,
            );
            return null;
        });
    }

    private function run(string $sql, string|int|null ...$values): \PDOStatement
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($values);
        return $statement;
    }
}
