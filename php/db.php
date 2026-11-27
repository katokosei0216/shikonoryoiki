<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

// 環境変数を優先。未設定時のみ既存のローカル開発環境の値を使う。
// 公開環境では専用の最小権限ユーザーを設定すること。
function db_setting(string $key, string $fallback): string {
    $value = getenv($key);
    return $value === false ? $fallback : $value;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            db_setting('SHIKO_DB_DSN', 'mysql:host=localhost;dbname=shikodb;charset=utf8mb4'),
            db_setting('SHIKO_DB_USER', 'root'),
            db_setting('SHIKO_DB_PASS', 'password'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
             PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
             PDO::ATTR_EMULATE_PREPARES => false]
        );
    }
    return $pdo;
}
