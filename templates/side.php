                <p class="side">With <a href="<?= $side['meal']->path() ?>"><?= $e($side['meal']->name) ?></a></p>
<?php foreach ($side['allergens'] as $allergen): ?>
                <p class="problem">May not be safe for <?= $e($allergen['person']) ?>: allergic to <?= $e($allergen['allergy']) ?>. Check <?= $e(implode(', ', $allergen['foods'])) ?>.</p>
<?php endforeach ?>
<?php if ($side['meal']->gone): ?>
                <p class="gone">The side is no longer in the recipe folder.</p>
<?php elseif (!$side['meal']->confirmed): ?>
                <p class="waiting">The side needs review again, so its ingredients can't be checked for allergies yet.</p>
<?php endif ?>
