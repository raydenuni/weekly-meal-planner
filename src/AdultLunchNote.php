<?php

declare(strict_types=1);

namespace MealPlanner;

/** Why a change to a leftover lunch wasn't made. The page for that day's lunch shows it. */
enum AdultLunchNote: string
{
    case Stale = 'stale';
    case Unavailable = 'unavailable';
    case BadNote = 'bad-note';

    public function message(): string
    {
        return match ($this) {
            self::Stale => 'This has changed since you opened it, so nothing was done. Here it is as it is now.',
            self::Unavailable => "That meal can't be chosen any more.",
            self::BadNote => 'Say what lunch is in 200 characters or fewer.',
        };
    }
}
