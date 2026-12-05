<?php

declare(strict_types=1);

/**
 * Phase 7-3 演習: コネクション管理とコネクション枯渇のメカニズム
 *
 * 使い方:
 *   docker compose exec php php exercises/phase7/03_connection_management.php
 */

require __DIR__ . '/../../bootstrap.php';

use Illuminate\Database\Capsule\Manager as Capsule;

$conn = Capsule::connection();

// ============================================================
// 実験 1: コネクション上限・タイムアウト・現在の接続数を確認する
// ============================================================
echo "=== 実験 1: MySQL コネクション関連パラメータ & 状態 ===\n";

// TODO 1: 以下を取得して表示しよう
//   - @@max_connections, @@wait_timeout
//   - SHOW GLOBAL STATUS WHERE Variable_name IN ('Threads_connected', 'Threads_running', 'Max_used_connections')
$vars = $conn->selectOne('SELECT @@max_connections AS max_conn, @@wait_timeout AS wait_timeout');
echo "max_connections={$vars->max_conn} | wait_timeout={$vars->wait_timeout}s\n";
$statuses = $conn->select('SHOW GLOBAL STATUS WHERE Variable_name IN ("Threads_connected", "Threads_running", "Max_used_connections")');
foreach ($statuses as $status) {
    echo "{$status->Variable_name}={$status->Value}\n";
}


// ============================================================
// 実験 2: 複数コネクションの同時保持と解放（PHP-FPM ワーカー増大をシミュレート）
// ============================================================
echo "\n=== 実験 2: 複数コネクション保持時の Threads_connected 変化 ===\n";

$baseConfig = [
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
];

// TODO 2: 10 本の独立コネクション (conn_1 〜 conn_10) を登録してそれぞれ SELECT 1 を実行し、
//         接続を閉じないまま $conn から Threads_connected を再計測してみよう
//         その後、10 本すべてを Capsule::connection("conn_{$i}")->disconnect() で閉じて
//         Threads_connected が元に戻ることを確認しよう
for ($i = 1; $i <= 10; $i++) {
    $capsule->addConnection($baseConfig, "conn_{$i}");
    Capsule::connection("conn_{$i}")->selectOne('SELECT 1');
}

$mid = $conn->selectOne("SHOW GLOBAL STATUS LIKE 'Threads_connected'");
echo "10本保持中の Threads_connected: {$mid->Value}\n";

for ($i = 1; $i <= 10; $i++) {
    Capsule::connection("conn_{$i}")->disconnect();
}

$after = $conn->selectOne("SHOW GLOBAL STATUS LIKE 'Threads_connected'");
echo "10本解放後の Threads_connected: {$after->Value}\n";