<?php

declare(strict_types=1);

namespace MealPlanner;

/**
 * The rows of inputs for typing ingredients, on quick meals and lunch items. Names are tidied for matching. Amounts
 * are kept exactly as typed; only an amount with nothing in it is dropped.
 */
final class IngredientRows
{
    private const MAX_INGREDIENTS = 30;
    private const SPARE_ROWS = 3;

    /**
     * @param list<array{name: string, amount: string}> $rows what was typed for each ingredient, blank rows ignored
     * @return list<array{name: string, amount: ?string}>
     */
    public static function read(array $rows): array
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
        if (count($ingredients) > self::MAX_INGREDIENTS) {
            throw new InvalidInput('Use at most ' . self::MAX_INGREDIENTS . ' ingredients.');
        }
        return $ingredients;
    }

    /** @return list<array{name: string, amount: string}> what was sent, one for each pair of inputs */
    public static function typed(Request $request): array
    {
        $names = $request->fields('ingredient_name');
        $amounts = $request->fields('ingredient_amount');
        $rows = [];
        for ($i = 0, $count = max(count($names), count($amounts)); $i < $count; $i++) {
            $rows[] = ['name' => $names[$i] ?? '', 'amount' => $amounts[$i] ?? ''];
        }
        return $rows;
    }

    /**
     * @param list<array{name: string, amount: ?string}> $ingredients
     * @return list<array{name: string, amount: string}>
     */
    public static function of(array $ingredients): array
    {
        return array_map(static fn (array $ingredient) => [
            'name' => $ingredient['name'],
            'amount' => $ingredient['amount'] ?? '',
        ], $ingredients);
    }

    /** @return list<array{name: string, amount: string}> */
    public static function blank(): array
    {
        return array_fill(0, self::SPARE_ROWS, ['name' => '', 'amount' => '']);
    }

    /**
     * Adds blank rows until there are at least SPARE_ROWS at the end, so there is room to type.
     *
     * @param list<array{name: string, amount: string}> $rows
     * @return list<array{name: string, amount: string}>
     */
    public static function withSpares(array $rows): array
    {
        $trailing = 0;
        foreach (array_reverse($rows) as $row) {
            if (trim($row['name'] . $row['amount']) !== '') {
                break;
            }
            $trailing++;
        }
        return [...$rows, ...array_fill(0, max(0, self::SPARE_ROWS - $trailing), ['name' => '', 'amount' => ''])];
    }
}
