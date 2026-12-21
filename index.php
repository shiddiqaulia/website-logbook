<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');
const CATEGORIES = ['general_activity' => 'General Activity', 'preventive' => 'Preventive Activity', 'corrective' => 'Corrective Activity'];
const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png'];
require __DIR__ . '/accounts.php';
require __DIR__ . '/database.php';
ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'path' => rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/',
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Lax',
]);
session_start();
header('Cache-Control: private, no-store');
$_SESSION['token'] ??= bin2hex(random_bytes(32));
try {
    $db = logbookDatabase();
} catch (PDOException $exception) {
    error_log('Logbook: koneksi MariaDB gagal (SQLSTATE ' . $exception->getCode() . ').');
    http_response_code(503);
    exit('Database Logbook tidak dapat diakses. Pastikan MariaDB XAMPP aktif.');
}
function e(string|int $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function period(string $month): string {
    return
        ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'][(int)substr($month, 5)-1] . ' ' . substr($month, 0, 4);
}
function attachments(PDO $db, int $id): array {
    $query = $db->prepare('SELECT id, name, mime FROM evidence WHERE activity_id = ? ORDER BY id');
    $query->execute([$id]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}
function pageUrl(string $tab, string $month): string {
    return '?' . http_build_query(['tab' => $tab, 'month' => $month]);
}
function reportEntries(array $entries, string $scope): array {
    if ($scope === 'all') return $entries;
    return array_values(array_filter($entries, fn($entry) => $entry['category'] === $scope));
}
function normalizeCategory(mixed $category): mixed {
    return $category === 'activity' ? 'general_activity' : $category;
}
$action = $_SERVER['REQUEST_METHOD'] === 'POST' ? postString('action') : '';
$user = null;
if (isset($_SESSION['user_id'])) {
    $query = $db->prepare('SELECT id, name, email, role, unit FROM users WHERE id = ?');
    $query->execute([$_SESSION['user_id']]);
    $user = $query->fetch(PDO::FETCH_ASSOC) ?: null;
}
if (!$user) {
    if (isset($_GET['file']) || isset($_GET['evidence']) || isset($_GET['export']) || $action === 'translate') {
        http_response_code(401);
        exit('Masuk untuk mengakses Logbook.');
    }
    $uninitialized = !(bool)$db->query('SELECT EXISTS(SELECT 1 FROM users)')->fetchColumn();
    $setup = $uninitialized && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    $error = $uninitialized && !$setup ? 'Buat akun Super Admin dari localhost pada komputer XAMPP.' : '';
    if ($action === 'setup' || $action === 'login') {
        if (!validToken()) {
            $error = 'Sesi berakhir. Coba lagi.';
        } elseif ($action === 'setup' && $setup) {
            try {
                $query = $db->prepare("INSERT IGNORE INTO users(name, email, password_hash, role, unit)
                    VALUES (?, ?, ?, 'admin', 'enterprise-it')");
                $query->execute(newAccountFields());
                if ($query->rowCount()) signIn((int)$db->lastInsertId());
                $setup = false;
                $error = 'Akun Super Admin sudah dibuat. Silakan masuk.';
            } catch (InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            }
        } elseif ($action === 'login' && !$uninitialized) {
            if (!loginAllowed($db)) {
                http_response_code(429);
                $error = 'Terlalu banyak percobaan masuk. Coba lagi dalam beberapa menit.';
            } else {
                $query = $db->prepare('SELECT id, password_hash FROM users WHERE email = ?');
                $query->execute([strtolower(trim(postString('email')))]);
                $account = $query->fetch(PDO::FETCH_ASSOC);
                $password = postString('password');
                $matched = verifyAccountPassword($password, $account['password_hash'] ?? '$2y$10$jDA9Z/sDFyPdYrfxNnhhEepzW4DLD7cO1ufpc06I6bfBWU1gE0T0e');
                if ($account && $matched) signIn((int)$account['id']);
                $error = 'Email atau kata sandi salah.';
            }
        }
    }
    require __DIR__ . '/sign-in.php';
    exit;
}
$isAdmin = $user['role'] === 'admin';
$canAdd = $user['unit'] !== null;
if ($action === 'logout') {
    if (!validToken()) { http_response_code(403); exit('Sesi berakhir.'); }
    $_SESSION = [];
    $cookie = session_get_cookie_params();
    unset($cookie['lifetime']);
    setcookie(session_name(), '', ['expires' => time() - 3600, ...$cookie]);
    session_destroy();
    header('Location: ./', true, 303);
    exit;
}
if ($action === 'translate') {
    if (!$canAdd && !$isAdmin) { http_response_code(403); exit; }
    require __DIR__ . '/translation.php';
    translateRequest();
}
$tab = is_string($_GET['tab'] ?? null) ? normalizeCategory($_GET['tab']) : 'general_activity';
require_once __DIR__ . '/assets.php';
if (isset(ASSET_PAGES[$tab])) {
    if (!$isAdmin) { http_response_code(403); exit('Akses khusus Super Admin.'); }
} elseif (!isset(CATEGORIES[$tab]) && !in_array($tab, ['reports', 'manual-report', 'profile', 'users'], true)) $tab = 'general_activity';
if ($tab === 'users' && !$isAdmin) { http_response_code(403); exit('Akses khusus Super Admin.'); }
$month = $_GET['month'] ?? date('Y-m');
if (!is_string($month) || !preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/D', $month)) $month = date('Y-m');
$monthName = period($month);
$reportScope = normalizeCategory($_GET['detail'] ?? '');
if ($tab !== 'reports' || !is_string($reportScope) || ($reportScope !== 'all' && !isset(CATEGORIES[$reportScope]))) {
    $reportScope = '';
}
$base = pageUrl($tab, $month);
if (isset(ASSET_PAGES[$tab])) {
    require __DIR__ . '/asset-page.php';
    exit;
}
$returnUrl = $base . ($reportScope ? '&detail=' . $reportScope : '');

if ($tab === 'profile' || $tab === 'users') {
    require __DIR__ . '/account-page.php';
    exit;
}

$scopeSql = $isAdmin ? '' : ' AND a.unit = ?';
$scopeParams = $isAdmin ? [] : [$user['unit']];

if (isset($_GET['file'])) {
    $query = $db->prepare('SELECT f.mime, f.data FROM evidence f JOIN activities a ON a.id = f.activity_id WHERE f.id = ?' . $scopeSql);
    $query->execute([filter_var($_GET['file'], FILTER_VALIDATE_INT) ?: 0, ...$scopeParams]);
    $file = $query->fetch(PDO::FETCH_ASSOC);
    if (!$file) { http_response_code(404); exit; }
    header('Content-Type: ' . $file['mime']);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    echo $file['data'];
    exit;
}

if (isset($_GET['evidence'])) {
    $activityId = filter_var($_GET['evidence'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $query = $db->prepare('SELECT a.id FROM activities a WHERE a.id = ?' . $scopeSql);
    $query->execute([$activityId ?: 0, ...$scopeParams]);
    $files = $query->fetchColumn() ? attachments($db, $activityId) : [];
    if (!$files) http_response_code(404);
    require __DIR__ . '/evidence.php';
    exit;
}

$query = $db->prepare('SELECT a.*, u.name AS author FROM activities a LEFT JOIN users u ON u.id = a.owner_id
    WHERE a.date BETWEEN ? AND ?' . $scopeSql . ' ORDER BY a.date, a.id');
$query->execute([$month . '-01', $month . '-31', ...$scopeParams]);
$all = $query->fetchAll(PDO::FETCH_ASSOC);
foreach ($all as &$entry) $entry['category'] = normalizeCategory($entry['category']);
unset($entry);
$summary = [];
$summaryError = '';
$summaryAvailable = $canAdd || $isAdmin;
if (($tab === 'reports' || isset($_GET['export'])) && $summaryAvailable) {
    require_once __DIR__.'/summary.php';
    try {
        $summary = loadSummary($db, $user['id'], $month);
    } catch (PDOException $ex) {
        if ($ex->getCode() !== '42S02') throw $ex;
        $summaryAvailable = false;
        $summaryError = 'Ringkasan belum tersedia. Administrator perlu mengimpor storage/summary-migration.sql.';
    }
}
if ($tab === 'manual-report') {
    require_once __DIR__.'/manual-report.php';
    $manualError = '';
    try { $manual = loadManualReport($db, (int)$user['id'], $month); }
    catch (PDOException $ex) {
        if ($ex->getCode() !== '42S02') throw $ex;
        $manual = [];
        $manualError = 'Fitur belum siap. Administrator perlu mengimpor storage/manual-report-migration.sql.';
    }
    if ($action === 'save-manual-report') {
        if (!validToken() || (!$canAdd && !$isAdmin)) { http_response_code(403); exit('Akses ditolak.'); }
        try {
            $manual = submittedManualReport();
            saveManualReport($db, (int)$user['id'], $month, $manual);
            $_SESSION['notice'] = 'Laporan bulanan tersimpan.';
            header('Location: '.pageUrl('manual-report', $month), true, 303);
            exit;
        } catch (InvalidArgumentException $ex) { $manualError = $ex->getMessage(); }
        catch (PDOException $ex) { $manualError = 'Penyimpanan gagal. Pastikan tabel laporan sudah diimpor.'; }
    }
}
if (isset($_GET['export'])) {
    $scope = normalizeCategory($_GET['export']);
    if ($scope !== 'all' && $scope !== 'manual' && (!is_string($scope) || !isset(CATEGORIES[$scope]))) {
        http_response_code(400); exit('Kategori laporan tidak valid.');
    }
    if ($scope === 'manual') {
        if ($tab !== 'manual-report') { http_response_code(400); exit('Permintaan tidak valid.'); }
        if (!$manual) { http_response_code(422); exit('Isi dan simpan laporan sebelum mengunduh Word.'); }
        require __DIR__ . '/monthly-template-word.php';
        downloadMonthlyTemplate($db, $all, $month, $monthName, $manual);
    }
    require __DIR__ . '/word.php';
    downloadReport($db, $all, $month, $monthName, $scope, $summary);
}

$error = '';
$form = null;
$formEvidence = [];
if ($action === 'clear-report-activities' && $tab === 'reports') {
    if (!$isAdmin || !validToken()) { http_response_code(403); exit('Akses ditolak.'); }
    try {
        if (postString('confirm_month') !== $month || postString('confirm_delete') !== '1') {
            throw new InvalidArgumentException('Konfirmasi penghapusan periode belum lengkap.');
        }
        $lastDate = (new DateTimeImmutable($month.'-01'))->format('Y-m-t');
        $db->beginTransaction();
        $query = $db->prepare('SELECT id FROM activities WHERE date BETWEEN ? AND ? FOR UPDATE');
        $query->execute([$month.'-01',$lastDate]);
        $ids = $query->fetchAll(PDO::FETCH_COLUMN);
        $delete = $db->prepare('DELETE FROM activities WHERE id=?');
        foreach ($ids as $activityId) $delete->execute([$activityId]);
        $db->commit();
        $_SESSION['notice']=count($ids).' kegiatan beserta evidennya pada '.$monthName.' berhasil dihapus.';
        header('Location: '.pageUrl('reports',$month),true,303);
        exit;
    } catch (Throwable $ex) {
        if ($db->inTransaction()) $db->rollBack();
        $summaryError = $ex instanceof InvalidArgumentException ? $ex->getMessage() : 'Penghapusan gagal. Data tetap tersimpan. Coba kembali.';
    }
} elseif ($action === 'import-summary' && $tab === 'reports') {
    if (!validToken() || !$summaryAvailable) { http_response_code(403); exit('Akses ditolak.'); }
    try {
        $upload = $_FILES['report_document'] ?? [];
        $extension = strtolower(pathinfo($upload['name']??'',PATHINFO_EXTENSION));
        if (($upload['error']??-1)!==UPLOAD_ERR_OK || ($upload['size']??0)>30*1024*1024 || !in_array($extension,['docx','pdf'],true) || !is_uploaded_file($upload['tmp_name'])) {
            throw new InvalidArgumentException('Pilih file Word .docx atau PDF maksimal 30 MB.');
        }
        require_once __DIR__.'/manual-report-import.php';
        if ($extension==='pdf') {
            $activities = activitiesFromReportPdf($upload['tmp_name']);
            [$added,$skipped] = importPdfActivities($db,$user,$activities,postString('import_category'));
            $_SESSION['notice']="$added kegiatan diimpor sesuai tanggal PDF. $skipped duplikat dilewati. Pilih periode untuk melihat bulan lainnya. Lampiran gambar dapat ditambahkan melalui Edit kegiatan.";
            header('Location: '.pageUrl('reports',substr($activities[0]['date'],0,7)),true,303);
            exit;
        }
        $summary = summaryFromReportDocx($upload['tmp_name']);
        $summaryImported = true;
        $_SESSION['notice']='Laporan telah dimuat ke ringkasan. Periksa isinya lalu klik Simpan Ringkasan.';
    } catch (InvalidArgumentException $ex) { $summaryError=$ex->getMessage(); }
    catch (PDOException $ex) { $summaryError='Impor kegiatan gagal disimpan. Periksa koneksi database lalu coba kembali.'; }
} elseif ($action === 'save-summary' && $tab === 'reports') {
    if (!validToken() || !$summaryAvailable) { http_response_code(403); exit('Akses ditolak. Muat ulang halaman.'); }
    try {
        $summary = submittedSummary();
        saveSummary($db, $user['id'], $month, $summary);
        $_SESSION['notice'] = "Ringkasan $monthName tersimpan dan siap diunduh di Word.";
        header('Location: '.$returnUrl, true, 303);
        exit;
    } catch (InvalidArgumentException $ex) {
        $summaryError = $ex->getMessage();
    } catch (Throwable $ex) {
        error_log('Gagal menyimpan ringkasan: '.$ex->getCode());
        $summaryError = 'Ringkasan belum tersimpan. Coba lagi.';
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $action !== 'save-manual-report') {
    $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    if (!validToken()) { http_response_code(403); exit('Permintaan tidak valid atau lampiran terlalu besar.'); }
    if (!$isAdmin && ($id || $action === 'delete')) {
        http_response_code(403); exit('Hanya Super Admin yang dapat mengedit atau menghapus kegiatan.');
    }
    if ($id === false || (!$id && (!$canAdd || $action === 'delete'))) {
        http_response_code(403); exit('Akses kegiatan ditolak.');
    }
    if ($id) {
        $query = $db->prepare('SELECT id FROM activities WHERE id = ?');
        $query->execute([$id]);
        if (!$query->fetchColumn()) { http_response_code(404); exit('Kegiatan tidak ditemukan.'); }
        $formEvidence = attachments($db, $id);
    }
    $form = ['id' => $id];
    foreach (['category','date','title','details','english'] as $field) {
        $form[$field] = is_string($_POST[$field] ?? null) ? trim($_POST[$field]) : '';
    }
    $form['category'] = normalizeCategory($form['category']);
    try {
        if ($action === 'delete') {
            $query = $db->prepare('DELETE FROM activities WHERE id = ?');
            $query->execute([$id]);
            if (!$query->rowCount()) throw new InvalidArgumentException('Kegiatan sudah tidak tersedia.');
            $_SESSION['notice'] = 'Kegiatan dihapus.';
            header('Location: ' . $returnUrl, true, 303);
            exit;
        }
        if ($action !== 'save') throw new InvalidArgumentException('Permintaan tidak valid.');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $form['date']);
        if (!isset(CATEGORIES[$form['category']]) || !$date || $date->format('Y-m-d') !== $form['date'] ||
            $form['title'] === '' || $form['details'] === '' || mb_strlen($form['title']) > 150 ||
            mb_strlen($form['details']) > 4000 || mb_strlen($form['english']) > 8000) {
            throw new InvalidArgumentException('Isi tanggal, judul, dan detail kegiatan sesuai batas karakter.');
        }
        $remove = array_map('intval', (array)($_POST['remove'] ?? []));
        $uploads = $_FILES['photos'] ?? ['error' => []];
        $new = [];
        $bytes = 0;
        foreach ($uploads['error'] as $index => $status) {
            if ($status === UPLOAD_ERR_NO_FILE) continue;
            if ($status !== UPLOAD_ERR_OK || $uploads['size'][$index] > 4 * 1024 * 1024) {
                throw new InvalidArgumentException('Setiap foto maksimal 4 MB.');
            }
            $path = $uploads['tmp_name'][$index];
            $info = @getimagesize($path);
            if (!$info || !isset(IMAGE_TYPES[$info['mime']]) || !is_uploaded_file($path)) {
                throw new InvalidArgumentException('Lampiran harus berupa gambar JPG atau PNG.');
            }
            $bytes += $uploads['size'][$index];
            $new[] = [mb_substr(basename(str_replace('\\', '/', $uploads['name'][$index])), 0, 180), $info['mime'], $path];
        }
        if ($form['english'] === '') {
            require_once __DIR__ . '/translation.php';
            try {
                $form['english'] = translateActivityDetails($form['details']);
            } catch (RuntimeException $exception) {
                throw new InvalidArgumentException($exception->getMessage());
            }
        }
        $db->beginTransaction();
        $fields = [$form['category'], $form['date'], $form['title'], $form['details'], $form['english']];
        if ($id) {
            $query = $db->prepare('UPDATE activities SET category=?, date=?, title=?, details=?, english=? WHERE id=?');
            $query->execute([...$fields, $id]);
            if (!$query->rowCount()) throw new InvalidArgumentException('Kegiatan sudah tidak tersedia.');
            $query = $db->prepare('DELETE FROM evidence WHERE id=? AND activity_id=?');
            foreach ($remove as $fileId) $query->execute([$fileId, $id]);
        } else {
            $query = $db->prepare('INSERT INTO activities(category,date,title,details,english,owner_id,unit) VALUES (?,?,?,?,?,?,?)');
            $query->execute([...$fields, $user['id'], $user['unit']]);
            $id = (int)$db->lastInsertId();
        }
        if (count(attachments($db, $id)) + count($new) > 5 || $bytes > 7 * 1024 * 1024) {
            throw new InvalidArgumentException('Maksimal 5 foto per kegiatan dan 7 MB per pengiriman.');
        }
        $query = $db->prepare('INSERT INTO evidence(activity_id,name,mime,data) VALUES (?,?,?,?)');
        foreach ($new as [$name, $mime, $path]) {
            $query->bindValue(1, $id, PDO::PARAM_INT);
            $query->bindValue(2, $name);
            $query->bindValue(3, $mime);
            $query->bindValue(4, file_get_contents($path), PDO::PARAM_LOB);
            $query->execute();
        }
        $db->commit();
        $_SESSION['notice'] = 'Kegiatan berhasil disimpan.';
        $savedMonth = substr($form['date'], 0, 7);
        $destination = $reportScope ? pageUrl('reports', $savedMonth) . '&detail=' .
            ($reportScope === 'all' ? 'all' : $form['category']) : pageUrl($form['category'], $savedMonth);
        header('Location: ' . $destination, true, 303);
        exit;
    } catch (Throwable $exception) {
        if ($db->inTransaction()) $db->rollBack();
        if ($exception instanceof InvalidArgumentException) {
            $error = $exception->getMessage();
        } else {
            error_log((string)$exception);
            $error = 'Penyimpanan gagal. Coba lagi.';
        }
        if ($action === 'delete') $form = null;
    }
} elseif (isset($_GET['edit'])) {
    if (!$isAdmin) {
        http_response_code(403); exit('Hanya Super Admin yang dapat mengedit kegiatan.');
    }
    $query = $db->prepare('SELECT * FROM activities WHERE id=?');
    $query->execute([filter_var($_GET['edit'], FILTER_VALIDATE_INT) ?: 0]);
    $form = $query->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($form) {
        $form['category'] = normalizeCategory($form['category']);
        $formEvidence = attachments($db, (int)$form['id']);
    }
    else { http_response_code(404); $error = 'Kegiatan tidak ditemukan.'; }
}
$notice = $_SESSION['notice'] ?? '';
unset($_SESSION['notice']);
$counts = array_fill_keys(array_keys(CATEGORIES), 0);
foreach ($all as $entry) $counts[$entry['category']]++;
$visible = array_filter($all, fn($row) => $row['category'] === $tab);
$defaultDate = $month === date('Y-m') ? date('Y-m-d') : $month . '-01';
$pageTitle = CATEGORIES[$tab] ?? ($tab === 'manual-report' ? 'Laporan Bulanan Manual' : ($reportScope ? 'Detail Laporan' : 'Laporan Bulanan'));
require __DIR__ . '/view.php';
