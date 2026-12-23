        <p class="week-dates"><?= $isNext || $isCurrent ? $e($week->label()) : 'Week plan' ?></p>
        <p class="week-links">
<?php if (!$isCurrent): ?>
            <a href="<?= $current->path() ?>">This week</a>
<?php endif ?>
<?php if (!$isNext): ?>
            <a href="/">Next week</a>
<?php endif ?>
        </p>
<?php $unsafe = array_column(array_filter($days, static fn (array $day) => $day['allergens']), 'name') ?>
<?php if ($unsafe): ?>
        <p class="problem">Allergy warning for <?= $e(implode(', ', $unsafe)) ?>. See below.</p>
<?php endif ?>
<?php if (!$days): ?>
        <p>There's no plan for this week. Plans are made for the week ahead.</p>
<?php elseif (in_array(null, array_column($days, 'meal'), true)): ?>
<?php if (!$isNext): ?>
        <p>Some days are empty because no meal could be suggested when this plan was made.</p>
<?php elseif ($hasMeals): ?>
        <p>Some days are empty because every meal contains, or could contain, something a person here is allergic to. Add a <a href="/quick-meals/new">quick meal</a> or review a <a href="/recipes">recipe</a> that everyone can eat, then open this page again. You can check the allergies under <a href="/profiles">Profiles</a>.</p>
<?php else: ?>
        <p>Some days are empty because there are no meals to suggest yet. Add a <a href="/quick-meals/new">quick meal</a> or review a main <a href="/recipes">recipe</a>, then open this page again.</p>
<?php endif ?>
<?php endif ?>
<?php if ($days): ?>
        <ol class="week">
<?php foreach ($days as ['name' => $name, 'date' => $date, 'meal' => $meal, 'allergens' => $allergens]): ?>
            <li<?= $allergens ? ' class="unsafe"' : '' ?>>
                <h2><?= $name ?> <span class="date"><?= $date ?></span></h2>
<?php if ($meal === null): ?>
                <p class="no-dinner">No dinner suggested</p>
<?php else: ?>
                <p class="dinner"><a href="<?= $meal->path() ?>"><?= $e($meal->name) ?></a></p>
<?php foreach ($allergens as $allergen): ?>
                <p class="problem">May not be safe for <?= $e($allergen['person']) ?>: allergic to <?= $e($allergen['allergy']) ?>. Check <?= $e(implode(', ', $allergen['foods'])) ?>.</p>
<?php endforeach ?>
<?php if (!$meal->confirmed): ?>
                <p class="waiting">This recipe needs review again, so its ingredients can't be checked for allergies yet.</p>
<?php endif ?>
<?php if ($meal->gone): ?>
                <p class="gone"><?= $meal->kind === MealPlanner\MealKind::QuickMeal ? 'Retired' : 'No longer in the recipe folder' ?> since it was planned</p>
<?php endif ?>
<?php endif ?>
            </li>
<?php endforeach ?>
        </ol>
        <p class="hint">The app compares ingredients with everyone's allergies, but it can miss something. Always check the labels for allergens.</p>
<?php endif ?>
        <p>Weeks start on Monday in the <?= $e(str_replace('_', ' ', $timeZone)) ?> time zone. <a href="/time-zone">Change</a></p>
