        <p class="week-dates"><?= $isNext || $isCurrent ? $e($week->label()) : 'Week plan' ?></p>
        <p class="week-links">
<?php if (!$isCurrent): ?>
            <a href="<?= $current->path() ?>">This week</a>
<?php endif ?>
<?php if (!$isNext): ?>
            <a href="/">Next week</a>
<?php endif ?>
            <a href="/weeks">Past weeks</a>
        </p>
        <p class="visually-hidden" id="plan-status" role="status"></p>
        <div id="plan" data-state="<?= $weekState ?>">
<?php if ($note !== null): ?>
        <p class="note"><?= $e($note) ?></p>
<?php endif ?>
<?php if ($days): ?>
<?php require __DIR__ . '/approval.php' ?>
<?php endif ?>
<?php $isUnsafe = static fn (array $day) => $day['allergens'] || ($day['side']['allergens'] ?? []) || ($day['leftovers']['allergens'] ?? []) ?>
<?php $unsafe = array_column(array_filter($days, $isUnsafe), 'name') ?>
<?php if ($unsafe): ?>
        <p class="problem">Allergy warning for <?= $e(implode(', ', $unsafe)) ?>. See below.</p>
<?php endif ?>
<?php if ($lunches !== null): ?>
<?php if ($lunches['note'] !== null): ?>
        <p class="note"><?= $e($lunches['note']) ?></p>
<?php endif ?>
<?php if ($lunches['unsafe']): ?>
        <p class="problem">Allergy warning for lunch on <?= $e(implode(', ', $lunches['unsafe'])) ?>. See below.</p>
<?php endif ?>
<?php if ($lunches['missing']): ?>
        <p>Part of each lunch can't be suggested: <?= implode(', and ', $lunches['missing']) ?>. You can add to the <a href="/lunch-items">lunch items</a><?= $lunches['fillsLater'] ? ', then open this page again' : '' ?>.</p>
<?php endif ?>
<?php endif ?>
<?php if ($adultLunches !== null && $adultLunches['unsafe']): ?>
        <p class="problem">Allergy warning for leftover lunch on <?= $e(implode(', ', $adultLunches['unsafe'])) ?>. See below.</p>
<?php endif ?>
<?php if (!$days): ?>
        <p>There's no plan for this week. Plans are made for the week ahead.</p>
<?php elseif ($unfilled): ?>
<?php if (!$isNext || $approved): ?>
        <p>Some days are empty because no meal could be suggested when this plan was made.</p>
<?php elseif ($hasMeals): ?>
        <p>Some days are empty because every meal contains, or could contain, something a person here is allergic to. Add a <a href="/quick-meals/new">quick meal</a> or review a <a href="/recipes">recipe</a> that everyone can eat, then open this page again. You can check the allergies under <a href="/profiles">Profiles</a>.</p>
<?php else: ?>
        <p>Some days are empty because there are no meals to suggest yet. Add a <a href="/quick-meals/new">quick meal</a> or review a main <a href="/recipes">recipe</a>, then open this page again.</p>
<?php endif ?>
<?php endif ?>
<?php if ($days): ?>
        <ol class="week">
<?php foreach ($days as $entry): ?>
<?php ['key' => $key, 'name' => $name, 'date' => $date, 'kind' => $kind, 'meal' => $meal, 'allergens' => $allergens, 'side' => $side, 'leftovers' => $leftovers, 'pinned' => $pinned, 'state' => $state, 'note' => $dayNote] = $entry ?>
            <li<?= $isUnsafe($entry) ? ' class="unsafe"' : '' ?> id="day-<?= $key ?>">
                <h2><?= $name ?> <span class="date"><?= $date ?></span></h2>
<?php if ($dayNote !== null): ?>
                <p class="note"><?= $e($dayNote) ?></p>
<?php endif ?>
<?php $marked = $kind !== MealPlanner\DayKind::Meal ?>
<?php if ($marked): ?>
                <p class="marked"><?= $kind->label() ?></p>
<?php if ($leftovers !== null): ?>
<?php require __DIR__ . '/leftovers.php' ?>
<?php endif ?>
<?php elseif ($meal === null): ?>
                <p class="no-dinner">No dinner suggested</p>
<?php else: ?>
                <p class="dinner"><a href="<?= $meal->path() ?>"><?= $e($meal->name) ?></a></p>
<?php // Only while choosing, and not beside a warning, which matters more. ?>
<?php if ($entry['reason'] !== null && $changeable && !$allergens): ?>
                <p class="reason"><?= $e($entry['reason']) ?></p>
<?php endif ?>
<?php foreach ($allergens as $allergen): ?>
                <p class="problem">May not be safe for <?= $e($allergen['person']) ?>: allergic to <?= $e($allergen['allergy']) ?>. Check <?= $e(implode(', ', $allergen['foods'])) ?>.</p>
<?php endforeach ?>
<?php if (!$meal->confirmed): ?>
                <p class="waiting">This recipe needs review again, so its ingredients can't be checked for allergies yet.</p>
<?php endif ?>
<?php if ($meal->gone): ?>
                <p class="gone"><?= $meal->kind === MealPlanner\MealKind::QuickMeal ? 'Retired' : 'No longer in the recipe folder' ?> since it was planned</p>
<?php endif ?>
<?php if ($side !== null): ?>
<?php require __DIR__ . '/side.php' ?>
<?php endif ?>
<?php endif ?>
<?php if ($pinned): ?>
                <p class="pinned">Pinned</p>
<?php endif ?>
<?php require __DIR__ . '/eaten-day.php' ?>
<?php if ($changeable): ?>
<?php $action = $week->path() . "/days/$key" ?>
                <div class="day-actions">
<?php if ($meal !== null): ?>
                    <form method="post" action="<?= $action ?>/pin" class="plan-action">
                        <input type="hidden" name="seen" value="<?= $state ?>">
                        <input type="hidden" name="pinned" value="<?= $pinned ? '0' : '1' ?>">
                        <button class="quiet" id="pin-<?= $key ?>" aria-label="<?= $pinned ? 'Unpin' : 'Pin' ?> <?= $name ?>'s dinner"><?= $pinned ? 'Unpin' : 'Pin' ?></button>
                    </form>
<?php endif ?>
<?php if (!$pinned && !$marked): ?>
                    <form method="post" action="<?= $action ?>/reroll" class="plan-action">
                        <input type="hidden" name="seen" value="<?= $state ?>">
                        <button class="quiet" id="reroll-<?= $key ?>" aria-label="Reroll <?= $name ?>'s dinner">Reroll</button>
                    </form>
<?php endif ?>
                    <a href="<?= $action ?>" aria-label="Change <?= $name ?>'s dinner">Change</a>
                </div>
<?php endif ?>
<?php if (isset($lunches['days'][$key])): ?>
<?php require __DIR__ . '/week-lunch.php' ?>
<?php endif ?>
<?php if (isset($adultLunches['days'][$key])): ?>
<?php require __DIR__ . '/week-adult-lunch.php' ?>
<?php endif ?>
            </li>
<?php endforeach ?>
        </ol>
<?php if ($changeable): ?>
        <script src="/assets/week.js" defer></script>
        <form method="post" action="<?= $week->path() ?>/reroll" class="plan-action reroll-week">
            <input type="hidden" name="seen" value="<?= $weekState ?>">
            <button id="reroll-week">Reroll <?= $isCurrent ? 'unpinned dinners from today' : 'all unpinned dinners' ?></button>
        </form>
<?php endif ?>
<?php if ($lunches['changeable']): ?>
        <form method="post" action="<?= $week->path() ?>/lunches/reroll" class="plan-action reroll-week">
            <input type="hidden" name="seen" value="<?= $lunches['weekState'] ?>">
            <button class="quiet" id="reroll-lunches">Reroll <?= $isCurrent ? 'unpinned lunches from today' : 'all unpinned lunches' ?></button>
        </form>
<?php endif ?>
        <p><a href="/lunch-items">Kids' lunch items</a></p>
        <p class="hint">The app compares ingredients with everyone's allergies, but it can miss something. Always check the labels for allergens.</p>
<?php endif ?>
        </div>
        <p>Weeks start on Monday in the <?= $e(str_replace('_', ' ', $timeZone)) ?> time zone. <a href="/time-zone">Change</a></p>
