<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/session_init.php';
// お気に入り登録・解除API
// GET  ?product_id=123  : 現在の登録状態・登録件数・CSRFトークン
// POST JSON: {csrf, product_id, action:"add"|"remove"}
json_headers();

start_app_session();

function send_json(int $status, array $data): void {
    json_response($data, $status);
}

// 登録件数のGET取得は公開。POSTの登録/解除のみ会員限定。
$userId = session_user_id();
$loggedIn = $userId !== null;
if ($loggedIn) {
    ensure_csrf();
}

$method = request_method();
if ($method !== 'GET' && $method !== 'POST') {
    header('Allow: GET, POST');
    send_json(405, ['ok' => false, 'message' => '許可されていないリクエストです。']);
}

if ($method === 'GET') {
    $input = $_GET;
} else {
    if (!$loggedIn) {
        send_json(401, ['ok' => false, 'message' => 'ログインしてください。']);
    }
    if (!is_json_request()) {
        send_json(415, ['ok' => false, 'message' => 'JSON形式で送信してください。']);
    }
    $input = read_json();
    if (!is_array($input)) {
        send_json(400, ['ok' => false, 'message' => 'リクエストが正しくありません。']);
    }
    if (!valid_csrf($input['csrf'] ?? null)) {
        send_json(403, ['ok' => false, 'message' => '認証情報が無効です。ページを再読み込みしてください。']);
    }
}

$productId = positive_int($input['product_id'] ?? null);
if ($productId === false || $productId === null) {
    send_json(400, ['ok' => false, 'message' => '商品IDが正しくありません。']);
}
$action = $input['action'] ?? '';
if ($method === 'POST' && !in_array($action, ['add', 'remove'], true)) {
    send_json(400, ['ok' => false, 'message' => '操作が正しくありません。']);
}

try {
    $pdo = db();

    if (!product_exists($pdo, $productId)) {
        send_json(404, ['ok' => false, 'message' => '商品が見つかりません。']);
    }

    if ($method === 'POST') {
        if ($action === 'add') {
            // favoritesの主キー(user_id,product_id)で同じ商品は重複登録されない
            $stmt = $pdo->prepare('INSERT INTO favorites (user_id, product_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE product_id = product_id');
            $stmt->execute([$userId, $productId]);
        } else {
            $stmt = $pdo->prepare('DELETE FROM favorites WHERE user_id = ? AND product_id = ?');
            $stmt->execute([$userId, $productId]);
        }
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) AS total,
        COALESCE(MAX(user_id = ?), 0) AS is_favorite FROM favorites WHERE product_id = ?');
    $stmt->execute([$userId, $productId]);
    $summary = $stmt->fetch();
    $isFavorite = $loggedIn && (bool)$summary['is_favorite'];
    $count = (int)$summary['total'];

    send_json(200, [
        'ok' => true,
        'product_id' => (int)$productId,
        'is_favorite' => $isFavorite,
        'count' => $count,
        'csrf' => $loggedIn ? $_SESSION['csrf'] : '',
        'message' => $method === 'POST'
            ? ($isFavorite ? 'お気に入りに登録しました。' : 'お気に入りを解除しました。')
            : '',
    ]);
} catch (PDOException $e) {
    error_log('favorites.php DB error: ' . $e->getMessage());
    send_json(500, ['ok' => false, 'message' => 'サーバーエラーが発生しました。']);
}
