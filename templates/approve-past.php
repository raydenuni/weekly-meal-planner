        <p class="week-links"><a href="<?= $week->path() ?>">Back to the week</a></p>
        <p>Its meals will count as eaten on the days they were planned. Afterwards you can mark the ones that were skipped or replaced, but the week can't be turned back into a draft, and its plan can't be changed.</p>
        <form method="post" action="<?= $week->path() ?>/approve">
            <input type="hidden" name="seen" value="<?= $seen ?>">
            <input type="hidden" name="lunches_seen" value="<?= $lunchesSeen ?>">
            <input type="hidden" name="adults_seen" value="<?= $adultsSeen ?>">
            <button>Approve <?= $week->label() ?></button>
        </form>
