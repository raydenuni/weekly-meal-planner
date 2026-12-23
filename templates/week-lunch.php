<?php /* One day's kids' lunch on the week page. It goes inside the day's <li>, so it has no list items of its own. */ ?>
<?php ['parts' => $parts, 'allergens' => $lunchAllergens, 'pinned' => $lunchPinned, 'state' => $lunchState, 'note' => $lunchNote] = $lunches['days'][$key] ?>
                <div class="lunch<?= $lunchAllergens ? ' unsafe-lunch' : '' ?>">
                    <h3>Kids' lunch</h3>
<?php if ($lunchNote !== null): ?>
                    <p class="note"><?= $e($lunchNote) ?></p>
<?php endif ?>
                    <dl>
<?php foreach (MealPlanner\LunchGroup::cases() as $group): ?>
                        <dt><?= $group->short() ?></dt>
<?php if ($parts[$group->value] === null): ?>
                        <dd data-group="<?= $group->value ?>" class="missing">No <?= $group->one() ?></dd>
<?php else: ?>
                        <dd data-group="<?= $group->value ?>"><?= $e($parts[$group->value]['name']) ?></dd>
<?php endif ?>
<?php endforeach ?>
                    </dl>
<?php foreach ($lunchAllergens as $allergen): ?>
                    <p class="problem">May not be safe for <?= $e($allergen['person']) ?>: allergic to <?= $e($allergen['allergy']) ?>. Check <?= $e(implode(', ', $allergen['foods'])) ?>.</p>
<?php endforeach ?>
<?php foreach (array_filter($parts) as $part): ?>
<?php if ($part['retired']): ?>
                    <p class="gone"><?= $e($part['name']) ?>: Retired since it was planned</p>
<?php endif ?>
<?php endforeach ?>
<?php if ($lunchPinned): ?>
                    <p class="lunch-pinned">Pinned</p>
<?php endif ?>
<?php if ($lunches['changeable']): ?>
<?php $lunchAction = $week->path() . "/lunches/$key" ?>
                    <div class="day-actions">
<?php if (array_filter($parts)): ?>
                        <form method="post" action="<?= $lunchAction ?>/pin" class="plan-action">
                            <input type="hidden" name="seen" value="<?= $lunchState ?>">
                            <input type="hidden" name="pinned" value="<?= $lunchPinned ? '0' : '1' ?>">
                            <button class="quiet" id="lunch-pin-<?= $key ?>" aria-label="<?= $lunchPinned ? 'Unpin' : 'Pin' ?> <?= $name ?>'s lunch"><?= $lunchPinned ? 'Unpin' : 'Pin' ?></button>
                        </form>
<?php endif ?>
<?php if (!$lunchPinned): ?>
                        <form method="post" action="<?= $lunchAction ?>/reroll" class="plan-action">
                            <input type="hidden" name="seen" value="<?= $lunchState ?>">
                            <button class="quiet" id="lunch-reroll-<?= $key ?>" aria-label="Reroll <?= $name ?>'s lunch">Reroll</button>
                        </form>
<?php endif ?>
                        <a href="<?= $lunchAction ?>" aria-label="Change <?= $name ?>'s lunch">Change</a>
                    </div>
<?php endif ?>
                </div>
