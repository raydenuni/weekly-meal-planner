        <p class="week-links"><a href="<?= $week->path() ?>#day-<?= $day ?>">Back to the week</a></p>
        <p>Planned: <?php if ($marked !== null): ?><?= strtolower($marked) ?><?php elseif ($meal === null): ?>no dinner<?php else: ?><?= $e($meal->name) ?><?php if ($side !== null): ?> with <?= $e($side->name) ?><?php endif ?><?php endif ?></p>
<?php if ($record === null): ?>
<?php if ($meal !== null): ?>
        <p class="hint">Nothing to do if that's what you ate.</p>
<?php endif ?>
<?php else: ?>
        <p class="eaten"><?= $record->isSkip() ? 'Skipped: not eaten' : 'Ate instead: ' . $e($record->meal->name ?? $record->note) ?></p>
<?php endif ?>
<?php $action = $week->path() . "/days/$day/eaten" ?>
<?php if ($record !== null): ?>
        <form method="post" action="<?= $action ?>" class="record-form">
            <input type="hidden" name="seen" value="<?= $seen ?>">
            <button class="quiet" name="what" value="planned">Undo for <?= $dayName ?></button>
        </form>
<?php endif ?>
<?php if ($meal !== null && !$record?->isSkip()): ?>
        <form method="post" action="<?= $action ?>" class="record-form">
            <input type="hidden" name="seen" value="<?= $seen ?>">
            <button class="quiet" name="what" value="skipped"><?= $dayName ?>'s dinner was skipped</button>
        </form>
<?php endif ?>

        <h2>Ate something else?</h2>
<?php if ($choices): ?>
        <form method="post" action="<?= $action ?>" class="record-form">
            <input type="hidden" name="seen" value="<?= $seen ?>">
            <input type="hidden" name="what" value="meal">
            <label for="meal">A meal from the list</label>
            <div class="field-row">
                <select id="meal" name="meal" required>
                    <option value="">Choose a meal</option>
<?php foreach ($choices as $choice): ?>
                    <option value="<?= $choice->key() ?>"><?= $e($choice->name) ?></option>
<?php endforeach ?>
                </select>
                <button aria-label="Save the meal eaten on <?= $dayName ?>">Save</button>
            </div>
        </form>
<?php endif ?>
        <form method="post" action="<?= $action ?>" class="record-form">
            <input type="hidden" name="seen" value="<?= $seen ?>">
            <input type="hidden" name="what" value="note">
            <label for="note"><?= $choices ? 'Or something else, in a few words' : 'What you ate, in a few words' ?></label>
            <div class="field-row">
                <input id="note" name="note" maxlength="200" required autocomplete="off">
                <button aria-label="Save the note for <?= $dayName ?>">Save</button>
            </div>
        </form>
