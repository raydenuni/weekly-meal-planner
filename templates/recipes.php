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
<?php if ($recipes): ?>
        <ul class="cards">
<?php foreach ($recipes as $recipe): ?>
            <li><a href="/recipes/<?= $recipe['id'] ?>"><?= $e($recipe['name']) ?></a></li>
<?php endforeach ?>
        </ul>
<?php elseif ($isConnected): ?>
        <p>No recipes yet. Put each recipe in its own Google Doc, directly inside the recipe folder.</p>
<?php endif ?>
