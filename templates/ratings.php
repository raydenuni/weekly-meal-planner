<?php // Everyone's rating of one meal. Needs $ratings from Ratings::forMeal() and $mealPath, the meal's own address. ?>
        <h2>Ratings</h2>
<?php if (!$ratings): ?>
        <p><a href="/profiles">Add a profile</a> for each household member to rate meals.</p>
<?php else: ?>
        <script src="/assets/ratings.js" defer></script>
<?php foreach ($ratings as $person): ?>
<?php $id = "rating-{$person['profileId']}"; $current = $person['rating'] ?>
        <form method="post" action="<?= $e($mealPath) ?>/ratings" class="rating<?= $current ? '' : ' unrated' ?>" id="<?= $id ?>">
            <input type="hidden" name="profile" value="<?= $person['profileId'] ?>">
            <fieldset aria-describedby="<?= $id ?>-state">
                <legend><?= $e($person['name']) ?></legend>
                <p class="rating-state" id="<?= $id ?>-state"><?= $current ? 'Rated ' . strtolower($current->label()) : 'Not rated' ?></p>
                <button class="quiet rating-clear" name="rating" value="none"<?= $current ? '' : ' hidden' ?>>Clear</button>
                <div class="rating-choices">
<?php foreach (MealPlanner\Rating::cases() as $choice): ?>
                    <button class="quiet" name="rating" value="<?= $choice->value ?>" aria-pressed="<?= $choice === $current ? 'true' : 'false' ?>">
                        <span class="symbol" aria-hidden="true"><?= $choice->symbol() ?></span>
                        <span class="choice"><?= $choice->label() ?></span>
                    </button>
<?php endforeach ?>
                </div>
                <p class="rating-message" role="status"></p>
            </fieldset>
        </form>
<?php endforeach ?>
<?php endif ?>
