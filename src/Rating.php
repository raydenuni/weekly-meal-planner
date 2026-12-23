<?php

declare(strict_types=1);

namespace MealPlanner;

/** One person's opinion of a meal. Not being rated isn't one of these: it's the absence of a rating. */
enum Rating: string
{
    case Love = 'love';
    case Up = 'up';
    case Okay = 'okay';
    case Down = 'down';

    public function label(): string
    {
        return match ($this) {
            self::Love => 'Love it',
            self::Up => 'Thumbs up',
            self::Okay => 'Okay',
            self::Down => 'Thumbs down',
        };
    }

    public function symbol(): string
    {
        return match ($this) {
            self::Love => '😍',
            self::Up => '👍',
            self::Okay => '👌',
            self::Down => '👎',
        };
    }
}
