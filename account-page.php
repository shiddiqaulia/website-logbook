<?php
if (!isset($user, $base)) { http_response_code(404); exit; }
$manage = $tab === 'users';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($manage || $action === 'update-profile')) {
    try {
        if (!validToken()) { http_response_code(403); throw new InvalidArgumentException('Sesi berakhir. Muat ulang halaman.'); }
        if (!$manage && $action === 'update-profile') {
            $name = trim(postString('name'));
            if ($name === '' || mb_strlen($name) > 120) {
                throw new InvalidArgumentException('Nama wajib diisi dan maksimal 120 karakter.');
            }
            $query = $db->prepare('UPDATE users SET name = ? WHERE id = ?');
            $query->execute([$name, $user['id']]);
            if (!$query->rowCount()) throw new InvalidArgumentException('Nama belum berubah atau pengguna tidak ditemukan.');
            $_SESSION['notice'] = 'Nama profil berhasil diperbarui.';
            header('Location: ' . $base, true, 303);
            exit;
        }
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
        <link rel="icon" type="image/png" href="favicon.png">
<meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · Logbook</title>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
    <link rel="stylesheet" href="bootstrap-icons/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="dashboard.css?v=<?= filemtime(__DIR__.'/dashboard.css') ?>">
</head>
<body class="logbook-dashboard<?= $manage ? '' : ' profile-page' ?>">
<?php require __DIR__ . '/sidebar.php'; ?>
<div class="workspace">
    <?php require __DIR__.'/topbar.php'; ?>
    <main>
        <?php if ($manage): ?>
            <header class="page-header"><h1><?= e($title) ?></h1></header>
        <?php else: ?>
            <header class="dashboard-title profile-title"><h1>Profil</h1><p>Informasi akun Anda.</p></header>
        <?php endif; ?>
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
                    <form method="post" action="<?= e($base) ?>" class="account-form member-row" id="user-<?= (int)$member['id'] ?>">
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
            <section class="profile-layout" aria-labelledby="profile-info">
                <div class="profile-identity">
                    <span class="avatar profile-avatar" aria-hidden="true"></span>
                    <p><?= e($user['name']) ?></p>
                </div>
                <div class="profile-info">
                    <div class="profile-info-heading">
                        <h2 id="profile-info">Informasi Pengguna</h2>
                    </div>
                    <form method="post" action="<?= e($base) ?>" class="profile-name-form">
                        <input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
                        <input type="hidden" name="action" value="update-profile">
                        <label>Nama lengkap<input name="name" maxlength="120" autocomplete="name" value="<?= e($user['name']) ?>" required></label>
                        <button type="submit" class="primary">Simpan nama</button>
                    </form>
                    <dl class="profile-details">
                        <div><dt><span class="profile-mark email-mark" aria-hidden="true">&#9993;</span>Email</dt><dd><?= e($user['email']) ?></dd></div>
                        <div><dt><span class="profile-mark" aria-hidden="true"><span class="avatar"></span></span>Peran</dt><dd><?= $isAdmin ? 'Super Admin' : 'Anggota' ?></dd></div>
                        <div><dt><span class="profile-mark category-mark activity" aria-hidden="true"></span>Unit</dt><dd><?= e(UNITS[$user['unit']] ?? 'Belum ditetapkan') ?></dd></div>
                    </dl>
                    <form method="post" action="<?= e($base) ?>">
                        <input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
                        <input type="hidden" name="action" value="logout">
                        <button type="submit" class="primary profile-logout"><span aria-hidden="true">&#10140;</span> Keluar</button>
                    </form>
                </div>
            </section>
        <?php endif; ?>
    </main>
</div>
</body>
</html>
