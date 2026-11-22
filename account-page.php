<?php
if (!isset($user, $base)) { http_response_code(404); exit; }
$manage = $tab === 'users';
$error = '';
if ($manage && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!validToken()) { http_response_code(403); throw new InvalidArgumentException('Sesi berakhir. Muat ulang halaman.'); }
        $unit = postString('unit');
        if ($unit !== '' && !isset(UNITS[$unit])) throw new InvalidArgumentException('Unit tidak valid.');
        $unit = $unit === '' ? null : $unit;
        if ($action === 'create-user') {
            $query = $db->prepare("INSERT INTO users(name, email, password_hash, role, unit) VALUES (?, ?, ?, 'member', ?)");
            $query->execute([...newAccountFields(), $unit]);
            $_SESSION['notice'] = 'Akun pengguna dibuat.';
        } elseif ($action === 'update-user') {
            $targetId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$targetId) throw new InvalidArgumentException('Pengguna tidak ditemukan.');
            if ($targetId === $user['id'] && $unit === null) throw new InvalidArgumentException('Super Admin harus memiliki unit.');
            $query = $db->prepare('UPDATE users SET email = ?, unit = ? WHERE id = ?');
            $query->execute([validatedEmail(), $unit, $targetId]);
            if (!$query->rowCount()) throw new InvalidArgumentException('Pengguna tidak ditemukan.');
            $_SESSION['notice'] = 'Email dan unit pengguna disimpan.';
        } else {
            throw new InvalidArgumentException('Permintaan tidak valid.');
        }
        header('Location: ' . $base, true, 303);
        exit;
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        if ((string)$exception->getCode() !== '23000') throw $exception;
        $error = 'Email sudah digunakan oleh akun lain.';
    }
}
$notice = $_SESSION['notice'] ?? '';
unset($_SESSION['notice']);
$title = $manage ? 'Kelola Pengguna' : 'Profil';
$members = $manage ? $db->query('SELECT id, name, email, role, unit FROM users ORDER BY role, name, id')->fetchAll(PDO::FETCH_ASSOC) : [];
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · Logbook</title>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body>
<?php require __DIR__ . '/sidebar.php'; ?>
<div class="workspace">
    <header class="topbar"><strong><?= e($title) ?></strong><a href="<?= e(pageUrl('profile', $month)) ?>"><?= e($user['name']) ?></a></header>
    <main>
        <section class="hero"><div><h1><?= e($title) ?></h1><p><?= $manage ? 'Buat akun dan atur email serta unit pengguna.' : 'Informasi akun yang sedang masuk.' ?></p></div></section>
        <?php if ($notice): ?><p class="message success" role="status"><?= e($notice) ?></p><?php endif; ?>
        <?php if ($error): ?><p class="message error" role="alert"><?= e($error) ?></p><?php endif; ?>
        <?php if ($manage): ?>
            <section class="panel account-panel">
                <h2>Tambah akun anggota</h2>
                <form method="post" action="<?= e($base) ?>" class="account-form account-grid">
                    <input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
                    <input type="hidden" name="action" value="create-user">
                    <label>Nama lengkap<input name="name" autocomplete="off" maxlength="120" required></label>
                    <label>Email<input type="email" name="email" autocomplete="off" maxlength="254" required></label>
                    <label>Kata sandi<input type="password" name="password" autocomplete="new-password" required></label>
                    <label>Unit<select name="unit">
                        <?php foreach (UNITS as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?>
                        <option value="">Belum ditetapkan</option>
                    </select></label>
                    <div><button type="submit" class="primary">Buat akun anggota</button></div>
                </form>
            </section>
            <section class="panel account-panel">
                <h2>Daftar pengguna</h2>
                <?php foreach ($members as $member): ?>
                    <form method="post" action="<?= e($base) ?>" class="account-form member-row">
                        <input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
                        <input type="hidden" name="action" value="update-user">
                        <input type="hidden" name="user_id" value="<?= (int)$member['id'] ?>">
                        <div class="member-name"><strong><?= e($member['name']) ?></strong><span class="muted"><?= $member['role'] === 'admin' ? 'Super Admin' : 'Anggota' ?></span></div>
                        <label>Email<input type="email" name="email" maxlength="254" value="<?= e($member['email']) ?>" required></label>
                        <label>Unit<select name="unit">
                            <?php if ($member['role'] !== 'admin'): ?><option value="" <?= $member['unit'] === null ? 'selected' : '' ?>>Belum ditetapkan</option><?php endif; ?>
                            <?php foreach (UNITS as $key => $label): ?><option value="<?= e($key) ?>" <?= $member['unit'] === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                        </select></label>
                        <button class="secondary" type="submit">Simpan</button>
                    </form>
                <?php endforeach; ?>
            </section>
        <?php else: ?>
            <section class="panel account-panel">
                <h2><?= e($user['name']) ?></h2>
                <dl class="profile-details">
                    <div><dt>Email</dt><dd><?= e($user['email']) ?></dd></div>
                    <div><dt>Peran</dt><dd><?= $isAdmin ? 'Super Admin' : 'Anggota' ?></dd></div>
                    <div><dt>Unit</dt><dd><?= e(UNITS[$user['unit']] ?? 'Belum ditetapkan') ?></dd></div>
                </dl>
                <form method="post" action="<?= e($base) ?>">
                    <input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
                    <input type="hidden" name="action" value="logout">
                    <button type="submit" class="secondary">Keluar</button>
                </form>
            </section>
        <?php endif; ?>
    </main>
</div>
</body>
</html>
