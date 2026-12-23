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
<?php if (!$recipe['reviewed'] && !$recipe['ingredients']): ?>
            <p class="hint"><strong>No ingredients were recognised in this recipe.</strong> Add them here.</p>
<?php elseif (!$recipe['reviewed']): ?>
            <p class="hint">The app picked these out by simple rules. It can miss some and add others, so compare them with the recipe. Allergies are checked against this list.</p>
<?php endif ?>
            <p class="hint">Amounts are kept exactly as you write them.</p>
            <div class="ingredient-row with-remove ingredient-heading" aria-hidden="true"><span>Ingredient</span><span>Amount</span><span>Remove</span></div>
<?php foreach ($rows as $i => $row): ?>
            <div class="ingredient-row with-remove">
                <input type="hidden" name="ingredient_id[]" value="<?= $row['id'] ?: '' ?>">
                <input name="ingredient_name[]" value="<?= $e($row['name']) ?>" maxlength="200" autocomplete="off" aria-label="Ingredient">
                <input name="ingredient_amount[]" value="<?= $e($row['amount']) ?>" maxlength="100" autocomplete="off" aria-label="Amount">
<?php if ($row['name'] . $row['amount'] !== ''): ?>
                <label class="remove"><input type="checkbox" name="ingredient_remove[]" value="<?= $i ?>"<?= $row['remove'] ? ' checked' : '' ?> aria-label="Remove <?= $e($row['name'] === '' ? $row['amount'] : $row['name']) ?>"></label>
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
