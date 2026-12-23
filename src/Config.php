<?php

declare(strict_types=1);

namespace MealPlanner;

/** Settings and secrets, kept in a file beside the project folder. See config.example.php. */
final readonly class Config
{
    /** @param array{host: string, port: int, name: string, user: string, password: string} $database */
    public function __construct(public array $database)
    {
    }

    public static function path(): string
    {
        return getenv('MEAL_PLANNER_CONFIG') ?: dirname(__DIR__, 2) . '/meal-planner-config.php';
    }

    public static function load(): self
    {
        $path = self::path();
        if (!is_file($path)) {
            throw new NotConfigured("No settings file at $path. Run bin/configure.");
        }
        return new self((require $path)['database']);
    }

    /** Writes the settings so that only the current user can read them. */
    public function save(): void
    {
        $temporary = tempnam(dirname(self::path()), 'meal-planner-config');
        chmod($temporary, 0600);
        file_put_contents($temporary, "<?php\n\nreturn " . var_export(['database' => $this->database], true) . ";\n");
        rename($temporary, self::path());
    }
}
