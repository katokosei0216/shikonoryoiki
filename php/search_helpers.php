<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

// ---- 入力ヘルパー ----
function in_str(string $key): string {
    $v = $_GET[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}
function in_num(string $key): ?float {
    // パラメータが送信されていない場合
    if (!array_key_exists($key, $_GET)) {
        return null;
    }

    $v = $_GET[$key];

    // 文字列以外（配列など）の入力を拒否
    if (!is_string($v)) {
        fail(400, $key . ' must be numeric');
    }

    $v = trim($v);

    // 空欄の場合は検索条件なし
    if ($v === '') {
        return null;
    }

    // 数値以外の入力を拒否
    if (!is_numeric($v)) {
        fail(400, $key . ' must be numeric');
    }

    $number = (float)$v;

    // 無限大などの不正な数値を拒否
    if (!is_finite($number)) {
        fail(400, $key . ' must be a finite number');
    }

    return $number;
}
function in_score(string $key): ?int {
    $v = in_str($key);
    return (ctype_digit($v) && (int)$v >= 1 && (int)$v <= 5) ? (int)$v : null;
}
/** 複数選択（name="xxx[]"）。$allowed が null なら任意の文字列を許可 */
function in_list(string $key, ?array $allowed = null): array {
    $v = $_GET[$key] ?? [];
    if (!is_array($v)) $v = [$v];
    $v = array_values(array_unique(array_filter(
        array_map(fn($x) => is_string($x) ? trim($x) : '', $v),
        fn($x) => $x !== ''
    )));
    if ($allowed !== null) $v = array_values(array_intersect($v, $allowed));
    return array_slice($v, 0, 30); // 上限
}
function like(string $s): string {
    return '%' . addcslashes($s, '%_\\') . '%';
}
function placeholders(array $a): string {
    return implode(',', array_fill(0, count($a), '?'));
}

function add_range_filters(array &$where, array &$params, array $ranges): void {
    foreach ($ranges as [$minKey, $maxKey, $col]) {
        if (($v = in_num($minKey)) !== null) { $where[] = "$col >= ?"; $params[] = $v; }
        if (($v = in_num($maxKey)) !== null) { $where[] = "$col <= ?"; $params[] = $v; }
    }
}

function add_flag_group(array &$where, string $key, array $map): void {
    $conditions = [];
    foreach (in_list($key, array_keys($map)) as $name) {
        $conditions[] = $map[$name] . ' = 1';
    }
    if ($conditions) $where[] = '(' . implode(' OR ', $conditions) . ')';
}

function add_cigarette_filters(array &$where, array &$params, string $prefix): void {
    if (($brand = in_str('brand')) !== '') {
        $where[] = 'td.brand LIKE ?';
        $params[] = like($brand);
    }
    add_range_filters($where, $params, [
        ['tar_min', 'tar_max', 'td.tar_mg'],
        ['nic_min', 'nic_max', 'td.nicotine_mg'],
    ]);
    $groups = [
        'flavor' => ['regular' => 'td.is_regular', 'menthol' => 'td.is_menthol',
                     'capsule' => 'td.is_capsule', 'flavor' => 'td.is_flavor'],
        'size' => ['short' => 'td.is_short', 'king' => 'td.is_king',
                   'long' => 'td.is_long', 'slim' => 'td.is_slim'],
        'pack' => ['soft' => 'td.is_soft', 'box' => 'td.is_box'],
    ];
    foreach ($groups as $key => $map) add_flag_group($where, $prefix . $key, $map);
}

// SQL断片は固定のコード内定義のみ。利用者入力は必ずプレースホルダーで渡す。
function search_page(PDO $pdo, string $category, string $select, string $fromSql,
                     string $orderSql, array $params, int $perPage): array {
    // OFFSETの整数オーバーフローと極端なページ指定を防ぐ。
    $page = min(intdiv(PHP_INT_MAX, $perPage), max(1, (int)(in_str('page') ?: 1)));
    $offset = ($page - 1) * $perPage;
    $stmt = $pdo->prepare("SELECT COUNT(*) $fromSql");
    $stmt->execute($params);
    $total = (int)$stmt->fetchColumn();
    $items = [];
    if ($offset < $total) {
        $stmt = $pdo->prepare("SELECT $select $fromSql ORDER BY $orderSql LIMIT $perPage OFFSET $offset");
        $stmt->execute($params);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    return ['category' => $category, 'total' => $total, 'page' => $page,
            'per_page' => $perPage, 'items' => $items];
}

function cigarette_options(PDO $pdo, int $categoryId): array {
    $stmt = $pdo->prepare("SELECT DISTINCT td.brand FROM products p
        JOIN tobacco_details td ON td.product_id = p.product_id
        WHERE p.category_id = ? AND td.brand <> '' ORDER BY td.brand");
    $stmt->execute([$categoryId]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

function maker_options(PDO $pdo, int $categoryId): array {
    $stmt = $pdo->prepare("SELECT DISTINCT m.maker_name FROM products p
        JOIN makers m ON m.maker_id = p.maker_id
        WHERE p.category_id = ? AND m.maker_name IS NOT NULL AND m.maker_name <> ''
        ORDER BY m.maker_name");
    $stmt->execute([$categoryId]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}
