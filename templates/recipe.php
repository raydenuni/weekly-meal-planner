<?php if ($recipe['reviewed']): ?>
        <p class="status">Reviewed</p>
<?php else: ?>
        <p class="status waiting">Needs review</p>
<?php if ($recipe['reviewedBefore']): ?>
        <p class="hint">Some ingredients may not be vegetarian. Each needs a swap, or a tick to say it's fine, before this recipe can be suggested again. Still to decide: <?= $e(implode(', ', $recipe['unresolved'])) ?>.</p>
<?php else: ?>
        <p class="hint">Check what the app guessed from the text. A recipe can't be suggested until someone has.</p>
<?php endif ?>
        <form method="get" action="/recipes/<?= $recipe['id'] ?>/review"><button>Review this recipe</button></form>
<?php endif ?>
<?php require __DIR__ . '/recipe-text.php' ?>
<?php if ($recipe['reviewed']): ?>
        <h2>Details</h2>
        <p><?= $recipe['type']->label() ?><?= $recipe['quick'] ? ' · Quick to make' : '' ?></p>
        <ul class="ingredients">
<?php foreach ($toBuy as $ingredient): ?>
            <li><?= $e($ingredient['name']) ?><?php if ($ingredient['amount'] !== null): ?> <span class="amount"><?= $e($ingredient['amount']) ?></span><?php endif ?><?php if ($ingredient['insteadOf'] !== null): ?> <span class="instead">(instead of <?= $e($ingredient['insteadOf']) ?>)</span><?php endif ?></li>
<?php endforeach ?>
        </ul>
        <form method="get" action="/recipes/<?= $recipe['id'] ?>/review"><button class="quiet">Correct these details</button></form>
<?php endif ?>
<?php require __DIR__ . '/ratings.php' ?>
        <p><a href="/recipes">All recipes</a></p>
