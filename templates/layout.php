<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="color-scheme" content="light dark">
    <title><?= $e($title) ?></title>
    <link rel="icon" href="data:,">
    <link rel="stylesheet" href="/assets/app.css">
</head>
<body>
<?php if ($signedIn ?? true): ?>
    <nav>
        <a href="/">Home</a>
        <a href="/recipes">Recipes</a>
        <a href="/profiles">Profiles</a>
        <a href="/quick-meals">Quick meals</a>
    </nav>
<?php endif ?>
    <main>
        <h1><?= $e($title) ?></h1>
<?= $content ?>
    </main>
<?php if ($signedIn ?? true): ?>
    <footer>
        <form method="post" action="/sign-out"><button class="quiet">Sign out</button></form>
    </footer>
<?php endif ?>
</body>
</html>
