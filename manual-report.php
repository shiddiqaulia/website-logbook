<?php
declare(strict_types=1);

const MANUAL_FIELDS = [
    'introduction' => 'Pendahuluan',
    'objectives' => 'Tujuan',
    'scope' => 'Ruang Lingkup',
    'closing' => 'Penutup',
];

function loadManualReport(PDO $db, int $userId, string $month): array {
    $query = $db->prepare('SELECT content FROM monthly_manual_reports WHERE user_id=? AND report_month=?');
    $query->execute([$userId, $month]);
    return json_decode($query->fetchColumn() ?: '{}', true, 16, JSON_THROW_ON_ERROR);
}

function saveManualReport(PDO $db, int $userId, string $month, array $data): void {
    $query = $db->prepare('INSERT INTO monthly_manual_reports(user_id,report_month,content) VALUES (?,?,?) ON DUPLICATE KEY UPDATE content=VALUES(content)');
    $query->execute([$userId, $month, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
}

function manualTeam(array $report): array {
    if (isset($report['members'])) return $report['members'];
    $members = [];
    foreach (preg_split('/\R/u', $report['team'] ?? '') as $line) {
        if (trim($line) === '') continue;
        [$name, $role] = array_pad(preg_split('/\s*[|:]\s*/u', trim($line), 2), 2, '');
        $members[] = ['name' => $name, 'role' => $role];
    }
    return $members;
}

function submittedManualReport(): array {
    $data = [];
    $data['members'] = [];
    foreach ((array)($_POST['members'] ?? []) as $member) {
        $name = trim(is_string($member['name'] ?? null) ? $member['name'] : '');
        $role = trim(is_string($member['role'] ?? null) ? $member['role'] : '');
        if ($name === '' && $role === '') continue;
        if ($name === '' || mb_strlen($name) > 200 || mb_strlen($role) > 200) {
            throw new InvalidArgumentException('Lengkapi nama anggota dan batasi nama serta jabatan hingga 200 karakter.');
        }
        $data['members'][] = compact('name', 'role');
    }
    foreach (['company','unit','prepared','reviewed','acknowledged','prepared_role','reviewed_role','acknowledged_role', ...array_keys(MANUAL_FIELDS)] as $field) {
        $value = $_POST[$field] ?? '';
        if (!is_string($value) || mb_strlen($value) > 4000) throw new InvalidArgumentException('Isi formulir terlalu panjang atau tidak valid.');
        $data[$field] = trim($value);
    }
    foreach (array_keys(MANUAL_FIELDS) as $field) {
        $value = $_POST[$field.'_en'] ?? '';
        if (!is_string($value) || mb_strlen($value) > 8000) throw new InvalidArgumentException('Terjemahan tidak valid.');
        $data[$field.'_en'] = trim($value);
    }
    foreach (['company','unit',...array_keys(MANUAL_FIELDS)] as $field) {
        if ($data[$field] === '') throw new InvalidArgumentException('Lengkapi perusahaan, unit, dan seluruh bagian laporan dalam Bahasa Indonesia.');
    }
    require_once __DIR__.'/translation.php';
    foreach (array_keys(MANUAL_FIELDS) as $field) {
        if ($data[$field.'_en'] === '') {
            try { $data[$field.'_en'] = translateActivityDetails($data[$field]); }
            catch (RuntimeException $ex) { throw new InvalidArgumentException('Terjemahan '.$field.' gagal. Coba lagi atau isi Bahasa Inggris secara manual.'); }
        }
    }
    return $data;
}
