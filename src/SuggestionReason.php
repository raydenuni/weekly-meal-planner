<?php

declare(strict_types=1);

namespace MealPlanner;

/**
 * Says in a few words why a meal was picked, from the parts of its score that raised it most. The whole family may
 * read it, so it never mentions that someone dislikes a meal, and names nobody.
 */
final readonly class SuggestionReason
{
    public function __construct(private SuggestionFacts $facts, private SuggestionScores $scores)
    {
    }

    /**
     * @param array{parts: array<string, float>, addsVariety: bool} $score as SuggestionScores::forDay() gives it
     * @param bool $isRepeat whether the meal is in the week already
     * @param bool $isTurn whether it was picked for being eaten longest ago, because there are too few meals
     */
    public function for(Meal $meal, array $score, bool $isRepeat, bool $isTurn): string
    {
        if ($isRepeat) {
            return 'There are only a few meals to choose from, so some come up more than once';
        }
        if ($isTurn) {
            return "There are only a few meals to choose from, and it was this one's turn again";
        }
        $parts = $score['parts'];
        arsort($parts);
        $clauses = [];
        foreach ($parts as $part => $factor) {
            if ($factor >= SuggestionWeights::WORTH_MENTIONING) {
                $clauses[] = match ($part) {
                    'taste' => $this->taste($meal),
                    'recency' => $this->recency($meal),
                    'quick' => "it's quick to make",
                    'variety' => $score['addsVariety'] ? 'it adds some variety to the week' : null,
                    default => null, // the others only ever lower a score
                };
            }
        }
        $clauses = array_slice(array_values(array_filter($clauses)), 0, 2);
        if (!$clauses) {
            return $this->scores->isRated($meal) ? 'A lucky dip this time' : 'A lucky dip: nobody has rated it yet';
        }
        return ucfirst(implode(', and ', $clauses));
    }

    private function taste(Meal $meal): ?string
    {
        $people = count($this->facts->people);
        $ups = $this->scores->thumbsUp($meal);
        $loves = $this->scores->loves($meal);
        $food = $this->scores->likedIngredient($meal);
        return match (true) {
            $loves > 0 && $loves === $people => $people === 1 ? 'you love it' : 'everyone loves it',
            $ups > 0 && $ups === $people => $people === 1 ? 'you like it' : 'everyone likes it',
            $ups * 2 > $people => 'most of you like it',
            $ups > 1 => 'some of you like it',
            $ups === 1 => 'one of you likes it',
            $food === null => null,
            mb_strlen($food) > 40 => 'it has something in it that you like',
            default => 'it has something you like in it: ' . $food,
        };
    }

    private function recency(Meal $meal): ?string
    {
        // It says what is true now. By the day itself it will have been a little longer.
        $last = $this->facts->lastEaten[$meal->key()] ?? null;
        if ($this->scores->isPlannedNearby($meal)) {
            return null;
        }
        if ($last === null) {
            return "it's new to your meal history";
        }
        $weeks = intdiv(SuggestionFacts::days($last, $this->facts->today), 7);
        if ($weeks < 3) {
            return null; // it was still longer than for the others, but that's nothing to boast about
        }
        return $weeks > 12 ? "you haven't had it for over 3 months" : "you haven't had it for $weeks weeks";
    }
}
