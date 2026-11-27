<?php
declare(strict_types=1);
require_once __DIR__ . '/search_helpers.php';
json_headers();
if (request_method() !== 'GET') {
    header('Allow: GET');
    fail(405, 'method not allowed');
}

const PER_PAGE = 20;
const CATEGORY_CODE = 'cigarette';

try {
    $pdo = db();

    // ---- カテゴリ（cigarette 固定）----
    $stmt = $pdo->prepare('SELECT category_id FROM categories WHERE category_code = ?');
    $stmt->execute([CATEGORY_CODE]);
    $categoryId = $stmt->fetchColumn();
    if ($categoryId === false) fail(400, 'category "' . CATEGORY_CODE . '" not found');
    $categoryId = (int)$categoryId;

    // ---- 絞り込み候補の取得（mode=options）----
    if (in_str('mode') === 'options') {
        $brands = cigarette_options($pdo, $categoryId);
        $makers = maker_options($pdo, $categoryId);

        json_response(['brands' => $brands, 'makers' => $makers]);
    }

    // ---- 検索条件 ----
    $where  = ['p.category_id = ?'];
    $params = [$categoryId];

    if (($kw = in_str('keyword')) !== '') {
        $where[]  = 'p.product_name LIKE ?';
        $params[] = like($kw);
    }

    if (($m = in_str('maker')) !== '') {
        $where[]  = 'm.maker_name LIKE ?';
        $params[] = like($m);
    }

    add_range_filters($where, $params, [['price_min', 'price_max', 'p.price']]);
    add_cigarette_filters($where, $params, '');

    // ---- 並び順（ホワイトリスト）----
    $orders = [
        'rank'       => 'p.product_id ASC',                       // xlsxの比較順（401〜500）
        'tar_asc'    => 'td.tar_mg ASC, p.product_id ASC',
        'tar_desc'   => 'td.tar_mg DESC, p.product_id ASC',
        'nic_asc'    => 'td.nicotine_mg ASC, p.product_id ASC',
        'price_asc'  => 'p.price ASC, p.product_id ASC',
        'price_desc' => 'p.price DESC, p.product_id ASC',
    ];
    $orderSql = $orders[in_str('sort')] ?? $orders['rank'];

    // ---- 実行 ----
    $fromSql = 'FROM products p
                JOIN tobacco_details td ON td.product_id = p.product_id
                LEFT JOIN makers m ON m.maker_id = p.maker_id
                WHERE ' . implode(' AND ', $where);

    json_response(search_page($pdo, CATEGORY_CODE,
        'p.product_id, p.product_name, p.price, p.image_path,
         m.maker_name, td.brand, td.flavor_type, td.tar_mg, td.nicotine_mg',
        $fromSql, $orderSql, $params, PER_PAGE));

} catch (PDOException $e) {
    error_log($e->getMessage());
    fail(500, 'server error');
}
