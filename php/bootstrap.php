<?php
declare(strict_types=1);

// 共通初期化。エラーの詳細はログにだけ記録する。
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

function json_headers(): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
}

function json_response(array $data, int $status = 200): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function request_method(): string {
    return $_SERVER['REQUEST_METHOD'] ?? 'GET';
}

function is_json_request(): bool {
    $type = explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0];
    return strtolower(trim($type)) === 'application/json';
}

function read_json(): ?array {
    $data = json_decode((string)file_get_contents('php://input'), true);
    return is_array($data) ? $data : null;
}

function input_string(array $input, string $key): string {
    $value = $input[$key] ?? '';
    return is_string($value) ? $value : '';
}

function positive_int(mixed $value): int|false {
    if (!is_int($value) && !is_string($value)) return false;
    return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
}

function product_exists(PDO $pdo, int $id): bool {
    $stmt = $pdo->prepare('SELECT 1 FROM products WHERE product_id = ?');
    $stmt->execute([$id]);
    return (bool)$stmt->fetchColumn();
}

// 検索・詳細APIの従来のエラー形式。
function fail(int $status, string $message): never {
    json_response(['error' => $message], $status);
}
