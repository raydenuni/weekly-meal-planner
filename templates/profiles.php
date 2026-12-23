<?php if ($profiles): ?>
        <ul class="cards">
<?php foreach ($profiles as $profile): ?>
            <li>
                <a href="/profiles/<?= $profile['id'] ?>"><?= $e($profile['name']) ?></a>
<?php if ($profile['foods']['allergy']): ?>
                <span class="allergies">Allergies: <?= $e(implode(', ', $profile['foods']['allergy'])) ?></span>
<?php endif ?>
            </li>
<?php endforeach ?>
        </ul>
<?php else: ?>
        <p>Add everyone who eats with you, kids included.</p>
<?php endif ?>
        <h2>Add a profile</h2>
        <form method="post" action="/profiles">
<?php require __DIR__ . '/problem.php' ?>
            <label for="name">First name or nickname</label>
            <div class="field-row">
                <input id="name" name="name" value="<?= $e($name) ?>" maxlength="50" autocomplete="off" required>
                <button>Add</button>
            </div>
        </form>
