<?php

declare(strict_types=1);

namespace MealPlanner;

use Random\Randomizer;

/**
 * Chooses dinners. Everything it knows is passed in, so the same input and the same seed give the same plan.
 * It doesn't know about allergies: only pass it meals that everyone can eat.
 *
 * Which meals may go on a day is decided first, and one of those is then drawn at random, by the weights that
 * SuggestionScores gives them.
 */
final class Planner
{
    /**
     * Fills days in order. A meal is used again only when every other one has been used as often, and then not on
     * the day before or after if that can be avoided. When there are too few meals for the week, the ones eaten
     * longest ago come first, with those never eaten before all; weights only decide between equals.
     *
     * @param list<string> $days the dates to fill, such as "2026-03-09"
     * @param array<string, string> $kept the keys of meals already on other days of the week, by date
     * @param list<Meal> $meals
     * @return array<string, Suggestion> by date, empty if there are no meals
     */
    public static function fill(array $days, array $kept, array $meals, Randomizer $random, SuggestionFacts $facts): array
    {
        $tooFew = count($meals) < count($days) + count($kept);
        return self::draw($days, $kept, $meals, $random, [], $facts, new SuggestionScores($facts), $tooFew);
    }

    /**
     * Like fill(), but each day gets a different meal from the one it has, whenever there is another, even if that
     * means using one twice.
     *
     * @param list<string> $days
     * @param array<string, string> $kept
     * @param list<Meal> $meals
     * @param array<string, string> $replaced the keys of the meals that the days have now, by date
     * @return array<string, Suggestion>
     */
    public static function replace(array $days, array $kept, array $meals, Randomizer $random, array $replaced, SuggestionFacts $facts): array
    {
        // A day at a time can leave the last one only its old meal or a repeat, so try a few times. The first of the
        // most even draws is kept, never the likeliest, so this doesn't change what the weights do.
        $scores = new SuggestionScores($facts);
        $best = [];
        $fewest = null;
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $chosen = self::draw($days, $kept, $meals, $random, $replaced, $facts, $scores);
            $uses = array_count_values([...array_values($kept), ...array_map(static fn (Suggestion $pick) => $pick->meal->key(), array_values($chosen))]);
            // Lowest when meals are spread most evenly.
            $repeats = array_sum(array_map(static fn (int $times) => $times * $times, $uses));
            if ($fewest === null || $repeats < $fewest) {
                [$best, $fewest] = [$chosen, $repeats];
            }
            if (!$uses || max($uses) === 1) {
                break; // no draw can be more even than one without repeats
            }
        }
        return $best;
    }

    /**
     * @param list<string> $days
     * @param array<string, string> $kept
     * @param list<Meal> $meals
     * @param array<string, string> $replaced
     * @param bool $longestAgo whether to draw only from those eaten longest ago
     * @return array<string, Suggestion>
     */
    private static function draw(
        array $days,
        array $kept,
        array $meals,
        Randomizer $random,
        array $replaced,
        SuggestionFacts $facts,
        SuggestionScores $scores,
        bool $longestAgo = false,
    ): array {
        if (!$meals) {
            return [];
        }
        $reasons = new SuggestionReason($facts, $scores);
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
            $isTurn = false;
            if ($longestAgo && $facts->lastEaten) {
                $last = static fn (Meal $meal) => $facts->lastEaten[$meal->key()] ?? '';
                $oldest = min(array_map($last, $choices));
                $choices = array_filter($choices, static fn (Meal $meal) => $last($meal) === $oldest);
                $isTurn = $oldest !== '';
            }

            $scored = $scores->forDay($choices, $day, $week);
            $pick = self::pick(array_column($scored, 'weight'), $random);
            $i = array_keys($scored)[$pick];
            $meal = $choices[$i];
            $chosen[$day] = new Suggestion($meal, $reasons->for($meal, $scored[$i], $fewest > 0, $isTurn));
            $week[$day] = $meal->key();
        }
        return $chosen;
    }

    /** @param non-empty-list<float> $weights @return int the place in the list of one drawn by weight */
    private static function pick(array $weights, Randomizer $random): int
    {
        $left = $random->getFloat(0, array_sum($weights));
        foreach ($weights as $i => $weight) {
            $left -= $weight;
            if ($left < 0) {
                return $i;
            }
        }
        return array_key_last($weights);
    }

    private static function shift(string $day, string $step): string
    {
        return (new \DateTimeImmutable($day, new \DateTimeZone('UTC')))->modify($step)->format('Y-m-d');
    }
}
