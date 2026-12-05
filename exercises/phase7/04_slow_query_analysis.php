<?php

declare(strict_types=1);

/**
 * Phase 7-4 演習: スロークエリログ（mysql.slow_log）と Digest 統計によるボトルネック特定
 *
 * 使い方:
 *   docker compose exec php php exercises/phase7/04_slow_query_analysis.php
 */

require __DIR__ . '/../../bootstrap.php';

use Illuminate\Database\Capsule\Manager as Capsule;

$conn = Capsule::connection();

// ============================================================
// 実験 1: 意図的に 0.5 秒以上のクエリを流し、mysql.slow_log を確認する
// ============================================================
echo "=== 実験 1: mysql.slow_log への記録と確認 ===\n";

// long_query_time = 0.5 のため、0.6秒かかるクエリを実行してスロークエリログに載せる
$conn->selectOne('SELECT SLEEP(0.6), COUNT(*) AS cnt FROM perf_logs WHERE category = 1');

// TODO 1: mysql.slow_log テーブルから直近 5 件のスロークエリを取得して表示しよう
//         取得したいカラム例: start_time, query_time, lock_time, rows_sent, rows_examined, sql_text
//         (ORDER BY start_time DESC LIMIT 5)
$slowLogs = $conn->select(
    'SELECT start_time, query_time, lock_time, rows_sent, rows_examined, sql_text
    FROM mysql.slow_log ORDER BY start_time DESC LIMIT 5'
);
foreach ($slowLogs as $log) {
    printf(
        "%s | time=%s | lock=%s | sent=%d | examined=%d | %s\n",
        $log->start_time,
        $log->query_time,
        $log->lock_time,
        $log->rows_sent,
        $log->rows_examined,
        substr((string) $log->sql_text, 0, 80)
    );
}

// ============================================================
// 実験 2: performance_schema.events_statements_summary_by_digest で
//         「1回は速いが、回数×時間で一番 DB 負荷をかけているクエリ」TOP 5 を特定する
// ============================================================
echo "\n=== 実験 2: クエリ別 累計実行時間 TOP 5 (events_statements_summary_by_digest) ===\n";

// TODO 2: performance_schema.events_statements_summary_by_digest から
//         SCHEMA_NAME = 'internals_lab' のものを SUM_TIMER_WAIT DESC LIMIT 5 で取得しよう
//         （ヒント: SUM_TIMER_WAIT / 1000000000 でミリ秒 ms に変換できる。
//          COUNT_STAR が実行回数、SUM_ROWS_EXAMINED が累計スキャン行数、DIGEST_TEXT が正規化 SQL）
$heavyQueries = $conn->select(
    'SELECT SUM_TIMER_WAIT, COUNT_STAR, SUM_ROWS_EXAMINED, DIGEST_TEXT
    FROM performance_schema.events_statements_summary_by_digest
    WHERE SCHEMA_NAME = "internals_lab"
    ORDER BY SUM_TIMER_WAIT DESC LIMIT 5'
);
foreach ($heavyQueries as $query) {
    $totalMs = (float) $query->SUM_TIMER_WAIT / 1_000_000_000;
    printf(
        "total=%8.2f ms | count=%-6d | examined=%-8d | %s\n",
        $totalMs,
        $query->COUNT_STAR,
        $query->SUM_ROWS_EXAMINED,
        substr((string) $query->DIGEST_TEXT, 0, 80)
    );
}