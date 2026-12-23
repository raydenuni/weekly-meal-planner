<?php

declare(strict_types=1);

namespace MealPlanner;

use PDO;

/**
 * Quick meals: a name and the ingredients to buy, with no recipe.
 * Retired quick meals are kept, never deleted, so that ratings and history can still refer to them.
 */
final readonly class QuickMeals
{
    private const MAX_INGREDIENTS = 30;

    public function __construct(private PDO $database)
    {
    }

    /** @return list<array{id: int, name: string, retired: bool, ingredients: list<array{name: string, amount: ?string}>}> in name order */
    public function all(): array
    {
        return $this->load($this->run('SELECT id, name, retired FROM quick_meals ORDER BY name')->fetchAll());
    }

    /** @return array{id: int, name: string, retired: bool, ingredients: list<array{name: string, amount: ?string}>} */
    public function get(int $id): array
    {
        $rows = $this->run('SELECT id, name, retired FROM quick_meals WHERE id = ?', $id)->fetchAll();
        return $this->load($rows)[0] ?? throw new NotFound("No quick meal $id.");
    }

    /** @param list<array{name: string, amount: string}> $rows what was typed for each ingredient, blank rows ignored */
    public function add(string $name, array $rows): int
    {
        return $this->save(null, $name, $rows);
    }

    /** @param list<array{name: string, amount: string}> $rows what was typed for each ingredient, blank rows ignored */
    public function update(int $id, string $name, array $rows): void
    {
        $this->get($id);
        $this->save($id, $name, $rows);
    }

    public function retire(int $id): void
    {
        $this->setRetired($id, true);
    }

    public function restore(int $id): void
    {
        $this->setRetired($id, false);
    }

    private function setRetired(int $id, bool $retired): void
    {
        $this->get($id);
        $this->run('UPDATE quick_meals SET retired = ? WHERE id = ?', (int) $retired, $id);
    }

    /** @param list<array{name: string, amount: string}> $rows */
    private function save(?int $id, string $name, array $rows): int
    {
        $name = Text::tidy($name);
        if ($name === '') {
            throw new InvalidInput('Enter a name for the quick meal.');
        }
        if (mb_strlen($name) > 100) {
            throw new InvalidInput('Use at most 100 characters for the name.');
        }
        $ingredients = $this->ingredients($rows);

        $taken = $this->run('SELECT retired FROM quick_meals WHERE name = ? AND id <> ?', $name, $id ?? 0)->fetch();
        if ($taken !== false) {
            throw new InvalidInput($taken['retired']
                ? "There's already a retired quick meal called $name. Bring it back from the list instead."
                : "There's already a quick meal called $name.");
        }

        $this->database->beginTransaction();
        try {
            if ($id === null) {
                $this->run('INSERT INTO quick_meals (name) VALUES (?)', $name);
                $id = (int) $this->database->lastInsertId();
            } else {
                $this->run('UPDATE quick_meals SET name = ? WHERE id = ?', $name, $id);
                $this->run('DELETE FROM quick_meal_ingredients WHERE quick_meal_id = ?', $id);
            }
            foreach ($ingredients as $ingredient) {
                try {
                    $this->run(
                        'INSERT INTO quick_meal_ingredients (quick_meal_id, name, amount) VALUES (?, ?, ?)',
                        $id,
                        $ingredient['name'],
                        $ingredient['amount'],
                    );
                } catch (\PDOException $e) {
                    if ($e->errorInfo[1] === 1062) { // duplicate entry
                        throw new InvalidInput("The ingredient {$ingredient['name']} is listed twice.");
                    }
                    throw $e;
                }
            }
            $this->database->commit();
            return $id;
        } catch (\Throwable $e) {
            $this->database->rollBack();
            throw $e;
        }
    }

    /**
     * Names are tidied for matching. Amounts are stored exactly as typed; only an amount with nothing in it is dropped.
     *
     * @param list<array{name: string, amount: string}> $rows
     * @return list<array{name: string, amount: ?string}>
     */
    private function ingredients(array $rows): array
    {
        $ingredients = [];
        foreach ($rows as $row) {
            $name = Text::tidy($row['name']);
            $amount = trim($row['amount']) === '' ? null : $row['amount'];
            if ($name === '' && $amount === null) {
                continue;
            }
            if ($name === '') {
                throw new InvalidInput('Enter a name for each ingredient that has an amount.');
            }
            if (mb_strlen($name) > 100) {
                throw new InvalidInput('Use at most 100 characters for each ingredient name.');
            }
            if ($amount !== null && mb_strlen($amount) > 100) {
                throw new InvalidInput('Use at most 100 characters for each amount.');
            }
            $ingredients[] = ['name' => $name, 'amount' => $amount];
        }
        if (!$ingredients) {
            throw new InvalidInput('Add at least one ingredient.');
        }
        if (count($ingredients) > self::MAX_INGREDIENTS) {
            throw new InvalidInput('Use at most ' . self::MAX_INGREDIENTS . ' ingredients.');
        }
        return $ingredients;
    }

    /**
     * @param list<array{id: int|string, name: string, retired: int|string}> $rows
     * @return list<array{id: int, name: string, retired: bool, ingredients: list<array{name: string, amount: ?string}>}>
     */
    private function load(array $rows): array
    {
        $meals = [];
        foreach ($rows as $row) {
            $meals[(int) $row['id']] = [
                'id' => (int) $row['id'],
                'name' => $row['name'],
                'retired' => (bool) $row['retired'],
                'ingredients' => [],
            ];
        }
        if ($meals) {
            $marks = implode(', ', array_fill(0, count($meals), '?'));
            $ingredients = $this->run(
                "SELECT quick_meal_id, name, amount FROM quick_meal_ingredients WHERE quick_meal_id IN ($marks) ORDER BY id",
                ...array_keys($meals),
            );
            foreach ($ingredients as $ingredient) {
                $meals[(int) $ingredient['quick_meal_id']]['ingredients'][] = [
                    'name' => $ingredient['name'],
                    'amount' => $ingredient['amount'],
                ];
            }
        }
        return array_values($meals);
    }

    private function run(string $sql, string|int|null ...$values): \PDOStatement
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($values);
        return $statement;
    }
}
