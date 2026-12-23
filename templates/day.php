        <p class="week-links"><a href="<?= $week->path() ?>#day-<?= $day ?>">Back to the week</a></p>
<?php $action = $week->path() . "/days/$day" ?>
<?php $marked = $kind !== MealPlanner\DayKind::Meal ?>
<?php if ($recordable): ?>
        <p><a href="<?= $action ?>/eaten">Record what we ate on <?= $dayName ?></a></p>
<?php endif ?>
<?php if ($marked): ?>
        <p class="marked"><?= $kind->label() ?></p>
<?php if ($leftovers !== null): ?>
<?php require __DIR__ . '/leftovers.php' ?>
<?php endif ?>
        <form method="post" action="<?= $action ?>/mark">
            <input type="hidden" name="seen" value="<?= $dayState ?>">
            <button name="kind" value="meal">Suggest a dinner for <?= $dayName ?></button>
        </form>
<?php elseif ($meal === null): ?>
        <p class="no-dinner">No dinner on this day.</p>
<?php else: ?>
        <p class="dinner"><a href="<?= $meal->path() ?>"><?= $e($meal->name) ?></a></p>
<?php if ($pinned): ?>
        <p class="pinned">Pinned</p>
<?php endif ?>
<?php foreach ($allergens as $allergen): ?>
        <p class="problem">May not be safe for <?= $e($allergen['person']) ?>: allergic to <?= $e($allergen['allergy']) ?>. Check <?= $e(implode(', ', $allergen['foods'])) ?>.</p>
<?php endforeach ?>
<?php if ($side !== null): ?>
<?php require __DIR__ . '/side.php' ?>
<?php endif ?>
<?php if ($takesSide || $side !== null): ?>

        <h2>Side</h2>
<?php if ($takesSide): ?>
<?php if ($sides['offered']): ?>
        <form method="post" action="<?= $action ?>/side">
            <input type="hidden" name="seen" value="<?= $dayState ?>">
            <label for="side">Side for <?= $dayName ?></label>
            <div class="field-row">
                <select id="side" name="side" required>
<?php if (!in_array($side['meal']->id ?? null, array_column($sides['offered'], 'id'), true)): ?>
                    <option value="">Choose a side</option>
<?php endif ?>
<?php foreach ($sides['offered'] as $offered): ?>
                    <option value="<?= $offered->id ?>"<?= $offered->id === ($side['meal']->id ?? null) ? ' selected' : '' ?>><?= $e($offered->name) ?></option>
<?php endforeach ?>
                </select>
                <button aria-label="Save <?= $dayName ?>'s side">Save</button>
            </div>
        </form>
<?php elseif (!$sides['leftOut']): ?>
        <p>There are no sides to add yet. Review a side <a href="/recipes">recipe</a> first.</p>
<?php endif ?>
<?php if ($sides['leftOut']): ?>
        <p class="hint after">Some sides are left out because they contain, or could contain, something a person here is allergic to.</p>
<?php endif ?>
<?php endif ?>
<?php if ($side !== null): ?>
        <form method="post" action="<?= $action ?>/side">
            <input type="hidden" name="seen" value="<?= $dayState ?>">
            <input type="hidden" name="side" value="">
            <button class="quiet">Remove <?= $dayName ?>'s side</button>
        </form>
<?php endif ?>
<?php endif ?>
<?php endif ?>
<?php if ($marked || $meal !== null): ?>

        <h2>Move to another day</h2>
        <form method="post" action="<?= $week->path() ?>/days/<?= $day ?>/move">
            <input type="hidden" name="seen" value="<?= $weekState ?>">
            <label for="to">Swap with</label>
            <div class="field-row">
                <select id="to" name="to">
<?php foreach ($others as $key => ['name' => $name, 'meal' => $there, 'kind' => $thereKind]): ?>
                    <option value="<?= $key ?>"><?= $name ?>: <?= $thereKind !== MealPlanner\DayKind::Meal ? strtolower($thereKind->label()) : ($there === null ? 'no dinner' : $e($there->name)) ?></option>
<?php endforeach ?>
                </select>
                <button>Move</button>
            </div>
        </form>
<?php endif ?>

        <h2>No cooking on <?= $dayName ?>?</h2>
        <form method="post" action="<?= $action ?>/mark">
            <input type="hidden" name="seen" value="<?= $dayState ?>">
            <div class="day-marks">
<?php foreach (['eating-out' => 'Eating out', 'leftovers' => 'Leftovers', 'empty' => 'No dinner'] as $value => $label): ?>
<?php if ($kind->value !== $value): ?>
                <button class="quiet" name="kind" value="<?= $value ?>"><?= $label ?> on <?= $dayName ?></button>
<?php endif ?>
<?php endforeach ?>
            </div>
        </form>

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
