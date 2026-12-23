<?php

declare(strict_types=1);

namespace MealPlanner;

use Random\Randomizer;

/**
 * Chooses dinners. Everything it knows is passed in, so the same input and the same seed give the same plan.
 * It doesn't know about allergies: only pass it meals that everyone can eat.
 */
final class Planner
{
    /**
     * Fills days in order. A meal is used again only when every other one has been used as often, and then not on
     * the day before or after if that can be avoided.
     *
     * @param list<string> $days the dates to fill, such as "2026-03-09"
     * @param array<string, string> $kept the keys of meals already on other days of the week, by date
     * @param list<Meal> $meals
     * @return array<string, Meal> by date, empty if there are no meals
     */
    public static function fill(array $days, array $kept, array $meals, Randomizer $random): array
    {
        if (!$meals) {
            return [];
        }
        $chosen = [];
        $week = $kept;
        foreach ($days as $day) {
            $uses = array_count_values($week);
            $fewest = min(array_map(static fn (Meal $meal) => $uses[$meal->key()] ?? 0, $meals));
            $choices = array_filter($meals, static fn (Meal $meal) => ($uses[$meal->key()] ?? 0) === $fewest);
            $near = array_map(static fn (string $step) => $week[self::shift($day, $step)] ?? null, ['-1 day', '+1 day']);
            $choices = array_filter($choices, static fn (Meal $meal) => !in_array($meal->key(), $near, true)) ?: $choices;

            $chosen[$day] = $choices[$random->pickArrayKeys($choices, 1)[0]];
            $week[$day] = $chosen[$day]->key();
        }
        return $chosen;
    }

    private static function shift(string $day, string $step): string
    {
        return (new \DateTimeImmutable($day, new \DateTimeZone('UTC')))->modify($step)->format('Y-m-d');
    }
}
