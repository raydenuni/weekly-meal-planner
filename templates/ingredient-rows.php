            <div class="ingredient-row ingredient-heading" aria-hidden="true"><span>Ingredient</span><span>Amount</span></div>
<?php foreach ($rows as $row): ?>
            <div class="ingredient-row">
                <input name="ingredient_name[]" value="<?= $e($row['name']) ?>" maxlength="100" autocomplete="off" aria-label="Ingredient">
                <input name="ingredient_amount[]" value="<?= $e($row['amount']) ?>" maxlength="100" autocomplete="off" aria-label="Amount">
            </div>
<?php endforeach ?>
