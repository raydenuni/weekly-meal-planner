        <p class="week-links"><a href="<?= $week->path() ?>#day-<?= $day ?>">Back to the week</a></p>
<?php if ($meal === null): ?>
        <p class="no-dinner">No dinner on this day.</p>
<?php else: ?>
        <p class="dinner"><a href="<?= $meal->path() ?>"><?= $e($meal->name) ?></a></p>
<?php if ($pinned): ?>
        <p class="pinned">Pinned</p>
<?php endif ?>
<?php foreach ($allergens as $allergen): ?>
        <p class="problem">May not be safe for <?= $e($allergen['person']) ?>: allergic to <?= $e($allergen['allergy']) ?>. Check <?= $e(implode(', ', $allergen['foods'])) ?>.</p>
<?php endforeach ?>

        <h2>Move to another day</h2>
        <form method="post" action="<?= $week->path() ?>/days/<?= $day ?>/move">
            <input type="hidden" name="seen" value="<?= $weekState ?>">
            <label for="to">Swap with</label>
            <div class="field-row">
                <select id="to" name="to">
<?php foreach ($others as $key => ['name' => $name, 'meal' => $there]): ?>
                    <option value="<?= $key ?>"><?= $name ?>: <?= $there === null ? 'no dinner' : $e($there->name) ?></option>
<?php endforeach ?>
                </select>
                <button>Move</button>
            </div>
        </form>
<?php endif ?>

        <h2>Choose a dinner</h2>
<?php if (!$choices): ?>
        <p>There are no meals to choose from yet. Add a <a href="/quick-meals/new">quick meal</a> or review a main <a href="/recipes">recipe</a>.</p>
<?php else: ?>
        <p class="hint">A meal you choose is pinned.</p>
        <form method="post" action="<?= $week->path() ?>/days/<?= $day ?>/choose">
            <input type="hidden" name="seen" value="<?= $dayState ?>">
            <ul class="meal-choices">
<?php foreach ($choices as ['meal' => $choice, 'allergens' => $warnings, 'planned' => $planned]): ?>
                <li<?= $warnings ? ' class="unsafe"' : '' ?>>
                    <button class="quiet" name="meal" value="<?= $choice->key() ?>"><?= $e($choice->name) ?></button>
<?php if ($planned): ?>
                    <p>Planned for <?= implode(' and ', $planned) ?></p>
<?php endif ?>
<?php foreach ($warnings as $allergen): ?>
                    <p class="problem">May not be safe for <?= $e($allergen['person']) ?>: allergic to <?= $e($allergen['allergy']) ?>. Check <?= $e(implode(', ', $allergen['foods'])) ?>.</p>
<?php endforeach ?>
                </li>
<?php endforeach ?>
            </ul>
        </form>
        <p class="hint">The app compares ingredients with everyone's allergies, but it can miss something. Always check the labels for allergens.</p>
<?php endif ?>
