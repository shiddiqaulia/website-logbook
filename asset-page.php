<?php
if (empty($isAdmin) || !isset(ASSET_PAGES[$tab])) { http_response_code(403); exit; }
try {
    prepareAssets($db);
} catch (PDOException $ex) {
    error_log('Logbook: persiapan aset gagal, SQLSTATE ' . $ex->getCode());
    http_response_code(503);
    $message = $ex->getCode() === '42S02'
        ? 'Tabel aset belum tersedia. Minta administrator database mengimpor storage/assets-migration.sql ke database Logbook.'
        : 'Data aset belum dapat dimuat. Periksa izin akun aplikasi dan log server.';
    exit('<p>' . e($message) . '</p><a href="./">Kembali ke Logbook</a>');
}
$error = '';
require_once __DIR__.'/asset-import.php';
if (isset($_GET['asset-template']) && $tab!=='history') {
    try {
        $template = assetExcel($tab);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="template-'.$tab.'.xlsx"');
        echo $template;
        exit;
    } catch (InvalidArgumentException $ex) {
        $error = $ex->getMessage();
    }
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!validToken()) { http_response_code(403); exit('Sesi berakhir. Muat ulang halaman.'); }
    try {
        if ($action==='import-excel') {
            $_SESSION['notice'] = importAssetFile($db,$tab,$user['name'],$_FILES['workbook']??[]);
        } else {
            saveAsset($db,$tab,$action,$user['name']);
            $_SESSION['notice'] = 'Data berhasil disimpan dan dicatat di Riwayat Aset.';
        }
        header('Location: '.$base,true,303);
        exit;
    } catch (InvalidArgumentException $ex) {
        $error = $ex->getMessage();
    } catch (PDOException $ex) {
        if ($action==='import-excel') {
            error_log('Impor aset gagal: '.$ex->getCode());
            $error = 'Impor gagal. Tidak ada data yang ditambahkan. Periksa koneksi database.';
        } else {
            if ($ex->getCode()!=='23000') throw $ex;
            $error = 'Kode inventaris sudah terdaftar. Periksa kembali kode aset.';
        }
    }
}
$pageTitle = ASSET_PAGES[$tab][0];
$history = $tab==='history';
$items = [];
$available = [];
if ($history) {
    $items = $db->query('SELECT * FROM inventory_log ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
} else {
    $query = $db->prepare('SELECT * FROM inventory WHERE page=? ORDER BY id DESC');
    $query->execute([$tab]);
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $item) {
        $item['data'] = json_decode($item['details'],true);
        unset($item['details']);
        $items[] = $item;
        if (availableLaptop($item)) $available[] = $item;
    }
    $fields = ['name'=>'Nama aset','code'=>'Kode aset'] + assetFields($tab);
    $fields = array_replace($fields,assetFields($tab));
    if ($tab==='enterprise') $fields['owner']='Nama pemilik aset';
    $statusOptions = array_values(array_unique(array_merge(
        $tab==='laptops' ? ['Tersedia','Dipinjam','Digunakan','Diservis','Perlu dicek'] : [],
        array_map(fn($item)=>assetStatus($item),$items)
    )));
}
if (!$history && isset($_GET['export']) && $_GET['export']==='assets') {
    $allRows = [];
    $columns = [['key'=>'asset_name','label'=>'Nama aset'], ['key'=>'asset_code','label'=>'Kode / Nomor seri']];
    if ($tab==='enterprise') $columns[] = ['key'=>'owner','label'=>'Nama pemilik aset'];
    $columns = array_merge($columns,[['key'=>'borrower','label'=>'Pengguna Saat Ini'], ['key'=>'condition','label'=>'Kondisi'], ['key'=>'status','label'=>'Status']]);
    foreach ($fields as $key=>$label) {
        if (in_array($key,['name','code','condition','staff','owner'],true)) continue;
        $columns[] = ['key'=>'detail_'.$key,'label'=>$label];
    }
    $queryTerm = trim((string)($_GET['q'] ?? ''));
    $queryStatus = trim((string)($_GET['status'] ?? ''));
    $exportAll = isset($_GET['all']) && $_GET['all']==='1';
    foreach ($items as $item) {
        $d = $item['data'];
        $status = assetStatus($item);
        $searchText = mb_strtolower((string)json_encode($d).' '.implode(' ',array_map('strval',[$item['code']??'', $item['owner']??'', $item['borrower']??'', $status])));
        if (!$exportAll && (($queryTerm!=='' && !str_contains($searchText,mb_strtolower($queryTerm))) || ($queryStatus!=='' && $queryStatus!=='Semua' && $status!==$queryStatus))) continue;
        $row = ['asset_name'=>$d['name']??'', 'asset_code'=>$item['code']??($d['code']??($d['serial']??'')),
            'owner'=>$item['owner']??'', 'borrower'=>($item['borrower']??'')?:($d['staff']??''),
            'condition'=>$d['condition']??'', 'status'=>$status];
        foreach ($fields as $key=>$label) $row['detail_'.$key] = $d[$key]??'';
        $allRows[] = $row;
    }
    $fileName = 'data-aset-'.$tab.($exportAll?'-semua':'-terfilter').'.xlsx';
    try {
        $content = assetExcelExport($tab,$allRows,$columns);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="'.$fileName.'"');
        echo $content;
        exit;
    } catch (InvalidArgumentException $ex) {
        $error = $ex->getMessage();
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <link rel="icon" type="image/png" href="favicon.png">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($pageTitle) ?> · Logbook</title>
<link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__.'/style.css') ?>">
<link rel="stylesheet" href="bootstrap-icons/font/bootstrap-icons.min.css">
<script defer src="assets.js?v=<?= filemtime(__DIR__.'/assets.js') ?>"></script>
<link rel="stylesheet" href="dashboard.css?v=<?= filemtime(__DIR__.'/dashboard.css') ?>">
<link rel="stylesheet" href="assets.css?v=<?= filemtime(__DIR__.'/assets.css') ?>">
</head>
<body class="logbook-dashboard">
<?php require __DIR__.'/sidebar.php'; ?>
<div class="workspace">
<?php require __DIR__.'/topbar.php'; ?>
<main class="assets">
<header class="page-header">
<div><small>KELOLA ASET</small><h1><?= e($pageTitle) ?></h1></div>
<?php if (!$history): ?>
<div class="toolbar">
    <button class="secondary" type="button" id="open-import"><i class="bi bi-file-earmark-excel"></i> Impor Excel</button>
    <button class="primary" data-task="save"><i class="bi bi-plus-lg"></i> Tambah <?= $tab==='enterprise'?'aset':'laptop' ?></button>
</div>
<?php endif; ?>
</header>
<?php if (!$history): ?>
<dialog id="excel-import" aria-labelledby="import-title">
    <form method="post" enctype="multipart/form-data" action="<?= e($base) ?>">
        <input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
        <input type="hidden" name="action" value="import-excel">
        <div class="dialog-head">
            <h2 id="import-title">Impor ke <?= e($pageTitle) ?></h2>
            <button class="secondary" type="button" data-cancel-import aria-label="Tutup">×</button>
        </div>
        <p class="muted">Gunakan satu sheet atau beri nama sheet tujuan “<?= e($pageTitle) ?>”. Isi nama atau model dan <?= $tab==='enterprise'?'kode aset atau nomor seri':'kode inventaris' ?>. Simpan kode sebagai teks agar angka nol di depan tetap ada.</p>
        <a class="secondary" href="<?= e($base.'&asset-template=1') ?>"><i class="bi bi-download"></i> Unduh Template Excel</a>
        <label>File Excel (.xlsx)<input type="file" name="workbook" accept=".xlsx" required></label>
        <small>Maksimal 5 MB dan 2.000 aset. Data baru langsung disimpan. Kode yang sudah ada<?= $tab==='enterprise'?' atau nomor seri yang sama':'' ?> akan dilewati.</small>
        <div class="dialog-actions">
            <button class="secondary" type="button" data-cancel-import>Batal</button>
            <button class="primary" type="submit">Impor Data</button>
        </div>
    </form>
</dialog>
<?php endif; ?>
<?php if ($error): ?><p class="message error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if (isset($_SESSION['notice'])): ?><p class="message success" role="status"><?= e($_SESSION['notice']) ?></p><?php unset($_SESSION['notice']); endif; ?>
<?php if ($tab==='laptops'): ?>
<div class="asset-counts">
<?php foreach (['Semua'=>count($items),'Tersedia'=>count($available),'Dipinjam'=>count(array_filter($items,fn($i)=>$i['borrower']!==''))] as $label=>$count): ?>
<button data-filter="<?= $label ?>" aria-pressed="<?= $label==='Semua'?'true':'false' ?>"><?= $label ?><strong><?= $count ?></strong></button>
<?php endforeach; ?>
</div>
<?php endif; ?>
<section class="panel">
<div class="panel-head asset-tools">
    <div class="asset-filters">
        <input type="search" placeholder="Cari nama, kode, atau nomor seri" aria-label="Cari data">
        <?php if (!$history): ?><label class="asset-status-control">Status
            <select id="asset-status-filter" aria-label="Filter status"><option value="Semua">Semua status</option>
            <?php foreach ($statusOptions as $statusOption): ?><option value="<?= e($statusOption) ?>"><?= e($statusOption) ?></option><?php endforeach; ?></select>
        </label><?php endif; ?>
    </div>
    <div class="asset-export-actions">
        <?php if (!$history): ?>
        <a class="secondary" data-export-filtered href="<?= e($base.'&export=assets') ?>"><i class="bi bi-download"></i> Ekspor terfilter</a>
        <a class="secondary" href="<?= e($base.'&export=assets&all=1') ?>"><i class="bi bi-file-earmark-spreadsheet"></i> Ekspor semua</a>
        <?php endif; ?>
        <span class="muted" role="status" id="count"></span>
    </div>
</div>
<div class="asset-scroll">
<table data-asset-page="<?= e($tab) ?>">
<?php if ($tab==='laptops'): ?>
<colgroup><col class="asset-name-col"><col class="asset-user-col"><col class="asset-condition-col"><col class="asset-status-col"><col class="asset-actions-col"></colgroup>
<?php endif; ?>
<thead><tr>
<?php foreach ($history ? ['Tanggal','Aset','Aktivitas','Pelaksana','Hasil / Tindak lanjut','Lokasi lama → baru','Keterangan'] : ($tab==='laptops' ? ['Aset','Pengguna Saat Ini','Kondisi','Status','Aksi'] : ['Aset','Pemilik','Pengguna Saat Ini','Kondisi','Status','Aksi']) as $title): ?>
<th><?= e($title) ?></th>
<?php endforeach; ?>
</tr></thead>
<tbody>
<?php foreach ($items as $item): ?>
<?php if ($history): ?>
<tr><td><?= e(date('d/m/Y H:i',strtotime($item['recorded']))) ?></td><td><?= e($item['name']) ?><small><?= e($item['code']??'') ?></small></td>
<td><?= e($item['event']) ?></td><td><?= e($item['pic']) ?></td><td><?= e($item['result']) ?></td>
<td><?= e(($item['previous_location']?:'—').' → '.($item['location']?:'—')) ?></td><td><?= e($item['notes']) ?></td></tr>
<?php else:
$d = $item['data'];
$ready = availableLaptop($item);
$loan = $item['borrower']!=='';
$status = assetStatus($item);
?>
<tr data-item="<?= e(json_encode($item,JSON_THROW_ON_ERROR)) ?>" data-status="<?= e($status) ?>">
<td><strong><?= e($d['name']) ?></strong><small><?= e($d['code']?:($d['serial']??'')) ?></small><small><?= e($d['model']??'') ?></small></td>
<?php if ($tab!=='laptops'): ?><td><?= e($item['owner']?:'—') ?></td><?php endif; ?><td><?= e(($item['borrower']?:($d['staff']??''))?:'—') ?></td>
<td><?= e(($d['condition']??'')?:'—') ?></td><td><span class="tag <?= $ready?'ready':($loan?'lent':'') ?>"><?= e($status?:'Perlu dicek') ?></span></td>
<td><div class="asset-row-actions">
<button class="secondary" type="button" data-task="detail">Detail</button>
<button class="secondary" type="button" popovertarget="asset-actions-<?= (int)$item['id'] ?>" aria-label="Tindakan untuk <?= e($d['name']) ?>">Tindakan <i class="bi bi-chevron-down" aria-hidden="true"></i></button>
<div class="asset-action-menu" id="asset-actions-<?= (int)$item['id'] ?>" popover>
<?php if ($ready): ?><button class="secondary" data-task="lend">Pinjam</button>
<?php elseif ($loan || ($tab==='laptops' && trim($d['staff']??'')!=='')): ?><button class="secondary" data-task="return">Kembalikan</button><button class="secondary" data-task="swap">Tukar</button><?php endif; ?>
<?php if ($tab==='laptops' && !$loan): ?><button class="secondary" data-task="service">Servis</button><?php endif; ?>
<button class="secondary" type="button" data-task="save">Edit</button>
</div></div></td></tr>
<?php endif; endforeach; ?>
</tbody></table>
</div>
<p class="empty" hidden>Tidak ada data untuk ditampilkan.</p>
</section>
</main></div>
<?php if (!$history): ?>
<dialog id="asset-detail" aria-labelledby="asset-detail-title">
<div class="dialog-head"><h2 id="asset-detail-title">Detail perangkat</h2><button type="button" class="secondary" data-close-detail aria-label="Tutup">×</button></div>
<p id="asset-detail-subtitle" class="muted"></p><div id="asset-detail-grid" class="asset-detail-grid"></div>
<div class="dialog-actions"><button class="secondary" type="button" data-close-detail>Tutup</button></div>
</dialog>
<dialog id="asset-editor" aria-labelledby="asset-title">
<form method="post" action="<?= e($base) ?>">
<input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
<input type="hidden" name="action"><input type="hidden" name="id"><input type="hidden" name="version">
<div class="dialog-head"><h2 id="asset-title"></h2><button type="button" class="secondary" data-close aria-label="Tutup">×</button></div>
<p id="summary"></p>
<fieldset class="form-grid" data-mode="save">
<?php foreach ($fields as $key=>$label):
$required = $key==='name'||($key==='code' && $tab!=='enterprise'); ?>
<label><?= e($label) ?><?= $required?' *':'' ?>
<?php if (in_array($key,['notes','spec','issue','follow'])): ?>
<textarea name="<?= $key ?>" maxlength="2000"></textarea>
<?php else: ?>
<input name="<?= $key ?>" maxlength="150" <?= $required?'required':'' ?> <?= in_array($key,['condition','state'])?'list="'.$key.'-list"':'' ?>>
<?php endif; ?></label>
<?php endforeach; ?>
<datalist id="state-list"><option>Siap Digunakan</option><option>Perlu Perbaikan</option><option>Aktif</option></datalist>
<datalist id="condition-list"><option>Baik</option><option>Rusak Ringan</option><option>Rusak Berat</option></datalist>
</fieldset>
<fieldset data-mode="lend"><label>Nama karyawan peminjam<input name="borrower" required maxlength="150"></label>
<label>Staff/PIC yang melayani<input name="loan_staff" required maxlength="150"></label>
<label>Eviden peminjaman <small>(opsional, tautan atau nomor dokumen)</small><input name="evidence" maxlength="500" placeholder="Contoh: link berita acara / nomor dokumen"></label></fieldset>
<fieldset data-mode="lend" class="loan-equipment"><legend>Perlengkapan yang dipinjam</legend>
<label class="check-option"><input type="checkbox" checked disabled> Laptop</label>
<label class="check-option"><input type="checkbox" name="loan_charger" value="1"> Charger</label>
<label class="check-option"><input type="checkbox" name="loan_bag" value="1"> Tas</label>
</fieldset>
<fieldset data-mode="swap"><label>Laptop pengganti<select name="target" required><option value=""><?= $available?'Pilih laptop tersedia':'Tidak ada laptop tersedia' ?></option>
<?php foreach ($available as $a): ?><option value="<?= $a['id'] ?>"><?= e($a['data']['name'].' · '.$a['code'].' · '.$a['data']['model']) ?></option><?php endforeach; ?>
</select></label></fieldset>
<fieldset data-mode="service" class="service-fields"><label>Status servis<select name="service_status" required><option value="Diajukan">Diajukan</option><option value="Selesai">Selesai</option></select></label>
<label>Tanggal servis<input type="date" name="service_date" required></label>
<label>Kendala / tindakan servis<textarea name="service_issue" maxlength="1000" required></textarea></label>
<label>Vendor / teknisi (opsional)<input name="service_vendor" maxlength="150"></label>
<label>Staff/PIC yang menangani<input name="service_staff" maxlength="150" required></label>
<label>Eviden servis <small>(opsional, tautan atau nomor dokumen)</small><input name="evidence" maxlength="500" placeholder="Contoh: link foto / nomor work order"></label></fieldset>
<label>Catatan riwayat (opsional)<textarea name="memo" maxlength="1000"></textarea></label>
<div class="dialog-actions"><button class="secondary" type="button" data-close>Batal</button><button class="primary" type="submit">Simpan</button></div>
</form></dialog>
<?php endif; ?>
</body></html>
