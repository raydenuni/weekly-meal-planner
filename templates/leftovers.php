<?php if ($leftovers['meal'] === null): ?>
                <p class="no-leftovers">Nothing is being cooked on <?= $leftovers['from'] ?>: <?= $e($leftovers['why']) ?>.</p>
<?php else: ?>
                <p class="leftovers"><a href="<?= $leftovers['meal']->path() ?>"><?= $e($leftovers['meal']->name) ?></a><?php if ($leftovers['side'] !== null): ?> with <a href="<?= $leftovers['side']->path() ?>"><?= $e($leftovers['side']->name) ?></a><?php endif ?> again, from <?= $leftovers['from'] ?></p>
<?php foreach ($leftovers['allergens'] as $allergen): ?>
                <p class="problem">May not be safe for <?= $e($allergen['person']) ?>: allergic to <?= $e($allergen['allergy']) ?>. Check <?= $e(implode(', ', $allergen['foods'])) ?>.</p>
<?php endforeach ?>
<?php endif ?>
