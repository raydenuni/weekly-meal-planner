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
     * the day before or after if that can be avoided. When there are too few meals for the week, the ones eaten
     * longest ago come first, with those never eaten before all.
     *
     * @param list<string> $days the dates to fill, such as "2026-03-09"
     * @param array<string, string> $kept the keys of meals already on other days of the week, by date
     * @param list<Meal> $meals
     * @param array<string, string> $lastEaten the date each meal was last eaten, by key, as MealHistory gives it
     * @return array<string, Meal> by date, empty if there are no meals
     */
    public static function fill(array $days, array $kept, array $meals, Randomizer $random, array $lastEaten = []): array
    {
        $tooFew = count($meals) < count($days) + count($kept);
        return self::draw($days, $kept, $meals, $random, [], $tooFew ? $lastEaten : []);
    }

    /**
     * Like fill(), but each day gets a different meal from the one it has, whenever there is another, even if that
     * means using one twice.
     *
     * @param list<string> $days
     * @param array<string, string> $kept
     * @param list<Meal> $meals
     * @param array<string, string> $replaced the keys of the meals that the days have now, by date
     * @return array<string, Meal>
     */
    public static function replace(array $days, array $kept, array $meals, Randomizer $random, array $replaced): array
    {
        // A day at a time can leave the last one only its old meal or a repeat, so try a few times.
        $best = [];
        $fewest = null;
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $chosen = self::draw($days, $kept, $meals, $random, $replaced);
            $uses = array_count_values([...array_values($kept), ...array_map(static fn (Meal $meal) => $meal->key(), array_values($chosen))]);
            // Lowest when meals are spread most evenly.
            $repeats = array_sum(array_map(static fn (int $times) => $times * $times, $uses));
            if ($fewest === null || $repeats < $fewest) {
                [$best, $fewest] = [$chosen, $repeats];
            }
        }
        return $best;
    }

    /**
     * @param list<string> $days
     * @param array<string, string> $kept
     * @param list<Meal> $meals
     * @param array<string, string> $replaced
     * @param array<string, string> $lastEaten if given, only those eaten longest ago are drawn from
     * @return array<string, Meal>
     */
    private static function draw(array $days, array $kept, array $meals, Randomizer $random, array $replaced, array $lastEaten = []): array
    {
        if (!$meals) {
            return [];
        }
        $chosen = [];
        $week = $kept;
        foreach ($days as $day) {
            $old = $replaced[$day] ?? null;
            $others = array_filter($meals, static fn (Meal $meal) => $meal->key() !== $old) ?: $meals;
            $uses = array_count_values($week);
            $fewest = min(array_map(static fn (Meal $meal) => $uses[$meal->key()] ?? 0, $others));
            $choices = array_filter($others, static fn (Meal $meal) => ($uses[$meal->key()] ?? 0) === $fewest);
            $near = array_map(static fn (string $step) => $week[self::shift($day, $step)] ?? null, ['-1 day', '+1 day']);
            $choices = array_filter($choices, static fn (Meal $meal) => !in_array($meal->key(), $near, true)) ?: $choices;
            if ($lastEaten) {
                $last = static fn (Meal $meal) => $lastEaten[$meal->key()] ?? '';
                $oldest = min(array_map($last, $choices));
                $choices = array_filter($choices, static fn (Meal $meal) => $last($meal) === $oldest);
            }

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
