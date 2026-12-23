<?php

declare(strict_types=1);

namespace MealPlanner;

/**
 * What changed text means for the ingredients a person has already reviewed. Nothing here is saved until someone
 * confirms the recipe again, so the text can change any number of times before that.
 *
 * A saved ingredient is recognised by what was drafted for it, whatever a person has renamed it to since. Names must
 * be the same apart from plurals and punctuation: a swap or a fine mark must never end up on a different ingredient.
 */
final readonly class DraftChanges
{
    /**
     * @param array<int, array{name: string, amount: ?string}> $matched what the text now has for saved ingredients, by id
     * @param array<string, array{name: string, amount: ?string, id: ?int}> $offers ingredients to decide about, by key().
     *     The id is that of an ingredient a person removed before, whose amount in the text has changed.
     * @param list<int> $gone ids of the ingredients that the text no longer has
     * @param array<int, array{from: ?string, to: ?string, added: bool}> $amounts new amounts in the text for saved
     *     ingredients, by id. added means that a person added the ingredient, so the text had no amount before.
     * @param list<string> $leftOut what a person removed before and the text still has
     */
    private function __construct(
        public array $matched,
        public array $offers,
        public array $gone,
        public array $amounts,
        public array $leftOut,
    ) {
    }

    /**
     * @param list<array<string, mixed>> $saved every ingredient of the recipe, with the removed ones
     * @param list<array{name: string, amount: ?string}> $draft from the new text
     */
    public static function between(array $saved, array $draft): self
    {
        $active = array_filter($saved, static fn (array $row) => !$row['removed']);
        $added = array_filter($active, static fn (array $row) => $row['drafted_name'] === null);
        $kept = array_diff_key($active, $added);
        $removed = array_diff_key($saved, $active);

        $isSame = static fn (array $row, array $item) => self::isSameName($row['drafted_name'], $item['name']);
        $isSameAmount = static fn (array $row, array $item) => $row['drafted_amount'] === $item['amount'];
        // The surest matches first, so that the same ingredient listed twice is matched line by line.
        $rounds = [
            [$kept, static fn (array $row, array $item) => $isSameAmount($row, $item) && $isSame($row, $item)],
            [$removed, static fn (array $row, array $item) => $isSameAmount($row, $item) && $isSame($row, $item)],
            [$kept, $isSame],
            [$added, static fn (array $row, array $item) => self::isSameName($row['name'], $item['name'])],
            [$removed, $isSame],
        ];
        $matches = [];
        $left = $draft;
        foreach ($rounds as [$rows, $isMatch]) {
            foreach ($left as $i => $item) {
                foreach ($rows as $row) {
                    if (!isset($matches[$row['id']]) && $isMatch($row, $item)) {
                        $matches[$row['id']] = $i;
                        unset($left[$i]);
                        break;
                    }
                }
            }
        }

        $matched = $amounts = $gone = $leftOut = $removedBefore = [];
        foreach ($saved as $row) {
            $id = (int) $row['id'];
            $i = $matches[$id] ?? null;
            if ($i === null) {
                if (isset($row['drafted_name']) && !$row['removed'] && !$row['gone']) {
                    $gone[] = $id;
                }
                continue;
            }
            $item = $draft[$i];
            $isNewAmount = $item['amount'] !== $row['drafted_amount'];
            if ($row['removed'] && $isNewAmount) {
                $removedBefore[$i] = $id;
                continue;
            }
            $matched[$id] = $item;
            if ($row['removed']) {
                $leftOut[] = $item['name'];
            } elseif ($isNewAmount && $item['amount'] !== $row['amount']) {
                $amounts[$id] = ['from' => $row['drafted_amount'], 'to' => $item['amount'], 'added' => $row['drafted_name'] === null];
            }
        }
        $offers = [];
        foreach ($draft as $i => $item) {
            if (isset($left[$i]) || isset($removedBefore[$i])) {
                $offers[self::key($item['name'], $item['amount'])] = [...$item, 'id' => $removedBefore[$i] ?? null];
            }
        }
        return new self($matched, $offers, $gone, $amounts, $leftOut);
    }

    /** Identifies a drafted ingredient in a form. A draft never has the same name and amount twice. */
    public static function key(string $name, ?string $amount): string
    {
        return substr(hash('sha256', json_encode([$name, $amount], JSON_THROW_ON_ERROR)), 0, 16);
    }

    private static function isSameName(string $a, string $b): bool
    {
        [$a, $b] = [MeatWords::plain($a), MeatWords::plain($b)];
        return $a === $b || (FoodWords::singular($a) === FoodWords::singular($b) && FoodWords::singular($a) !== []);
    }
}
