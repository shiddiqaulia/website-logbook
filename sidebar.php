<?php if (!isset($user)) { http_response_code(404); exit; } ?>
<aside class="sidebar" id="logbook-sidebar">
    <div class="sidebar-heading">
    <a class="brand" href="<?= e(pageUrl('general_activity', $month)) ?>"><img class="rail-logo" src="favicon.png" width="30" height="30" alt=""><span class="brand-label">Logbook</span></a>
    <button type="button" class="sidebar-close sidebar-toggle" aria-label="Tutup sidebar" aria-controls="logbook-sidebar"><i class="bi bi-list" aria-hidden="true"></i></button>
    </div>
    <nav aria-label="Navigasi utama">
        <span class="nav-section">Menu Utama</span>
        <?php
        $activityLinks = [...CATEGORIES, 'reports' => 'Summary'];
        $activityIcons = ['general_activity'=>'journal-text', 'preventive'=>'shield-check', 'corrective'=>'wrench', 'reports'=>'file-text'];

        ?>
        <?php $inActivity = isset($activityLinks[$tab]); ?>
        <div class="nav-group<?= $inActivity ? ' expanded' : '' ?>" data-nav-group>
            <button type="button" class="nav-item asset-toggle<?= $inActivity ? ' current' : '' ?>" data-nav-toggle aria-controls="activity-subnav" aria-expanded="<?= $inActivity ? 'true' : 'false' ?>">
                <i class="nav-icon bi bi-grid" aria-hidden="true"></i><span class="nav-text">Activity</span><i class="bi <?= $inActivity ? 'bi-chevron-down' : 'bi-chevron-right' ?> nav-chevron" aria-hidden="true"></i>
            </button>
            <div class="nav-submenu" id="activity-subnav" data-nav-submenu>
                <?php foreach ($activityLinks as $key => $label): ?>
                    <a class="nav-item nav-child<?= $tab === $key ? ' current' : '' ?>" <?= $tab === $key ? 'aria-current="page"' : '' ?> href="<?= e(pageUrl($key, $month)) ?>"><i class="nav-icon bi bi-<?= e($activityIcons[$key]) ?>" aria-hidden="true"></i><span class="nav-text"><?= e($label) ?></span></a>
                <?php endforeach; ?>
            </div>
        </div>
        <a class="nav-item nav-top-level<?= $tab === 'manual-report' ? ' current' : '' ?>" <?= $tab === 'manual-report' ? 'aria-current="page"' : '' ?> href="<?= e(pageUrl('manual-report', $month)) ?>"><i class="nav-icon bi bi-calendar3" aria-hidden="true"></i><span class="nav-text">Laporan Bulanan Manual</span></a>
        <?php if ($isAdmin): $inAssets = isset(ASSET_PAGES[$tab]); ?>
        <div class="nav-group<?= $inAssets ? ' expanded' : '' ?>" data-nav-group>
            <button type="button" class="nav-item asset-toggle<?= $inAssets ? ' current' : '' ?>" data-nav-toggle aria-controls="asset-links" aria-expanded="<?= $inAssets ? 'true' : 'false' ?>">
                <i class="nav-icon bi bi-briefcase" aria-hidden="true"></i><span class="nav-text">Kelola Aset</span><i class="bi <?= $inAssets ? 'bi-chevron-down' : 'bi-chevron-right' ?> nav-chevron" aria-hidden="true"></i>
            </button>
            <div class="nav-submenu" id="asset-links">
                <?php foreach (ASSET_PAGES as $key => [$label, $icon]): ?>
                <a class="nav-item nav-child<?= $tab === $key ? ' current' : '' ?>" <?= $tab === $key ? 'aria-current="page"' : '' ?> href="<?= e(pageUrl($key, $month)) ?>" title="<?= e($label) ?>">
                    <i class="nav-icon bi bi-<?= e($icon) ?>" aria-hidden="true"></i><span class="nav-text"><?= e($label) ?></span>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        <span class="nav-section settings-label">Pengaturan</span>
        <a class="nav-item nav-top-level<?= $tab === 'profile' ? ' current' : '' ?>" <?= $tab === 'profile' ? 'aria-current="page"' : '' ?> href="<?= e(pageUrl('profile', $month)) ?>"><i class="nav-icon bi bi-person" aria-hidden="true"></i><span class="nav-text">Profil</span></a>
        <?php if ($isAdmin): ?><a class="nav-item nav-top-level<?= $tab === 'users' ? ' current' : '' ?>" <?= $tab === 'users' ? 'aria-current="page"' : '' ?> href="<?= e(pageUrl('users', $month)) ?>"><i class="nav-icon bi bi-people" aria-hidden="true"></i><span class="nav-text">Kelola Pengguna</span></a><?php endif; ?>
    </nav>
    <a class="sidebar-profile" href="<?= e(pageUrl('profile', $month)) ?>">
        <span class="initial" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($user['name'],0,1))) ?></span>
        <span class="nav-text identity"><strong><?= e($user['name']) ?></strong><small><?= $isAdmin?'Super Admin':'Anggota' ?></small></span>
    </a>
</aside>
<button type="button" class="nav-shade" aria-label="Tutup navigasi" tabindex="-1"></button>
    <script src="sidebar.js?v=<?= filemtime(__DIR__ . '/sidebar.js') ?>" defer></script>
