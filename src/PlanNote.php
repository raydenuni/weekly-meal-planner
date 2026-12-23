<?php

declare(strict_types=1);

namespace MealPlanner;

/** Why a change to a week plan did less than was asked. The week page shows it where it happened. */
enum PlanNote: string
{
    case Stale = 'stale';
    case Pinned = 'pinned';
    case NoOtherMeal = 'no-other';
    case Unavailable = 'unavailable';
    case NothingRerolled = 'nothing';
    case SomeKept = 'some-kept';

    public function message(): string
    {
        return match ($this) {
            self::Stale => 'This has changed since you opened it, so nothing was done. Here it is as it is now.',
            self::Pinned => "It's pinned, so it wasn't rerolled. Unpin it first.",
            self::NoOtherMeal => "There's no other meal to suggest that everyone can eat, so it wasn't changed.",
            self::Unavailable => "That meal can't be chosen any more.",
            self::NothingRerolled => 'Nothing changed. Every day is pinned, or there is no other meal to suggest.',
            self::SomeKept => 'Some days kept their meal, because there is no other one to suggest.',
        };
    }
}
