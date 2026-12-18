<?php
if (!isset($reportScope)) { http_response_code(404); exit; }
$days = [];
foreach (reportEntries($all, $reportScope) as $entry) {
    $days[$entry['date']][] = $entry;
}
?>
<div class="report-preview">
    <?php if (!$days): ?>
        <p class="muted">Belum ada kegiatan pada periode ini.</p>
    <?php else: ?>
        <table class="preview-table" role="table" aria-label="Rekap kegiatan <?= e($monthName) ?>">
            <thead role="rowgroup"><tr role="row">
                <th scope="col" role="columnheader">Date</th>
                <th scope="col" role="columnheader">Jenis Laporan</th>
                <th scope="col" role="columnheader">Activity Details</th>
                <th scope="col" role="columnheader">Lampiran</th>
            </tr></thead>
            <?php foreach ($days as $date => $rows): ?>
                <tbody role="rowgroup">
                <?php foreach ($rows as $position => $entry): ?>
                    <tr role="row" id="entry-<?= (int)$entry['id'] ?>">
                        <?php if ($position === 0): ?>
                            <th scope="rowgroup" role="rowheader" rowspan="<?= count($rows) ?>">
                                <time datetime="<?= e($date) ?>" lang="en"><?= e((new DateTimeImmutable($date))->format('l, j F Y')) ?></time>
                            </th>
                        <?php endif; ?>
                        <td role="cell" class="report-type-cell">
                            <span class="report-type <?= e($entry['category']) ?>"><?= e(CATEGORIES[$entry['category']]) ?></span>
                        </td>
                        <td role="cell">
                            <strong><?= $position + 1 ?>. <?= e($entry['title']) ?></strong>
                            <p class="muted"><?= e($entry['author'] ?? 'Catatan lama') ?></p>
                            <p><?= nl2br(e($entry['details'])) ?></p>
                            <?php if ($entry['english'] !== ''): ?>
                                <p class="english" lang="en"><?= nl2br(e($entry['english'])) ?></p>
                            <?php endif; ?>
                            <?php require __DIR__ . '/activity-actions.php'; ?>
                        </td>
                        <?php $hasEvidence = (bool)attachments($db, (int)$entry['id']); ?>
                        <td role="cell" class="report-attachment<?= $hasEvidence ? '' : ' no-evidence' ?>">
                            <?php if ($hasEvidence): ?>
                                <a class="secondary" href="?evidence=<?= (int)$entry['id'] ?>" target="_blank" rel="noopener"
                                   aria-label="Eviden untuk <?= e($entry['title']) ?> (tab baru)">Eviden</a>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
</div>
