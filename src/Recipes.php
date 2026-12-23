<?php

declare(strict_types=1);

namespace MealPlanner;

use PDO;

/**
 * The app's copy of the recipes in the household's Drive folder, with the household's review of each one.
 * Details are drafted from the text when recipes are next looked at, whether they are new or were loaded before
 * reviews existed. Only a person can make a recipe reviewed.
 *
 * A recipe counts as reviewed only while no ingredient has an unresolved meat flag. That is worked out each time
 * from what is saved and from MeatWords, so it also holds for recipes confirmed before flags existed and for
 * words added to the list later. Read "reviewed" from here, never from the reviewed_at column.
 *
 * It also stops counting as reviewed while its text differs from the text that was confirmed. What was confirmed is
 * kept as it was, and DraftChanges works out what the new text adds until a person confirms the recipe again.
 */
final readonly class Recipes
{
    private const MAX_INGREDIENTS = 200;
    private const MAX_SWAP = IngredientDraft::MAX_NAME;
    private const HAS_CHANGED = 'reviewed_at IS NOT NULL AND COALESCE(reviewed_text_hash <> SHA2(text, 256), 0)';

    public function __construct(private PDO $database, private \DateTimeImmutable $now)
    {
    }

    /**
     * What is flagged in an ingredient, judged by what would be bought: the swap if there is one, else the name,
     * and the amount. "text" is what a person agrees to when they mark it as fine, and is empty if nothing is flagged.
     *
     * @return array{words: list<string>, text: string}
     */
    public static function flag(string $name, ?string $amount, ?string $swap): array
    {
        $bought = ($swap ?? '') === '' ? $name : $swap;
        $inAmount = MeatWords::in($amount ?? '');
        $words = array_values(array_unique([...MeatWords::in($bought), ...$inAmount]));
        $text = MeatWords::plain($bought) . ($inAmount ? ' / ' . MeatWords::plain($amount) : '');
        return ['words' => $words, 'text' => $words ? $text : ''];
    }

    /**
     * @return list<array{id: int, name: string, type: RecipeType, quick: bool, reviewed: bool, reviewedBefore: bool,
     *     changed: bool, removed: bool}> in name order. reviewedBefore without reviewed means that something has sent it
     *     back: its text if changed is true, else a flag. removed means that its document has left the folder, which
     *     says nothing about its review: only recipes that are reviewed and not removed can be suggested.
     */
    public function all(): array
    {
        $this->draftDetails();
        $unresolved = [];
        foreach ($this->database->query('SELECT recipe_id, name, amount, swap, fine_for FROM recipe_ingredients WHERE NOT removed') as $row) {
            if (self::isUnresolved($row)) {
                $unresolved[$row['recipe_id']] = true;
            }
        }
        $rows = $this->database->query('SELECT id, name, type, quick, removed, reviewed_at, ' . self::HAS_CHANGED . ' AS changed FROM recipes ORDER BY name, id')->fetchAll();
        return array_map(static fn (array $row) => [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'type' => RecipeType::from($row['type']),
            'quick' => (bool) $row['quick'],
            'reviewed' => $row['reviewed_at'] !== null && !$row['changed'] && !isset($unresolved[$row['id']]),
            'reviewedBefore' => $row['reviewed_at'] !== null,
            'changed' => (bool) $row['changed'],
            'removed' => (bool) $row['removed'],
        ], $rows);
    }

    /**
     * @return array{id: int, drive_id: string, name: string, text: string, type: RecipeType, quick: bool, reviewed: bool,
     *     reviewedBefore: bool, changed: bool, removed: bool, revision: int, unresolved: list<string>,
     *     ingredients: list<array{id: int, name: string, amount: ?string, swap: ?string, fine_for: ?string,
     *     drafted_name: ?string, drafted_amount: ?string}>, changes: ?DraftChanges}
     *     revision changes whenever the text or the details do. unresolved names the flagged ingredients still to decide.
     *     ingredients are the saved ones, and changes is what the text adds to them if it has changed since the review.
     */
    public function get(int $id): array
    {
        $this->draftDetails();
        $row = $this->run('SELECT *, ' . self::HAS_CHANGED . ' AS changed FROM recipes WHERE id = ?', $id)->fetch()
            ?: throw new NotFound("No recipe $id.");
        $ingredients = $this->savedIngredients($id);
        $unresolved = array_column(array_filter($ingredients, self::isUnresolved(...)), 'name');
        return [
            'id' => (int) $row['id'],
            'drive_id' => $row['drive_id'],
            'file_type' => $row['file_type'],
            'name' => $row['name'],
            'text' => $row['text'],
            'type' => RecipeType::from($row['type']),
            'quick' => (bool) $row['quick'],
            'reviewed' => $row['reviewed_at'] !== null && !$row['changed'] && !$unresolved,
            'reviewedBefore' => $row['reviewed_at'] !== null,
            'changed' => (bool) $row['changed'],
            'removed' => (bool) $row['removed'],
            'revision' => (int) $row['revision'],
            'unresolved' => $unresolved,
            'ingredients' => $ingredients,
            'changes' => $this->changes($row),
        ];
    }

    /**
     * What will really be bought and eaten: swaps applied and removed ingredients left out. Allergy matching and the
     * shopping list use this. It's only confirmed, and free of undecided meat, while the recipe is reviewed.
     *
     * @return list<array{name: string, amount: ?string, insteadOf: ?string}> insteadOf is what the recipe says
     */
    public function toBuy(int $id): array
    {
        return array_map(static fn (array $ingredient) => [
            'name' => $ingredient['swap'] ?? $ingredient['name'],
            'amount' => $ingredient['amount'],
            'insteadOf' => $ingredient['swap'] === null ? null : $ingredient['name'],
        ], $this->get($id)['ingredients']);
    }

    /**
     * Saves the details a person confirmed, which makes the recipe reviewed. Also corrects a reviewed recipe.
     *
     * @param int $revision the revision the person was looking at
     * @param list<array{id: int, name: string, amount: string, swap: string, swapFor: string, fineFor: string, key: string}> $rows
     *     what was typed for each ingredient, blank rows ignored. The id is 0 for a new one, and key says which offer
     *     from DraftChanges it is, if any. Ingredients left out are removed. swapFor is the name the swap was shown beside and fineFor the flagged text ticked as fine, each
     *     empty if there was none.
     * @param list<string> $seen the keys of all offers the person was shown, also of the ones they left out
     */
    public function review(int $id, int $revision, ?RecipeType $type, bool $quick, array $rows, array $seen): void
    {
        if ($type === null) {
            throw new InvalidInput('Choose what kind of recipe this is.');
        }
        $ingredients = self::ingredients($rows);

        $this->database->beginTransaction();
        try {
            $current = $this->run('SELECT id, name, text, revision, ' . self::HAS_CHANGED . ' AS changed FROM recipes WHERE id = ? FOR UPDATE', $id)->fetch();
            if ($current === false) {
                throw new NotFound("No recipe $id.");
            }
            if ((int) $current['revision'] !== $revision) {
                throw new RecipeChanged("Recipe $id is at revision {$current['revision']}, not $revision.");
            }
            $changes = $this->changes($current);
            // The document's name and the app's own rules can add an ingredient without changing the revision.
            if (array_diff(array_keys($changes->offers ?? []), $seen)) {
                throw new RecipeChanged("Recipe $id has new ingredients that weren't shown.");
            }
            self::requireDecisions($ingredients, array_column($this->savedIngredients($id), null, 'id'));
            $this->saveIngredients($id, $ingredients, $changes);
            $this->run(
                'UPDATE recipes SET type = ?, quick = ?, revision = revision + 1,
                 reviewed_text_hash = SHA2(text, 256), reviewed_at = COALESCE(reviewed_at, ?) WHERE id = ?',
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
     * Copies new and changed documents from Drive. Each one is saved as soon as it's read, so a refresh that stops
     * early isn't wasted. Only a refresh that gets through everything marks the recipes whose documents are missing.
     *
     * @param int $seconds after which no more documents are read, so that the web server doesn't cut the refresh off
     */
    public function refresh(GoogleDrive $drive, int $seconds): void
    {
        $start = hrtime(true);
        // Replaced at the end. It stays if the server stops the refresh partway.
        $this->saveProblem("The latest refresh hasn't finished. If this message stays, refresh again.");
        try {
            // Read before the list, so that a recipe someone else's refresh adds meanwhile can't look like a missing one.
            $known = $this->database->query('SELECT drive_id, drive_version, removed FROM recipes')->fetchAll(PDO::FETCH_UNIQUE);
            $documents = $drive->documents();
            // Every recipe going at once is more likely a mistake in Drive than a decision.
            if (!$documents && array_filter($known, static fn (array $recipe) => !$recipe['removed'])) {
                $this->saveProblem('There are no recipes in the Google Drive folder. If they were moved, put them back and refresh again.');
                return;
            }
            $current = 0;
            $unreadable = [];
            foreach ($documents as $driveId => $document) {
                $driveId = (string) $driveId;
                if (($known[$driveId]['drive_version'] ?? null) !== $document['version']) {
                    if (hrtime(true) - $start >= $seconds * 1e9) {
                        $total = count($documents);
                        $this->saveProblem("There wasn't time to load everything: $current of $total recipes are up to date. Refresh again to load the rest.");
                        return;
                    }
                    try {
                        $this->save($driveId, $document, $drive->text($driveId, $document));
                    } catch (DriveProblem $e) {
                        if ($e->isWholeDrive) {
                            throw $e;
                        }
                        $unreadable[] = $document['name'];
                        continue;
                    }
                } elseif ($known[$driveId]['removed']) {
                    $this->run('UPDATE recipes SET removed = 0 WHERE drive_id = ?', $driveId);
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
        foreach (array_keys(array_diff_key($known, $documents)) as $driveId) {
            $this->run('UPDATE recipes SET removed = 1 WHERE drive_id = ?', (string) $driveId);
        }
        $this->run(
            'UPDATE recipe_refresh SET succeeded_at = ?, problem = NULL',
            $this->now->format('Y-m-d H:i:s'),
        );
    }

    /** @param array{name: string, version: int, type: FileType, size: int} $document */
    private function save(string $driveId, array $document, string $text): void
    {
        $name = mb_substr(Text::tidy($document['name']), 0, 255);
        $this->run(
            // New text gives an unreviewed recipe a new draft. The text comes last, because MySQL assigns in this order.
            'INSERT INTO recipes (drive_id, drive_version, name, file_type, text) VALUES (?, ?, ?, ?, ?) AS new
             ON DUPLICATE KEY UPDATE drive_version = new.drive_version, name = new.name, file_type = new.file_type, removed = 0,
             drafted_type = IF(reviewed_at IS NULL AND SHA2(recipes.text, 256) <> SHA2(new.text, 256), NULL, drafted_type),
             revision = revision + (SHA2(recipes.text, 256) <> SHA2(new.text, 256)),
             text = new.text',
            $driveId,
            $document['version'],
            $name === '' ? 'Untitled document' : $name,
            $document['type']->value,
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
                foreach (self::draft($recipe) as $position => ['name' => $name, 'amount' => $amount]) {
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
     * @param array<string, mixed> $recipe with its name and text
     * @return list<array{name: string, amount: ?string}>
     */
    private static function draft(array $recipe): array
    {
        return array_slice(IngredientDraft::from($recipe['name'], $recipe['text']), 0, self::MAX_INGREDIENTS);
    }

    /** @param array<string, mixed> $recipe with its id, name, text and HAS_CHANGED as "changed" */
    private function changes(array $recipe): ?DraftChanges
    {
        if (!$recipe['changed']) {
            return null;
        }
        $saved = $this->run('SELECT * FROM recipe_ingredients WHERE recipe_id = ? ORDER BY position, id', $recipe['id'])->fetchAll();
        return DraftChanges::between($saved, self::draft($recipe));
    }

    /**
     * Names are tidied for matching. Amounts are stored exactly as typed; only an amount with nothing in it is dropped.
     *
     * @param list<array{id: int, name: string, amount: string, swap: string, swapFor: string, fineFor: string, key: string}> $rows
     * @return non-empty-array<int, array{id: int, name: string, amount: ?string, swap: ?string, swapFor: string, fine_for: ?string, key: string}>
     *     keyed by the row's position in $rows
     */
    private static function ingredients(array $rows): array
    {
        $ingredients = [];
        foreach ($rows as $i => $row) {
            $name = Text::tidy($row['name']);
            $amount = trim($row['amount']) === '' ? null : $row['amount'];
            $swap = Text::tidy($row['swap']);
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
            if (mb_strlen($swap) > self::MAX_SWAP) {
                throw new InvalidInput('Use at most ' . self::MAX_SWAP . ' characters for each swap.');
            }
            $swap = $swap === '' ? null : $swap;
            $text = self::flag($name, $amount, $swap)['text'];
            $ingredients[$i] = [
                'id' => $row['id'],
                'name' => $name,
                'amount' => $amount,
                'swap' => $swap,
                'swapFor' => $row['swapFor'],
                // A tick counts only for what was flagged when it was made.
                'fine_for' => $text !== '' && $row['fineFor'] === $text ? $text : null,
                'key' => $row['key'],
            ];
        }
        if (!$ingredients) {
            throw new InvalidInput('Add at least one ingredient. Allergies are checked against this list.');
        }
        if (count($ingredients) > self::MAX_INGREDIENTS) {
            throw new InvalidInput('Use at most ' . self::MAX_INGREDIENTS . ' ingredients.');
        }
        return $ingredients;
    }

    /**
     * Refuses the review while a flag is undecided, or a swap is left over from another name.
     *
     * @param array<int, array<string, mixed>> $ingredients as ingredients() gives them
     * @param array<int, array<string, mixed>> $saved the ingredients now saved, by id
     */
    private static function requireDecisions(array $ingredients, array $saved): void
    {
        $undecided = [];
        $changed = [];
        foreach ($ingredients as $i => $ingredient) {
            if (self::isUnresolved($ingredient)) {
                $undecided[] = $ingredient['name'];
            }
            ['name' => $name, 'swap' => $swap, 'swapFor' => $swapFor] = $ingredient;
            if ($swap === null || MeatWords::plain($swapFor) === MeatWords::plain($name)) {
                continue;
            }
            $old = $saved[$ingredient['id']] ?? null;
            if ($swapFor !== '' || ($old !== null && $old['swap'] === $swap && MeatWords::plain($old['name']) !== MeatWords::plain($name))) {
                $changed[$i] = $name;
            }
        }
        $problems = [];
        if ($undecided) {
            $problems[] = 'Each flagged ingredient needs a vegetarian swap, or a tick to say it\'s fine. Still to decide: '
                . implode(', ', $undecided) . '.';
        }
        if ($changed) {
            $problems[] = 'You changed the name of ' . implode(', ', $changed) . ', so check that the swap still fits. Save again to keep it.';
        }
        if ($problems) {
            throw new UnresolvedFlags('Nothing is saved yet. ' . implode(' ', $problems), array_keys($changed));
        }
    }

    /** @param array{name: string, amount: ?string, swap: ?string, fine_for: ?string} $ingredient */
    private static function isUnresolved(array $ingredient): bool
    {
        $text = self::flag($ingredient['name'], $ingredient['amount'], $ingredient['swap'])['text'];
        return $text !== '' && $text !== $ingredient['fine_for'];
    }

    /** @return list<array{id: int, name: string, amount: ?string, swap: ?string, fine_for: ?string, drafted_name: ?string, drafted_amount: ?string}> without the removed ones */
    private function savedIngredients(int $recipeId): array
    {
        return $this->run(
            'SELECT id, name, amount, swap, fine_for, drafted_name, drafted_amount FROM recipe_ingredients
             WHERE recipe_id = ? AND NOT removed ORDER BY position, id',
            $recipeId,
        )->fetchAll();
    }

    /**
     * @param array<int, array<string, mixed>> $ingredients as ingredients() gives them
     * @param ?DraftChanges $changes what new text changed, all of which the person has now decided about
     */
    private function saveIngredients(int $recipeId, array $ingredients, ?DraftChanges $changes): void
    {
        foreach ($changes->matched ?? [] as $id => $draft) {
            $this->run('UPDATE recipe_ingredients SET drafted_name = ?, drafted_amount = ?, gone = 0 WHERE id = ?', $draft['name'], $draft['amount'], $id);
        }
        foreach ($changes->gone ?? [] as $id) {
            $this->run('UPDATE recipe_ingredients SET gone = 1 WHERE id = ?', $id);
        }

        $offers = $changes->offers ?? [];
        $left = $this->run('SELECT id, id FROM recipe_ingredients WHERE recipe_id = ? AND NOT removed', $recipeId)
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach (array_values($ingredients) as $position => $ingredient) {
            $values = [$position, $ingredient['name'], $ingredient['amount'], $ingredient['swap'], $ingredient['fine_for']];
            if (isset($left[$ingredient['id']])) {
                unset($left[$ingredient['id']]);
                $this->run(
                    'UPDATE recipe_ingredients SET position = ?, name = ?, amount = ?, swap = ?, fine_for = ? WHERE id = ?',
                    ...[...$values, $ingredient['id']],
                );
                continue;
            }
            $offer = $offers[$ingredient['key']] ?? null;
            unset($offers[$ingredient['key']]);
            $this->addIngredient($recipeId, $values, $offer, removed: false);
        }
        // Remembered as removed, so that they aren't offered again.
        foreach ($offers as $offer) {
            $this->addIngredient($recipeId, [count($ingredients), $offer['name'], $offer['amount'], null, null], $offer, removed: true);
        }
        foreach ($left as $id) {
            // If the text no longer has it, it's forgotten: should its line come back, a person decides afresh.
            $this->run('DELETE FROM recipe_ingredients WHERE id = ? AND (drafted_name IS NULL OR gone)', $id);
            $this->run('UPDATE recipe_ingredients SET removed = 1 WHERE id = ?', $id);
        }
    }

    /**
     * @param array{int, string, ?string, ?string, ?string} $values its position, name, amount, swap and fine mark
     * @param ?array{name: string, amount: ?string, id: ?int} $offer what was drafted, or null if a person added it
     */
    private function addIngredient(int $recipeId, array $values, ?array $offer, bool $removed): void
    {
        $values = [...$values, $offer['name'] ?? null, $offer['amount'] ?? null, (int) $removed];
        if (isset($offer['id'])) {
            $this->run(
                'UPDATE recipe_ingredients SET position = ?, name = ?, amount = ?, swap = ?, fine_for = ?,
                 drafted_name = ?, drafted_amount = ?, removed = ? WHERE id = ?',
                ...[...$values, $offer['id']],
            );
            return;
        }
        $this->run(
            'INSERT INTO recipe_ingredients (position, name, amount, swap, fine_for, drafted_name, drafted_amount, removed, recipe_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            ...[...$values, $recipeId],
        );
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
