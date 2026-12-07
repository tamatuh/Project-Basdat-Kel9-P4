<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

define('BASE_PATH', dirname(__DIR__));

function load_env_file(string $path): void
{
    if (!is_file($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }

        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if ($key !== '' && getenv($key) === false) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }
}

load_env_file(BASE_PATH . '/.env');

function env_value(string $key, string $default = ''): string
{
    $value = getenv($key);
    return $value === false ? $default : $value;
}

function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function rupiah(mixed $value): string
{
    return 'Rp' . number_format((float)$value, 0, ',', '.');
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = env_value('DB_HOST', '127.0.0.1');
    $port = env_value('DB_PORT', '5432');
    $name = env_value('DB_NAME', 'SistemManajemenBarbershop');
    $user = env_value('DB_USER', 'postgres');
    $pass = env_value('DB_PASS');

    $dsn = "pgsql:host={$host};port={$port};dbname={$name}";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $pdo->exec("SET TIME ZONE 'Asia/Jakarta'");
    return $pdo;
}

function db_is_available(): bool
{
    try {
        db()->query('SELECT 1');
        return true;
    } catch (Throwable $error) {
        return false;
    }
}

function page_start(string $title, string $area = 'public'): void
{
    $pageTitle = e($title);
    $areaClass = e($area);
    echo <<<HTML
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="light">
  <title>{$pageTitle} — Barbershop</title>
  <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body class="area-{$areaClass}">
HTML;
}

function page_end(): void
{
    echo "</body></html>";
}

function database_notice(): void
{
    echo '<div class="notice notice-warning"><strong>Database belum terhubung.</strong><br>'
       . 'Periksa file .env, nama database, password PostgreSQL, dan ekstensi pdo_pgsql. '
       . 'Halaman ini tetap bisa dibuka, tetapi data langsung dari PostgreSQL belum dapat ditampilkan.'
       . '</div>';
}
