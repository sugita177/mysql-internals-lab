<?php

declare(strict_types=1);

/**
 * Phase 6-5 演習: mysqlbinlog による変更履歴調査（フォレンジック）の基礎
 *
 * 使い方:
 *   1. TODO 1, 2 を実装して php exercises/phase6/05_binlog_forensics.php を実行
 *   2. 出力された mysqlbinlog コマンドをコピーして実行し、変更前後の行データを確認しよう！
 */

require __DIR__ . '/../../bootstrap.php';

use Illuminate\Database\Capsule\Manager as Capsule;

$conn = Capsule::connection();

echo "=== Phase 6-5: binlog フォレンジック用の変更を発生させる ===\n";

// TODO 1: SHOW BINARY LOG STATUS で現在の binlog ファイル名 ($file) と Position ($startPos) を取得しよう
$start = $conn->selectOne('SHOW BINARY LOG STATUS');
$startFile = $start->File;
$startPos  = (int) $start->Position;

// TODO 2: $conn->transaction() 内で products.id = 10 の stock を 999 に更新 (または元に戻す) しよう
//         例: $conn->table('products')->where('id', 10)->update(['stock' => 999]);
$conn->transaction( function () use ($conn) {
    $conn->table('products')->where('id', 10)->update(['stock' => 999]);
});
// 更新後の Position ($stopPos) を取得
$after = $conn->selectOne('SHOW BINARY LOG STATUS');
$stopPos = (int) $after->Position;

echo "開始位置: {$startFile} (pos={$startPos})\n";
echo "終了位置: {$after->File} (pos={$stopPos})\n\n";

echo "=== 1. コンテナ内で binlog イベント構造を確認 (SHOW BINLOG EVENTS) ===\n";
echo "docker compose exec mysql mysql -u root -proot_secret -e \"SHOW BINLOG EVENTS IN '{$startFile}' FROM {$startPos} LIMIT 15;\"\n\n";

echo "=== 2. (mysqlbinlog がある環境向け) ROW 形式の行データ詳細を解読 ===\n";
echo "mysqlbinlog --no-defaults --base64-output=DECODE-ROWS -vv "
    . "--start-position={$startPos} --stop-position={$stopPos} /var/lib/mysql/{$startFile}\n";
