        <p>The app needs to know when your week starts. Everyone in the household shares this setting.</p>
<?php if ($now !== null): ?>
        <p>With the saved time zone, it's now <?= $e($now) ?>.</p>
<?php endif ?>
        <form method="post" action="/time-zone">
<?php require __DIR__ . '/problem.php' ?>
            <label for="time-zone">Where do you live?</label>
            <p class="hint" id="time-zone-suggestion" hidden>This is what your phone or computer uses. Check that it's right for home.</p>
            <select id="time-zone" name="time_zone" aria-describedby="time-zone-suggestion" required>
                <option value="">Choose a time zone</option>
<?php $groups = [] ?>
<?php foreach ($zones as $zone) { $groups[str_contains($zone, '/') ? strstr($zone, '/', true) : 'Other'][] = $zone; } ?>
<?php foreach ($groups as $region => $names): ?>
                <optgroup label="<?= $e($region) ?>">
<?php foreach ($names as $zone): ?>
                    <option value="<?= $e($zone) ?>"<?= $zone === $saved ? ' selected' : '' ?>><?= $e(str_replace(['_', '/'], [' ', ' / '], $zone)) ?></option>
<?php endforeach ?>
                </optgroup>
<?php endforeach ?>
            </select>
            <div class="form-actions"><button>Use this time zone</button></div>
        </form>
        <script src="/assets/time-zone.js" defer></script>
