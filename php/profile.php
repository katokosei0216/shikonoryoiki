<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/session_init.php';
require_once __DIR__ . '/validation.php';
// php/profile.php : マイページ用API
//   GET  … ログイン中のユーザー「自身」の情報・お気に入り・コメント履歴をJSONで返す
//   POST … ユーザー名 / メールアドレス / パスワードの更新
json_headers();

start_app_session();

function respond(int $status, array $body): void {
    json_response($body, $status);
}

// ===== ログイン確認 =====
// ユーザーIDは必ずセッションから取る(画面から送られた値は使わない)
if (($userId = session_user_id()) === null) {
    respond(401, ['ok' => false, 'message' => 'ログインしてください。']);
}

// 更新リクエストの正当性を確認するための合言葉(CSRF対策)
ensure_csrf();

if (!in_array(request_method(), ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    respond(405, ['ok' => false, 'message' => '許可されていないリクエストです。']);
}
if (request_method() === 'POST') {
    // JSON以外は受け付けない(別サイトのフォームからの送信を防ぐ)
    if (!is_json_request()) {
        respond(415, ['ok' => false, 'message' => '不正なリクエストです。']);
    }
    $input = read_json();
    if (!is_array($input)) {
        respond(400, ['ok' => false, 'message' => '不正なリクエストです。']);
    }

    // 合言葉の確認
    if (!valid_csrf($input['csrf'] ?? null)) {
        respond(403, ['ok' => false, 'message' => '不正なリクエストです。ページを再読み込みしてください。']);
    }
}

try {
    $pdo = db();
} catch (PDOException $e) {
    error_log('DB接続失敗: ' . $e->getMessage());
    respond(500, ['ok' => false, 'message' => 'サーバーエラーが発生しました。']);
}

try {
    // ログイン中のユーザー本人の行を取得
    $stmt = $pdo->prepare('SELECT user_id, user_name, email, password_hash FROM users WHERE user_id = ?');
    $stmt->execute([$userId]);
    $account = $stmt->fetch();

    if (!$account) {
        // セッションは残っているのにユーザーが存在しない(削除された等)
        clear_app_session();
        respond(401, ['ok' => false, 'message' => 'ログインしてください。']);
    }

    // ==================== GET: マイページのデータ取得 ====================
    if (request_method() === 'GET') {

        // お気に入り(自分の分だけ)
        $stmt = $pdo->prepare(
            'SELECT p.product_id, p.product_name, c.category_code, c.category_name
               FROM favorites f
               JOIN products   p ON p.product_id  = f.product_id
               JOIN categories c ON c.category_id = p.category_id
              WHERE f.user_id = ?
              ORDER BY f.created_at DESC
              LIMIT 500'
        );
        $stmt->execute([$userId]);
        $favorites = $stmt->fetchAll();

        // 投稿コメント(自分の分だけ)
        $stmt = $pdo->prepare(
            'SELECT r.review_id, p.product_id, p.product_name, c.category_code, c.category_name,
                    r.rating, r.comment, r.created_at
               FROM reviews r
               JOIN products   p ON p.product_id  = r.product_id
               JOIN categories c ON c.category_id = p.category_id
              WHERE r.user_id = ?
              ORDER BY r.created_at DESC, r.review_id DESC
              LIMIT 500'
        );
        $stmt->execute([$userId]);
        $reviews = $stmt->fetchAll();

        respond(200, [
            'ok'        => true,
            'csrf'      => $_SESSION['csrf'],
            'user'      => ['user_name' => $account['user_name'], 'email' => $account['email']],
            'favorites' => $favorites,
            'reviews'   => $reviews,
        ]);
    }

    foreach (['name', 'email', 'newPassword', 'currentPassword'] as $key) {
        if (array_key_exists($key, $input) && !is_string($input[$key])) {
            respond(400, ['ok' => false, 'message' => '入力値が正しくありません。']);
        }
    }
    $name            = trim(input_string($input, 'name'));
    $email           = trim(input_string($input, 'email'));
    $newPassword     = input_string($input, 'newPassword');
    $currentPassword = input_string($input, 'currentPassword');

    // ----- 入力チェック -----
    if (!valid_user_name($name)) {
        respond(400, ['ok' => false, 'message' => 'ユーザー名は1〜50文字で入力してください。']);
    }
    if (!valid_email($email)) {
        respond(400, ['ok' => false, 'message' => '有効なメールアドレスを入力してください。']);
    }
    if ($newPassword !== '' && ($error = new_password_error($newPassword)) !== null) {
        respond(400, ['ok' => false, 'message' => $error]);
    }

    $emailChanged    = (mb_strtolower($email) !== mb_strtolower($account['email']));
    $passwordChanged = ($newPassword !== '');

    // ----- メール・パスワードを変えるときは、現在のパスワードで本人確認 -----
    if ($emailChanged || $passwordChanged) {
        if ($currentPassword === '') {
            respond(400, ['ok' => false, 'message' => '現在のパスワードを入力してください。']);
        }
        if (!verify_account_password($currentPassword, $account['password_hash'])) {
            respond(403, ['ok' => false, 'message' => '現在のパスワードが正しくありません。']);
        }
    }

    // ----- 他のユーザーが使っているメールアドレスではないか -----
    if ($emailChanged) {
        $stmt = $pdo->prepare('SELECT user_id FROM users WHERE email = ? AND user_id <> ?');
        $stmt->execute([$email, $userId]);
        if ($stmt->fetch()) {
            respond(409, ['ok' => false, 'message' => 'このメールアドレスは既に使用されています。']);
        }
    }

    // ----- 更新(自分の行だけ) -----
    if ($passwordChanged) {
        $stmt = $pdo->prepare('UPDATE users SET user_name = ?, email = ?, password_hash = ? WHERE user_id = ?');
        $stmt->execute([$name, $email, password_hash($newPassword, PASSWORD_DEFAULT), $userId]);
        session_regenerate_id(true);   // パスワードを変えたので、セッションIDを新しくする
    } else {
        $stmt = $pdo->prepare('UPDATE users SET user_name = ?, email = ? WHERE user_id = ?');
        $stmt->execute([$name, $email, $userId]);
    }

    $_SESSION['user_name'] = $name;

    respond(200, ['ok' => true, 'message' => '変更を保存しました。']);

} catch (PDOException $e) {
    // 同時に登録されるなどで、メールの重複(UNIQUE制約違反)になった場合
    if ($e->getCode() === '23000') {
        respond(409, ['ok' => false, 'message' => 'このメールアドレスは既に使用されています。']);
    }
    error_log('profile.php エラー: ' . $e->getMessage());
    respond(500, ['ok' => false, 'message' => 'サーバーエラーが発生しました。']);
}
