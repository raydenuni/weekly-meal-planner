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
    case Marked = 'marked';
    case NoSideHere = 'no-side';
    case SideUnavailable = 'side-unavailable';
    case NothingToSkip = 'no-skip';
    case BadNote = 'bad-note';

    public function message(): string
    {
        return match ($this) {
            self::Stale => 'This has changed since you opened it, so nothing was done. Here it is as it is now.',
            self::Pinned => "It's pinned, so it wasn't rerolled. Unpin it first.",
            self::NoOtherMeal => "There's no other meal to suggest that everyone can eat, so it wasn't changed.",
            self::Unavailable => "That meal can't be chosen any more.",
            self::NothingRerolled => 'Nothing changed. Every day is pinned, marked or recorded as eaten differently, or there is no other meal to suggest.',
            self::SomeKept => 'Some days kept their meal, because there is no other one to suggest.',
            self::Marked => "A day marked as eating out, leftovers or no dinner isn't rerolled. Suggest a dinner for it first.",
            self::NoSideHere => 'Only a main recipe can have a side.',
            self::SideUnavailable => "That side can't be added.",
            self::NothingToSkip => 'No dinner was planned, so there is nothing to skip.',
            self::BadNote => "Say what was eaten in 200 characters or fewer.",
        };
    }
}
