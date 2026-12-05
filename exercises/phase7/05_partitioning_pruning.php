<?php

declare(strict_types=1);

/**
 * Phase 7-5 演習: パーティショニング（Partition Pruning）と高速アーカイブ戦略
 *
 * 使い方:
 *   1. docker compose exec php php lab migrate
 *   2. TODO 1, 2 を実装して docker compose exec php php exercises/phase7/05_partitioning_pruning.php
 */

require __DIR__ . '/../../bootstrap.php';

use Illuminate\Database\Capsule\Manager as Capsule;

$conn = Capsule::connection();

// テストデータ投入（3ヶ月分: 202610, 202611, 202612 各 1,000 件）
$conn->table('partitioned_logs')->truncate();
$rows = [];
foreach ([202610, 202611, 202612] as $month) {
    $date = sprintf('%04d-%02d-15 12:00:00', intdiv($month, 100), $month % 100);
    for ($i = 1; $i <= 1000; $i++) {
        $rows[] = [
            'log_month'  => $month,
            'message'    => "Event {$month}-{$i}",
            'created_at' => $date,
        ];
    }
}
foreach (array_chunk($rows, 1000) as $chunk) {
    $conn->table('partitioned_logs')->insert($chunk);
}
$conn->statement('ANALYZE TABLE partitioned_logs');

// ============================================================
// 実験 1: Partition Pruning（パーティションプルーニング）を EXPLAIN で確認する
// ============================================================
echo "=== 実験 1: EXPLAIN の partitions 列比較 ===\n";

// TODO 1: 以下の 2 つの SQL に対して EXPLAIN を実行し、$row->partitions がどう変わるか比較しよう
//   A) WHERE log_month = 202611 (Partition Pruning が効いて p202611 だけ読まれる！)
//   B) WHERE message = 'Event 202611-100' (パーティションキーがないため全パーティション走査！)
$queries = [
    'A_with_partition_key' => 'SELECT id FROM partitioned_logs WHERE log_month = 202611',
    'B_no_partition_key'   => "SELECT id FROM partitioned_logs WHERE message = 'Event 202611-100'",
];

foreach ($queries as $label => $sql) {
    if ($sql === '') {
        echo "[{$label}] (未実装)\n";
        continue;
    }
    foreach ($conn->select("EXPLAIN {$sql}") as $row) {
        printf("%-22s | partitions=%-28s | rows=%-5s | type=%s\n", $label, $row->partitions ?? 'NULL', $row->rows ?? '-', $row->type ?? '-');
    }
}

// ============================================================
// 実験 2: TRUNCATE PARTITION による古い月データの瞬間パージ
// ============================================================
echo "\n=== 実験 2: パーティション単位の高速削除 (TRUNCATE PARTITION p202610) ===\n";
// TODO 2: ALTER TABLE partitioned_logs TRUNCATE PARTITION p202610 を実行し、
//         所要時間 (ms) と 残りの月別件数 (SELECT log_month, COUNT(*) ... GROUP BY log_month) を表示しよう
$startTime = microtime(true);
$conn->statement('ALTER TABLE partitioned_logs TRUNCATE PARTITION p202610');
$endTime = microtime(true);
printf("所要時間: %dms\n", ($endTime - $startTime) * 1000);

$partitonsAfterTruncation = $conn->select(
    'SELECT log_month, COUNT(*) AS cnt FROM partitioned_logs GROUP BY log_month ORDER BY log_month'
);
foreach($partitonsAfterTruncation as $partition) {
    printf("partition=%-28s | rows=%-5s\n", $partition->log_month, $partition->cnt);
}
