        <p><a href="<?= $e($link) ?>" rel="noreferrer">Open the original in Google Docs</a></p>
<?php if ($recipe['text'] === ''): ?>
        <p>This document is empty.</p>
<?php else: ?>
        <div class="recipe-text"><?= $e($recipe['text']) ?></div>
<?php endif ?>
