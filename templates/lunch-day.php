        <p class="week-links"><a href="<?= $week->path() ?>#day-<?= $day ?>">Back to the week</a></p>
        <p>Changing one part leaves the others as they are. A lunch you change is pinned.</p>
<?php foreach (MealPlanner\LunchGroup::cases() as $group): ?>
        <h2>Choose a <?= $group->one() ?></h2>
        <p class="hint">Now: <?= $parts[$group->value] === null ? 'nothing' : $e($parts[$group->value]['name']) ?></p>
<?php if (!$choices[$group->value]): ?>
        <p>There are no <?= $group->many() ?> on the list.</p>
<?php else: ?>
        <form method="post" action="<?= $week->path() ?>/lunches/<?= $day ?>/choose">
            <input type="hidden" name="seen" value="<?= $state ?>">
            <ul class="meal-choices">
<?php foreach ($choices[$group->value] as ['item' => $item, 'allergens' => $warnings, 'planned' => $planned]): ?>
                <li<?= $warnings ? ' class="unsafe"' : '' ?>>
                    <button class="quiet" name="item" value="<?= $item['id'] ?>"><?= $e($item['name']) ?></button>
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
<?php endif ?>
<?php endforeach ?>
        <p><a href="/lunch-items">Lunch items</a></p>
        <p class="hint">The app compares names and ingredients with everyone's allergies, but it can miss something. Always check the labels for allergens.</p>
