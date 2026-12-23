<?php

declare(strict_types=1);

namespace MealPlanner;

use PDO;

/** Settings that the household shares and changes in the app. */
final readonly class Household
{
    public function __construct(private PDO $database)
    {
    }

    /** Where the household lives, or null until someone has said. Never guess it: a wrong zone plans the wrong week. */
    public function timeZone(): ?\DateTimeZone
    {
        $name = $this->database->query('SELECT time_zone FROM household_settings')->fetchColumn();
        return $name === false ? null : self::zone($name);
    }

    public function setTimeZone(string $name): void
    {
        if (self::zone($name) === null) {
            throw new InvalidInput('Choose a time zone from the list.');
        }
        $this->database->prepare(
            'INSERT INTO household_settings (time_zone) VALUES (?) AS new ON DUPLICATE KEY UPDATE time_zone = new.time_zone'
        )->execute([$name]);
    }

    private static function zone(string $name): ?\DateTimeZone
    {
        return in_array($name, \DateTimeZone::listIdentifiers(), true) ? new \DateTimeZone($name) : null;
    }
}
