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
        <section id="lunch">
            <h2>Weekday lunch</h2>
            <form method="post" action="/profiles/<?= $profile['id'] ?>/leftover-lunches">
                <label class="tick"><input type="checkbox" name="eats" value="1"<?= $profile['eats_leftovers'] ? ' checked' : '' ?>> Eats leftovers for lunch</label>
                <p class="hint">For adults. The week plan shows the night before's dinner as their lunch, Monday to Friday.</p>
                <button aria-label="Save <?= $e($profile['name']) ?>'s weekday lunch">Save</button>
            </form>
        </section>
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
