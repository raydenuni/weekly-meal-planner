        <div class="review">
        <section>
        <h2>Recipe</h2>
<?php require __DIR__ . '/recipe-text.php' ?>
        </section>
        <form method="post" action="/recipes/<?= $recipe['id'] ?>/review">
            <h2><?= $recipe['reviewed'] ? 'Details' : 'Check the details' ?></h2>
<?php require __DIR__ . '/problem.php' ?>
            <input type="hidden" name="revision" value="<?= $recipe['revision'] ?>">
            <fieldset class="choices">
                <legend>What kind of recipe is it?</legend>
<?php foreach (MealPlanner\RecipeType::cases() as $choice): ?>
                <label><input type="radio" name="type" value="<?= $choice->value ?>"<?= $choice === $type ? ' checked' : '' ?> required> <?= $choice->label() ?></label>
<?php endforeach ?>
            </fieldset>
            <label class="tick"><input type="checkbox" name="quick" value="1"<?= $quick ? ' checked' : '' ?>> Quick to make</label>

            <h2>Ingredients</h2>
<?php if ($changes !== null): ?>
            <p class="hint"><strong>The document changed since this recipe was reviewed.</strong> Your corrections are still here. Compare them with the new text, then confirm.</p>
<?php
$isNew = static fn (array $offer) => $offer['id'] === null;
$names = static fn (array $ingredients) => implode(', ', array_unique(array_column($ingredients, 'name')));
$saved = array_column($recipe['ingredients'], null, 'id');
$news = array_filter([
    'New in the recipe' => $names(array_filter($changes->offers, $isNew)),
    'No longer in the recipe' => $names(array_intersect_key($saved, array_flip($changes->gone))),
    'New amount in the recipe' => $names(array_intersect_key($saved, $changes->amounts)),
    'You removed these before, but their amount changed' => $names(array_filter($changes->offers, static fn (array $offer) => !$isNew($offer))),
    'You removed these before, and the recipe still has them' => implode(', ', array_unique($changes->leftOut)),
]);
?>
<?php if ($news): ?>
            <ul class="changes">
<?php foreach ($news as $what => $which): ?>
                <li><strong><?= $what ?>:</strong> <?= $e($which) ?>.</li>
<?php endforeach ?>
            </ul>
<?php else: ?>
            <p class="hint">The app found the same ingredients in it as before.</p>
<?php endif ?>
<?php elseif ($recipe['reviewedBefore'] && $recipe['unresolved']): ?>
            <p class="hint"><strong>This recipe was reviewed before, but some ingredients may not be vegetarian.</strong> Your corrections are still here. Still to decide: <?= $e(implode(', ', $recipe['unresolved'])) ?>.</p>
<?php elseif (!$recipe['reviewedBefore'] && !$recipe['ingredients']): ?>
            <p class="hint"><strong>No ingredients were recognised in this recipe.</strong> Add them here.</p>
<?php elseif (!$recipe['reviewedBefore']): ?>
            <p class="hint">The app picked these out by simple rules. It can miss some and add others, so compare them with the recipe. Allergies are checked against this list.</p>
<?php endif ?>
            <p class="hint">Amounts are kept exactly as you write them. An ingredient that may not be vegetarian is flagged: write what to buy instead, or tick that it's fine.</p>
            <div class="ingredient-row with-remove ingredient-heading" aria-hidden="true"><span>Ingredient</span><span>Amount</span><span>Remove</span></div>
<?php $quote = static fn (?string $amount) => $amount === null ? 'no amount' : "“{$e($amount)}”" ?>
<?php foreach ($rows as $i => $row): ?>
            <div class="ingredient-row with-remove">
                <input type="hidden" name="ingredient_id[]" value="<?= $row['id'] ?: '' ?>">
                <input type="hidden" name="ingredient_key[]" value="<?= $e($row['key']) ?>">
                <input name="ingredient_name[]" value="<?= $e($row['name']) ?>" maxlength="200" autocomplete="off" aria-label="Ingredient">
                <input name="ingredient_amount[]" value="<?= $e($row['amount']) ?>" maxlength="100" autocomplete="off" aria-label="Amount">
<?php if ($row['name'] . $row['amount'] !== ''): ?>
                <label class="remove"><input type="checkbox" name="ingredient_remove[]" value="<?= $i ?>"<?= $row['remove'] ? ' checked' : '' ?> aria-label="Remove <?= $e($row['name'] === '' ? $row['amount'] : $row['name']) ?>"></label>
<?php endif ?>
<?php if ($row['offer'] !== null && $row['offer']['id'] === null): ?>
                <p class="mark">New in the recipe.</p>
<?php elseif ($row['offer'] !== null): ?>
                <p class="mark">You removed this before. The recipe now says <?= $quote($row['offer']['amount']) ?>. To use it, untick Remove.</p>
<?php elseif ($row['gone']): ?>
                <p class="mark">No longer in the recipe. Tick Remove if it isn’t needed.</p>
<?php elseif ($row['amountChange'] !== null): ?>
<?php ['from' => $from, 'to' => $to, 'added' => $isAdded] = $row['amountChange'] ?>
                <p class="mark"><?= $isAdded ? 'The recipe now says ' . $quote($to) : 'The amount in the recipe changed from ' . $quote($from) . ' to ' . $quote($to) ?>.</p>
<?php endif ?>
<?php /* Every row sends these, so that the lists of fields stay in step. */ ?>
                <input type="hidden" name="ingredient_swap_for[]" value="<?= $e($row['swapFor']) ?>">
                <input type="hidden" name="ingredient_fine_text[]" value="<?= $e($row['fineText']) ?>">
<?php if ($row['flagged'] || $row['swap'] !== ''): ?>
                <div class="flag<?= $row['flagged'] && !$row['fine'] ? ' undecided' : '' ?>">
<?php if ($row['original']): ?>
                    <p><span aria-hidden="true">⚑</span> <strong>Flagged as not vegetarian:</strong> “<?= $e(implode('”, “', $row['original'])) ?>”</p>
<?php endif ?>
                    <label>Buy instead of <?= $e($row['name']) ?>
                        <input name="ingredient_swap[]" value="<?= $e($row['swap']) ?>" maxlength="200" autocomplete="off" placeholder="Vegetarian swap"></label>
<?php if ($row['flagged'] && $row['swap'] !== ''): ?>
                    <p><span aria-hidden="true">⚑</span> <strong>What you’d buy is still flagged:</strong> “<?= $e(implode('”, “', $row['flagged'])) ?>”</p>
<?php endif ?>
<?php if ($row['flagged']): ?>
                    <label class="tick"><input type="checkbox" name="ingredient_fine[]" value="<?= $i ?>"<?= $row['fine'] ? ' checked' : '' ?>> <span><?= $e($row['swap'] === '' ? $row['name'] : $row['swap']) ?> is fine</span></label>
<?php endif ?>
                </div>
<?php else: ?>
                <input type="hidden" name="ingredient_swap[]" value="">
<?php endif ?>
            </div>
<?php endforeach ?>
<?php /* First, so that pressing Enter in a field adds rows and doesn't confirm the review. */ ?>
            <div class="form-actions" id="more">
                <button class="quiet" name="more" value="1" formaction="/recipes/<?= $recipe['id'] ?>/review#more" formnovalidate>Add more ingredients</button>
            </div>
            <div class="form-actions">
                <button><?= $recipe['reviewed'] ? 'Save changes' : 'Confirm this recipe' ?></button>
            </div>
        </form>
        </div>
        <p><a href="/recipes/<?= $recipe['id'] ?>">Back without saving</a></p>
