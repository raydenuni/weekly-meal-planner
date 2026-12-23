<?php

declare(strict_types=1);

namespace MealPlanner;

/** Tidies text that people type, and words things for them. */
final class Text
{
    /** Trims the text and turns each run of spaces into one. */
    public static function tidy(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    /** How long ago something was, such as "3 hours ago". It avoids needing the household's time zone. */
    public static function ago(\DateTimeImmutable $time, \DateTimeImmutable $now): string
    {
        $minutes = intdiv($now->getTimestamp() - $time->getTimestamp(), 60);
        [$count, $unit] = match (true) {
            $minutes < 60 => [$minutes, 'minute'],
            $minutes < 48 * 60 => [intdiv($minutes, 60), 'hour'],
            default => [intdiv($minutes, 24 * 60), 'day'],
        };
        return $minutes < 1 ? 'just now' : "$count $unit" . ($count === 1 ? '' : 's') . ' ago';
    }
}
