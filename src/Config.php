<?php

declare(strict_types=1);

namespace MealPlanner;

use Random\Engine\{PcgOneseq128XslRr64, Secure};
use Random\Randomizer;

/** Settings and secrets, kept in a file beside the project folder. See config.example.php. */
final readonly class Config
{
    /**
     * @param array{host: string, port: int, name: string, user: string, password: string} $database
     * @param ?array{folder: string, email: string, key: string} $drive the recipe folder's id, and the
     *     service account that reads it; null until Google Drive is connected
     * @param ?string $clock a fixed UTC time to use instead of the real one, for tests
     * @param array{address?: string, seconds?: int} $google a server that stands in for Google, and how
     *     long a refresh may take, for tests
     * @param ?int $seed makes every random choice repeatable, for tests
     */
    public function __construct(
        #[\SensitiveParameter] public array $database,
        #[\SensitiveParameter] public ?array $drive = null,
        private ?string $clock = null,
        private array $google = [],
        private ?int $seed = null,
    ) {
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
        $settings = require $path;
        return new self(
            $settings['database'],
            $settings['drive'] ?? null,
            $settings['clock'] ?? null,
            $settings['google'] ?? [],
            $settings['seed'] ?? null,
        );
    }

    /**
     * The same settings with a different database.
     *
     * @param array{host: string, port: int, name: string, user: string, password: string} $database
     */
    public function withDatabase(#[\SensitiveParameter] array $database): self
    {
        return new self($database, $this->drive, $this->clock, $this->google, $this->seed);
    }

    /**
     * The same settings with a different Drive folder or key.
     *
     * @param array{folder: string, email: string, key: string} $drive
     */
    public function withDrive(#[\SensitiveParameter] array $drive): self
    {
        return new self($this->database, $drive, $this->clock, $this->google, $this->seed);
    }

    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable($this->clock ?? 'now', new \DateTimeZone('UTC'));
    }

    public function random(): Randomizer
    {
        return new Randomizer($this->seed === null ? new Secure() : new PcgOneseq128XslRr64($this->seed));
    }

    /** The recipe folder, or null if Google Drive isn't connected yet. */
    public function googleDrive(): ?GoogleDrive
    {
        return $this->drive === null ? null : new GoogleDrive($this->drive, $this->google['address'] ?? null);
    }

    /** How long a refresh may go on starting to read more documents. */
    public function refreshSeconds(): int
    {
        return $this->google['seconds'] ?? 20;
    }

    /** Writes the settings so that only the current user can read them. */
    public function save(): void
    {
        $settings = array_filter([
            'database' => $this->database,
            'drive' => $this->drive,
            'clock' => $this->clock,
            'google' => $this->google,
            'seed' => $this->seed,
        ]);
        $temporary = tempnam(dirname(self::path()), 'meal-planner-config');
        chmod($temporary, 0600);
        file_put_contents($temporary, "<?php\n\nreturn " . var_export($settings, true) . ";\n");
        rename($temporary, self::path());
    }
}
