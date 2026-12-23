<?php

declare(strict_types=1);

namespace MealPlanner;

/** What a meal is made from, and so which list its number belongs to. */
enum MealKind: string
{
    case QuickMeal = 'quick-meal';
    case Recipe = 'recipe';

    public function path(int $id): string
    {
        return match ($this) {
            self::QuickMeal => "/quick-meals/$id",
            self::Recipe => "/recipes/$id",
        };
    }

    /** The same for the same meal, and different for every other one. */
    public function key(int $id): string
    {
        return "$this->value-$id";
    }
}
