<?php

declare(strict_types=1);

/**
 * Phase 7-6 演習: ウィンドウ関数によるクエリ高速化と EXPLAIN ANALYZE 比較
 *
 * 使い方:
 *   docker compose exec php php exercises/phase7/06_window_performance.php
 */

require __DIR__ . '/../../bootstrap.php';

use Illuminate\Database\Capsule\Manager as Capsule;

$conn = Capsule::connection();

// ============================================================
// 実験 1: 「ユーザーごとの最新注文 1 件」取得の比較
//   A) 相関サブクエリ (MAX(ordered_at))
//   B) ウィンドウ関数 (ROW_NUMBER() OVER (PARTITION BY user_id ORDER BY ordered_at DESC))
// ============================================================
echo "=== 実験 1: 相関サブクエリ vs ウィンドウ関数 (user_id 1~100) ===\n";

$sqlCorrelated = <<<'SQL'
SELECT o1.id, o1.user_id, o1.status, o1.total_amount, o1.ordered_at
FROM orders_perf o1
WHERE o1.user_id BETWEEN 1 AND 100
  AND o1.ordered_at = (
      SELECT MAX(o2.ordered_at)
      FROM orders_perf o2
      WHERE o2.user_id = o1.user_id
  )
SQL;

// TODO 1: 同じ結果（user_id 1〜100 それぞれの最新注文 1 件）を返す
//         CTE + ROW_NUMBER() OVER (PARTITION BY user_id ORDER BY ordered_at DESC) の SQL を書こう
//         （※ 事前に WHERE user_id BETWEEN 1 AND 100 で絞ってから Window 関数を掛けるのが高速化のコツ！）
$sqlWindow = 'WITH ranked AS (
    SELECT id, user_id, status, total_amount, ordered_at,
        ROW_NUMBER() OVER (PARTITION BY user_id ORDER BY ordered_at DESC) AS rn
    FROM orders_perf
    WHERE user_id BETWEEN 1 AND 100
) SELECT id, user_id, status, total_amount, ordered_at FROM ranked WHERE rn = 1';

foreach (['A_correlated' => $sqlCorrelated, 'B_window' => $sqlWindow] as $label => $sql) {
    if ($sql === '') {
        echo "[{$label}] (未実装)\n";
        continue;
    }
    $start = microtime(true);
    $rows = $conn->select($sql);
    $ms = round((microtime(true) - $start) * 1000, 2);
    echo sprintf("%-14s | 件数=%d | 実測=%.2f ms\n", $label, count($rows), $ms);

    $explain = $conn->selectOne("EXPLAIN ANALYZE {$sql}");
    echo $explain->EXPLAIN . "\n";
}

// ============================================================
// 実験 2: LAG() と SUM() OVER を使った 1 パス分析（前回比・累計）
// ============================================================
echo "=== 実験 2: user_id = 100 の注文推移（前回金額 & 累計金額） ===\n";

// TODO 2: orders_perf から user_id = 100 の注文を ordered_at 昇順で取得し、
//         - LAG(total_amount) OVER (ORDER BY ordered_at) AS prev_amount
//         - SUM(total_amount) OVER (ORDER BY ordered_at) AS running_total
//         を同時に計算して先頭 5 件を表示しよう
$rows = $conn->select(
    'SELECT id, user_id, total_amount, ordered_at, LAG(total_amount) OVER (ORDER BY ordered_at) AS prev_amount,
    SUM(total_amount) OVER (ORDER BY ordered_at) AS running_total
    FROM orders_perf WHERE user_id = 100'
);
foreach ($rows as $r) {
    printf(
        "id=%-5d | %s | amount=%5d | prev=%-5s | running_total=%d\n",
        $r->id,
        $r->ordered_at,
        $r->total_amount,
        $r->prev_amount ?? 'NULL',
        $r->running_total
    );
}