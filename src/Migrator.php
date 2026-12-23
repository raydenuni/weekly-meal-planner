<?php

declare(strict_types=1);

namespace MealPlanner;

use PDO;

/**
 * Applies the .sql files in a folder in name order, each one once.
 * MySQL can't undo a table change, so each file holds a single statement.
 */
final readonly class Migrator
{
    public function __construct(private PDO $database, private string $folder)
    {
    }

    /** @return \Generator<string> the name of each file, once it has been applied */
    public function run(): \Generator
    {
        $this->database->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                name VARCHAR(190) PRIMARY KEY,
                applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );
        $applied = $this->database->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);

        foreach (glob($this->folder . '/*.sql') as $path) {
            $name = basename($path);
            if (in_array($name, $applied, true)) {
                continue;
            }
            try {
                $this->database->exec(file_get_contents($path));
            } catch (\PDOException $e) {
                throw new \RuntimeException("$name failed: {$e->getMessage()}", previous: $e);
            }
            $this->database->prepare('INSERT INTO schema_migrations (name) VALUES (?)')->execute([$name]);
            yield $name;
        }
    }
}
