<?php

declare(strict_types=1);

/**
 * Phase 6-3 演習: トランザクション境界のバグ（コミット前の非同期ジョブ発火）
 *
 * 使い方:
 *   docker compose exec php php exercises/phase6/03_tx_boundaries.php
 */

require __DIR__ . '/../../bootstrap.php';

use Illuminate\Database\Capsule\Manager as Capsule;

// ワーカー用の別コネクションを登録（非同期キューワーカーをシミュレート）
$capsule->addConnection([
    'driver'    => 'mysql',
    'host'      => getenv('DB_HOST') ?: 'mysql',
    'port'      => getenv('DB_PORT') ?: '3306',
    'database'  => getenv('DB_DATABASE') ?: 'internals_lab',
    'username'  => getenv('DB_USERNAME') ?: 'lab_user',
    'password'  => getenv('DB_PASSWORD') ?: 'lab_secret',
    'charset'   => 'utf8mb4',
    'collation' => 'utf8mb4_0900_ai_ci',
    'prefix'    => '',
    'strict'    => true,
    'engine'    => 'InnoDB',
], 'worker');

$webConn    = Capsule::connection('default');
$workerConn = Capsule::connection('worker');

$webConn->table('daily_stats')->truncate();

// 非同期ジョブが動く処理を模擬した関数
$runAsyncJob = static function (string $metricKey) use ($workerConn): void {
    $row = $workerConn->table('daily_stats')->where('metric_key', $metricKey)->first();
    if ($row === null) {
        echo "  [Worker] ❌ エラー: metric_key='{$metricKey}' が見つかりません！（未コミット）\n";
    } else {
        echo "  [Worker] ✅ 成功: id={$row->id}, metric_key='{$row->metric_key}' を処理しました。\n";
    }
};

// ============================================================
// 実験 1 (BAD): トランザクション内でジョブを発火してしまうバグ
// ============================================================
echo "\n=== 実験 1 (BAD): コミット前のジョブ発火 ===\n";

// TODO 1: $webConn->transaction() の「内側」で、
//         1) daily_stats に 'bad_job_key' (count = 1) を INSERT
//         2) コミットされる前に $runAsyncJob('bad_job_key') を呼び出してみよう
//         （さらにこの直後に例外を投げてロールバックされたケースも想像してみよう）
$webConn->transaction( function () use ($webConn, $runAsyncJob): void {
    $webConn->table('daily_stats')->insert(['metric_key' => 'bad_job_key', 'count' => 1]);
    $runAsyncJob('bad_job_key');
});

// ============================================================
// 実験 2 (GOOD): トランザクション境界の外（コミット確定後）でジョブを発火する
// ============================================================
echo "\n=== 実験 2 (GOOD): コミット確定後のジョブ発火 ===\n";

// TODO 2: $webConn->transaction() で 'good_job_key' (count = 1) を INSERT して確定させた「あと」で、
//         $runAsyncJob('good_job_key') を呼び出してみよう
//         （実務の Laravel では Dispatchable::dispatch(...)->afterCommit() や DB::afterCommit() を使う）
$webConn->transaction( function () use ($webConn): void {
    $webConn->table('daily_stats')->insert(['metric_key' => 'good_job_key', 'count' => 1]);
});
$runAsyncJob('good_job_key');
