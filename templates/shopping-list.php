        <p class="week-dates"><?= $e($week->label()) ?><?= $over ? " {$week->monday->format('Y')}" : '' ?></p>
        <p class="week-links"><a href="<?= $week->path() ?>">Week plan</a></p>
<?php if (!$approved): ?>
<?php if ($over): ?>
        <p>There's no shopping list, because this plan was never approved.</p>
<?php else: ?>
        <p>There's no shopping list yet, because this plan is still a draft. <a href="<?= $week->path() ?>#plan">Approve the plan</a> to get the list.</p>
<?php endif ?>
<?php else: ?>
<?php if ($outdated): ?>
        <p class="waiting">These ingredients may be out of date, because the recipe needs review again:
<?php $n = 0 ?>
<?php foreach ($outdated as $path => $name): ?>
            <?= $n++ ? ', ' : '' ?><a href="<?= $path ?>"><?= $e($name) ?></a>
<?php endforeach ?>
        </p>
<?php endif ?>
<?php if ($recorded): ?>
        <p class="hint">The list is for what was planned. Recording a dinner as skipped, or as something else, doesn't change this list.</p>
<?php endif ?>
<?php if (!$items): ?>
        <p>Nothing to buy for this week's plan.</p>
<?php else: ?>
        <ul class="shopping">
<?php foreach ($items as $item): ?>
            <li class="item" id="item-<?= $item['key'] ?>">
                <p class="item-name"><?= $e($item['name']) ?></p>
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
        <script src="/assets/shopping.js" defer></script>
        <h2>Copy the list</h2>
        <button id="copy" hidden>Copy the list</button>
        <p id="copy-message" role="status"></p>
        <details id="copy-box" open>
            <summary>The list as text</summary>
            <label for="copy-text">Select all of this and copy it, then paste it into AnyList.</label>
            <textarea id="copy-text" readonly wrap="off" rows="<?= min(count($items) + 1, 12) ?>"><?= $e(implode("\n", array_column($items, 'line'))) ?></textarea>
        </details>
<?php endif ?>
<?php endif ?>
