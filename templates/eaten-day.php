<?php if (isset($records[$key])): ?>
<?php $record = $records[$key] ?>
<?php if ($record->isSkip()): ?>
                <p class="eaten">Skipped: not eaten</p>
<?php elseif ($record->meal !== null): ?>
                <p class="eaten">Ate instead: <a href="<?= $record->meal->path() ?>"><?= $e($record->meal->name) ?></a></p>
<?php else: ?>
                <p class="eaten">Ate instead: <?= $e($record->note) ?></p>
<?php endif ?>
<?php endif ?>
<?php if ($key <= $recordUntil): ?>
                <p class="record"><a href="<?= $week->path() ?>/days/<?= $key ?>/eaten" aria-label="Record what we ate on <?= $name ?>">What we ate</a></p>
<?php endif ?>
