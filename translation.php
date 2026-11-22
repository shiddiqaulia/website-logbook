<?php
declare(strict_types=1);

function translateRequest(): never {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $token = $_POST['token'] ?? null;
    if (!is_string($token) || !hash_equals($_SESSION['token'], $token)) {
        http_response_code(403);
        echo json_encode(['error' => 'Sesi berakhir. Muat ulang halaman.']);
        exit;
    }
    session_write_close();
    $source = $_POST['details'] ?? null;
    if (!is_string($source) || !mb_check_encoding($source, 'UTF-8') ||
        trim($source) === '' || mb_strlen($source) > 4000) {
        http_response_code(422);
        echo json_encode(['error' => 'Isi detail kegiatan hingga 4.000 karakter.']);
        exit;
    }

    try {
        echo json_encode(['translation' => translateActivityDetails($source)], JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (RuntimeException $exception) {
        http_response_code(503);
        echo json_encode(['error' => $exception->getMessage()]);
    }
    exit;
}

function translateActivityDetails(string $source): string {
    $node = getenv('LOGBOOK_NODE');
    if (!$node) {
        $windowsNode = (getenv('ProgramFiles') ?: 'C:/Program Files') . '/nodejs/node.exe';
        $node = PHP_OS_FAMILY === 'Windows' && is_file($windowsNode) ? $windowsNode : 'node';
    }
    $directory = __DIR__ . '/storage/translation';
    set_time_limit(120);
    $process = @proc_open([$node, $directory . '/translate.mjs'], [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'a'],
    ], $pipes, $directory, null, ['bypass_shell' => true]);
    if (is_resource($process)) {
        fwrite($pipes[0], $source);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $status = proc_close($process);
        $result = json_decode($output ?: '', true);
        $translation = $result['translation'] ?? '';
        if ($status === 0 && is_string($translation) && $translation !== '') {
            if (mb_strlen($translation) <= 8000) {
                return $translation;
            }
            throw new RuntimeException('Hasil terjemahan terlalu panjang. Ringkas detail kegiatan atau isi terjemahan secara manual.');
        }
    }
    throw new RuntimeException('Penerjemah lokal belum dapat memproses teks. Coba lagi atau isi terjemahan secara manual.');
}
