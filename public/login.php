<?php
require __DIR__ . '/../app/bootstrap.php';

if (current_user()) {
    redirect('dashboard.php');
}

$login = '';
$error = null;

if (is_post()) {
    verify_csrf();
    $login = trim($_POST['login'] ?? '');
    if (attempt_login($login, $_POST['password'] ?? '')) {
        redirect('dashboard.php');
    }
    $error = 'Incorrect username or password.';
}

$flash = take_flash();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · NetTrack</title>
    <link rel="icon" href="assets/img/logo.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<main class="auth">
    <div class="auth-form">
        <div class="brand">
            <span class="brand-logo"><?= logo_svg() ?></span>
            <strong>NetTrack</strong>
        </div>

        <h1>Welcome!</h1>
        <p class="lead">Sign in to manage your network devices.</p>

        <?php if ($error): ?>
            <div class="alert" role="alert"><?= icon('alert') ?><?= e($error) ?></div>
        <?php elseif ($flash): ?>
            <div class="alert alert-info" role="status"><?= icon('check') ?><?= e($flash['message']) ?></div>
        <?php endif; ?>

        <form method="post" novalidate>
            <?= csrf_field() ?>
            <div class="field">
                <label for="login">Username or email</label>
                <input id="login" name="login" value="<?= e($login) ?>" autocomplete="username" required autofocus>
            </div>
            <div class="field">
                <label for="password">Password</label>
                <div class="password-field">
                    <input id="password" name="password" type="password" autocomplete="current-password" required>
                    <button class="icon-btn" type="button" data-toggle-password aria-label="Show password"><?= icon('eye') ?></button>
                </div>
            </div>
            <button class="btn btn-primary btn-block" type="submit">Sign In</button>
        </form>
    </div>

    <section class="auth-panel" aria-hidden="true">
        <p class="eyebrow">One place for your</p>
        <h2>NETWORK OVERVIEW</h2>
        <p>Keep device records clear, organized, and easy to find.</p>
        <?= network_art('dark') ?>
    </section>
</main>
<script src="assets/js/app.js"></script>
</body>
</html>
