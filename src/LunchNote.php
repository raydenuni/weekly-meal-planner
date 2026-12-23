<?php

declare(strict_types=1);

namespace MealPlanner;

/** Why a change to a kids' lunch did less than was asked. The week page shows it where it happened. */
enum LunchNote: string
{
    case Stale = 'stale';
    case Pinned = 'pinned';
    case NoOtherItem = 'no-other';
    case Unavailable = 'unavailable';
    case NothingRerolled = 'nothing';

    public function message(): string
    {
        return match ($this) {
            self::Stale => 'This has changed since you opened it, so nothing was done. Here it is as it is now.',
            self::Pinned => "The lunch is pinned, so it wasn't rerolled. Unpin it first.",
            self::NoOtherItem => "There's nothing else to suggest that everyone can eat, so the lunch wasn't changed.",
            self::Unavailable => "That item can't be chosen any more.",
            self::NothingRerolled => 'No lunch changed. Every day is pinned, or there is nothing else to suggest.',
        };
    }
}
