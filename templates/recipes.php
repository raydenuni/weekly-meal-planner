<?php if (!$isConnected): ?>
        <p>Google Drive isn't connected yet, so recipes can't be loaded. The steps are in the setup guide, under "Connecting Google Drive".</p>
<?php else: ?>
<?php if ($problem !== null): ?>
        <div role="alert">
            <p class="problem"><?= $e($problem) ?></p>
            <p>Nothing was removed. The recipes already loaded are still here.</p>
        </div>
<?php endif ?>
        <form method="post" action="/recipes/refresh"><button>Refresh from Google Drive</button></form>
        <p class="hint after"><?= $refreshed === null ? 'The recipes have never been refreshed completely.' : 'Last complete refresh: ' . $e($refreshed) . '.' ?> A big refresh can take half a minute.</p>
<?php endif ?>
<?php if ($unreviewed): ?>
        <h2>Needs review (<?= count($unreviewed) ?>)</h2>
        <p class="hint">These can't be suggested until someone has checked them.</p>
        <ul class="cards">
<?php foreach ($unreviewed as $recipe): ?>
            <li>
                <a href="/recipes/<?= $recipe['id'] ?>"><?= $e($recipe['name']) ?></a>
                <span class="summary waiting"><?= match (true) {
                    $recipe['changed'] => 'Needs review again: the document changed',
                    $recipe['reviewedBefore'] => 'Needs review again: check flagged ingredients',
                    default => 'Needs review',
                } ?></span>
            </li>
<?php endforeach ?>
        </ul>
<?php endif ?>
<?php if ($reviewed): ?>
        <h2>Reviewed (<?= count($reviewed) ?>)</h2>
        <ul class="cards">
<?php foreach ($reviewed as $recipe): ?>
            <li>
                <a href="/recipes/<?= $recipe['id'] ?>"><?= $e($recipe['name']) ?></a>
                <span class="summary"><?= $recipe['type']->label() ?><?= $recipe['quick'] ? ' · Quick to make' : '' ?></span>
            </li>
<?php endforeach ?>
        </ul>
<?php endif ?>
<?php if ($removed): ?>
        <h2>Removed from Drive (<?= count($removed) ?>)</h2>
        <p class="hint">Their documents aren't in the recipe folder any more, so these can't be suggested. Their details and ratings are kept.</p>
        <ul class="cards">
<?php foreach ($removed as $recipe): ?>
            <li>
                <a href="/recipes/<?= $recipe['id'] ?>"><?= $e($recipe['name']) ?></a>
                <span class="summary">Removed from Drive</span>
            </li>
<?php endforeach ?>
        </ul>
<?php endif ?>
<?php if (!$unreviewed && !$reviewed && !$removed && $isConnected): ?>
        <p>No recipes yet. Put each recipe in its own Google Doc, PDF or Word file, directly inside the recipe folder.</p>
<?php endif ?>
