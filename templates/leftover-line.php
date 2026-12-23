<?php /* What one or more people eat for a leftover lunch. $line comes from AdultLunchPages, and $who is put before it. */ ?>
<?php if ($line['chosen']): ?>
                    <p><?= $who ?><?php if ($line['meal'] !== null): ?><a href="<?= $line['meal']->path() ?>"><?= $e($line['meal']->name) ?></a><?php else: ?><?= $e($line['note']) ?><?php endif ?> (chosen)</p>
<?php elseif ($line['meal'] === null): ?>
                    <p class="no-leftovers"><?= $who ?>no cooked dinner on <?= $line['from'] ?>: <?= $e($line['why']) ?>.</p>
<?php else: ?>
                    <p><?= $who ?><a href="<?= $line['meal']->path() ?>"><?= $e($line['meal']->name) ?></a><?php if ($line['side'] !== null): ?> with <a href="<?= $line['side']->path() ?>"><?= $e($line['side']->name) ?></a><?php endif ?> again, from <?= $line['from'] ?></p>
<?php endif ?>
<?php foreach ($line['allergens'] as $allergen): ?>
                    <p class="problem">May not be safe for <?= $e($allergen['person']) ?>: allergic to <?= $e($allergen['allergy']) ?>. Check <?= $e(implode(', ', $allergen['foods'])) ?>.</p>
<?php endforeach ?>
<?php foreach (array_filter([$line['meal'], $line['side']]) as $eaten): ?>
<?php if (!$eaten->confirmed): ?>
                    <p class="waiting"><?= $e($eaten->name) ?> needs review again, so its ingredients can't be checked for allergies yet.</p>
<?php endif ?>
<?php if ($line['chosen'] && $eaten->gone): ?>
                    <p class="gone"><?= $eaten->kind === MealPlanner\MealKind::QuickMeal ? 'Retired' : 'No longer in the recipe folder' ?> since it was chosen</p>
<?php endif ?>
<?php endforeach ?>
