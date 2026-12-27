<?php
/**
 * 轩宇-导航 · 首页分组按需加载（v2.18.1）
 *
 * 首页首屏每个分组只渲染 12 条，剩下的由「加载更多」调这里取。
 * 搜索也走这个接口（带 q），不再把全站数据一次性塞进 HTML。
 *
 *   GET ?group=<分类 id> &offset=0 &limit=12        取某分组第 N 条之后的数据
 *   GET ?q=<关键词> &offset=0 &limit=20             全站搜索（名称 / 域名 / 描述 / 别名 / 标签）
 *
 * 约束：
 *   - 只读，不需要登录，不改任何数据；
 *   - 只返回公开字段，私密分组下的条目对访客永远不可见；
 *   - group=0 表示「未分类」（分类已删除但链接仍在）；
 *   - limit 上限 50，offset 上限 5000，防止被当成全量导出接口刷；
 *   - 输出 60 秒公共缓存 + ETag，和首页保持同一套缓存策略。
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/Services.php';
require_once __DIR__ . '/../includes/site_links.php';
require_once __DIR__ . '/../includes/site_card_build.php';
require_once __DIR__ . '/../includes/site_card.php';
require_once __DIR__ . '/../includes/site_dupes.php';

header('Content-Type: application/json; charset=utf-8');
if (stripos($_SERVER['SERVER_SOFTWARE'] ?? '', 'Microsoft-IIS') === false) {
    header('X-Content-Type-Options: nosniff');
}
header('X-Robots-Tag: noindex, follow');
@ini_set('display_errors', '0');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method_not_allowed', 'message' => '只支持 GET']);
    exit;
}

$functions = new Functions();
$users = new UserService($functions);
$engine = new CategoryEngine($functions);

/**
 * 参数读取：非法值一律回落到默认值，不报错——前端传坏不应导致空白页。
 */
$groupRaw = isset($_GET['group']) ? trim((string) $_GET['group']) : '';
$group = is_numeric($groupRaw) ? (int) $groupRaw : -1;
$group = $group < 0 ? -1 : $group;

$offset = isset($_GET['offset']) ? (int) $_GET['offset'] : 0;
$offset = max(0, min(5000, $offset));

$limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 12;
$limit = max(1, min(50, $limit));

$keyword = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
$keyword = function_exists('mb_substr') ? mb_substr($keyword, 0, 60, 'UTF-8') : substr($keyword, 0, 60);

$db = Database::getInstance()->getConnection();
$currentUser = $users->currentUser();
$viewUserId = $currentUser ? (int) $currentUser['id'] : $users->defaultViewUserId();
$isOwner = $currentUser && (int) $currentUser['id'] === $viewUserId;

/**
 * v2.18.1 · 空站自愈（与 index.php 同一套逻辑，两边必须一致）：
 * 「默认访客视图」指向的用户名下没有任何公开数据时（常见于老安装只写了
 * admin 记录、settings.default_user_id 指到没有数据的用户），首页会自动
 * 切到数据量最多的用户；接口不同步这个回退的话，匿名访客的
 * 「加载更多」和「搜索」会拿到 total=0 的空结果。
 */
if (!$isOwner) {
    try {
        $selfHealCheck = $db->prepare(
            'SELECT COUNT(*) AS total
             FROM nav_links nl
             LEFT JOIN categories c ON c.id = nl.category_id
             WHERE nl.user_id = ? AND nl.is_active = 1 AND nl.deleted_at IS NULL
               AND COALESCE(c.is_private, 0) = 0'
        );
        $selfHealCheck->execute([$viewUserId]);

        if ((int) ($selfHealCheck->fetch()['total'] ?? 0) === 0) {
            $selfHealOwner = $db->prepare(
                'SELECT nl.user_id
                 FROM nav_links nl
                 LEFT JOIN categories c ON c.id = nl.category_id
                 WHERE nl.is_active = 1 AND nl.deleted_at IS NULL
                   AND COALESCE(c.is_private, 0) = 0
                 GROUP BY nl.user_id
                 ORDER BY COUNT(*) DESC
                 LIMIT 1'
            );
            $selfHealOwner->execute();
            $selfHealRow = $selfHealOwner->fetch();

            if ($selfHealRow) {
                $viewUserId = (int) $selfHealRow['user_id'];
                $isOwner = $currentUser && (int) $currentUser['id'] === $viewUserId;
            }
        }
    } catch (Throwable $ignored) {
        // 自愈探测失败时按原 viewUserId 继续，最多是结果为空，不让接口 500
    }
}

$engine->setUserId($viewUserId);

$defaultTarget = $functions->getSetting('default_target') === '_self' ? '_self' : '_blank';
$monitorEnabled = $functions->getSetting('monitor_enabled') !== '0';
$showSpeedLabel = $functions->getSetting('show_speed_label') !== '0';

/**
 * v2.18.5 · 与 index.php 同一套规则：登录访客看他人导航时，
 * 「加载更多」返回的卡片星标也必须按浏览者自己的收藏状态算，
 * 否则首屏是对的、翻页后又回弹成被展示用户的状态。
 */
$viewerStarMap = [];

if ($currentUser && !$isOwner) {
    try {
        $viewerStarStmt = $db->prepare(
            'SELECT url, is_starred FROM nav_links WHERE user_id = ? AND deleted_at IS NULL'
        );
        $viewerStarStmt->execute([(int) $currentUser['id']]);

        foreach ($viewerStarStmt->fetchAll() as $viewerStarRow) {
            $viewerStarMap[navUrlKey((string) $viewerStarRow['url'])] =
                !empty($viewerStarRow['is_starred']) ? 1 : 0;
        }
    } catch (Throwable $ignored) {
        $viewerStarMap = [];
    }
}

/**
 * 统一的结果整形：卡片 HTML + 纯字段，两边都给，前端用哪个都行。
 */
function navHomeListShape(array $rows, Functions $functions, $isOwner, $defaultTarget, $monitorEnabled, $showSpeedLabel)
{
    // 与 index.php 完全相同的星标映射规则；签名按发版规格只加测速两个参数，
    // 映射通过同请求主流程算好的 $viewerStarMap 传入，避免每张卡查一次库。
    global $viewerStarMap, $currentUser;

    $items = [];
    $html = '';

    foreach ($rows as $index => $row) {
        $card = navBuildCard($row, $functions);

        if ($card === null) {
            continue;
        }

        $card['target'] = $defaultTarget;

        ob_start();
        $link = $card;
        $card_index = $index;
        $is_owner = $isOwner;
        // v2.18.5 · 这两个变量原本定义在脚本作用域，函数里 require 模板时取不到，
        // 导致加载更多返回的卡片没有 .site-speed 节点（测速位空白）。
        $monitorEnabled = $monitorEnabled;
        $showSpeedLabel = $showSpeedLabel;
        $starOverride = ($currentUser && !$isOwner)
            ? (int) (($viewerStarMap[navUrlKey((string) ($card['safe_url'] ?? ''))] ?? 0))
            : null;
        require __DIR__ . '/../includes/site_card.php';
        $html .= ob_get_clean();

        $items[] = [
            'id' => (int) $card['id'],
            'name' => (string) $card['display_name'],
            'url' => (string) $card['safe_url'],
            'description' => (string) ($card['description'] ?? ''),
            'logo' => (string) ($card['logo'] ?? ''),
            'tags' => (string) ($card['tags'] ?? ''),
            'alias' => (string) ($card['alias'] ?? ''),
            'category_id' => (int) ($card['category_id'] ?? 0),
            'clicks' => (int) $card['click_count'],
        ];
    }

    return ['items' => $items, 'html' => $html];
}

try {
    $where = [];
    $params = [];

    if ($isOwner) {
        $where[] = 'nl.user_id = ?';
        $params[] = $viewUserId;
    } else {
        $where[] = 'nl.user_id = ?';
        $where[] = 'COALESCE(c.is_private, 0) = 0';
        $params[] = $viewUserId;
    }

    $where[] = 'nl.is_active = 1';
    $where[] = 'nl.deleted_at IS NULL';

    if ($keyword !== '') {
        // 关键词：名称 / 域名 / 描述 / 别名 / 标签 命中任一即可，拼音靠别名（alias）覆盖
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $keyword) . '%';
        $where[] = '(nl.name LIKE ? ESCAPE \'\\\\\' OR nl.url LIKE ? ESCAPE \'\\\\\'
                     OR nl.description LIKE ? ESCAPE \'\\\\\' OR nl.alias LIKE ? ESCAPE \'\\\\\'
                     OR nl.tags LIKE ? ESCAPE \'\\\\\' OR c.name LIKE ? ESCAPE \'\\\\\')';

        for ($i = 0; $i < 6; $i++) {
            $params[] = $like;
        }
    }

    if ($group >= 0) {
        if ($group === 0) {
            // 「未分类」：分类已被删除（分类表里没有对上的行）或分类 id 为 0
            $where[] = '(nl.category_id = 0 OR c.id IS NULL)';
        } else {
            $where[] = 'nl.category_id = ?';
            $params[] = $group;
        }
    }

    $sqlWhere = implode(' AND ', $where);

    // v2.19.11 P0-1 · 与首页同源的归一化 URL 去重：
    // SQL 取出命中的全部候选（按 id 升序用于选「保留最小 id」），
    // 再按 clicks DESC, sort_order ASC, id ASC 排序、按 canonical 只留第一条，
    // 最后「分页」。不这么做的话同 URL 两条会各占一个名额（首页分组没重复，
    // 「加载更多」/搜索却可能漏出重复或条目错位）。
    $stmt = $db->prepare(
        "SELECT nl.id, nl.name, nl.url, nl.logo, nl.description,
                nl.category_id, nl.user_id, nl.alias, nl.tags,
                nl.is_starred, nl.sort_order, nl.clicks,
                nl.check_status, nl.latency_ms
         FROM nav_links nl
         LEFT JOIN categories c ON c.id = nl.category_id
         WHERE {$sqlWhere}
         ORDER BY COALESCE(nl.clicks, 0) DESC, nl.sort_order ASC, nl.id ASC"
    );
    $stmt->execute($params);
    $allRows = $stmt->fetchAll();

    $seenCanonical = [];
    $minIdByCanonical = [];

    // 先算出每个 canonical 的最小 id（保留目标）
    foreach ($allRows as $candidateRow) {
        $candidateKey = navCanonicalUrl((string) ($candidateRow['url'] ?? ''));

        if ($candidateKey === '') {
            continue;
        }

        $candidateId = (int) $candidateRow['id'];

        if (!isset($minIdByCanonical[$candidateKey]) || $candidateId < $minIdByCanonical[$candidateKey]) {
            $minIdByCanonical[$candidateKey] = $candidateId;
        }
    }

    $uniqueRows = [];

    foreach ($allRows as $candidateRow) {
        $candidateKey = navCanonicalUrl((string) ($candidateRow['url'] ?? ''));

        if ($candidateKey !== '') {
            // 同键只保留 id 最小的那一条（其余视为重复被合并/隐藏）
            if (isset($minIdByCanonical[$candidateKey]) && (int) $candidateRow['id'] !== $minIdByCanonical[$candidateKey]) {
                continue;
            }

            if (isset($seenCanonical[$candidateKey])) {
                continue;
            }

            $seenCanonical[$candidateKey] = true;
        }

        $uniqueRows[] = $candidateRow;
    }

    $total = count($uniqueRows);
    $rows = array_slice($uniqueRows, $offset, $limit);
} catch (Throwable $error) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'query_failed', 'message' => '读取失败，请稍后重试']);
    exit;
}

$shaped = navHomeListShape($rows, $functions, $isOwner, $defaultTarget, $monitorEnabled, $showSpeedLabel);
$nextOffset = $offset + count($shaped['items']);

$payload = [
    'ok' => true,
    'group' => $group,
    'q' => $keyword,
    'offset' => $offset,
    'limit' => $limit,
    'total' => $total,
    'count' => count($shaped['items']),
    'has_more' => $nextOffset < $total,
    'next_offset' => $nextOffset,
    'items' => $shaped['items'],
    'html' => $shaped['html'],
];

$json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

if ($json === false) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'encode_failed']);
    exit;
}

// 和首页同一套缓存策略：访客可缓存 60 秒，登录用户不缓存（卡片里带编辑按钮）
if ($currentUser) {
    header('Cache-Control: private, no-store, max-age=0');
} else {
    header('Cache-Control: public, max-age=60, s-maxage=60');
    // v2.18.5 · 合并成一次发送，别把 navMaybeGzip 的 Accept-Encoding 覆盖掉
    header('Vary: Cookie, Accept-Encoding');
}

$etag = '"' . md5($json) . '"';
header('ETag: ' . $etag);

if (!empty($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string) $_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
    http_response_code(304);
    header('Content-Length: 0');
    exit;
}

echo $json;
