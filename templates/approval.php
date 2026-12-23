<?php $hasNothing = $isNext && $hasNothing && !array_filter($lunches['days'], static fn (array $lunch) => array_filter($lunch['parts'])) ?>
<?php if ($approved): ?>
        <p class="status">Approved</p>
        <p class="list-link"><a href="<?= $week->path() ?>/shopping-list">Shopping list</a></p>
<?php else: ?>
        <div class="approval">
            <p><strong><?= $isNext || $isCurrent ? 'Draft: not approved yet.' : 'Draft: never approved, so nothing in it counts as eaten.' ?></strong></p>
<?php if ($emptyDays && !$hasNothing): ?>
            <p><?= $emptyDays === 1 ? '1 day has' : "$emptyDays days have" ?> no dinner. You can still approve: nothing counts as eaten on <?= $emptyDays === 1 ? 'that day' : 'those days' ?>, and the app won't fill <?= $emptyDays === 1 ? 'it' : 'them' ?> later.</p>
<?php endif ?>
<?php if ($lunches['incomplete']): ?>
            <p><?= $lunches['incomplete'] === 1 ? '1 lunch has' : "{$lunches['incomplete']} lunches have" ?> a part missing. You can still approve, and the app won't fill <?= $lunches['incomplete'] === 1 ? 'it' : 'them' ?> later.</p>
<?php endif ?>
<?php if ($hasNothing): ?>
            <p>You can approve it once it has some meals in it.</p>
<?php elseif ($isNext || $isCurrent): ?>
            <form method="post" action="<?= $week->path() ?>/approve">
                <input type="hidden" name="seen" value="<?= $weekState ?>">
                <input type="hidden" name="lunches_seen" value="<?= $lunches['weekState'] ?>">
                <input type="hidden" name="adults_seen" value="<?= $adultLunches['weekState'] ?>">
                <button><?= $isNext ? "Approve next week's plan" : "Approve this week's plan" ?></button>
            </form>
<?php else: ?>
            <p><a href="<?= $week->path() ?>/approve">Approve this past week</a></p>
<?php endif ?>
        </div>
<?php endif ?>
