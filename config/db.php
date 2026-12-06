<?php

function loadLocalEnv(string $filePath): void
{
    if (!file_exists($filePath)) {
        return;
    }

    $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }

        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value, " \t\n\r\0\x0B\"'");

        if (getenv($key) === false) {
            putenv("$key=$value");
            $_ENV[$key] = $value;
        }
    }
}

function getDbConnection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    loadLocalEnv(__DIR__ . '/../.env');
    date_default_timezone_set(getenv('APP_TIMEZONE') ?: 'Asia/Jakarta');

    $host    = getenv('DB_HOST') ?: '';
    $port    = getenv('DB_PORT') ?: '5432';
    $name    = getenv('DB_NAME') ?: 'postgres';
    $user    = getenv('DB_USER') ?: '';
    $pass    = getenv('DB_PASS') ?: '';
    $sslMode = getenv('DB_SSLMODE') ?: 'prefer';

    if ($host === '' || $user === '') {
        throw new RuntimeException('Konfigurasi database belum lengkap (DB_HOST / DB_USER kosong).');
    }

    $dsn = "pgsql:host={$host};port={$port};dbname={$name};sslmode={$sslMode}";

    try {
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        return $pdo;
    } catch (PDOException $e) {
        error_log('SIMPELFAS DB connection failed: ' . $e->getMessage());
        throw new RuntimeException('Koneksi database gagal.', 0, $e);
    }
}