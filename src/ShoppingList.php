<?php

declare(strict_types=1);

namespace MealPlanner;

/**
 * What to buy for a week plan. Nothing about it is saved: it's worked out from the plan each time it's shown, so it
 * follows every change. It takes what is planned, not what was recorded as eaten, because the shopping comes first.
 *
 * One item is one ingredient however many meals need it. Names count as the same when they differ only in capitals,
 * accents, punctuation, spacing or singular and plural. Any other difference keeps them apart, because "coconut
 * milk" isn't "milk" to someone in a shop. Amounts are never added up or converted.
 *
 * @phpstan-type Use array{when: string, what: string, path: string, amount: ?string, insteadOf: ?string, outdated: bool}
 * @phpstan-type Item array{key: string, name: string, amounts: string, uses: list<Use>, line: string}
 */
final readonly class ShoppingList
{
    public function __construct(
        private WeekPlans $plans,
        private Recipes $recipes,
        private QuickMeals $quickMeals,
        private LunchPlans $lunches,
        private LunchItems $lunchItems,
        private AdultLunches $adultLunches,
        private Meals $meals,
    ) {
    }

    /**
     * The items for what is planned, in the order of their names.
     *
     * @param bool $over whether the week has passed, so that every chosen lunch counts, as it was
     * @return list<Item> line is what copying gives
     */
    public function items(Week $week, bool $over): array
    {
        $items = [];
        foreach ($this->needs($week, $over) as ['name' => $name, 'use' => $use]) {
            $name = self::oneLine($name);
            if ($name === '') {
                continue;
            }
            $key = self::key($name);
            // Shown as it was first written that week.
            $items[$key] ??= ['key' => $key, 'name' => $name, 'uses' => []];
            $items[$key]['uses'][] = $use;
        }
        $items = array_map(static function (array $item): array {
            $amounts = self::amounts(array_column($item['uses'], 'amount'));
            return $item + ['amounts' => $amounts, 'line' => self::line($item['name'], $amounts)];
        }, array_values($items));
        usort($items, static fn (array $a, array $b) => strnatcmp(MeatWords::plain($a['name']), MeatWords::plain($b['name'])));
        return $items;
    }

    /** What makes two names the same item. It doesn't depend on the plan, so it can be remembered. */
    public static function key(string $name): string
    {
        $plain = MeatWords::plain(self::oneLine($name));
        $words = array_map(static fn (string $word) => match (true) {
            $word === 'loave' => 'loaf',
            // "Peaches" has lost only its "s" so far, and "cookie" must meet "cookies".
            preg_match('~(?:ch|sh|ss|x)e$~', $word) === 1 => substr($word, 0, -1),
            strlen($word) > 4 && str_ends_with($word, 'ie') => substr($word, 0, -2) . 'y',
            default => $word,
        }, FoodWords::singular($plain));
        return hash('sha256', $words ? implode(' ', $words) : $plain);
    }

    /** The text on one line, with single ordinary spaces, whatever line breaks and odd spaces it held. */
    public static function oneLine(string $text): string
    {
        // Zero-width spaces and marks have no width to keep.
        $text = preg_replace('~[\x{200B}\x{2060}\x{FEFF}]~u', '', mb_scrub($text, 'UTF-8'));
        return trim(preg_replace('~[\s\p{Z}\p{Cc}]+~u', ' ', $text));
    }

    /** A line for pasting into AnyList: the name first, then any amounts. */
    public static function line(string $name, string $amounts): string
    {
        return $amounts === '' ? $name : "$name ($amounts)";
    }

    /**
     * The amounts side by side, as written. If only some uses have one, it says how many don't.
     *
     * @param list<?string> $amounts one for each use
     */
    private static function amounts(array $amounts): string
    {
        $written = array_values(array_filter(
            array_map(static fn (?string $amount) => self::oneLine($amount ?? ''), $amounts),
            static fn (string $amount) => $amount !== '',
        ));
        $missing = count($amounts) - count($written);
        if ($written && $missing) {
            $written[] = "plus $missing with no amount given";
        }
        return implode('; ', $written);
    }

    /** @return iterable<array{name: string, use: Use}> every ingredient each time it's needed, in the order of the week */
    private function needs(Week $week, bool $over): iterable
    {
        $days = $this->plans->days($week) ?? [];
        $lunches = $this->lunches->saved($week);
        $items = $this->lunchItems->all();
        $chosen = $this->adultLunches->saved($week);
        $eaters = $over ? null : $this->adultLunches->eaters();

        foreach ($week->days() as $day => $date) {
            $name = $date->format('l');
            $dinner = $days[$day] ?? null;
            if ($dinner !== null && $dinner['kind'] === DayKind::Meal) {
                if ($dinner['meal'] !== null) {
                    yield from $this->fromMeal($dinner['meal'], "$name dinner");
                }
                if ($dinner['side'] !== null) {
                    yield from $this->fromMeal($dinner['side'], "$name side");
                }
            }
            foreach (array_filter($lunches[$day]['items'] ?? []) as $id) {
                $item = $items[$id];
                // An item without ingredients is itself what to buy.
                foreach ($item['ingredients'] ?: [['name' => $item['name'], 'amount' => null]] as $ingredient) {
                    yield self::need($ingredient, "$name kids' lunch", $item['name'], "/lunch-items/$id");
                }
            }
            foreach ($chosen[$day] ?? [] as $profileId => $choice) {
                // A note names no meal, so there's nothing to buy for it.
                if ($choice['kind'] !== null && ($eaters === null || isset($eaters[$profileId]))) {
                    yield from $this->fromMeal($this->meals->get($choice['kind'], $choice['id']), "$name lunch for {$choice['name']}");
                }
            }
        }
    }

    /** @return iterable<array{name: string, use: Use}> */
    private function fromMeal(Meal $meal, string $when): iterable
    {
        // Not Meal::foods, which is for allergy checks and holds more than what to buy.
        $ingredients = match ($meal->kind) {
            MealKind::Recipe => $this->recipes->toBuy($meal->id),
            MealKind::QuickMeal => $this->quickMeals->get($meal->id)['ingredients'],
        };
        foreach ($ingredients as $ingredient) {
            yield self::need($ingredient, $when, $meal->name, $meal->path(), !$meal->confirmed);
        }
    }

    /**
     * @param array{name: string, amount: ?string, insteadOf?: ?string} $ingredient
     * @return array{name: string, use: Use}
     */
    private static function need(array $ingredient, string $when, string $what, string $path, bool $outdated = false): array
    {
        return ['name' => $ingredient['name'], 'use' => [
            'when' => $when,
            'what' => $what,
            'path' => $path,
            'amount' => $ingredient['amount'],
            'insteadOf' => $ingredient['insteadOf'] ?? null,
            'outdated' => $outdated,
        ]];
    }
}
