        <p class="week-links"><a href="<?= $week->path() ?>#day-<?= $day ?>">Back to the week</a></p>
<?php if ($note !== null): ?>
        <p class="note"><?= $e($note) ?></p>
<?php endif ?>
<?php if (!$people): ?>
        <p>Nobody eats leftovers for lunch. You can change that on a person's page under <a href="/profiles">Profiles</a>.</p>
<?php endif ?>
<?php foreach ($people as $id => ['name' => $person, 'line' => $line, 'isChosen' => $isChosen, 'seen' => $seen, 'options' => $options]): ?>
<?php $action = $week->path() . "/adult-lunches/$day/$id" ?>
        <section id="person-<?= $id ?>">
            <h2><?= $e($person) ?></h2>
<?php $who = 'Now: ' ?>
<?php require __DIR__ . '/leftover-line.php' ?>
<?php if ($isChosen): ?>
            <form method="post" action="<?= $action ?>" class="record-form">
                <input type="hidden" name="seen" value="<?= $seen ?>">
                <button class="quiet" name="what" value="leftovers">Back to leftovers for <?= $e($person) ?> on <?= $dayName ?></button>
            </form>
<?php endif ?>
<?php if ($options): ?>
            <form method="post" action="<?= $action ?>" class="record-form">
                <input type="hidden" name="seen" value="<?= $seen ?>">
                <input type="hidden" name="what" value="meal">
                <label for="meal-<?= $id ?>">A meal from the list</label>
                <div class="field-row">
                    <select id="meal-<?= $id ?>" name="meal" required>
                        <option value="">Choose a meal</option>
<?php foreach ($options as $value => ['name' => $option, 'allergies' => $allergies]): ?>
                        <option value="<?= $value ?>"><?= $e($option) ?><?= $allergies ? ' (check: allergic to ' . $e(implode(', ', $allergies)) . ')' : '' ?></option>
<?php endforeach ?>
                    </select>
                    <button aria-label="Save <?= $e($person) ?>'s meal for <?= $dayName ?>">Save</button>
                </div>
            </form>
<?php endif ?>
            <form method="post" action="<?= $action ?>" class="record-form">
                <input type="hidden" name="seen" value="<?= $seen ?>">
                <input type="hidden" name="what" value="note">
                <label for="note-<?= $id ?>"><?= $options ? 'Or something else, in a few words' : 'Lunch, in a few words' ?></label>
                <div class="field-row">
                    <input id="note-<?= $id ?>" name="note" maxlength="200" required autocomplete="off">
                    <button aria-label="Save <?= $e($person) ?>'s note for <?= $dayName ?>">Save</button>
                </div>
            </form>
        </section>
<?php endforeach ?>
<?php if ($people): ?>
        <p class="hint">The app compares ingredients with everyone's allergies, but it can miss something, and it can't check a note. Always check the labels for allergens.</p>
<?php endif ?>
