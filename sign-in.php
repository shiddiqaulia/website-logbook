<?php
if (!isset($setup, $error)) { http_response_code(404); exit; }
$title = $setup ? 'Buat akun Super Admin' : 'Masuk';
?>
<!doctype html>
<html lang="id">
<head>
        <link rel="icon" type="image/png" href="favicon.png">
<meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · Logbook</title>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
    <script src="sign-in.js?v=<?= filemtime(__DIR__ . '/sign-in.js') ?>" defer></script>
<link rel="stylesheet" href="dashboard.css?v=<?= filemtime(__DIR__.'/dashboard.css') ?>">
</head>
<body class="account-screen">
    <main class="auth-layout">
        <a class="brand" href="./"><span class="brand-mark" aria-hidden="true"></span>Logbook</a>
        <section class="panel auth-card" aria-labelledby="auth-title">
            <h1 id="auth-title"><?= e($title) ?></h1>
            <?php if (!$setup): ?><p class="auth-subtitle">Masuk ke akun Logbook Anda.</p><?php endif; ?>
            <?php if ($error): ?><p class="message error" role="alert"><?= e($error) ?></p><?php endif; ?>
            <form method="post" action="./" class="account-form">
                <input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
                <input type="hidden" name="action" value="<?= $setup ? 'setup' : 'login' ?>">
                <?php if ($setup): ?><label>Nama lengkap<input name="name" autocomplete="name" maxlength="120" required></label><?php endif; ?>
                <div class="auth-field">
                    <label for="auth-email">Email</label>
                    <div class="auth-input">
                        <span class="auth-icon auth-envelope" aria-hidden="true"></span>
                        <input id="auth-email" type="email" name="email" placeholder="Email" autocomplete="username" maxlength="254" required>
                    </div>
                </div>
                <div class="auth-field">
                    <label for="auth-password">Kata Sandi</label>
                    <div class="auth-input">
                        <span class="auth-icon auth-lock" aria-hidden="true"></span>
                        <input id="auth-password" type="password" name="password" placeholder="Kata sandi" autocomplete="<?= $setup ? 'new-password' : 'current-password' ?>" required>
                        <button class="password-toggle" type="button" aria-controls="auth-password" aria-label="Tampilkan kata sandi" hidden><span class="eye-mark" aria-hidden="true"></span></button>
                    </div>
                </div>
                <button class="primary" type="submit"><?= $setup ? 'Buat akun' : 'Masuk' ?></button>
            </form>
        </section>
    </main>
</body>
</html>
