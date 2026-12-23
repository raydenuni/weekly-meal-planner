<?php if ($saved): ?>
<?php require __DIR__ . '/ratings.php' ?>
        <h2>Name and ingredients</h2>
<?php endif ?>
        <form method="post" action="<?= $saved ? '/quick-meals/' . $saved['id'] : '/quick-meals' ?>">
<?php require __DIR__ . '/problem.php' ?>
            <label for="name">Name</label>
            <input id="name" name="name" value="<?= $e($name) ?>" maxlength="100" autocomplete="off" required>

            <h2>Ingredients</h2>
            <p class="hint">Amounts are kept exactly as you write them, such as "2" or "a big handful". Leave one empty if there's no amount.</p>
            <div class="ingredient-row ingredient-heading" aria-hidden="true"><span>Ingredient</span><span>Amount</span></div>
<?php foreach ($rows as $row): ?>
            <div class="ingredient-row">
                <input name="ingredient_name[]" value="<?= $e($row['name']) ?>" maxlength="100" autocomplete="off" aria-label="Ingredient">
                <input name="ingredient_amount[]" value="<?= $e($row['amount']) ?>" maxlength="100" autocomplete="off" aria-label="Amount">
            </div>
<?php endforeach ?>
            <div class="form-actions">
                <button>Save</button>
                <button class="quiet" name="more" value="1" formnovalidate>Add more ingredients</button>
            </div>
        </form>
<?php if ($saved && $saved['retired']): ?>
        <h2>Retired</h2>
        <p class="hint">This quick meal isn't suggested. Bring it back to plan it again.</p>
        <form method="post" action="/quick-meals/<?= $saved['id'] ?>/restore"><button>Bring back</button></form>
<?php elseif ($saved): ?>
        <h2>Retire</h2>
        <p class="hint">A retired quick meal leaves the meals to plan with. Its ingredients are kept, so you can bring it back.</p>
        <form method="post" action="/quick-meals/<?= $saved['id'] ?>/retire"><button class="quiet">Retire this quick meal</button></form>
<?php endif ?>
