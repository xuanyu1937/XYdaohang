<?php
/**
 * 轩宇-导航 · 一次性幂等合并：同归一化 URL 的重复收录（v2.19.11 P0-1）
 *
 * 触发方式（二选一，与 cron/daily_check.php 相同的鉴权）：
 *   1) 已登录后台管理员直接访问：/cron/merge_dupes.php
 *   2) 带后台定时密钥：/cron/merge_dupes.php 带 key=<cron_key>
 *      可加 &dry=1 只预演不写库。
 *
 * 规则：
 *   - 同一归一化 URL（小写 scheme/host、去 www、去尾斜杠、只剔 utm_ 系列与 fbclid/gclid/spm/from）
 *     只保留 id 最小的一条；
 *   - 其余条目写入 nav_link_dupes 映射（dup_id 到 keep_id），detail.php 对被合并的 id
 *     返回 301 到保留条目；不删除任何 nav_links 行（可回滚：清空 nav_link_dupes
 *     或只删本次映射）；
 *   - 幂等：重复执行不会产生额外映射（ON DUPLICATE KEY UPDATE），第二次起 merged 为空；
 *   - 执行前把「本次将写入的映射全集」快照保存到 backups/dupes-merge-*.json。
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/site_dupes.php';

@ini_set('display_errors', '0');
@set_time_limit(300);

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow');

$functions = new Functions();
$db = Database::getInstance()->getConnection();

$isAdmin = $functions->isLoggedIn();
$providedKey = trim((string) ($_GET['key'] ?? ''));
$storedKey = trim((string) $functions->getSetting('cron_key'));

if (!$isAdmin) {
    if ($storedKey === '' || $providedKey === '' || !hash_equals($storedKey, $providedKey)) {
        http_response_code(403);
        echo "禁止访问：需要管理员登录，或在后台生成定时密钥后以 ?key= 方式访问。\n";
        exit;
    }
}

$dryRun = !empty($_GET['dry']);
$startedAt = microtime(true);

if (!navDuplicateEnsureTable($db)) {
    http_response_code(500);
    echo "无法创建 nav_link_dupes 表，已中止。\n";
    exit;
}

$existingBefore = 0;
try {
    $existingBefore = (int) $db->query('SELECT COUNT(*) FROM nav_link_dupes')->fetchColumn();
} catch (Throwable $ignored) {
    $existingBefore = 0;
}

$result = navDupMergeAll($db, $dryRun);

echo '[' . date('Y-m-d H:i:s') . '] 重复收录合并' . ($dryRun ? '（预演，不写库）' : '') . "\n";
echo '合并映射 ' . count($result['merged']) . ' 条，跳过 ' . (int) $result['skipped'] . " 条\n";

foreach ($result['merged'] as $item) {
    echo sprintf("  dup_id=%d -> keep_id=%d  %s\n", $item['dup'], $item['keep'], $item['canonical']);
}

// v2.19.11 修复（#345②）· 报告清理掉的死链映射（keep 目标非公开/不存在、或源条目非公开）
echo '清理失效映射 ' . count($result['cleaned']) . " 条\n";

foreach ($result['cleaned'] as $item) {
    echo sprintf("  removed dup_id=%d -> keep_id=%d（保留目标已非公开或不存在）\n", $item['dup'], $item['keep']);
}

if (!$dryRun && $result['merged']) {
    $backupDir = dirname(__DIR__) . '/backups';

    if (!is_dir($backupDir)) {
        @mkdir($backupDir, 0755, true);
    }

    $snapshotFile = $backupDir . '/dupes-merge-' . date('Ymd-His') . '.json';
    $snapshot = json_encode([
        'created_at' => date('Y-m-d H:i:s'),
        'existing_before' => $existingBefore,
        'merged' => $result['merged'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

    if ($snapshot !== false && @file_put_contents($snapshotFile, $snapshot) !== false) {
        echo '快照已保存：backups/' . basename($snapshotFile) . "\n";
    } else {
        echo "警告：快照写入失败（backups/ 不可写），但映射已写入。\n";
    }
}

try {
    $after = (int) $db->query('SELECT COUNT(*) FROM nav_link_dupes')->fetchColumn();
    echo "nav_link_dupes 现有映射 {$after} 条（执行前 {$existingBefore} 条）\n";
} catch (Throwable $ignored) {
}

echo sprintf("耗时 %.3fs\n", microtime(true) - $startedAt);
