<?php if ($active): ?>
        <ul class="cards">
<?php foreach ($active as $meal): ?>
            <li>
                <a href="/quick-meals/<?= $meal['id'] ?>"><?= $e($meal['name']) ?></a>
<?php if ($meal['ingredients']): ?>
                <span class="summary"><?= $e(implode(', ', array_column($meal['ingredients'], 'name'))) ?></span>
<?php endif ?>
            </li>
<?php endforeach ?>
        </ul>
<?php elseif (!$retired): ?>
        <p>Add meals you can make without a recipe, such as tacos or frozen pizza, with what needs buying.</p>
<?php endif ?>
        <form method="get" action="/quick-meals/new"><button>Add a quick meal</button></form>
        <p>Kids' lunches are built from their own list: <a href="/lunch-items">Lunch items</a></p>
<?php if ($retired): ?>
        <h2>Retired</h2>
        <p class="hint">These aren't suggested. Their ingredients are kept, so you can bring one back.</p>
        <ul class="cards">
<?php foreach ($retired as $meal): ?>
            <li>
                <a href="/quick-meals/<?= $meal['id'] ?>"><?= $e($meal['name']) ?></a>
                <form method="post" action="/quick-meals/<?= $meal['id'] ?>/restore"><button class="quiet">Bring back</button></form>
            </li>
<?php endforeach ?>
        </ul>
<?php endif ?>
