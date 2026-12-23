<?php if ($recipe['removed']): ?>
        <p class="status waiting">Removed from Drive</p>
        <p class="hint">The document isn't in the recipe folder any more, so this recipe can't be suggested. Its text, details and ratings are kept. To use it again, put the same document back in the folder and refresh.</p>
<?php elseif ($recipe['reviewed']): ?>
        <p class="status">Reviewed</p>
<?php else: ?>
        <p class="status waiting">Needs review</p>
<?php if ($recipe['changed']): ?>
        <p class="hint">The document changed since this recipe was reviewed. The corrections are kept, but someone needs to check them against the new text before it can be suggested again.</p>
<?php elseif ($recipe['reviewedBefore']): ?>
        <p class="hint">Some ingredients may not be vegetarian. Each needs a swap, or a tick to say it's fine, before this recipe can be suggested again. Still to decide: <?= $e(implode(', ', $recipe['unresolved'])) ?>.</p>
<?php else: ?>
        <p class="hint">Check what the app guessed from the text. A recipe can't be suggested until someone has.</p>
<?php endif ?>
        <form method="get" action="/recipes/<?= $recipe['id'] ?>/review"><button>Review this recipe</button></form>
<?php endif ?>
<?php require __DIR__ . '/recipe-text.php' ?>
<?php if ($hasDetails): ?>
        <h2><?= $recipe['changed'] ? 'Details from before the change' : 'Details' ?></h2>
        <p><?= $recipe['type']->label() ?><?= $recipe['quick'] ? ' · Quick to make' : '' ?></p>
        <ul class="ingredients">
<?php foreach ($toBuy as $ingredient): ?>
            <li><?= $e($ingredient['name']) ?><?php if ($ingredient['amount'] !== null): ?> <span class="amount"><?= $e($ingredient['amount']) ?></span><?php endif ?><?php if ($ingredient['insteadOf'] !== null): ?> <span class="instead">(instead of <?= $e($ingredient['insteadOf']) ?>)</span><?php endif ?></li>
<?php endforeach ?>
        </ul>
<?php if ($recipe['reviewed'] && !$recipe['removed']): ?>
        <form method="get" action="/recipes/<?= $recipe['id'] ?>/review"><button class="quiet">Correct these details</button></form>
<?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/ratings.php' ?>
        <p><a href="/recipes">All recipes</a></p>
