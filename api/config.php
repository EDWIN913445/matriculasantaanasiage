<?php
declare(strict_types=1);
date_default_timezone_set(getenv('IE22627_TIMEZONE') ?: 'America/Lima');
require_once __DIR__ . '/Autoload.php';
require_once __DIR__ . '/Composicion.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = getenv('IE22627_DB_HOST') ?: '127.0.0.1';
    $port = getenv('IE22627_DB_PORT') ?: '3306';
    $name = getenv('IE22627_DB_NAME') ?: 'ie_22627';
    $user = getenv('IE22627_DB_USER') ?: 'root';
    $password = getenv('IE22627_DB_PASSWORD') ?: '';
    if (getenv('IE22627_ENV') === 'production' && (!$password || $user === 'root' || !getenv('IE22627_DB_NAME'))) {
        throw new RuntimeException('Production database credentials must be explicitly configured with a restricted account.');
    }

    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
        $user,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    return $pdo;
}

function jsonResponse(mixed $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function requestJson(): array
{
    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw ?: '', true);
    if (!is_array($decoded)) {
        jsonResponse(['error' => 'El cuerpo de la solicitud no contiene JSON válido.'], 400);
    }
    return $decoded;
}
