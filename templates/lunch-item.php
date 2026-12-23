        <p class="week-links"><a href="/lunch-items">All lunch items</a></p>
        <form method="post" action="<?= $saved ? '/lunch-items/' . $saved['id'] : '/lunch-items' ?>">
<?php require __DIR__ . '/problem.php' ?>
            <label for="name">Name</label>
            <input id="name" name="name" value="<?= $e($name) ?>" maxlength="100" autocomplete="off" required>

            <label for="group" class="after-field">Group</label>
            <select id="group" name="group">
<?php foreach (MealPlanner\LunchGroup::cases() as $case): ?>
                <option value="<?= $case->value ?>"<?= $case === $group ? ' selected' : '' ?>><?= $case->short() ?></option>
<?php endforeach ?>
            </select>

            <h2>Ingredients</h2>
            <p class="hint">Only needed if the item is made from several things. Without any, the item itself is what to buy. Allergies are checked against the name and these.</p>
<?php require __DIR__ . '/ingredient-rows.php' ?>
            <div class="form-actions">
                <button>Save</button>
                <button class="quiet" name="more" value="1" formnovalidate>Add more ingredients</button>
            </div>
        </form>
<?php if ($saved && $saved['retired']): ?>
        <h2>Retired</h2>
        <p class="hint">This item isn't suggested. Bring it back to plan it again.</p>
        <form method="post" action="/lunch-items/<?= $saved['id'] ?>/restore"><button>Bring back</button></form>
<?php elseif ($saved): ?>
        <h2>Retire</h2>
        <p class="hint">A retired item isn't suggested any more. It's kept, so you can bring it back.</p>
        <form method="post" action="/lunch-items/<?= $saved['id'] ?>/retire"><button class="quiet">Retire this item</button></form>
<?php endif ?>
