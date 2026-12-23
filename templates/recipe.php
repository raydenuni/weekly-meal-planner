        <p><a href="<?= $e($link) ?>" rel="noreferrer">Open the original in Google Docs</a></p>
<?php if ($text === ''): ?>
        <p>This document is empty.</p>
<?php else: ?>
        <div class="recipe-text"><?= $e($text) ?></div>
<?php endif ?>
<?php require __DIR__ . '/ratings.php' ?>
        <p><a href="/recipes">All recipes</a></p>
