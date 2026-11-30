<?php

declare(strict_types=1);

/**
 * Phase 6-4 演習: 大量データパッチの分割実行（チャンク処理）と冪等性の担保
 *
 * シナリオ:
 *   perf_logs (10,000 件) のうち category = 0 の行を category = 100 へデータ修復する。
 *   1回の巨大 UPDATE はロック長期化・binlog肥大化・レプリカ遅延を起こすため、
 *   主キー範囲チャンク分割 ＋ スロットリング ＋ 冪等性で安全に実行しよう。
 *
 * 使い方:
 *   docker compose exec php php exercises/phase6/04_chunk_patch.php
 */

require __DIR__ . '/../../bootstrap.php';

use Illuminate\Database\Capsule\Manager as Capsule;

$conn = Capsule::connection();

// テスト状態の初期化（前回の実行で category=100 が残っていれば戻す）
$conn->table('perf_logs')->where('category', 100)->update(['category' => 0]);

$targetCount = $conn->table('perf_logs')->where('category', 0)->count();
echo "=== Phase 6-4: 安全な大量データパッチ ===\n";
echo "[Dry-run] 修復対象件数 (category=0): {$targetCount} 件\n\n";

$minId = (int) $conn->table('perf_logs')->min('id');
$maxId = (int) $conn->table('perf_logs')->max('id');
$chunkSize = 2000;

/**
 * チャンク分割パッチを実行する関数
 */
$runPatch = static function () use ($conn, $minId, $maxId, $chunkSize): int {
    $totalUpdated = 0;

    // TODO 1: $minId 〜 $maxId を $chunkSize 刻みでループし、以下を実装しよう:
    //   1) $conn->transaction() 内で whereBetween('id', [$startId, $endId])
    //      かつ where('category', 0) の行だけを category = 100 に UPDATE する
    //   2) 更新件数を $totalUpdated に加算し、進捗を echo で出力する
    //   3) チャンク間で usleep(10000) (10ms) 待機し、本番負荷・レプリカ遅延を緩和する
    for ($i = $minId; $i <= $maxId; $i += $chunkSize) {
        $affected = 0;
        $startId = $i;
        $endId = ($i + $chunkSize - 1) <= $maxId ? $i + $chunkSize - 1 : $maxId;
        $conn->transaction( function () use ($conn, $startId, $endId, &$affected) {
            $affected = $conn->table('perf_logs')
                ->whereBetween('id', [$startId, $endId])
                ->where('category', 0)
                ->update(['category' => 100]);
        });
        $totalUpdated += $affected;
        echo "$startId ~ $endId を更新 ({$affected}件)\n";
        usleep(10000);
    }
    return $totalUpdated;
};

echo "--- 1回目のパッチ実行 ---\n";
$updated1st = $runPatch();
echo "1回目合計更新件数: {$updated1st} 件\n\n";

echo "--- 2回目のパッチ実行（冪等性の検証: 途中クラッシュ後の再実行を想定） ---\n";
// TODO 2: $runPatch() をもう一度呼び出し、2回目の更新件数が 0 件になる（二重適用されない）ことを確認しよう
$updated2nd = $runPatch();
echo "2回目合計更新件数: {$updated2nd} 件\n";

// 原状回復
$conn->table('perf_logs')->where('category', 100)->update(['category' => 0]);
