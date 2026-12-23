<?php

declare(strict_types=1);

namespace MealPlanner;

use PDO;

/** The people in the household, with what they like, dislike and are allergic to. */
final readonly class Profiles
{
    public function __construct(private PDO $database)
    {
    }

    /** @return list<array{id: int, name: string, eats_leftovers: int, foods: array<string, array<int, string>>}> in name order */
    public function all(): array
    {
        return $this->load($this->database->query('SELECT id, name, eats_leftovers FROM profiles ORDER BY name')->fetchAll());
    }

    /**
     * @return array{id: int, name: string, foods: array<string, array<int, string>>}
     *     foods holds a list for each FoodKind value, keyed by preference id
     */
    public function get(int $id): array
    {
        $rows = $this->run('SELECT id, name, eats_leftovers FROM profiles WHERE id = ?', $id)->fetchAll();
        return $this->load($rows)[0] ?? throw new NotFound("No profile $id.");
    }

    public function add(string $name): int
    {
        $this->saveName('INSERT INTO profiles (name) VALUES (?)', $name);
        return (int) $this->database->lastInsertId();
    }

    public function rename(int $id, string $name): void
    {
        $this->get($id);
        $this->saveName('UPDATE profiles SET name = ? WHERE id = ?', $name, $id);
    }

    /** Whether their weekday lunch is the night before's dinner. */
    public function setEatsLeftovers(int $id, bool $eats): void
    {
        $this->get($id);
        $this->run('UPDATE profiles SET eats_leftovers = ? WHERE id = ?', (int) $eats, $id);
    }

    public function remove(int $id): void
    {
        $this->get($id);
        $this->run('DELETE FROM profiles WHERE id = ?', $id);
    }

    /** Adds one or more ingredients, separated by commas. */
    public function addFoods(int $id, FoodKind $kind, string $ingredients): void
    {
        $this->get($id);
        $names = array_filter(array_map(Text::tidy(...), explode(',', $ingredients)), strlen(...));
        if (!$names) {
            throw new InvalidInput('Enter at least one ingredient.');
        }
        foreach ($names as $name) {
            if (mb_strlen($name) > 100) {
                throw new InvalidInput('Use at most 100 characters for each ingredient, with commas between them.');
            }
        }

        $opposite = match ($kind) {
            FoodKind::Like => FoodKind::Dislike,
            FoodKind::Dislike => FoodKind::Like,
            FoodKind::Allergy => null,
        };
        $this->database->beginTransaction();
        foreach ($names as $name) {
            if ($opposite) {
                $this->run(
                    'DELETE FROM food_preferences WHERE profile_id = ? AND kind = ? AND ingredient = ?',
                    $id,
                    $opposite->value,
                    $name,
                );
            }
            $this->run(
                'INSERT INTO food_preferences (profile_id, kind, ingredient) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE id = id',
                $id,
                $kind->value,
                $name,
            );
        }
        $this->database->commit();
    }

    public function removeFood(int $id, int $foodId): void
    {
        $this->run('DELETE FROM food_preferences WHERE profile_id = ? AND id = ?', $id, $foodId);
    }

    private function saveName(string $sql, string $name, int ...$values): void
    {
        $name = Text::tidy($name);
        if ($name === '') {
            throw new InvalidInput('Enter a first name or nickname.');
        }
        if (mb_strlen($name) > 50) {
            throw new InvalidInput('Use at most 50 characters.');
        }
        try {
            $this->run($sql, $name, ...$values);
        } catch (\PDOException $e) {
            if ($e->errorInfo[1] === 1062) { // duplicate entry
                throw new InvalidInput("There's already a profile called $name.");
            }
            throw $e;
        }
    }

    /**
     * @param list<array{id: int, name: string}> $rows
     * @return list<array{id: int, name: string, foods: array<string, array<int, string>>}>
     */
    private function load(array $rows): array
    {
        $empty = array_fill_keys(array_column(FoodKind::cases(), 'value'), []);
        $profiles = [];
        foreach ($rows as $row) {
            $profiles[$row['id']] = $row + ['foods' => $empty];
        }
        if ($profiles) {
            $marks = implode(', ', array_fill(0, count($profiles), '?'));
            $foods = $this->run(
                "SELECT * FROM food_preferences WHERE profile_id IN ($marks) ORDER BY ingredient",
                ...array_keys($profiles),
            );
            foreach ($foods as $food) {
                $profiles[$food['profile_id']]['foods'][$food['kind']][$food['id']] = $food['ingredient'];
            }
        }
        return array_values($profiles);
    }

    private function run(string $sql, string|int ...$values): \PDOStatement
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($values);
        return $statement;
    }
}
