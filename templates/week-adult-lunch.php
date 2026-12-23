<?php /* One day's leftover lunches on the week page, inside the day's <li>, so it has no list items of its own. */ ?>
<?php ['lines' => $lines, 'dinnerToo' => $dinnerToo] = $adultLunches['days'][$key] ?>
<?php $people = implode(' and ', array_merge(...array_column($lines, 'names'))) ?>
<?php $toChoose = (bool) array_filter($lines, static fn (array $line) => !$line['chosen'] && $line['meal'] === null) ?>
                <div class="leftover-lunch<?= array_filter(array_column($lines, 'allergens')) ? ' unsafe-lunch' : '' ?>">
                    <header class="leftover-heading">
                        <h3>Leftover lunch</h3>
<?php if ($adultLunches['changeable']): ?>
                        <a href="<?= $week->path() ?>/adult-lunches/<?= $key ?>" aria-label="<?= $toChoose ? 'Choose' : 'Change' ?> lunch on <?= $name ?> for <?= $e($people) ?>"><?= $toChoose ? 'Choose lunch' : 'Change' ?></a>
<?php endif ?>
                    </header>
<?php foreach ($lines as $line): ?>
<?php $who = $e(implode(' and ', $line['names'])) . ': ' ?>
<?php require __DIR__ . '/leftover-line.php' ?>
<?php endforeach ?>
<?php if ($dinnerToo): ?>
                    <p class="hint">Dinner is the same leftovers, so check there's enough.</p>
<?php endif ?>
                </div>
