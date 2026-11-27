<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/product_details.php';
json_headers();
if (request_method() !== 'GET') {
    header('Allow: GET');
    fail(405, 'method not allowed');
}

// 先頭ゼロ付きの従来のURLも受け付ける。
$rawId = input_string($_GET, 'id');
$id = ctype_digit($rawId) ? positive_int(ltrim($rawId, '0')) : false;
if ($id === false) fail(400, 'invalid id');

try {
    $pdo = db();

    // ---- 商品本体 ----
    $stmt = $pdo->prepare(
        'SELECT p.*, cat.category_code, c.country_name, m.maker_name
         FROM products p
         JOIN categories cat ON cat.category_id = p.category_id
         LEFT JOIN countries c ON c.country_id = p.country_id
         LEFT JOIN makers m ON m.maker_id = p.maker_id
         WHERE p.product_id = ?'
    );
    $stmt->execute([$id]);
    $product = $stmt->fetch();
    if (!$product) fail(404, 'not found');

    // ---- カテゴリ固有情報 ----
    $details = fetch_product_details($pdo, $product['category_code'], $id);

    // ---- タグ ----
    $stmt = $pdo->prepare(
        'SELECT t.tag_name FROM product_tags pt
         JOIN tags t ON t.tag_id = pt.tag_id
         WHERE pt.product_id = ? ORDER BY t.tag_id'
    );
    $stmt->execute([$id]);
    $tags = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // ---- おすすめの飲み方 ----
    $stmt = $pdo->prepare(
        'SELECT ds.style_name FROM product_drink_styles pds
         JOIN drink_styles ds ON ds.drink_style_id = pds.drink_style_id
         WHERE pds.product_id = ? ORDER BY ds.drink_style_id'
    );
    $stmt->execute([$id]);
    $styles = $stmt->fetchAll(PDO::FETCH_COLUMN);

    json_response([
        'product'      => $product,
        'details'      => $details,
        'tags'         => $tags,
        'drink_styles' => $styles,
    ]);

} catch (PDOException $e) {
    error_log($e->getMessage());
    fail(500, 'server error');
}
