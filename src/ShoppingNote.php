<?php

declare(strict_types=1);

namespace MealPlanner;

/** Why a change to an extra on a shopping list wasn't made. */
enum ShoppingNote: string
{
    case Changed = 'changed';
    case Gone = 'gone';

    public function message(): string
    {
        return match ($this) {
            self::Changed => 'Someone else changed that extra, so nothing was done. Check it and try again.',
            self::Gone => 'That extra had already been removed, so nothing was done.',
        };
    }
}
