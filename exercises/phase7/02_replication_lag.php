<?php

declare(strict_types=1);

/**
 * Phase 7-2 演習: Read/Write 分離とレプリケーション遅延（sticky オプション / useWritePdo）
 *
 * 仕組み:
 *   Laravel の Read/Write 分離設定を使い、同一コンテナ上で別々のコネクション (CONNECTION_ID) を
 *   Write 用・Read 用として割り当てることで、書き込み直後の SELECT がどちらの接続へ飛ぶかを観測する。
 *
 * 使い方:
 *   docker compose exec php php exercises/phase7/02_replication_lag.php
 */

require __DIR__ . '/../../bootstrap.php';

use Illuminate\Database\Capsule\Manager as Capsule;

$baseConfig = [
    'driver'    => 'mysql',
    'port'      => getenv('DB_PORT') ?: '3306',
    'database'  => getenv('DB_DATABASE') ?: 'internals_lab',
    'username'  => getenv('DB_USERNAME') ?: 'lab_user',
    'password'  => getenv('DB_PASSWORD') ?: 'lab_secret',
    'charset'   => 'utf8mb4',
    'collation' => 'utf8mb4_0900_ai_ci',
    'prefix'    => '',
    'strict'    => true,
    'engine'    => 'InnoDB',
];

// 1) sticky => false の接続設定（デフォルト）
$capsule->addConnection(array_merge($baseConfig, [
    'read'   => ['host' => getenv('DB_HOST') ?: 'mysql'],
    'write'  => ['host' => getenv('DB_HOST') ?: 'mysql'],
    'sticky' => false,
]), 'rw_non_sticky');

// 2) sticky => true の接続設定
$capsule->addConnection(array_merge($baseConfig, [
    'read'   => ['host' => getenv('DB_HOST') ?: 'mysql'],
    'write'  => ['host' => getenv('DB_HOST') ?: 'mysql'],
    'sticky' => true,
]), 'rw_sticky');

foreach (['rw_non_sticky', 'rw_sticky'] as $name) {
    $conn = Capsule::connection($name);

    $writeConnId = $conn->getPdo()->query('SELECT CONNECTION_ID()')->fetchColumn();
    $readConnId  = $conn->getReadPdo()->query('SELECT CONNECTION_ID()')->fetchColumn();

    echo "=== 接続名: {$name} ===\n";
    echo "Write PDO CONNECTION_ID: {$writeConnId}\n";
    echo "Read  PDO CONNECTION_ID: {$readConnId}\n";

    // TODO 1: Write (INSERT or UPDATE) を実行する前の SELECT がどちらの CONNECTION_ID を使うか確認しよう
    // ヒント: $conn->selectOne('SELECT CONNECTION_ID() AS cid')->cid
    $cidBeforeWrite = $conn->selectOne('SELECT CONNECTION_ID() AS cid')->cid;

    // TODO 2: $conn->table('daily_stats')->updateOrInsert(['metric_key' => 'rw_test'], ['count' => 1])
    //         で書き込みを 1 回実行した「直後」の SELECT がどちらの CONNECTION_ID を使うか確認しよう
    $conn->table('daily_stats')->updateOrInsert(
        ['metric_key' => "rw_test_{$name}"],
        ['count' => random_int(1, 99999)]
    );
    $cidAfterWrite = $conn->selectOne('SELECT CONNECTION_ID() AS cid')->cid;

    // TODO 3: さらに ->useWritePdo() を明示して SELECT したときの CONNECTION_ID も確認しよう
    // ヒント: $conn->table('daily_stats')->useWritePdo()->selectRaw('CONNECTION_ID() AS cid')->first()->cid
    $cidForceWrite = $conn->table('daily_stats')->useWritePdo()->selectRaw('CONNECTION_ID() AS cid')->first()->cid;

    echo "  書き込み前の SELECT CONNECTION_ID: {$cidBeforeWrite}\n";
    echo "  書き込み後の SELECT CONNECTION_ID: {$cidAfterWrite}\n";
    echo "  useWritePdo() 指定時の SELECT:    {$cidForceWrite}\n\n";
}
