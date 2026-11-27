<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/session_init.php';
// php/review.php : 口コミ・評価(一覧 / 投稿・更新 / 削除)
//   GET  ?product_id=N
//        … その商品の口コミ一覧・平均・自分の口コミ・合言葉(csrf)
//   POST {"csrf":"...", "action":"save", "product_id":N, "rating":1〜5, "comment":"..."}
//        … 投稿。自分が既に書いている商品なら、その口コミを更新する(1人1商品につき1件)
//   POST {"csrf":"...", "action":"delete", "review_id":N}
//        … 自分の口コミを削除する(他の人の口コミは消せない)
json_headers();

start_app_session();

const MAX_COMMENT = 1000;   // コメントの最大文字数
const LIST_LIMIT  = 200;    // 一覧に出す最大件数

// GET: 未ログインでも他の利用者の口コミと平均評価を閲覧可能。
// POST: ログインした本人のみ投稿・更新・削除できる。
$uid = session_user_id();
if (request_method() !== 'GET' && $uid === null) {
    json_response(['ok' => false, 'message' => 'ログインしてください。'], 401);
}
if ($uid !== null) {
    ensure_csrf();
}

if (!in_array(request_method(), ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    json_response(['ok' => false, 'message' => '許可されていないリクエストです。'], 405);
}
if (request_method() === 'GET') {
    $pid = positive_int($_GET['product_id'] ?? null);
    if ($pid === false) json_response(['ok' => false, 'message' => '商品が指定されていません。'], 400);
} else {
    // JSON以外は受け付けない(別サイトのフォームからの送信を防ぐ)
    if (!is_json_request()) {
        json_response(['ok' => false, 'message' => '不正なリクエストです。'], 415);
    }
    $data = read_json();
    if (!is_array($data)) {
        json_response(['ok' => false, 'message' => '不正なリクエストです。'], 400);
    }

    // 合言葉の確認
    if (!valid_csrf($data['csrf'] ?? null)) {
        json_response(['ok' => false, 'message' => '不正なリクエストです。ページを再読み込みしてください。'], 403);
    }

}

try {
    $pdo = db();
} catch (PDOException $e) {
    error_log('DB接続失敗: ' . $e->getMessage());
    json_response(['ok' => false, 'message' => 'サーバーエラーが発生しました。'], 500);
}

try {

    // ============================================================
    // GET: 口コミ一覧
    // ============================================================
    if (request_method() === 'GET') {
        if (!product_exists($pdo, $pid)) {
            json_response(['ok' => false, 'message' => '商品が見つかりません。'], 404);
        }

        // 件数と平均
        $stmt = $pdo->prepare('SELECT COUNT(*) AS cnt, AVG(rating) AS avg_rating FROM reviews WHERE product_id = ?');
        $stmt->execute([$pid]);
        $sum = $stmt->fetch();

        // 口コミ一覧(新しい順)
        $stmt = $pdo->prepare('
            SELECT r.review_id, r.user_id, u.user_name, r.rating, r.comment, r.created_at
              FROM reviews r
              JOIN users u ON u.user_id = r.user_id
             WHERE r.product_id = ?
             ORDER BY r.created_at DESC, r.review_id DESC
             LIMIT ' . LIST_LIMIT
        );
        $stmt->execute([$pid]);
        $reviews = [];
        foreach ($stmt->fetchAll() as $row) {
            $reviews[] = [
                'review_id'  => (int)$row['review_id'],
                'user_name'  => $row['user_name'],
                'rating'     => (int)$row['rating'],
                'comment'    => $row['comment'],
                'created_at' => $row['created_at'],
                'is_mine'    => ($uid !== null && (int)$row['user_id'] === $uid),   // 他のユーザーのIDは返さない
            ];
        }

        // 自分の口コミ(一覧の件数制限に関係なく、必ず取得する)
        $mine = null;
        if ($uid !== null) {
            $stmt = $pdo->prepare('
                SELECT review_id, rating, comment FROM reviews
                 WHERE user_id = ? AND product_id = ?
                 ORDER BY review_id DESC LIMIT 1
            ');
            $stmt->execute([$uid, $pid]);
            $mine = $stmt->fetch() ?: null;
        }
        if ($mine) {
            $mine = ['review_id' => (int)$mine['review_id'], 'rating' => (int)$mine['rating'], 'comment' => $mine['comment']];
        }

        json_response([
            'ok'      => true,
            'csrf'    => $uid !== null ? $_SESSION['csrf'] : '',
            'summary' => [
                'count'   => (int)$sum['cnt'],
                'average' => $sum['avg_rating'] === null ? null : round((float)$sum['avg_rating'], 1),
            ],
            'mine'    => $mine,
            'reviews' => $reviews,
        ]);
    }

    $action = $data['action'] ?? '';

    // ---------- 投稿・更新 ----------
    if ($action === 'save') {
        $pid    = positive_int($data['product_id'] ?? null);
        $rating = positive_int($data['rating'] ?? null);
        $comment = $data['comment'] ?? '';

        if ($pid === false) {
            json_response(['ok' => false, 'message' => '商品が指定されていません。'], 400);
        }
        if ($rating === false || $rating > 5) {
            json_response(['ok' => false, 'message' => '星の数は1〜5で選んでください。'], 400);
        }
        if (!is_string($comment) || !mb_check_encoding($comment, 'UTF-8')) {
            json_response(['ok' => false, 'message' => 'コメントが正しくありません。'], 400);
        }
        $comment = trim($comment);
        if ($comment === '') {
            json_response(['ok' => false, 'message' => 'コメントを入力してください。'], 400);
        }
        if (mb_strlen($comment, 'UTF-8') > MAX_COMMENT) {
            json_response(['ok' => false, 'message' => 'コメントは' . MAX_COMMENT . '文字以内で入力してください。'], 400);
        }
        if (!product_exists($pdo, $pid)) {
            json_response(['ok' => false, 'message' => '商品が見つかりません。'], 404);
        }
        // 同じユーザーから同時投稿されても、商品ごとに重複しないようにユーザー行をロック。
        // SQLスキーマを変更せず、既存のレビュー保存形式を維持する。
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT user_id FROM users WHERE user_id = ? FOR UPDATE');
        $lock->execute([$uid]);
        if (!$lock->fetchColumn()) {
            $pdo->rollBack();
            json_response(['ok' => false, 'message' => 'ログインし直してください。'], 401);
        }

        // 自分がこの商品に書いた口コミがあるか
        $stmt = $pdo->prepare('SELECT review_id FROM reviews WHERE user_id = ? AND product_id = ? ORDER BY review_id DESC LIMIT 1');
        $stmt->execute([$uid, $pid]);
        $existingId = $stmt->fetchColumn();

        if ($existingId !== false) {
            $stmt = $pdo->prepare('UPDATE reviews SET rating = ?, comment = ? WHERE review_id = ? AND user_id = ?');
            $stmt->execute([$rating, $comment, $existingId, $uid]);
            $pdo->commit();
            json_response(['ok' => true, 'message' => '口コミを更新しました。', 'review_id' => (int)$existingId]);
        }

        $stmt = $pdo->prepare('INSERT INTO reviews (user_id, product_id, rating, comment) VALUES (?, ?, ?, ?)');
        $stmt->execute([$uid, $pid, $rating, $comment]);
        $newId = (int)$pdo->lastInsertId();
        $pdo->commit();
        json_response(['ok' => true, 'message' => '口コミを投稿しました。', 'review_id' => $newId]);
    }

    // ---------- 削除 ----------
    if ($action === 'delete') {
        $rid = positive_int($data['review_id'] ?? null);
        if ($rid === false) {
            json_response(['ok' => false, 'message' => '口コミが指定されていません。'], 400);
        }

        // ★自分の口コミだけを消す(user_id を条件に入れているので、他の人の口コミは消せない)
        $stmt = $pdo->prepare('DELETE FROM reviews WHERE review_id = ? AND user_id = ?');
        $stmt->execute([$rid, $uid]);
        if ($stmt->rowCount() === 0) {
            json_response(['ok' => false, 'message' => '口コミが見つかりません。'], 404);
        }
        json_response(['ok' => true, 'message' => '口コミを削除しました。']);
    }

    json_response(['ok' => false, 'message' => '不正なリクエストです。'], 400);

} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    // 同時に投稿されて、1人1商品1件の制限(UNIQUE)に当たった場合
    if ($e->getCode() === '23000') {
        json_response(['ok' => false, 'message' => '既に投稿済みです。ページを再読み込みしてください。'], 409);
    }
    error_log('review.php エラー: ' . $e->getMessage());
    json_response(['ok' => false, 'message' => 'サーバーエラーが発生しました。'], 500);
}
