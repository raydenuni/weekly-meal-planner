<?php

declare(strict_types=1);

namespace MealPlanner;

/** What a person said happened at dinner, when it wasn't what was planned. */
final readonly class DinnerRecord
{
    /** With neither a meal nor a note, the dinner was skipped. */
    public function __construct(public ?Meal $meal = null, public ?string $note = null)
    {
    }

    public function isSkip(): bool
    {
        return $this->meal === null && $this->note === null;
    }

    /** What a page shows of it, sent back with a change so that an old page can't overwrite a newer record. */
    public static function state(?self $record): string
    {
        return $record === null ? '' : substr(hash('sha256', json_encode([$record->meal?->key(), $record->note], JSON_THROW_ON_ERROR)), 0, 16);
    }
}
