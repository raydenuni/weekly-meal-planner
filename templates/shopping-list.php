        <p class="week-dates"><?= $e($week->label()) ?><?= $over ? " {$week->monday->format('Y')}" : '' ?></p>
        <p class="week-links"><a href="<?= $week->path() ?>">Week plan</a></p>
<?php if (!$approved): ?>
<?php if ($over): ?>
        <p>There's no shopping list, because this plan was never approved.</p>
<?php else: ?>
        <p>There's no shopping list yet, because this plan is still a draft. <a href="<?= $week->path() ?>#plan">Approve the plan</a> to get the list.</p>
<?php endif ?>
<?php else: ?>
<?php $path = $week->path() . '/shopping-list' ?>
<?php if ($outdated): ?>
        <p class="waiting">These ingredients may be out of date, because the recipe needs review again:
<?php $n = 0 ?>
<?php foreach ($outdated as $recipePath => $name): ?>
            <?= $n++ ? ', ' : '' ?><a href="<?= $recipePath ?>"><?= $e($name) ?></a>
<?php endforeach ?>
        </p>
<?php endif ?>
<?php if ($recorded): ?>
        <p class="hint">The list is for what was planned. Recording a dinner as skipped, or as something else, doesn't change this list.</p>
<?php endif ?>
<?php if (!$over && $items): ?>
        <p class="hint">Untick what you have already. It stays here, but isn't copied.</p>
<?php endif ?>
        <div id="list">
<?php if (!$items): ?>
        <p>Nothing to buy for this week's plan.</p>
<?php else: ?>
        <ul class="shopping">
<?php foreach ($items as $item): ?>
            <li class="item<?= $item['ticked'] ? '' : ' unticked' ?>" id="item-<?= $item['key'] ?>">
<?php if ($over): ?>
                <p class="item-name"><?= $e($item['name']) ?></p>
<?php else: ?>
                <form method="post" action="<?= $path ?>/tick" class="tick-form">
                    <input type="hidden" name="item" value="<?= $item['key'] ?>">
                    <input type="hidden" name="ticked" value="<?= $item['ticked'] ? '0' : '1' ?>">
                    <button class="tick-button" id="tick-<?= $item['key'] ?>" role="checkbox" aria-checked="<?= $item['ticked'] ? 'true' : 'false' ?>"><span class="box" aria-hidden="true"></span><span class="item-name"><?= $e($item['name']) ?></span></button>
                </form>
<?php endif ?>
<?php if (!$item['ticked']): ?>
                <p class="have">Have it already, so it isn't copied</p>
<?php endif ?>
<?php if ($item['amounts'] !== ''): ?>
                <p class="item-amounts"><?= $e($item['amounts']) ?></p>
<?php endif ?>
                <ul class="item-uses">
<?php foreach ($item['uses'] as $use): ?>
                    <li><?= $e($use['when']) ?>: <a href="<?= $use['path'] ?>"><?= $e($use['what']) ?></a><?php if ($use['insteadOf'] !== null): ?> (instead of <?= $e($use['insteadOf']) ?>)<?php endif ?><?php if ($use['outdated']): ?> <span class="waiting">(needs review, may be out of date)</span><?php endif ?></li>
<?php endforeach ?>
                </ul>
            </li>
<?php endforeach ?>
        </ul>
<?php endif ?>
<?php if (!$over || $extras): ?>
        <h2 id="extras">Extras</h2>
<?php if ($note !== null): ?>
        <p class="note"><?= $e($note) ?></p>
<?php endif ?>
<?php if ($extras): ?>
        <ul class="extras">
<?php foreach ($extras as $extra): ?>
            <li class="extra" id="extra-<?= $extra['id'] ?>">
                <p class="extra-line"><span class="item-name"><?= $e($extra['name']) ?></span> <?php if ($extra['amount'] !== null): ?><span class="extra-amount"><?= $e($extra['amount']) ?></span><?php endif ?></p>
<?php if ($extra['same'] !== null): ?>
                <p class="same"><?= $e($extra['same']['name']) ?> <?= $extra['same']['ticked'] ? 'is on the list above too' : 'is unticked above, but this extra is still copied' ?>.</p>
<?php endif ?>
<?php if (!$over): ?>
                <a href="<?= $path ?>/extras/<?= $extra['id'] ?>" aria-label="Change <?= $e($extra['name']) ?>">Change</a>
<?php endif ?>
            </li>
<?php endforeach ?>
        </ul>
<?php endif ?>
<?php endif ?>
        </div>
<?php if (!$over): ?>
        <form method="post" action="<?= $path ?>/extras" class="add-extra">
<?php if ($problem !== null): ?>
            <p class="problem" id="extra-problem"><?= $e($problem) ?></p>
<?php endif ?>
            <label for="extra-name">Extra item</label>
            <input type="text" id="extra-name" name="name" value="<?= $e($typed['name']) ?>" maxlength="<?= MealPlanner\ShoppingEdits::MAX_LENGTH ?>" required<?= $problem === null ? '' : ' autofocus aria-describedby="extra-problem"' ?>>
            <label for="extra-amount" class="after-field">Amount (optional)</label>
            <input type="text" id="extra-amount" name="amount" value="<?= $e($typed['amount']) ?>" maxlength="<?= MealPlanner\ShoppingEdits::MAX_LENGTH ?>">
            <button class="after-field">Add to the list</button>
        </form>
<?php endif ?>
<?php if ($items || $extras || !$over): ?>
        <script src="/assets/shopping.js" defer></script>
        <h2>Copy the list</h2>
        <button id="copy" hidden>Copy the list</button>
        <p id="copy-message" role="status"></p>
        <details id="copy-box" open>
            <summary>The list as text</summary>
            <label for="copy-text">Select all of this and copy it, then paste it into AnyList.</label>
            <textarea id="copy-text" readonly wrap="off" rows="<?= max(3, min(count($items) + count($extras) + 1, 12)) ?>"><?= $e(implode("\n", $copy)) ?></textarea>
        </details>
<?php endif ?>
<?php endif ?>
