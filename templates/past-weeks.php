        <p class="week-links"><a href="/">Next week</a></p>
<?php if (!$weeks): ?>
        <p>There are no past weeks yet.</p>
<?php else: ?>
        <ul class="cards">
<?php foreach ($weeks as ['week' => $week, 'approved' => $approved]): ?>
            <li>
                <a href="<?= $week->path() ?>"><?= $week->label() ?> <?= $week->monday->format('Y') ?></a>
                <span class="summary"><?= $approved ? 'Approved' : 'Never approved' ?></span>
            </li>
<?php endforeach ?>
        </ul>
<?php endif ?>
