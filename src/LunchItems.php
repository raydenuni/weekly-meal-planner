<?php

declare(strict_types=1);

namespace MealPlanner;

use PDO;

/**
 * The simple things that kids' lunches are built from. An item may have ingredients; one without any is itself what
 * to buy. Retired items are kept, never deleted, because past plans refer to them.
 *
 * @phpstan-type Item array{id: int, name: string, group: LunchGroup, retired: bool,
 *     ingredients: list<array{name: string, amount: ?string}>}
 */
final readonly class LunchItems
{
    public function __construct(private PDO $database)
    {
    }

    /** @return array<int, Item> by id, in name order */
    public function all(): array
    {
        $items = [];
        foreach ($this->run('SELECT id, name, food_group, retired FROM lunch_items ORDER BY name') as $row) {
            $items[(int) $row['id']] = [
                'id' => (int) $row['id'],
                'name' => $row['name'],
                'group' => LunchGroup::from($row['food_group']),
                'retired' => (bool) $row['retired'],
                'ingredients' => [],
            ];
        }
        foreach ($this->run('SELECT lunch_item_id, name, amount FROM lunch_item_ingredients ORDER BY id') as $row) {
            if (isset($items[(int) $row['lunch_item_id']])) {
                $items[(int) $row['lunch_item_id']]['ingredients'][] = ['name' => $row['name'], 'amount' => $row['amount']];
            }
        }
        return $items;
    }

    /** @return Item */
    public function get(int $id): array
    {
        return $this->all()[$id] ?? throw new NotFound("No lunch item $id.");
    }

    /**
     * What to compare with allergies: the item's name, and any ingredients.
     *
     * @param Item $item
     * @return list<array{name: string, amount: ?string}>
     */
    public static function foods(array $item): array
    {
        return [['name' => $item['name'], 'amount' => null], ...$item['ingredients']];
    }

    /**
     * @param list<array{name: string, amount: string}> $rows what was typed for each ingredient, blank rows ignored
     * @return LunchGroup the group it was added to
     */
    public function add(string $name, string $group, array $rows): LunchGroup
    {
        return $this->save(null, $name, $group, $rows);
    }

    /**
     * @param list<array{name: string, amount: string}> $rows what was typed for each ingredient, blank rows ignored
     * @return LunchGroup the group it's in now
     */
    public function update(int $id, string $name, string $group, array $rows): LunchGroup
    {
        $this->get($id);
        return $this->save($id, $name, $group, $rows);
    }

    public function setRetired(int $id, bool $retired): void
    {
        $this->get($id);
        $this->run('UPDATE lunch_items SET retired = ? WHERE id = ?', (int) $retired, $id);
    }

    /** @param list<array{name: string, amount: string}> $rows */
    private function save(?int $id, string $name, string $group, array $rows): LunchGroup
    {
        $name = Text::tidy($name);
        if ($name === '') {
            throw new InvalidInput('Enter a name for the item.');
        }
        if (mb_strlen($name) > 100) {
            throw new InvalidInput('Use at most 100 characters for the name.');
        }
        $group = LunchGroup::tryFrom($group) ?? throw new InvalidInput('Choose a group for the item.');
        $ingredients = IngredientRows::read($rows);

        $taken = $this->run('SELECT retired FROM lunch_items WHERE name = ? AND id <> ?', $name, $id ?? 0)->fetch();
        if ($taken !== false) {
            throw new InvalidInput($taken['retired']
                ? "There's already a retired item called $name. Bring it back from the list instead."
                : "There's already an item called $name.");
        }

        $this->database->beginTransaction();
        try {
            if ($id === null) {
                $this->run('INSERT INTO lunch_items (name, food_group) VALUES (?, ?)', $name, $group->value);
                $id = (int) $this->database->lastInsertId();
            } else {
                $this->run('UPDATE lunch_items SET name = ?, food_group = ? WHERE id = ?', $name, $group->value, $id);
                $this->run('DELETE FROM lunch_item_ingredients WHERE lunch_item_id = ?', $id);
            }
            foreach ($ingredients as $ingredient) {
                try {
                    $this->run(
                        'INSERT INTO lunch_item_ingredients (lunch_item_id, name, amount) VALUES (?, ?, ?)',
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
            return $group;
        } catch (\Throwable $e) {
            $this->database->rollBack();
            throw $e;
        }
    }

    private function run(string $sql, string|int|null ...$values): \PDOStatement
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($values);
        return $statement;
    }
}
