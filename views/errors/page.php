<?php

declare(strict_types=1);

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#fafafd">
    <title><?= e($title) ?> — Pediacare</title>
    <link rel="icon" type="image/png" href="/assets/images/pediacare-mark.png">
    <link rel="stylesheet" href="/assets/css/app.css?v=21">
</head>
<body class="error-page">
    <main class="error-card" aria-labelledby="error-title">
        <a class="error-brand" href="/login"><img class="brand-logo" src="/assets/images/pediacare-logo.png" width="640" height="191" alt="Pediacare"></a>
        <p class="error-code">Error <?= e($status) ?></p>
        <h1 id="error-title"><?= e($title) ?></h1>
        <p class="error-message"><?= e($message) ?></p>
        <div class="error-actions">
            <a class="button-primary" href="/login">Go to workspace</a>
        </div>
    </main>
</body>
</html>
