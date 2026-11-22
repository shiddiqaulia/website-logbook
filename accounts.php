<?php
declare(strict_types=1);

const UNITS = ['enterprise-it' => 'Enterprise IT'];

function postString(string $name): string {
    return is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
}

function validToken(): bool {
    return hash_equals($_SESSION['token'], postString('token'));
}

function signIn(int $id): never {
    session_regenerate_id(true);
    $_SESSION = ['user_id' => $id, 'token' => bin2hex(random_bytes(32))];
    header('Location: ./', true, 303);
    exit;
}

function validatedEmail(): string {
    $email = strtolower(trim(postString('email')));
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Masukkan alamat email yang valid.');
    }
    return $email;
}

function newAccountFields(): array {
    $name = trim(postString('name'));
    $password = postString('password');
    if ($name === '' || mb_strlen($name) > 120) {
        throw new InvalidArgumentException('Isi nama lengkap hingga 120 karakter.');
    }
    if ($password === '') {
        throw new InvalidArgumentException('Isi kata sandi.');
    }
    return [$name, validatedEmail(), password_hash($password, PASSWORD_ARGON2ID)];
}

function verifyAccountPassword(string $password, string $hash): bool {
    // Bcrypt truncates input; only older hashes need this compatibility check.
    if (password_get_info($hash)['algoName'] === 'bcrypt' &&
        (strlen($password) > 72 || str_contains($password, "\0"))) {
        return false;
    }
    return password_verify($password, $hash);
}

function loginAllowed(PDO $db): bool {
    $now = time();
    $cutoff = $now - 300;
    $bucket = $_SERVER['REMOTE_ADDR'] ?? '';
    $db->beginTransaction();
    try {
        $query = $db->prepare('INSERT INTO login_attempts(bucket, window_start, attempts) VALUES (?, ?, 1)
            ON DUPLICATE KEY UPDATE
                attempts = IF(window_start <= ?, 1, LEAST(attempts + 1, 13)),
                window_start = IF(window_start <= ?, VALUES(window_start), window_start)');
        $query->execute([$bucket, $now, $cutoff, $cutoff]);
        $query = $db->prepare('SELECT attempts FROM login_attempts WHERE bucket = ?');
        $query->execute([$bucket]);
        $allowed = (int)$query->fetchColumn() <= 12;
        $db->commit();
        return $allowed;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}
