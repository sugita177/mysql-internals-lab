<?php

declare(strict_types=1);

/**
 * Phase 6-2 演習: NULL の 3 値論理（NOT IN の罠）と照合順序（Collation）のバグ再現
 *
 * 使い方:
 *   docker compose exec php php exercises/phase6/02_null_and_collation.php
 */

require __DIR__ . '/../../bootstrap.php';

use Illuminate\Database\Capsule\Manager as Capsule;

$conn = Capsule::connection();

// ============================================================
// 実験 1: NOT IN (サブクエリ) に NULL が 1 件混ざると 0 件になる罠
// ============================================================
echo "=== 実験 1: NOT IN と NULL の 3 値論理 ===\n";

// TODO 1: 以下の 2 つのクエリを実行して、返却件数の違いを確認しよう
//   A) legacy_customers から id NOT IN (SELECT 1 AS cid UNION ALL SELECT NULL AS cid) を検索
//   B) 同じ除外リスト (1, NULL) に対して NOT EXISTS を使って検索
//      （例: WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 AS cid UNION ALL SELECT NULL AS cid) ex WHERE ex.cid = legacy_customers.id)）
$rowsNotIn = $conn->select(
    'SELECT id FROM legacy_customers WHERE id NOT IN (SELECT 1 AS cid UNION ALL SELECT NULL AS cid)'
);
$rowsNotExists = $conn->select(
    'SELECT id FROM legacy_customers WHERE NOT EXISTS (SELECT 1 FROM (SELECT 1 AS cid UNION ALL SELECT NULL AS cid) ex WHERE ex.cid = legacy_customers.id)'
);

echo 'NOT IN (1, NULL) の取得件数:     ' . count($rowsNotIn) . " 件\n";
echo 'NOT EXISTS (1, NULL) の取得件数: ' . count($rowsNotExists) . " 件\n\n";

// ============================================================
// 実験 2: 照合順序（Collation）による文字列比較の違い
// ============================================================
echo "=== 実験 2: Collation による一致判定の違い (1=一致, 0=不一致) ===\n";

// TODO 2: 以下の比較を SELECT で実行し、各 Collation で 1 と 0 のどちらになるか観測しよう
//   1) 'ABC' = 'abc' COLLATE utf8mb4_0900_ai_ci  vs  COLLATE utf8mb4_bin
//   2) 'はは' = 'ぱぱ' COLLATE utf8mb4_0900_ai_ci vs  COLLATE utf8mb4_0900_as_cs
//   3) '🍣' = '🍺' COLLATE utf8mb4_general_ci     vs  COLLATE utf8mb4_0900_ai_ci
$collationChecks = [
    'ABC vs abc (0900_ai_ci)' => "SELECT ('ABC' = 'abc' COLLATE utf8mb4_0900_ai_ci) AS matched",
    'ABC vs abc (utf8mb4_bin)' => "SELECT ('ABC' = 'abc' COLLATE utf8mb4_bin) AS matched",
    'はは vs ぱぱ (0900_ai_ci)' => "SELECT ('はは' = 'ぱぱ' COLLATE utf8mb4_0900_ai_ci) AS matched",
    'はは vs ぱぱ (0900_as_cs)' => "SELECT ('はは' = 'ぱぱ' COLLATE utf8mb4_0900_as_cs) AS matched",
    '🍣 vs 🍺 (general_ci)' => "SELECT ('🍣' = '🍺' COLLATE utf8mb4_general_ci) AS matched",
    '🍣 vs 🍺 (0900_ai_ci)' => "SELECT ('🍣' = '🍺' COLLATE utf8mb4_0900_ai_ci) AS matched",
];

foreach ($collationChecks as $label => $sql) {
    $res = $conn->selectOne($sql);
    printf("%-28s => %d\n", $label, (int) $res->matched);
}
