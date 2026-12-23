<?php

declare(strict_types=1);

namespace MealPlanner;

use Random\Randomizer;

/**
 * Chooses kids' lunches. Like Planner, everything it knows is passed in, and it doesn't know about allergies: only
 * pass it items that everyone can eat.
 *
 * It draws many weeks at random and keeps the best: first the one that uses the items in each group most evenly,
 * then the one with the fewest items repeated on neighbouring days, then the one with the fewest whole lunches
 * repeated.
 */
final class LunchPlanner
{
    private const ATTEMPTS = 300;

    /**
     * @param array<string, array<string, ?int>> $planned the item ids already on each date, by group
     * @param array<string, list<string>> $open the groups to choose for, by date
     * @param array<string, list<int>> $items the ids that may be suggested, by group
     * @return array<string, array<string, ?int>> $planned with the open parts chosen. A part gets a different item
     *     from the one it has whenever there is another, and is left as it was if its group has none.
     */
    public static function fill(array $planned, array $open, array $items, Randomizer $random): array
    {
        $best = $planned;
        $lowest = null;
        for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
            $week = self::draw($planned, $open, $items, $random);
            $score = self::score($week);
            if ($lowest === null || $score < $lowest) {
                [$best, $lowest] = [$week, $score];
            }
        }
        return $best;
    }

    /**
     * One week, a day at a time: each part from the least used items, avoiding those of the days either side.
     *
     * @param array<string, array<string, ?int>> $planned
     * @param array<string, list<string>> $open
     * @param array<string, list<int>> $items
     * @return array<string, array<string, ?int>>
     */
    private static function draw(array $planned, array $open, array $items, Randomizer $random): array
    {
        // Parts that are still to be chosen don't count as used.
        $week = $planned;
        foreach ($open as $day => $groups) {
            foreach ($groups as $group) {
                if ($items[$group] ?? []) {
                    unset($week[$day][$group]);
                }
            }
        }
        foreach ($open as $day => $groups) {
            foreach ($groups as $group) {
                if (!($items[$group] ?? [])) {
                    continue;
                }
                $old = $planned[$day][$group] ?? null;
                $choices = array_values(array_diff($items[$group], [$old])) ?: $items[$group];
                $uses = array_count_values(array_filter(array_column($week, $group)));
                $fewest = min(array_map(static fn (int $id) => $uses[$id] ?? 0, $choices));
                $choices = array_filter($choices, static fn (int $id) => ($uses[$id] ?? 0) === $fewest);
                $near = array_map(static fn (string $step) => $week[self::shift($day, $step)][$group] ?? null, ['-1 day', '+1 day']);
                $choices = array_values(array_diff($choices, $near) ?: $choices);

                $week[$day][$group] = $choices[$random->getInt(0, count($choices) - 1)];
            }
        }
        ksort($week);
        return $week;
    }

    /**
     * Lower is better, comparing the first number first.
     *
     * @param array<string, array<string, ?int>> $week
     * @return array{int, int, int}
     */
    private static function score(array $week): array
    {
        $uses = [];
        $lunches = [];
        $neighbours = 0;
        foreach ($week as $day => $parts) {
            $next = $week[self::shift($day, '+1 day')] ?? [];
            foreach ($parts as $group => $id) {
                if ($id === null) {
                    continue;
                }
                $uses["$group $id"] = ($uses["$group $id"] ?? 0) + 1;
                $neighbours += (int) (($next[$group] ?? null) === $id);
            }
            ksort($parts);
            $lunch = json_encode($parts);
            $lunches[$lunch] = ($lunches[$lunch] ?? 0) + 1;
        }
        $squares = static fn (array $counts) => array_sum(array_map(static fn (int $times) => $times * $times, $counts));
        return [$squares($uses), $neighbours, $squares($lunches)];
    }

    private static function shift(string $day, string $step): string
    {
        return (new \DateTimeImmutable($day, new \DateTimeZone('UTC')))->modify($step)->format('Y-m-d');
    }
}
