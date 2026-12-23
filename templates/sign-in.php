        <form class="sign-in" method="post" action="/sign-in">
<?php if ($problem !== null): ?>
            <p class="problem" id="problem" role="alert"><?= $e($problem) ?></p>
<?php endif ?>
            <label for="password">Household password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required autofocus<?= $problem !== null ? ' aria-describedby="problem"' : '' ?>>
            <button>Sign in</button>
        </form>
