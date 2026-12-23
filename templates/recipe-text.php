        <p><a href="<?= $e($link) ?>" rel="noreferrer">Open the original in Google Drive</a></p>
<?php if ($recipe['text'] === ''): ?>
        <p><?= $recipe['file_type'] === MealPlanner\FileType::GoogleDoc->value ? 'This document is empty.' : "The app couldn't find any text in this file. It may be a scan or a photo. You can still use the recipe: open the original and add its ingredients in the review." ?></p>
<?php else: ?>
        <div class="recipe-text"><?= $e($recipe['text']) ?></div>
<?php endif ?>
