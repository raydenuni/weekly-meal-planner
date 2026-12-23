<?php

declare(strict_types=1);

namespace MealPlanner;

use PDO;

/**
 * What people change on a week's shopping list: the items they untick and the extras they add. Both are shared by
 * everyone and saved beside the plan, not in it, so changing the plan leaves them alone.
 *
 * @phpstan-type Extra array{id: int, name: string, amount: ?string}
 */
final readonly class ShoppingEdits
{
    public const MAX_LENGTH = 100;

    public function __construct(private PDO $database)
    {
    }

    /** @return array<string, true> the unticked items, by ShoppingList::key() */
    public function unticked(Week $week): array
    {
        $keys = $this->run('SELECT item_key FROM shopping_unticked WHERE monday = ?', $week->key())->fetchAll(PDO::FETCH_COLUMN);
        return array_fill_keys($keys, true);
    }

    /**
     * Sets one item, rather than switching it, and each item is saved by itself. So two people ticking at once both
     * count, and the same tap arriving twice does no harm.
     */
    public function setTicked(Week $week, string $key, bool $ticked): void
    {
        $this->run(
            $ticked
                ? 'DELETE FROM shopping_unticked WHERE monday = ? AND item_key = ?'
                : 'INSERT INTO shopping_unticked (monday, item_key) VALUES (?, ?) ON DUPLICATE KEY UPDATE item_key = item_key',
            $week->key(),
            $key,
        );
    }

    /** @return list<Extra> in the order they were added */
    public function extras(Week $week): array
    {
        return $this->run('SELECT id, name, amount FROM shopping_extras WHERE monday = ? ORDER BY id', $week->key())
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return ?Extra */
    public function extra(Week $week, int $id): ?array
    {
        return $this->run('SELECT id, name, amount FROM shopping_extras WHERE monday = ? AND id = ?', $week->key(), $id)
            ->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** What a page shows of an extra, sent back with a change so that it can't overwrite someone else's. @param Extra $extra */
    public static function state(array $extra): string
    {
        return substr(hash('sha256', json_encode([$extra['name'], $extra['amount']], JSON_THROW_ON_ERROR)), 0, 16);
    }

    /** @return int the new extra's id */
    public function add(Week $week, string $name, string $amount): int
    {
        $this->run('INSERT INTO shopping_extras (monday, name, amount) VALUES (?, ?, ?)', $week->key(), ...self::read($name, $amount));
        return (int) $this->database->lastInsertId();
    }

    /**
     * Gives null when done, or says why it wasn't.
     *
     * @param string $seen what state() gave for the extra on the page the change came from
     */
    public function update(Week $week, int $id, string $name, string $amount, string $seen): ?ShoppingNote
    {
        $values = self::read($name, $amount);
        return $this->change($week, $id, $seen, fn () => $this->run(
            'UPDATE shopping_extras SET name = ?, amount = ? WHERE id = ?',
            ...[...$values, $id],
        ));
    }

    public function remove(Week $week, int $id, string $seen): ?ShoppingNote
    {
        return $this->change($week, $id, $seen, fn () => $this->run('DELETE FROM shopping_extras WHERE id = ?', $id));
    }

    private function change(Week $week, int $id, string $seen, \Closure $change): ?ShoppingNote
    {
        return (new WeekLock($this->database))->during($week, function () use ($week, $id, $seen, $change) {
            $extra = $this->extra($week, $id);
            if ($extra === null) {
                return ShoppingNote::Gone;
            }
            if (self::state($extra) !== $seen) {
                return ShoppingNote::Changed;
            }
            $change();
            return null;
        });
    }

    /** @return array{string, ?string} the name tidied, and the amount as typed or null */
    private static function read(string $name, string $amount): array
    {
        $name = ShoppingList::oneLine($name);
        if ($name === '') {
            throw new InvalidInput('Enter a name for the extra item.');
        }
        if (mb_strlen($name) > self::MAX_LENGTH) {
            throw new InvalidInput('Use at most ' . self::MAX_LENGTH . ' characters for the name.');
        }
        if (mb_strlen($amount) > self::MAX_LENGTH) {
            throw new InvalidInput('Use at most ' . self::MAX_LENGTH . ' characters for the amount.');
        }
        return [$name, ShoppingList::oneLine($amount) === '' ? null : $amount];
    }

    private function run(string $sql, string|int|null ...$values): \PDOStatement
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($values);
        return $statement;
    }
}
