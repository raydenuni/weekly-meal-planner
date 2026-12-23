<?php
$sections = [
    'allergy' => ['Allergies', 'Suggestions will never include these.'],
    'like' => ['Likes', 'Suggestions will favour these.'],
    'dislike' => ['Dislikes', 'Suggestions will include these less often.'],
];
foreach ($sections as $kind => [$heading, $hint]):
    $problem = $problems[$kind] ?? null;
?>
        <section id="<?= $kind ?>">
            <h2><?= $heading ?></h2>
            <p class="hint"><?= $hint ?></p>
<?php if ($profile['foods'][$kind]): ?>
            <ul class="chips">
<?php foreach ($profile['foods'][$kind] as $foodId => $ingredient): ?>
                <li><?= $e($ingredient) ?>
                    <form method="post" action="/profiles/<?= $profile['id'] ?>/preferences/<?= $foodId ?>/remove"><button aria-label="Remove <?= $e($ingredient) ?>">×</button></form>
                </li>
<?php endforeach ?>
            </ul>
<?php endif ?>
            <form method="post" action="/profiles/<?= $profile['id'] ?>/preferences">
<?php require __DIR__ . '/problem.php' ?>
                <input type="hidden" name="kind" value="<?= $kind ?>">
                <label for="<?= $kind ?>-ingredients">Add ingredients, separated by commas</label>
                <div class="field-row">
                    <input id="<?= $kind ?>-ingredients" name="ingredients" value="<?= $e($entered[$kind] ?? '') ?>" autocomplete="off" autocapitalize="none" required>
                    <button>Add</button>
                </div>
            </form>
        </section>
<?php endforeach ?>
        <h2>Name</h2>
        <form method="post" action="/profiles/<?= $profile['id'] ?>">
<?php $problem = $problems['name'] ?? null; require __DIR__ . '/problem.php' ?>
            <label for="name">First name or nickname</label>
            <div class="field-row">
                <input id="name" name="name" value="<?= $e($entered['name'] ?? $profile['name']) ?>" maxlength="50" autocomplete="off" required>
                <button>Save</button>
            </div>
        </form>
        <p><a href="/profiles/<?= $profile['id'] ?>/remove">Remove this profile</a></p>
