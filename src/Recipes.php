<?php

declare(strict_types=1);

namespace MealPlanner;

use PDO;

/** The app's copy of the recipes in the household's Drive folder. */
final readonly class Recipes
{
    public function __construct(private PDO $database, private \DateTimeImmutable $now)
    {
    }

    /** @return list<array{id: int, name: string}> in name order */
    public function all(): array
    {
        return $this->database->query('SELECT id, name FROM recipes ORDER BY name, id')->fetchAll();
    }

    /** @return array{id: int, drive_id: string, name: string, text: string} */
    public function get(int $id): array
    {
        return $this->run('SELECT id, drive_id, name, text FROM recipes WHERE id = ?', $id)->fetch()
            ?: throw new NotFound("No recipe $id.");
    }

    /** @return array{succeededAt: ?\DateTimeImmutable, problem: ?string} problem is what stopped the latest refresh, if anything */
    public function lastRefresh(): array
    {
        $row = $this->database->query('SELECT succeeded_at, problem FROM recipe_refresh')->fetch();
        $time = $row['succeeded_at'] ?? null;
        return [
            'succeededAt' => $time === null ? null : new \DateTimeImmutable($time, $this->now->getTimezone()),
            'problem' => $row['problem'] ?? null,
        ];
    }

    /**
     * Copies new and changed documents from Drive. It never removes a recipe.
     * Each document is saved as soon as it's read, so a refresh that stops early isn't wasted.
     *
     * @param int $seconds after which no more documents are read, so that the web server doesn't cut the refresh off
     */
    public function refresh(GoogleDrive $drive, int $seconds): void
    {
        $start = hrtime(true);
        // Replaced at the end. It stays if the server stops the refresh partway.
        $this->saveProblem("The latest refresh hasn't finished. If this message stays, refresh again.");
        try {
            $documents = $drive->documents();
            $known = $this->database->query('SELECT drive_id, drive_version FROM recipes')->fetchAll(PDO::FETCH_KEY_PAIR);
            $current = 0;
            $unreadable = [];
            foreach ($documents as $driveId => $document) {
                $driveId = (string) $driveId;
                if (($known[$driveId] ?? null) !== $document['version']) {
                    if (hrtime(true) - $start >= $seconds * 1e9) {
                        $total = count($documents);
                        $this->saveProblem("There wasn't time to load everything: $current of $total recipes are up to date. Refresh again to load the rest.");
                        return;
                    }
                    try {
                        $this->save($driveId, $document, $drive->text($driveId));
                    } catch (DriveProblem $e) {
                        if ($e->isWholeDrive) {
                            throw $e;
                        }
                        $unreadable[] = $document['name'];
                        continue;
                    }
                }
                $current++;
            }
        } catch (DriveProblem $e) {
            $this->saveProblem($e->getMessage());
            return;
        }

        if ($unreadable) {
            $names = implode(', ', array_slice($unreadable, 0, 5));
            $more = count($unreadable) - 5;
            $this->saveProblem("These documents couldn't be read: $names" . ($more > 0 ? ", and $more more." : '.'));
            return;
        }
        $this->run(
            'UPDATE recipe_refresh SET succeeded_at = ?, problem = NULL',
            $this->now->format('Y-m-d H:i:s'),
        );
    }

    /** @param array{name: string, version: int} $document */
    private function save(string $driveId, array $document, string $text): void
    {
        $name = mb_substr(Text::tidy($document['name']), 0, 255);
        $this->run(
            'INSERT INTO recipes (drive_id, drive_version, name, text) VALUES (?, ?, ?, ?) AS new
             ON DUPLICATE KEY UPDATE drive_version = new.drive_version, name = new.name, text = new.text',
            $driveId,
            $document['version'],
            $name === '' ? 'Untitled document' : $name,
            $text,
        );
    }

    private function saveProblem(string $problem): void
    {
        $this->run(
            'INSERT INTO recipe_refresh (problem) VALUES (?) AS new ON DUPLICATE KEY UPDATE problem = new.problem',
            $problem,
        );
    }

    private function run(string $sql, string|int ...$values): \PDOStatement
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($values);
        return $statement;
    }
}
