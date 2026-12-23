<?php

declare(strict_types=1);

namespace MealPlanner;

/** Asks questions on the command line. */
final class Prompt
{
    public static function ask(string $question): string
    {
        echo "$question: ";
        return trim(self::readLine());
    }

    /** Asks without showing what is typed. */
    public static function askHidden(string $question): string
    {
        echo "$question: ";
        if (!stream_isatty(STDIN)) {
            return self::readLine();
        }
        shell_exec('stty -echo');
        try {
            return self::readLine();
        } finally {
            shell_exec('stty echo');
            echo "\n";
        }
    }

    private static function readLine(): string
    {
        $line = fgets(STDIN);
        if ($line === false) {
            throw new \RuntimeException('Stopped. Nothing was saved.');
        }
        return rtrim($line, "\r\n");
    }
}
