<?php if (!isset($user)) { http_response_code(404); exit; } ?>
<aside class="sidebar">
    <a class="brand" href="<?= e(pageUrl('activity', $month)) ?>"><span class="brand-mark" aria-hidden="true">▤</span><span>Logbook<small>Operasional</small></span></a>
    <nav aria-label="Navigasi utama">
        <div class="nav-label">RUANG KERJA</div>
        <?php
        $links = [...CATEGORIES, 'reports' => 'Laporan Bulanan', 'profile' => 'Profil'];
        if ($isAdmin) $links['users'] = 'Kelola Pengguna';
        $icons = ['activity'=>'▤', 'preventive'=>'◇', 'corrective'=>'⊕', 'reports'=>'▥', 'profile'=>'◎', 'users'=>'♙'];
        ?>
        <?php foreach ($links as $key => $label): ?>
            <a class="nav-item<?= $tab === $key ? ' current' : '' ?>" <?= $tab === $key ? 'aria-current="page"' : '' ?> href="<?= e(pageUrl($key, $month)) ?>"><span aria-hidden="true"><?= $icons[$key] ?></span><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
</aside>