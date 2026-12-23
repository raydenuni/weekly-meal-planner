<?php

declare(strict_types=1);

namespace MealPlanner;

/** The recipe pages. What someone typed in a review is shown again when it's refused or they add more rows. */
final readonly class RecipePages
{
    private const SPARE_ROWS = 3;

    public function __construct(private Recipes $recipes, private Ratings $ratings, private Config $config)
    {
    }

    /** @return array<string, \Closure(Request, int...): Response> */
    public function routes(): array
    {
        return [
            'GET /recipes' => fn () => $this->list(),
            'POST /recipes/refresh' => fn () => $this->refresh(),
            'GET /recipes/{id}' => fn (Request $request, int $id) => $this->show($id),
            'GET /recipes/{id}/review' => fn (Request $request, int $id) => $this->showReview($id),
            'POST /recipes/{id}/review' => $this->review(...),
        ];
    }

    private function list(): Response
    {
        $refresh = $this->recipes->lastRefresh();
        $time = $refresh['succeededAt'];
        $recipes = $this->recipes->all();
        return Response::page('recipes', [
            'title' => 'Recipes',
            'unreviewed' => array_values(array_filter($recipes, static fn (array $recipe) => !$recipe['removed'] && !$recipe['reviewed'])),
            'reviewed' => array_values(array_filter($recipes, static fn (array $recipe) => !$recipe['removed'] && $recipe['reviewed'])),
            'removed' => array_values(array_filter($recipes, static fn (array $recipe) => $recipe['removed'])),
            'isConnected' => $this->config->drive !== null,
            'problem' => $refresh['problem'],
            'refreshed' => $time === null ? null : Text::ago($time, $this->config->now()),
        ]);
    }

    private function refresh(): Response
    {
        $drive = $this->config->googleDrive();
        if ($drive !== null) {
            // Carry on if the phone locks or the page is closed.
            ignore_user_abort(true);
            $this->recipes->refresh($drive, $this->config->refreshSeconds());
        }
        return Response::redirect('/recipes');
    }

    private function show(int $id): Response
    {
        $recipe = $this->recipes->get($id);
        // Details someone confirmed stay visible when the document changes or goes, though not when only a meat flag sent it back.
        $hasDetails = $recipe['reviewed'] || ($recipe['reviewedBefore'] && ($recipe['changed'] || $recipe['removed']));
        return Response::page('recipe', [
            'title' => $recipe['name'],
            'recipe' => $recipe,
            'toBuy' => $hasDetails ? $this->recipes->toBuy($id) : [],
            'hasDetails' => $hasDetails,
            'link' => self::link($recipe),
            'mealPath' => MealKind::Recipe->path($id),
            'ratings' => $this->ratings->forMeal(MealKind::Recipe, $id),
        ]);
    }

    private function showReview(int $id): Response
    {
        $recipe = $this->recipes->get($id);
        $changes = $recipe['changes'];
        $rows = array_map(static function (array $ingredient) use ($changes): array {
            $row = self::savedRow($ingredient);
            $change = $changes?->amounts[$ingredient['id']] ?? null;
            // The text's new amount replaces its old one, but not one that a person wrote.
            if ($change !== null && !$change['added'] && $ingredient['amount'] === $change['from']) {
                $row['amount'] = $change['to'] ?? '';
            }
            return $row;
        }, $recipe['ingredients']);
        array_push($rows, ...array_values(self::offeredRows($changes)));
        return $this->form($recipe, $recipe['type'], $recipe['quick'], [...$rows, ...self::blankRows()]);
    }

    private function review(Request $request, int $id): Response
    {
        $recipe = $this->recipes->get($id);
        $type = RecipeType::tryFrom($request->field('type'));
        $quick = $request->field('quick') !== '';
        $revision = (int) $request->field('revision');
        $rows = self::typedRows($request, $recipe['changes']);
        if ($request->field('more') !== '') {
            return $this->form(['revision' => $revision] + $recipe, $type, $quick, [...$rows, ...self::blankRows()]);
        }
        try {
            $kept = array_values(array_filter($rows, static fn (array $row) => !$row['remove']));
            $this->recipes->review($id, $revision, $type, $quick, $kept, $request->fields('ingredient_key'));
            return Response::redirect("/recipes/$id");
        } catch (InvalidInput $e) {
            if ($e instanceof UnresolvedFlags) {
                // $e counts the rows that were kept. Having been told, saving again keeps the swap.
                $positions = array_keys(array_filter($rows, static fn (array $row) => !$row['remove']));
                foreach ($e->changedSwaps as $i) {
                    $rows[$positions[$i]]['swapFor'] = Text::tidy($rows[$positions[$i]]['name']);
                }
            }
            return $this->form(['revision' => $revision] + $recipe, $type, $quick, [...$rows, ...self::blankRows()], $e->getMessage(), 422);
        } catch (RecipeChanged) {
            // Nothing is saved until they have seen the new text and confirm again.
            $problem = "This recipe or its details changed since you opened this page. What you entered is still here, but it isn't saved. "
                . 'Ingredients that are new since then are at the end. Check everything against the text, then save again.';
            $recipe = $this->recipes->get($id);
            $rows = self::withNewIngredients($rows, $recipe['ingredients'], $recipe['changes']);
            return $this->form($recipe, $type, $quick, [...$rows, ...self::blankRows()], $problem, 409);
        }
    }

    /**
     * @param array<string, mixed> $recipe as Recipes::get() gives it
     * @param list<array{id: int, name: string, amount: string, remove: bool, swap: string, swapFor: string, fineFor: string, key: string}> $rows
     *     one set of inputs each
     */
    private function form(array $recipe, ?RecipeType $type, bool $quick, array $rows, ?string $problem = null, int $status = 200): Response
    {
        $changes = $recipe['changes'];
        $rows = array_map(static function (array $row) use ($changes): array {
            $swap = Text::tidy($row['swap']);
            $flag = Recipes::flag($row['name'], $row['amount'], $swap);
            return [
                ...$row,
                'swapFor' => $row['swapFor'] === '' && $swap !== '' ? Text::tidy($row['name']) : $row['swapFor'],
                'flagged' => $flag['words'],
                // Why a swap is offered at all, even once it has cleared the flag.
                'original' => Recipes::flag($row['name'], $row['amount'], null)['words'],
                'fineText' => $flag['text'],
                'fine' => $flag['text'] !== '' && $row['fineFor'] === $flag['text'],
                'offer' => $changes?->offers[$row['key']] ?? null,
                // A key that isn't on offer now is from an earlier text.
                'gone' => $changes !== null && (in_array($row['id'], $changes->gone, true)
                    || ($row['key'] !== '' && !isset($changes->offers[$row['key']]))),
                'amountChange' => $changes?->amounts[$row['id']] ?? null,
            ];
        }, $rows);
        return Response::page('recipe-review', [
            'title' => $recipe['name'],
            'recipe' => $recipe,
            'link' => self::link($recipe),
            'type' => $type,
            'quick' => $quick,
            'rows' => $rows,
            'changes' => $changes,
            'problem' => $problem,
        ], $status);
    }

    /**
     * @param array{id: int, name: string, amount: ?string, swap: ?string, fine_for: ?string} $ingredient
     * @return array{id: int, name: string, amount: string, remove: bool, swap: string, swapFor: string, fineFor: string, key: string}
     */
    private static function savedRow(array $ingredient): array
    {
        return [
            'id' => $ingredient['id'],
            'name' => $ingredient['name'],
            'amount' => $ingredient['amount'] ?? '',
            'remove' => false,
            'swap' => $ingredient['swap'] ?? '',
            'swapFor' => $ingredient['swap'] === null ? '' : $ingredient['name'],
            'fineFor' => $ingredient['fine_for'] ?? '',
            'key' => '',
        ];
    }

    /** @return array<string, array<string, mixed>> rows for the ingredients that changed text offers, by key */
    private static function offeredRows(?DraftChanges $changes): array
    {
        $rows = [];
        foreach ($changes->offers ?? [] as $key => $offer) {
            $row = self::savedRow(['id' => 0, 'swap' => null, 'fine_for' => null] + $offer);
            // What a person removed before stays removed unless they change their mind.
            $rows[$key] = ['key' => (string) $key, 'remove' => $offer['id'] !== null] + $row;
        }
        return $rows;
    }

    /** @return list<array<string, mixed>> without the rows left blank, except that a blank offer counts as removed */
    private static function typedRows(Request $request, ?DraftChanges $changes): array
    {
        $offered = self::offeredRows($changes);
        $keys = $request->fields('ingredient_key');
        $ids = $request->fields('ingredient_id');
        $names = $request->fields('ingredient_name');
        $amounts = $request->fields('ingredient_amount');
        $removed = $request->fields('ingredient_remove');
        $swaps = $request->fields('ingredient_swap');
        $swapsFor = $request->fields('ingredient_swap_for');
        $fine = $request->fields('ingredient_fine');
        $fineTexts = $request->fields('ingredient_fine_text');
        $rows = [];
        for ($i = 0, $count = max(count($names), count($amounts)); $i < $count; $i++) {
            $row = ['name' => $names[$i] ?? '', 'amount' => $amounts[$i] ?? ''];
            if (trim($row['name'] . $row['amount']) !== '') {
                $rows[] = [
                    'id' => (int) ($ids[$i] ?? 0),
                    ...$row,
                    'remove' => in_array((string) $i, $removed, true),
                    'swap' => $swaps[$i] ?? '',
                    'swapFor' => $swapsFor[$i] ?? '',
                    'fineFor' => in_array((string) $i, $fine, true) ? $fineTexts[$i] ?? '' : '',
                    'key' => $keys[$i] ?? '',
                ];
            } elseif (isset($offered[$keys[$i] ?? ''])) {
                $rows[] = ['remove' => true] + $offered[$keys[$i]];
            }
        }
        return $rows;
    }

    /**
     * Adds saved ingredients that the person can't have seen, so that saving doesn't remove them unnoticed.
     *
     * @param list<array<string, mixed>> $rows as typedRows() gives them
     * @param list<array{id: int, name: string, amount: ?string, swap: ?string, fine_for: ?string, drafted_name: ?string, drafted_amount: ?string}> $saved
     * @return list<array<string, mixed>>
     */
    private static function withNewIngredients(array $rows, array $saved, ?DraftChanges $changes): array
    {
        $saved = array_column($saved, null, 'id');
        $offered = self::offeredRows($changes);
        // Rows that don't stand for anything saved or offered now, and could be what looks new.
        $loose = array_filter($rows, static fn (array $row) => !isset($saved[$row['id']]) && !isset($offered[$row['key']]));
        $keys = array_map(static fn (array $row) => $row['key'], $loose);
        $names = array_map(static fn (array $row) => mb_strtolower(Text::tidy($row['name'])), $loose);
        foreach (array_diff_key($saved, array_column($rows, null, 'id')) as $id => $ingredient) {
            // Someone else confirmed the same offer, or a new draft of the same ingredient has a new id.
            $same = $ingredient['drafted_name'] === null ? false
                : array_search(DraftChanges::key($ingredient['drafted_name'], $ingredient['drafted_amount']), $keys, true);
            $same = $same === false ? array_search(mb_strtolower($ingredient['name']), $names, true) : $same;
            if ($same !== false) {
                $rows[$same] = ['id' => $id, 'key' => ''] + $rows[$same];
                unset($names[$same], $keys[$same]);
            } else {
                $rows[] = self::savedRow($ingredient);
            }
        }
        return [...$rows, ...array_values(array_diff_key($offered, array_column($rows, null, 'key')))];
    }

    /** @return list<array<string, mixed>> */
    private static function blankRows(): array
    {
        return array_fill(0, self::SPARE_ROWS, self::savedRow(['id' => 0, 'name' => '', 'amount' => null, 'swap' => null, 'fine_for' => null]));
    }

    /** @param array<string, mixed> $recipe */
    private static function link(array $recipe): string
    {
        return 'https://docs.google.com/document/d/' . rawurlencode($recipe['drive_id']) . '/edit';
    }
}
