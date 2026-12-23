        <p>Each kids' lunch has one item from each group.</p>
<?php foreach (MealPlanner\LunchGroup::cases() as $group): ?>
        <section id="<?= $group->value ?>">
            <h2><?= $group->heading() ?></h2>
<?php if ($groups[$group->value]): ?>
            <ul class="cards">
<?php foreach ($groups[$group->value] as $item): ?>
                <li>
                    <a href="/lunch-items/<?= $item['id'] ?>"><?= $e($item['name']) ?></a>
<?php if ($item['ingredients']): ?>
                    <span class="summary"><?= $e(implode(', ', array_column($item['ingredients'], 'name'))) ?></span>
<?php endif ?>
                </li>
<?php endforeach ?>
            </ul>
<?php else: ?>
            <p>No <?= $group->many() ?> yet.</p>
<?php endif ?>
            <form method="get" action="/lunch-items/new">
                <button class="quiet" name="group" value="<?= $group->value ?>">Add a <?= $group->one() ?></button>
            </form>
        </section>
<?php endforeach ?>
<?php if ($retired): ?>
        <h2>Retired</h2>
        <p class="hint">These aren't suggested. You can bring one back.</p>
        <ul class="cards">
<?php foreach ($retired as $item): ?>
            <li>
                <a href="/lunch-items/<?= $item['id'] ?>"><?= $e($item['name']) ?></a>
                <form method="post" action="/lunch-items/<?= $item['id'] ?>/restore"><button class="quiet">Bring back</button></form>
            </li>
<?php endforeach ?>
        </ul>
<?php endif ?>
        <p><a href="/">Back to the week</a></p>
