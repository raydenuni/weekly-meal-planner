<?php

declare(strict_types=1);

namespace MealPlanner;

/** What a day of a week plan is for. Every kind but Meal is marked by a person, and no dinner is suggested for it. */
enum DayKind: string
{
    case Meal = 'meal';
    case EatingOut = 'eating-out';
    case Leftovers = 'leftovers';
    case Empty = 'empty';

    public function label(): string
    {
        return match ($this) {
            self::Meal => 'Dinner',
            self::EatingOut => 'Eating out',
            self::Leftovers => 'Leftovers',
            self::Empty => 'No dinner planned',
        };
    }
}
