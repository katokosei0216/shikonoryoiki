<?php
declare(strict_types=1);

function fetch_product_details(PDO $pdo, string $category, int $id): array {
    $details = [];
    switch ($category) {
        case 'whisky':
            $stmt = $pdo->prepare('SELECT is_smoky, is_grain, is_malt, is_blended FROM whisky_details WHERE product_id = ?');
            break;
        case 'sake':
            $stmt = $pdo->prepare('SELECT prefecture, is_easy_to_drink, is_dry, is_sweet FROM sake_details WHERE product_id = ?');
            break;
        case 'wine':
            $stmt = $pdo->prepare('SELECT wine_type, grape FROM wine_details WHERE product_id = ?');
            break;
        case 'cigarette':
            // 銘柄、香味、表示値、入数、サイズ、包材、香味のフラグを全取得する。
            // 商品名・価格・メーカー・説明文は上の products JOIN から取得済み。
            $stmt = $pdo->prepare(
                'SELECT brand, flavor_type, tar_mg, nicotine_mg, pack_count,
                        is_short, is_king, is_long, is_slim,
                        is_regular, is_menthol, is_flavor,
                        is_soft, is_box, is_capsule
                 FROM tobacco_details WHERE product_id = ?'
            );
            break;
        case 'vape':
            // IQOS用: vape_details の全商品属性とスコアを取得する。
            // 香り・コク・説明文は products.* から取得済み。未評価は NULL のまま返す。
            $stmt = $pdo->prepare(
                'SELECT product_line, strength_score, is_iluma_compatible,
                        is_legacy_compatible, is_regular, is_menthol,
                        is_strong_flavor, is_capsule, type_label
                 FROM vape_details WHERE product_id = ?'
            );
            break;
        case 'cocktail':
            $stmt = $pdo->prepare(
                'SELECT cd.method, cd.is_smoke, cd.glass_size, f.fruit_name, bl.base_liquor_name
                 FROM cocktail_details cd
                 LEFT JOIN fruits f ON f.fruit_id = cd.fruit_id
                 LEFT JOIN base_liquors bl ON bl.base_liquor_id = cd.base_liquor_id
                 WHERE cd.product_id = ?'
            );
            break;
        default:
            $stmt = null;
    }
    if ($stmt) {
        $stmt->execute([$id]);
        $details = $stmt->fetch() ?: [];
    }

    return $details;
}
