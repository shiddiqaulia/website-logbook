<?php
if (!isset($db)) { http_response_code(404); exit; }
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> · Logbook</title>
<link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
<script src="app.js?v=<?= filemtime(__DIR__ . '/app.js') ?>" defer></script>
</head>
<body>
<?php require __DIR__ . '/sidebar.php'; ?>
<div class="workspace">
    <header class="topbar"><span>Ruang kerja <span class="divider">/</span> <strong><?= e($pageTitle) ?></strong></span><a class="top-tag" href="<?= e(pageUrl('profile', $month)) ?>"><?= e($user['name']) ?></a></header>
    <main>
        <section class="hero">
            <div><div class="eyebrow"><?= $tab === 'reports' ? 'REKAP OPERASIONAL' : 'PENCATATAN OPERASIONAL' ?></div>
            <h1><?= e($pageTitle) ?></h1>
            <p><?= $tab === 'reports' ? 'Lihat rekap setiap kategori dan unduh laporan Word per bulan.' : 'Catat kegiatan harian dan simpan foto eviden dalam satu tempat.' ?></p></div>
            <?php if ($tab !== 'reports' && $canAdd): ?><button type="button" class="primary hero-button" data-open><span aria-hidden="true">＋</span> Tambah kegiatan</button><?php endif; ?>
        </section>
        <?php if (!$canAdd): ?><p class="message" role="status">Unit Anda belum ditetapkan. Hubungi Super Admin untuk mengakses kegiatan unit.</p><?php endif; ?>
        <?php if ($notice): ?><p class="message success" role="status"><?= e($notice) ?></p><?php endif; ?>
        <?php if ($error && !$form): ?><p class="message error" role="alert"><?= e($error) ?></p><?php endif; ?>
        <div class="stats">
            <?php foreach (CATEGORIES as $key => $label): ?>
            <a class="stat" href="<?= e(pageUrl($key,$month)) ?>">
                <span class="stat-icon <?= e($key) ?>" aria-hidden="true"><?= $icons[$key] ?></span>
                <span><span class="stat-label"><?= e($label) ?></span><strong><?= $counts[$key] ?></strong></span>
            </a>
            <?php endforeach; ?>
        </div>
        <section class="panel">
            <div class="panel-head">
                <div><h2><?= $reportScope ? e(CATEGORIES[$reportScope] ?? 'Semua kategori') : ($tab === 'reports' ? 'Rekap bulan ini' : 'Daftar kegiatan') ?></h2><p><?= e($monthName) ?> <span aria-hidden="true">·</span> <?= $reportScope && $reportScope !== 'all' ? $counts[$reportScope] : ($tab === 'reports' ? count($all) : count($visible)) ?> kegiatan</p></div>
                <div class="toolbar">
                    <form class="period" method="get">
                        <input type="hidden" name="tab" value="<?= e($tab) ?>">
                        <?php if ($reportScope): ?><input type="hidden" name="detail" value="<?= e($reportScope) ?>"><?php endif; ?>
                        <label for="month">Periode</label>
                        <input type="month" name="month" id="month" value="<?= e($month) ?>" pattern="[0-9]{4}-(0[1-9]|1[0-2])" title="Format YYYY-MM">
                        <button class="secondary" type="submit">Tampilkan</button>
                    </form>
                    <?php if ($tab === 'reports'): ?>
                        <a class="secondary" href="<?= e($reportScope ? $base : $base . '&detail=all') ?>"><?= $reportScope ? 'Kembali ke rekap' : 'Lihat detail semua' ?></a>
                    <?php endif; ?>
                    <a class="secondary" href="<?= e($base . '&export=' . ($reportScope ?: ($tab === 'reports' ? 'all' : $tab))) ?>"><span aria-hidden="true">↓</span> Unduh Word</a>
                </div>
            </div>
            <?php if ($reportScope): ?>
                <?php require __DIR__ . '/report-detail.php'; ?>
            <?php elseif ($tab === 'reports'): ?>
                <div class="report-list">
                <?php foreach (CATEGORIES as $key=>$label): ?>
                    <div class="report-row">
                        <span class="stat-icon <?= e($key) ?>" aria-hidden="true"><?= $icons[$key] ?></span>
                        <div><a class="entry-title" href="<?= e($base . '&detail=' . $key) ?>"><?= e($label) ?></a><p><?= $counts[$key] ?> kegiatan</p></div>
                        <nav class="report-actions" aria-label="<?= e($label) ?>">
                            <a class="secondary" href="<?= e($base . '&detail=' . $key) ?>">Lihat detail</a>
                            <a class="secondary" href="<?= e($base . '&export=' . $key) ?>">Unduh Word</a>
                        </nav>
                    </div>
                <?php endforeach; ?>
                </div>
            <?php elseif (!$visible): ?>
                <div class="empty">
                    <div class="empty-icon" aria-hidden="true"><span></span><span></span><span></span></div>
                    <h3>Belum ada kegiatan</h3><p>Kegiatan untuk <?= e($monthName) ?> akan muncul di sini.</p>
                    <button type="button" class="secondary empty-action" data-open><span aria-hidden="true">＋</span> Tambah kegiatan</button>
                </div>
            <?php else: ?>
                <div class="entries<?= $isAdmin ? ' has-actions' : '' ?>">
                    <div class="table-labels" aria-hidden="true"><span>TANGGAL</span><span>KEGIATAN</span><span>EVIDEN</span><?php if ($isAdmin): ?><span>AKSI</span><?php endif; ?></div>
                    <?php foreach (array_reverse($visible) as $entry): ?>
                    <article class="entry">
                        <time datetime="<?= e($entry['date']) ?>"><?= (int)substr($entry['date'],8) ?> <?= e(period(substr($entry['date'],0,7))) ?></time>
                        <div><h3><?= e($entry['title']) ?></h3><p class="muted"><?= e($entry['author'] ?? 'Catatan lama') ?></p><p><?= nl2br(e($entry['details'])) ?></p><?php if ($entry['english'] !== ''): ?><p class="english" lang="en"><?= nl2br(e($entry['english'])) ?></p><?php endif; ?></div>
                        <div class="thumbnails">
                            <?php $files = attachments($db, (int)$entry['id']); foreach ($files as $file): ?>
                                <a href="?file=<?= $file['id'] ?>" target="_blank" rel="noopener" title="<?= e($file['name']) ?>"><img loading="lazy" src="?file=<?= $file['id'] ?>" alt="<?= e($file['name']) ?>"></a>
                            <?php endforeach; ?>
                            <?php if (!$files): ?><span class="muted">—</span><?php endif; ?>
                        </div>
                        <?php require __DIR__ . '/activity-actions.php'; ?>
                    </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>
</div>
<dialog id="activity-form" <?= $form ? 'data-reopen' : '' ?> aria-labelledby="form-title">
    <div class="dialog-head"><h2 id="form-title"><?= !empty($form['id']) ? 'Edit kegiatan' : 'Tambah kegiatan' ?></h2><a class="close" href="<?= e($returnUrl) ?>" data-close aria-label="Tutup">×</a></div>
    <form method="post" action="<?= e($returnUrl) ?>" enctype="multipart/form-data" data-translate-form>
        <input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)($form['id'] ?? 0) ?>">
        <?php if ($form && $error): ?><p class="message error" role="alert"><?= e($error) ?></p><?php endif; ?>
        <div class="form-grid">
            <label>Tanggal kegiatan<input type="date" name="date" required value="<?= e($form['date'] ?? $defaultDate) ?>"></label>
            <label>Kategori<select name="category">
                <?php foreach (CATEGORIES as $key=>$label): ?><option value="<?= e($key) ?>" <?= ($form['category'] ?? $tab) === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            </select></label>
        </div>
        <label>Judul kegiatan<input type="text" name="title" required maxlength="150" value="<?= e($form['title'] ?? '') ?>"></label>
        <label>Detail kegiatan <small>(bahasa Indonesia)</small><textarea name="details" required maxlength="4000" rows="3" lang="id"><?= e($form['details'] ?? '') ?></textarea></label>
        <div class="translation-field">
            <label for="english">Terjemahan bahasa Inggris</label>
            <textarea id="english" name="english" maxlength="8000" rows="2" lang="en" aria-describedby="translation-status"><?= e($form['english'] ?? '') ?></textarea>
            <p id="translation-status" class="muted" role="status">Terjemahan dibuat otomatis setelah detail diisi dan dapat dikoreksi.</p>
        </div>
        <?php if ($formEvidence): ?>
            <fieldset><legend>Foto tersimpan</legend>
                <?php foreach ($formEvidence as $file): ?><label class="remove"><input type="checkbox" name="remove[]" value="<?= $file['id'] ?>"> Hapus <?= e($file['name']) ?></label><?php endforeach; ?>
            </fieldset>
        <?php endif; ?>
        <label>Foto eviden <small>(opsional)</small><input type="file" name="photos[]" accept="image/jpeg,image/png,.jpg,.jpeg,.png" multiple aria-describedby="photo-note"></label>
        <p id="photo-note" class="muted">JPG atau PNG. Maksimal 5 foto, 4 MB per foto dan 7 MB per pengiriman.</p>
        <div class="dialog-actions"><a class="secondary" href="<?= e($returnUrl) ?>" data-close>Batal</a><button class="primary" type="submit">Simpan kegiatan</button></div>
    </form>
</dialog>
</body>
</html>
