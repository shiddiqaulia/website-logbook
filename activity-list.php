<?php if (!isset($visible,$db)) { http_response_code(404); exit; } ?>
<table class="log-list" aria-label="Daftar Kegiatan">
    <thead><tr><th>Tanggal</th><th>Kegiatan</th><th>Dicatat oleh</th><th>Eviden</th><th>Aksi</th></tr></thead>
    <tbody>
    <?php foreach (array_reverse($visible) as $entry):
        $entryId = (int)$entry['id'];
        $author = $entry['author'] ?? 'Catatan lama';
        $files = attachments($db, $entryId);
        $detailUrl = pageUrl('reports',$month).'&detail='.$tab.'#entry-'.$entryId;
    ?>
        <tr>
            <td><time datetime="<?= e($entry['date']) ?>"><?= (int)substr($entry['date'],8).' '.e(mb_substr($monthName,0,3)).' '.substr($month,0,4) ?></time></td>
            <td><a class="log-description" href="<?= e($detailUrl) ?>">
                <span><strong><?= e($entry['title']) ?></strong><small><?= e($entry['details']) ?></small></span>
            </a></td>
            <td><?= e($author) ?></td>
            <td><?php if ($files): ?>
                <a class="photos" href="?evidence=<?= $entryId ?>" target="_blank" rel="noopener"><img loading="lazy" src="?file=<?= (int)$files[0]['id'] ?>" alt=""><?= count($files) ?> foto</a>
            <?php else: ?>—<?php endif; ?></td>
            <td><div class="log-tools">
                <?php if ($isAdmin): ?>
                    <details class="log-menu">
                        <summary aria-label="Aksi untuk <?= e($entry['title']) ?>"><i class="bi bi-three-dots"></i></summary>
                        <?php require __DIR__.'/activity-actions.php'; ?>
                    </details>
                <?php endif; ?>
                <a href="<?= e($detailUrl) ?>" aria-label="Lihat detail <?= e($entry['title']) ?>"><i class="bi bi-chevron-right"></i></a>
            </div></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<footer class="log-footer"><span role="status"></span><nav aria-label="Halaman kegiatan"></nav></footer>
