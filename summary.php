<?php
declare(strict_types=1);

// Older records stored only the descriptions, indexed by the original topics.
const LEGACY_SUMMARY_TOPICS = [
    'Dukungan Teknis TI | IT Technical Support',
    'Infrastruktur dan Monitoring Jaringan | Network Infrastructure & Monitoring',
    'Dukungan Assessment dan Aplikasi | Assessment & Application Support',
    'Administrasi dan Koordinasi | Administration & Coordination',
];

function loadSummary(PDO $db, int $userId, string $month): array {
    $query = $db->prepare('SELECT sections FROM monthly_summaries WHERE user_id=? AND report_month=?');
    $query->execute([$userId, $month]);
    $rows = json_decode($query->fetchColumn() ?: '[]', true, 16, JSON_THROW_ON_ERROR);
    $sections = [];
    foreach ($rows as $i => $row) {
        if (!isset($row['title'])) {
            if ($row['id'] === '' && $row['en'] === '') continue;
            [$row['title'], $row['titleEn']] = explode(' | ', LEGACY_SUMMARY_TOPICS[$i], 2);
        }
        $sections[] = $row;
    }
    return $sections;
}

function submittedSummary(): array {
    $sections = [];
    $titles = $_POST['title'] ?? null;
    if (!is_array($titles) || !$titles || count($titles)>30) {
        throw new InvalidArgumentException('Muat ulang formulir. Maksimal 30 bagian per ringkasan.');
    }
    foreach ($titles as $i => $_) {
        $row = [];
        foreach (['title','titleEn','idText','en'] as $key) {
            if (!is_array($_POST[$key] ?? null) || !is_string($_POST[$key][$i] ?? null)) {
                throw new InvalidArgumentException('Formulir tidak lengkap. Muat ulang halaman.');
            }
            $row[$key === 'idText' ? 'id' : $key] = trim($_POST[$key][$i]);
        }
        if (implode('', $row) !== '') $sections[] = $row;
    }
    return $sections;
}

function saveSummary(PDO $db, int $userId, string $month, array &$sections): void {
    require_once __DIR__.'/translation.php';
    foreach ($sections as $i => $section) {
        if ($section['title'] === '' || $section['id'] === '') {
            throw new InvalidArgumentException('Lengkapi judul dan uraian bahasa Indonesia di bagian '.($i+1).'.');
        }
        foreach ([['title','titleEn',150], ['id','en',1000]] as [$source,$target,$limit]) {
            if (mb_strlen($section[$source]) > $limit || mb_strlen($section[$target]) > 2*$limit) {
                throw new InvalidArgumentException('Persingkat teks di bagian '.($i+1).'.');
            }
            if ($section[$target] !== '') continue;
            try {
                $translation = translateActivityDetails($section[$source]);
            } catch (RuntimeException $ex) {
                throw new InvalidArgumentException('Bagian '.($i+1).' gagal diterjemahkan. Coba lagi atau isi terjemahan secara manual.');
            }
            if (mb_strlen($translation) > 2*$limit) throw new InvalidArgumentException('Persingkat teks di bagian '.($i+1).'.');
            $sections[$i][$target] = $translation;
        }
    }
    $query = $db->prepare('INSERT INTO monthly_summaries(user_id, report_month, sections) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE sections=VALUES(sections)');
    $query->execute([$userId, $month, json_encode($sections, JSON_THROW_ON_ERROR)]);
}
