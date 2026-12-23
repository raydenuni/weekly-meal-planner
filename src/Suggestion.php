<?php

declare(strict_types=1);

namespace MealPlanner;

/** A meal that the planner picked for a day, and why. */
final readonly class Suggestion
{
    /** @param string $reason to show to people. It can hold food names that they typed */
    public function __construct(public Meal $meal, public string $reason)
    {
    }
}
