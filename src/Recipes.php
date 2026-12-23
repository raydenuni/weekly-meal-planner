<?php

declare(strict_types=1);

namespace MealPlanner;

use PDO;

/**
 * The app's copy of the recipes in the household's Drive folder, with the household's review of each one.
 * Details are drafted from the text when recipes are next looked at, whether they are new or were loaded before
 * reviews existed. Only a person can make a recipe reviewed.
 *
 * @phpstan-type Ingredient array{id: int, name: string, amount: ?string}
 */
final readonly class Recipes
{
    private const MAX_INGREDIENTS = 200;

    public function __construct(private PDO $database, private \DateTimeImmutable $now)
    {
    }

    /** @return list<array{id: int, name: string, type: RecipeType, quick: bool, reviewed: bool}> in name order */
    public function all(): array
    {
        $this->draftDetails();
        $rows = $this->database->query('SELECT id, name, type, quick, reviewed_at FROM recipes ORDER BY name, id')->fetchAll();
        return array_map(static fn (array $row) => [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'type' => RecipeType::from($row['type']),
            'quick' => (bool) $row['quick'],
            'reviewed' => $row['reviewed_at'] !== null,
        ], $rows);
    }

    /**
     * @return array{id: int, drive_id: string, name: string, text: string, type: RecipeType, quick: bool, reviewed: bool,
     *     revision: int, ingredients: list<Ingredient>} revision changes whenever the text or the details do
     */
    public function get(int $id): array
    {
        $this->draftDetails();
        $row = $this->run('SELECT id, drive_id, name, text, type, quick, reviewed_at, revision FROM recipes WHERE id = ?', $id)->fetch()
            ?: throw new NotFound("No recipe $id.");
        $ingredients = $this->run(
            'SELECT id, name, amount FROM recipe_ingredients WHERE recipe_id = ? AND NOT removed ORDER BY position, id',
            $id,
        );
        return [
            'id' => (int) $row['id'],
            'drive_id' => $row['drive_id'],
            'name' => $row['name'],
            'text' => $row['text'],
            'type' => RecipeType::from($row['type']),
            'quick' => (bool) $row['quick'],
            'reviewed' => $row['reviewed_at'] !== null,
            'revision' => (int) $row['revision'],
            'ingredients' => $ingredients->fetchAll(),
        ];
    }

    /**
     * Saves the details a person confirmed, which makes the recipe reviewed. Also corrects a reviewed recipe.
     *
     * @param int $revision the revision the person was looking at
     * @param list<array{id: int, name: string, amount: string}> $rows what was typed for each ingredient, blank rows
     *     ignored. The id is 0 for a new one. Ingredients left out are removed.
     */
    public function review(int $id, int $revision, ?RecipeType $type, bool $quick, array $rows): void
    {
        if ($type === null) {
            throw new InvalidInput('Choose what kind of recipe this is.');
        }
        $ingredients = self::ingredients($rows);

        $this->database->beginTransaction();
        try {
            $current = $this->run('SELECT revision FROM recipes WHERE id = ? FOR UPDATE', $id)->fetchColumn();
            if ($current === false) {
                throw new NotFound("No recipe $id.");
            }
            if ((int) $current !== $revision) {
                throw new RecipeChanged("Recipe $id is at revision $current, not $revision.");
            }
            $this->saveIngredients($id, $ingredients);
            // Correcting details later doesn't count as checking them against text that has changed since the review.
            $this->run(
                'UPDATE recipes SET type = ?, quick = ?, revision = revision + 1,
                 reviewed_text_hash = IF(reviewed_at IS NULL, SHA2(text, 256), reviewed_text_hash),
                 reviewed_at = COALESCE(reviewed_at, ?) WHERE id = ?',
                $type->value,
                (int) $quick,
                $this->now->format('Y-m-d H:i:s'),
                $id,
            );
            $this->database->commit();
        } catch (\Throwable $e) {
            $this->database->rollBack();
            throw $e;
        }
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
            // New text gives an unreviewed recipe a new draft. The text comes last, because MySQL assigns in this order.
            'INSERT INTO recipes (drive_id, drive_version, name, text) VALUES (?, ?, ?, ?) AS new
             ON DUPLICATE KEY UPDATE drive_version = new.drive_version, name = new.name,
             drafted_type = IF(reviewed_at IS NULL AND SHA2(recipes.text, 256) <> SHA2(new.text, 256), NULL, drafted_type),
             revision = revision + (SHA2(recipes.text, 256) <> SHA2(new.text, 256)),
             text = new.text',
            $driveId,
            $document['version'],
            $name === '' ? 'Untitled document' : $name,
            $text,
        );
    }

    /** Guesses the type and ingredients of recipes that have no draft yet. */
    private function draftDetails(): void
    {
        $undrafted = 'SELECT id, name, text FROM recipes WHERE drafted_type IS NULL';
        if (!$this->run("$undrafted LIMIT 1")->fetch()) {
            return;
        }
        $this->database->beginTransaction();
        try {
            // Locked, so that two people looking at once don't draft the same recipe twice.
            foreach ($this->run("$undrafted ORDER BY id FOR UPDATE")->fetchAll() as $recipe) {
                $this->run('DELETE FROM recipe_ingredients WHERE recipe_id = ?', $recipe['id']);
                $ingredients = array_slice(IngredientDraft::from($recipe['name'], $recipe['text']), 0, self::MAX_INGREDIENTS);
                foreach ($ingredients as $position => ['name' => $name, 'amount' => $amount]) {
                    $this->run(
                        'INSERT INTO recipe_ingredients (recipe_id, position, name, amount, drafted_name, drafted_amount) VALUES (?, ?, ?, ?, ?, ?)',
                        $recipe['id'],
                        $position,
                        $name,
                        $amount,
                        $name,
                        $amount,
                    );
                }
                $type = RecipeType::guess($recipe['name'], $recipe['text'])->value;
                $this->run('UPDATE recipes SET type = ?, drafted_type = ? WHERE id = ?', $type, $type, $recipe['id']);
            }
            $this->database->commit();
        } catch (\Throwable $e) {
            $this->database->rollBack();
            throw $e;
        }
    }

    /**
     * Names are tidied for matching. Amounts are stored exactly as typed; only an amount with nothing in it is dropped.
     *
     * @param list<array{id: int, name: string, amount: string}> $rows
     * @return non-empty-list<Ingredient>
     */
    private static function ingredients(array $rows): array
    {
        $ingredients = [];
        foreach ($rows as $row) {
            $name = Text::tidy($row['name']);
            $amount = trim($row['amount']) === '' ? null : $row['amount'];
            if ($name === '' && $amount === null) {
                continue;
            }
            if ($name === '') {
                throw new InvalidInput('Enter a name for each ingredient that has an amount.');
            }
            if (mb_strlen($name) > IngredientDraft::MAX_NAME) {
                throw new InvalidInput('Use at most ' . IngredientDraft::MAX_NAME . ' characters for each ingredient name.');
            }
            if ($amount !== null && mb_strlen($amount) > IngredientDraft::MAX_AMOUNT) {
                throw new InvalidInput('Use at most ' . IngredientDraft::MAX_AMOUNT . ' characters for each amount.');
            }
            $ingredients[] = ['id' => $row['id'], 'name' => $name, 'amount' => $amount];
        }
        if (!$ingredients) {
            throw new InvalidInput('Add at least one ingredient. Allergies are checked against this list.');
        }
        if (count($ingredients) > self::MAX_INGREDIENTS) {
            throw new InvalidInput('Use at most ' . self::MAX_INGREDIENTS . ' ingredients.');
        }
        return $ingredients;
    }

    /** @param list<Ingredient> $ingredients */
    private function saveIngredients(int $recipeId, array $ingredients): void
    {
        $left = $this->run('SELECT id, id FROM recipe_ingredients WHERE recipe_id = ? AND NOT removed', $recipeId)
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($ingredients as $position => $ingredient) {
            if (isset($left[$ingredient['id']])) {
                unset($left[$ingredient['id']]);
                $this->run(
                    'UPDATE recipe_ingredients SET position = ?, name = ?, amount = ? WHERE id = ?',
                    $position,
                    $ingredient['name'],
                    $ingredient['amount'],
                    $ingredient['id'],
                );
            } else {
                $this->run(
                    'INSERT INTO recipe_ingredients (recipe_id, position, name, amount) VALUES (?, ?, ?, ?)',
                    $recipeId,
                    $position,
                    $ingredient['name'],
                    $ingredient['amount'],
                );
            }
        }
        foreach ($left as $id) {
            $this->run('DELETE FROM recipe_ingredients WHERE id = ? AND drafted_name IS NULL', $id);
            $this->run('UPDATE recipe_ingredients SET removed = 1 WHERE id = ?', $id);
        }
    }

    private function saveProblem(string $problem): void
    {
        $this->run(
            'INSERT INTO recipe_refresh (problem) VALUES (?) AS new ON DUPLICATE KEY UPDATE problem = new.problem',
            $problem,
        );
    }

    private function run(string $sql, string|int|null ...$values): \PDOStatement
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($values);
        return $statement;
    }
}
