<?php

declare(strict_types=1);

/**
 * Phase 7-1 演習: 深いページネーション（OFFSET 問題）と遅延結合・Seek 法の比較
 *
 * 使い方:
 *   docker compose exec php php exercises/phase7/01_deep_pagination.php
 */

require __DIR__ . '/../../bootstrap.php';

use Illuminate\Database\Capsule\Manager as Capsule;

$conn = Capsule::connection();

// 100,000 件までデータを補充（OFFSET 問題の差を体感するため）
$currentCount = $conn->table('perf_logs')->count();
if ($currentCount < 100000) {
    echo "perf_logs を 100,000 件に補充中（初回のみ数秒かかります）...\n";
    $conn->table('perf_logs')->truncate();
    $now = date('Y-m-d H:i:s');
    $conn->transaction(function () use ($conn, $now): void {
        $batch = [];
        for ($i = 1; $i <= 100000; $i++) {
            $batch[] = [
                'category'   => $i % 100,
                'payload'    => str_repeat('X', 80) . "_{$i}",
                'created_at' => $now,
            ];
            if (count($batch) === 2000) {
                $conn->table('perf_logs')->insert($batch);
                $batch = [];
            }
        }
    });
    $conn->statement('ANALYZE TABLE perf_logs');
}

echo "=== Phase 7-1: 95,000 行目付近の 20 件取得ベンチマーク ===\n";

// TODO 1: 以下の 3 通りの SQL を書いて実行時間 (ms) と EXPLAIN ANALYZE を比較しよう
//   1) offset_naive  : SELECT * FROM perf_logs ORDER BY id ASC LIMIT 20 OFFSET 95000
//   2) deferred_join : サブクエリで id だけ LIMIT 20 OFFSET 95000 を取り、perf_logs と INNER JOIN
//   3) seek_method   : SELECT * FROM perf_logs WHERE id > 95000 ORDER BY id ASC LIMIT 20
$queries = [
    '1_offset_naive'  => 'SELECT * FROM perf_logs ORDER BY id ASC LIMIT 20 OFFSET 95000',
    '2_deferred_join' => 'SELECT p.*
                        FROM perf_logs p
                        INNER JOIN (
                            SELECT id FROM perf_logs ORDER BY id ASC LIMIT 20 OFFSET 95000
                        ) sub ON p.id = sub.id
                        ORDER BY p.id ASC',
    '3_seek_method'   => 'SELECT * FROM perf_logs WHERE id > 95000 ORDER BY id ASC LIMIT 20',
];

foreach ($queries as $label => $sql) {
    if ($sql === '') {
        echo "[{$label}] (未実装)\n";
        continue;
    }
    $start = microtime(true);
    $rows = $conn->select($sql);
    $ms = round((microtime(true) - $start) * 1000, 2);
    echo sprintf("%-18s | 件数=%d | 実測=%.2f ms\n", $label, count($rows), $ms);
}

echo "\n=== EXPLAIN ANALYZE 比較（1_offset_naive vs 3_seek_method） ===\n";
// TODO 2: 1_offset_naive と 3_seek_method に対して EXPLAIN ANALYZE を実行し、
//         実際に読まれた行数 (actual rows) の違いを確認しよう
foreach (['1_offset_naive', '3_seek_method'] as $label) {
    $res = $conn->selectOne("EXPLAIN ANALYZE {$queries[$label]}");
    echo "--- {$label} ---\n" . $res->EXPLAIN . "\n";
}