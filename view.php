<?php
if (!isset($db)) { http_response_code(404); exit; }
?>
<!doctype html>
<html lang="id">
<head>
    <link rel="icon" type="image/png" href="favicon.png">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> · Logbook</title>
<link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
<link rel="stylesheet" href="bootstrap-icons/font/bootstrap-icons.min.css">
<script src="app.js?v=<?= filemtime(__DIR__ . '/app.js') ?>" defer></script>
<script src="activity-list.js?v=<?= filemtime(__DIR__.'/activity-list.js') ?>" defer></script>
<link rel="stylesheet" href="dashboard.css?v=<?= filemtime(__DIR__.'/dashboard.css') ?>">
</head>
<body class="logbook-dashboard<?= in_array($tab, ['reports','manual-report'], true) ? ' monthly-report' : '' ?><?= $tab==='reports' ? ' summary-page' : '' ?>">
<?php require __DIR__ . '/sidebar.php'; ?>
<div class="workspace">
    <?php require __DIR__.'/topbar.php'; ?>
    <main>
        <?php if ($tab === 'manual-report'): ?>
        <header class="dashboard-header"><div class="dashboard-title"><h1>Laporan Bulanan Manual</h1><p>Isi narasi dalam Bahasa Indonesia. Kegiatan bulanan diambil otomatis dari sistem.</p></div></header>
        <?php if (!empty($manualError)): ?><p class="message error" role="alert"><?= e($manualError) ?></p><?php endif; ?>
        <?php if (!empty($_SESSION['notice'])): ?><p class="message success" role="status"><?= e($_SESSION['notice']) ?></p><?php unset($_SESSION['notice']); endif; ?>
        <section class="panel dashboard-panel">
            <div class="panel-head"><h2>Periode <?= e($monthName) ?></h2><form method="get" class="period"><input type="hidden" name="tab" value="manual-report"><label>Periode <input type="month" name="month" value="<?= e($month) ?>" required></label><button class="secondary">Tampilkan</button></form></div>
            <p class="muted"><?= count($all) ?> kegiatan pada periode ini akan disertakan dalam laporan Word.</p>
            <form method="post" action="<?= e(pageUrl('manual-report',$month)) ?>" class="summary-editor" id="manual-report-form">
                <input type="hidden" name="action" value="save-manual-report"><input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
                <div class="form-grid"><label>Perusahaan<input name="company" maxlength="200" value="<?= e($manual['company'] ?? 'PT Angkasa Pura Aviasi') ?>" required></label><label>Unit<input name="unit" maxlength="200" value="<?= e($manual['unit'] ?? 'Enterprise IT') ?>" required></label></div>
                <fieldset id="report-team"><legend>Tim pelaksana</legend>
                    <?php foreach ((manualTeam($manual) ?: [['name'=>'','role'=>'']]) as $i => $member): ?>
                    <div class="form-grid" data-member>
                        <label>Nama anggota<input name="members[<?= $i ?>][name]" value="<?= e($member['name']) ?>" maxlength="200"></label>
                        <label>Jabatan<input name="members[<?= $i ?>][role]" value="<?= e($member['role']) ?>" maxlength="200"></label>
                        <button class="secondary remove-member" type="button">Hapus anggota</button>
                    </div>
                    <?php endforeach; ?>
                    <button class="secondary" type="button" id="add-member">Tambah anggota</button>
                </fieldset>
                <?php foreach (MANUAL_FIELDS as $field => $label): ?>
                <div class="form-grid" data-pair><label><?= e($label) ?> — Indonesia<textarea name="<?= e($field) ?>" lang="id" rows="5" maxlength="4000" required><?= e($manual[$field] ?? '') ?></textarea></label><label><?= e($label) ?> — English<textarea name="<?= e($field) ?>_en" lang="en" rows="5" maxlength="8000" placeholder="Terjemahan otomatis, dapat diedit"><?= e($manual[$field.'_en'] ?? '') ?></textarea></label><small role="status"></small></div>
                <?php endforeach; ?>
                <?php foreach (['prepared'=>'Dibuat oleh','reviewed'=>'Diperiksa oleh','acknowledged'=>'Mengetahui'] as $key=>$label): ?>
                <fieldset><legend><?= e($label) ?></legend><div class="form-grid">
                    <label>Nama<input name="<?= $key ?>" maxlength="200" value="<?= e($manual[$key] ?? ($key === 'prepared' ? $user['name'] : '')) ?>"></label>
                    <label>Jabatan<input name="<?= $key ?>_role" maxlength="200" value="<?= e($manual[$key.'_role'] ?? '') ?>"></label>
                </div></fieldset>
                <?php endforeach; ?>
                <div class="dialog-actions"><button type="button" class="secondary clear-report" id="clear-manual-report">Bersihkan semua</button><button type="submit" class="primary">Simpan Laporan</button><?php if (!empty($manual)): ?><a class="secondary" href="<?= e(pageUrl('manual-report',$month).'&export=manual') ?>">Unduh Word</a><?php endif; ?></div>
            </form>
        </section>
        <dialog id="manual-report-saving" aria-labelledby="manual-report-saving-title" aria-describedby="manual-report-saving-description">
            <span class="report-saving-spinner" aria-hidden="true"></span>
            <p id="manual-report-saving-title">Menyimpan laporan…</p>
            <p id="manual-report-saving-description">Mohon tunggu sebentar.</p>
        </dialog>
        <script src="manual-report.js?v=<?= filemtime(__DIR__.'/manual-report.js') ?>" defer></script>
        <?php else: ?>
        <header class="dashboard-header">

            <div class="dashboard-title">
                <h1><?= e($pageTitle) ?></h1>
                <p><?= $tab === 'reports' ? 'Rekap dan unduh laporan kegiatan bulanan Anda.' : match ($tab) {
                    'corrective' => 'Catatan perbaikan perangkat dan jaringan.',
                    'preventive' => 'Jadwal dan catatan pemeliharaan rutin.',
                    default => 'Kelola dan pantau kegiatan Anda.'
                } ?></p>
            </div>
            <?php if ($canAdd && $tab !== 'reports'): ?>
                <button type="button" class="primary" data-open>Tambah Kegiatan</button>
            <?php endif; ?>
        </header>
        <?php if (!$canAdd): ?><p class="message" role="status">Unit Anda belum ditetapkan. Hubungi Super Admin untuk mengakses kegiatan unit.</p><?php endif; ?>
        <?php if ($notice): ?><p class="message success" role="status"><?= e($notice) ?></p><?php endif; ?>
        <?php if ($error && !$form): ?><p class="message error" role="alert"><?= e($error) ?></p><?php endif; ?>
        <?php if ($summaryError): ?><p class="message error" role="alert"><?= e($summaryError) ?></p><?php endif; ?>
        <?php if ($tab === 'reports' && $summaryAvailable): ?>
            <form method="post" enctype="multipart/form-data" class="panel summary-import" action="<?= e($returnUrl) ?>">
                <input type="hidden" name="action" value="import-summary"><input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
                <label>Impor laporan Word / PDF<input type="file" name="report_document" accept=".docx,.pdf" required></label>
                <label>Jenis kegiatan dari PDF<select name="import_category"><?php foreach(CATEGORIES as $value=>$label): ?><option value="<?= e($value) ?>"><?= e($label) ?></option><?php endforeach; ?></select></label>
                <button type="submit" class="secondary">Impor Laporan</button>
                <small>Maksimal 30 MB. PDF mengisi tabel kegiatan sesuai tanggal dokumen dan jenis yang dipilih. Word mengisi formulir ringkasan. Lampiran gambar PDF dapat ditambahkan melalui Edit kegiatan.</small>
            </form>
            <details class="panel summary-editor" <?= $summaryError || !empty($summaryImported) ? 'open' : '' ?>>
                <summary><?= $summary ? 'Edit' : 'Isi' ?> Ringkasan Bulanan · <?= e($monthName) ?></summary>
                <form method="post" action="<?= e($returnUrl) ?>" id="summary-form">
                    <input type="hidden" name="action" value="save-summary">
                    <input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
                    <p class="muted">Ringkasan ini berlaku untuk semua unduhan Word Anda pada bulan ini. Terjemahan otomatis bisa dikoreksi sebelum disimpan.</p>
                    <?php foreach (($summary ?: [[]]) as $i => $section): ?>
                        <fieldset>
                            <legend>Bagian <?= $i+1 ?></legend>
                            <div class="form-grid" data-pair>
                                <label>Judul Indonesia<input name="title[]" lang="id" maxlength="150" placeholder="Masukkan judul bagian" value="<?= e($section['title'] ?? '') ?>"></label>
                                <label>Judul Inggris<input name="titleEn[]" lang="en" maxlength="300" placeholder="Terjemahan otomatis" value="<?= e($section['titleEn'] ?? '') ?>"></label>
                                <small role="status"></small>
                            </div>
                            <div class="form-grid" data-pair>
                                <label>Uraian Indonesia<textarea name="idText[]" lang="id" rows="3" maxlength="1000" placeholder="Tuliskan kegiatan dan hasilnya…"><?= e($section['id'] ?? '') ?></textarea></label>
                                <label>Uraian Inggris<textarea name="en[]" lang="en" rows="3" maxlength="2000" placeholder="Terjemahan otomatis"><?= e($section['en'] ?? '') ?></textarea></label>
                                <small role="status"></small>
                            </div>
                            <button type="button" class="secondary" data-remove>Hapus bagian</button>
                        </fieldset>
                    <?php endforeach; ?>
                    <div class="dialog-actions"><button class="secondary" type="button" data-add>+ Tambah bagian</button><button class="primary" type="submit">Simpan Ringkasan</button></div>
                </form>
            </details>
        <?php endif; ?>
        <section class="panel dashboard-panel">
            <div class="panel-head">
                <h2><?= $reportScope ? e(CATEGORIES[$reportScope] ?? 'Semua kategori') : ($tab === 'reports' ? 'Rekap Kegiatan' : 'Daftar Kegiatan') ?>
                    <span class="total-count"><?= $reportScope && $reportScope !== 'all' ? $counts[$reportScope] : ($tab === 'reports' ? count($all) : count($visible)) ?></span>
                </h2>
                <div class="toolbar">
                    <?php if ($tab !== 'reports'): ?>
                        <label class="log-search"><i class="bi bi-search"></i><input type="search" id="log-search" placeholder="Cari kegiatan..." aria-label="Cari kegiatan atau pencatat"></label>
                    <?php endif; ?>
                    <form class="period" method="get">
                        <input type="hidden" name="tab" value="<?= e($tab) ?>">
                        <?php if ($reportScope): ?><input type="hidden" name="detail" value="<?= e($reportScope) ?>"><?php endif; ?>
                        <label class="month-picker">
                            <?= e($monthName) ?><i class="bi bi-chevron-down"></i>
                            <input type="month" name="month" aria-label="Periode" id="month" value="<?= e($month) ?>" required>
                        </label>
                        <noscript><button class="secondary">Tampilkan</button></noscript>
                    </form>
                    <?php if ($tab === 'reports'): ?>
                        <a class="secondary" href="<?= e($reportScope ? $base : $base . '&detail=all') ?>"><?= $reportScope ? 'Kembali ke rekap' : 'Lihat Detail Semua' ?></a>
                    <?php endif; ?>
                    <?php if ($tab === 'reports'): ?>
                        <a class="primary" href="<?= e($base . '&export=' . ($reportScope ?: 'all')) ?>">Unduh Word</a>
                        <?php if ($isAdmin): ?><button class="secondary report-danger" type="button" id="open-clear-recap" <?= !$all ? 'disabled' : '' ?>>Hapus Semua Data Rekap</button><?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($reportScope): ?>
                <?php require __DIR__ . '/report-detail.php'; ?>
            <?php elseif ($tab === 'reports'): ?>
                <div class="report-list">
                <?php foreach (CATEGORIES as $key=>$label): ?>
                    <div class="report-row">
                        <div class="report-category"><strong><?= e($label) ?></strong><p><?= $counts[$key] ?> kegiatan</p></div>
                        <nav class="report-actions" aria-label="<?= e($label) ?>">
                            <a class="secondary" href="<?= e($base . '&detail=' . $key) ?>">Lihat Detail</a>
                            <a class="secondary report-download" href="<?= e($base . '&export=' . $key) ?>">Unduh Word</a>
                        </nav>
                    </div>
                <?php endforeach; ?>
                </div>
            <?php elseif (!$visible): ?>
                <p class="empty">Belum ada kegiatan pada periode ini.</p>
            <?php else: ?>
                <?php require __DIR__.'/activity-list.php'; ?>
            <?php endif; ?>
        </section>
        <?php if ($tab==='reports' && $isAdmin): ?>
        <dialog id="clear-recap-dialog" aria-labelledby="clear-recap-title">
            <form method="post" action="<?= e($base) ?>">
                <h2 id="clear-recap-title">Hapus rekap <?= e($monthName) ?>?</h2>
                <p>Seluruh <?= count($all) ?> kegiatan dari semua jenis laporan pada periode ini, beserta evidennya, akan dihapus permanen.</p>
                <p>Data kegiatan pada bulan lain dan isi Ringkasan Bulanan tetap tersimpan.</p>
                <input type="hidden" name="action" value="clear-report-activities">
                <input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
                <input type="hidden" name="confirm_month" value="<?= e($month) ?>">
                <label class="recap-confirm"><input type="checkbox" name="confirm_delete" value="1" required> Saya memahami data periode ini akan dihapus permanen.</label>
                <div class="dialog-actions"><button class="secondary" type="button" id="cancel-clear-recap">Batal</button><button class="primary report-danger-fill" type="submit">Hapus Data Periode Ini</button></div>
            </form>
        </dialog>
        <?php endif; ?>
        <?php if ($tab==='reports'): ?><script src="summary.js?v=<?= filemtime(__DIR__.'/summary.js') ?>" defer></script><?php endif; ?>
        <?php endif; ?>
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
            <p id="translation-status" class="muted" role="status">Terjemahan otomatis dapat diedit.</p>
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
