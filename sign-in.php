<?php
if (!isset($setup, $error)) { http_response_code(404); exit; }
$title = $setup ? 'Buat akun Super Admin' : 'Masuk ke Logbook';
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · Logbook</title>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="account-screen">
    <main class="panel auth-card">
        <a class="brand" href="./"><span class="brand-mark" aria-hidden="true">▤</span><span>Logbook<small>Operasional</small></span></a>
        <h1><?= e($title) ?></h1>
        <?php if ($setup): ?><p>Akun ini mengelola pengguna dan laporan Enterprise IT.</p><?php endif; ?>
        <?php if ($error): ?><p class="message error" role="alert"><?= e($error) ?></p><?php endif; ?>
        <form method="post" action="./" class="account-form">
            <input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
            <input type="hidden" name="action" value="<?= $setup ? 'setup' : 'login' ?>">
            <?php if ($setup): ?><label>Nama lengkap<input name="name" autocomplete="name" maxlength="120" required></label><?php endif; ?>
            <label>Email<input type="email" name="email" autocomplete="username" maxlength="254" required></label>
            <label>Kata sandi<input type="password" name="password" autocomplete="<?= $setup ? 'new-password' : 'current-password' ?>" required></label>
            <button class="primary" type="submit"><?= $setup ? 'Buat akun' : 'Masuk' ?></button>
        </form>
    </main>
</body>
</html>
