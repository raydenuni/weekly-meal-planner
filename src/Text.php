<?php

declare(strict_types=1);

namespace MealPlanner;

/** Tidies text that people type. */
final class Text
{
    /** Trims the text and turns each run of spaces into one. */
    public static function tidy(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text));
    }
}
