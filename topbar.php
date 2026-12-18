<?php
if (!isset($user,$tab)) { http_response_code(404); exit; }
$sectionName = isset(ASSET_PAGES[$tab]) ? 'Kelola Aset' : (in_array($tab,['users','profile'],true) ? 'Pengaturan' : 'Activity');
$currentName = ASSET_PAGES[$tab][0] ?? $activityLinks[$tab] ?? $title ?? '';
$today = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'][date('w')].', '.date('j').' '.period(date('Y-m'));
?>
<header class="topbar">
    <button type="button" id="open-nav" aria-label="Buka navigasi" aria-controls="logbook-sidebar" aria-expanded="false"><i class="bi bi-list"></i></button>
    <div class="crumb"><?= e($sectionName) ?><span>/</span><strong><?= e($currentName) ?></strong></div>
    <time datetime="<?= date('Y-m-d') ?>"><i class="bi bi-calendar3"></i><?= e($today) ?></time>
</header>
