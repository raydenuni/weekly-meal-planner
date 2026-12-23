<?php

declare(strict_types=1);

namespace MealPlanner;

/**
 * How likely each meal is to be suggested for a day, and which parts of that count most. The numbers are in
 * SuggestionWeights.
 */
final class SuggestionScores
{
    /** @var array<string, array{parts: array<string, float>, liked: ?string, ups: int, loves: int, rated: bool}> by meal */
    private array $always = [];
    /** @var array<string, array<string, float>> by meal, then day */
    private array $recency = [];
    /** @var array<string, list<string>> the dates that each meal is planned on in the weeks around */
    private array $plannedOn = [];

    public function __construct(private readonly SuggestionFacts $facts)
    {
        foreach ($facts->planned as $day => $key) {
            $this->plannedOn[$key][] = $day;
        }
    }

    /**
     * @param array<Meal> $choices
     * @param array<string, string> $others the meals on the other days of the week so far, by date
     * @return array<array{weight: float, parts: array<string, float>, addsVariety: bool}> in the order of $choices, with
     *     its keys. The parts multiply to the weight. addsVariety is whether the meal is known to share no main
     *     ingredient with the others
     */
    public function forDay(array $choices, string $day, array $others): array
    {
        unset($others[$day]);
        $mains = array_filter(array_map(fn (string $key) => $this->facts->mains[$key] ?? [], $others));
        $isWeeknight = (int) (new \DateTimeImmutable($day))->format('N') <= 5;

        $alike = array_map(fn (Meal $meal) => $this->variety($meal, $mains), $choices);
        $variety = self::compared($alike);
        $recency = self::compared(array_map(
            fn (Meal $meal) => $this->recency[$meal->key()][$day] ??= $this->recency($meal->key(), $day),
            $choices,
        ));

        $scores = [];
        foreach ($choices as $i => $meal) {
            $parts = [
                ...$this->always($meal)['parts'],
                'recency' => $recency[$i],
                'quick' => $isWeeknight && $meal->quick ? SuggestionWeights::QUICK_ON_WEEKNIGHTS : 1.0,
                'variety' => $variety[$i],
            ];
            $scores[$i] = [
                'weight' => (float) array_product($parts),
                'parts' => $parts,
                'addsVariety' => $mains && $alike[$i] === 1.0,
            ];
        }
        return $scores;
    }

    /**
     * Compares parts with their average, so that they say how much a meal stands out from what else there is: three
     * weeks is a long time when everything else was eaten last week. Every choice is divided by the same number, so
     * it doesn't alter their chances.
     *
     * @param array<?float> $factors null where nothing is known, which counts as average
     * @return array<float>
     */
    private static function compared(array $factors): array
    {
        $known = array_filter($factors, static fn (?float $factor) => $factor !== null);
        $average = $known ? array_sum($known) / count($known) : 1.0;
        return array_map(static fn (?float $factor) => ($factor ?? $average) / $average, $factors);
    }

    /** How many people gave the meal a thumbs up or love it. */
    public function thumbsUp(Meal $meal): int
    {
        return $this->always($meal)['ups'];
    }

    /** How many people love the meal. */
    public function loves(Meal $meal): int
    {
        return $this->always($meal)['loves'];
    }

    public function isRated(Meal $meal): bool
    {
        return $this->always($meal)['rated'];
    }

    /** An ingredient in the meal that someone likes, as they typed it, if there is one. */
    public function likedIngredient(Meal $meal): ?string
    {
        return $this->always($meal)['liked'];
    }

    public function isPlannedNearby(Meal $meal): bool
    {
        return isset($this->plannedOn[$meal->key()]);
    }

    /** @return array{parts: array<string, float>, liked: ?string, ups: int, loves: int, rated: bool} what is the same on every day */
    private function always(Meal $meal): array
    {
        return $this->always[$meal->key()] ??= $this->taste($meal, [
            'often' => $this->often($meal->key()),
            'rerolls' => $this->rerolls($meal->key()),
        ]);
    }

    /**
     * The average opinion pulled towards that of the least happy person, so that one strong dislike among many likes
     * still shows but can't decide alone.
     *
     * @param array<string, float> $parts
     * @return array{parts: array<string, float>, liked: ?string, ups: int, loves: int, rated: bool}
     */
    private function taste(Meal $meal, array $parts): array
    {
        $opinions = [];
        $liked = null;
        $ups = 0;
        $loves = 0;
        $isRated = false;
        foreach ($this->facts->people as $person) {
            $has = static fn (string $food) => MainIngredients::has($meal, $food);
            $like = self::first($person['likes'], $has);
            $liked ??= $like;
            $opinion = ($like === null ? 0 : SuggestionWeights::LIKED_INGREDIENT)
                + (self::first($person['dislikes'], $has) === null ? 0 : SuggestionWeights::DISLIKED_INGREDIENT);
            $rating = $person['ratings'][$meal->key()] ?? null;
            if ($rating !== null) {
                $isRated = true;
                $ups += $rating === Rating::Up || $rating === Rating::Love ? 1 : 0;
                $loves += $rating === Rating::Love ? 1 : 0;
                $opinion = SuggestionWeights::RATINGS[$rating->value] + $opinion * SuggestionWeights::INGREDIENTS_WHEN_RATED;
            }
            $opinions[] = max(-1, min(1, $opinion));
        }
        $overall = $opinions
            ? (1 - SuggestionWeights::LEAST_HAPPY) * array_sum($opinions) / count($opinions) + SuggestionWeights::LEAST_HAPPY * min($opinions)
            : 0;
        return ['parts' => ['taste' => SuggestionWeights::TASTE ** $overall] + $parts, 'liked' => $liked, 'ups' => $ups, 'loves' => $loves, 'rated' => $isRated];
    }

    /** @param list<string> $foods */
    private static function first(array $foods, \Closure $matches): ?string
    {
        foreach ($foods as $food) {
            if ($matches($food)) {
                return $food;
            }
        }
        return null;
    }

    private function often(string $key): float
    {
        $times = ($this->facts->timesEaten[$key] ?? 0) + count($this->plannedOn[$key] ?? []);
        return SuggestionWeights::OFTEN ** max(0, $times - 1);
    }

    private function rerolls(string $key): float
    {
        // Trying one suggestion after another in one sitting says no more than doing it once, so each date counts
        // once, by its strongest reroll.
        $byDate = [];
        foreach ($this->facts->rerolls as ['meal' => $meal, 'date' => $date, 'wholeWeek' => $wholeWeek]) {
            if ($meal === $key) {
                $byDate[$date] = min($byDate[$date] ?? 1, $wholeWeek ? SuggestionWeights::REROLLED_WEEK : SuggestionWeights::REROLLED_DAY);
            }
        }
        $factor = 1.0;
        foreach ($byDate as $date => $strength) {
            $age = max(0, SuggestionFacts::days($date, $this->facts->today));
            $factor *= $strength ** (0.5 ** ($age / SuggestionWeights::REROLL_HALF_LIFE_DAYS));
        }
        return max(SuggestionWeights::REROLLED_LEAST, $factor);
    }

    private function recency(string $key, string $day): float
    {
        $dates = $this->plannedOn[$key] ?? [];
        if (isset($this->facts->lastEaten[$key])) {
            $dates[] = $this->facts->lastEaten[$key];
        }
        if (!$dates) {
            return $this->facts->lastEaten ? SuggestionWeights::NEVER_EATEN : 1.0;
        }
        $apart = min(array_map(static fn (string $date) => abs(SuggestionFacts::days($date, $day)), $dates));
        $before = null;
        foreach (SuggestionWeights::DAYS_APART as $days => $factor) {
            if ($apart <= $days) {
                return $before === null ? $factor : $before[1] + ($factor - $before[1]) * ($apart - $before[0]) / ($days - $before[0]);
            }
            $before = [$days, $factor];
        }
        return $before[1];
    }

    /**
     * @param array<string, list<string>> $others what the week's other dinners are mainly made of
     * @return ?float null if it isn't known what this meal is mainly made of
     */
    private function variety(Meal $meal, array $others): ?float
    {
        $mains = $this->facts->mains[$meal->key()] ?? [];
        if (!$mains) {
            return null;
        }
        $same = 0;
        foreach ($others as $other) {
            $same += count(array_intersect($mains, $other)) / min(count($mains), count($other));
        }
        return max(SuggestionWeights::SAME_MAIN_INGREDIENTS_LEAST, SuggestionWeights::SAME_MAIN_INGREDIENTS ** $same);
    }
}
