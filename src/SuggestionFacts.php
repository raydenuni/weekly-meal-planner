<?php

declare(strict_types=1);

namespace MealPlanner;

/** What the planner knows about the household when it suggests meals. Meals are named by Meal::key() throughout. */
final readonly class SuggestionFacts
{
    /**
     * @param string $today the date where the household lives, such as "2026-03-04"
     * @param list<array{ratings: array<string, Rating>, likes: list<string>, dislikes: list<string>}> $people
     *     everyone's ratings by meal, and the ingredients they like and dislike as typed
     * @param array<string, string> $lastEaten the date each meal was last eaten, as MealHistory::lastEaten() gives it
     * @param array<string, int> $timesEaten how often in the last SuggestionWeights::OFTEN_DAYS days
     * @param array<string, string> $planned the dinners by date of the weeks just before and after the one to fill,
     *     without those that already count as eaten
     * @param list<array{meal: string, date: string, wholeWeek: bool}> $rerolls meals that were rerolled away
     * @param array<string, list<string>> $mains what each meal is mainly made of, as MainIngredients::of() gives it
     */
    public function __construct(
        public string $today,
        public array $people = [],
        public array $lastEaten = [],
        public array $timesEaten = [],
        public array $planned = [],
        public array $rerolls = [],
        public array $mains = [],
    ) {
    }

    /** The number of days from one date to another, negative if $to is earlier. */
    public static function days(string $from, string $to): int
    {
        $zone = new \DateTimeZone('UTC');
        return (int) (new \DateTimeImmutable($from, $zone))->diff(new \DateTimeImmutable($to, $zone))->format('%r%a');
    }
}
