        <p class="week-dates"><?= $e($week->label()) ?></p>
        <p class="week-links"><a href="<?= $week->path() ?>/shopping-list#extras">Shopping list</a></p>
<?php if ($problem !== null): ?>
        <p class="problem" id="extra-problem"><?= $e($problem) ?></p>
<?php endif ?>
        <form method="post" action="<?= $path ?>">
            <input type="hidden" name="seen" value="<?= $seen ?>">
            <label for="extra-name">Extra item</label>
            <input type="text" id="extra-name" name="name" value="<?= $e($typed['name']) ?>" maxlength="<?= MealPlanner\ShoppingEdits::MAX_LENGTH ?>" required>
            <label for="extra-amount" class="after-field">Amount (optional)</label>
            <input type="text" id="extra-amount" name="amount" value="<?= $e($typed['amount'] ?? '') ?>" maxlength="<?= MealPlanner\ShoppingEdits::MAX_LENGTH ?>">
            <div class="form-actions">
                <button>Save</button>
            </div>
        </form>
        <form method="post" action="<?= $path ?>/remove" class="remove-extra">
            <input type="hidden" name="seen" value="<?= $seen ?>">
            <button class="danger">Remove from the list</button>
        </form>
