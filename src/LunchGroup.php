<?php

declare(strict_types=1);

namespace MealPlanner;

/** The three parts of a kids' lunch, in the order they are shown. */
enum LunchGroup: string
{
    case Main = 'main';
    case FruitVeg = 'fruit-veg';
    case Snack = 'snack';

    public function heading(): string
    {
        return match ($this) {
            self::Main => 'Main items',
            self::FruitVeg => 'Fruit and veg',
            self::Snack => 'Snacks',
        };
    }

    /** One of them, such as "main item". */
    public function one(): string
    {
        return match ($this) {
            self::Main => 'main item',
            self::FruitVeg => 'fruit or veg',
            self::Snack => 'snack',
        };
    }

    public function many(): string
    {
        return match ($this) {
            self::Main => 'main items',
            self::FruitVeg => 'fruit or veg',
            self::Snack => 'snacks',
        };
    }

    public function short(): string
    {
        return match ($this) {
            self::Main => 'Main',
            self::FruitVeg => 'Fruit or veg',
            self::Snack => 'Snack',
        };
    }

    /** Where a saved lunch keeps it. */
    public function column(): string
    {
        return match ($this) {
            self::Main => 'main_id',
            self::FruitVeg => 'fruit_veg_id',
            self::Snack => 'snack_id',
        };
    }
}
