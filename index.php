<?php
/**
 * 轩宇-导航 · 前台首页（v2.0.0）
 * 视图来源：登录用户 → 自己的导航；未登录 → 后台指定的默认访客视图（默认为公共导航）。
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once 'includes/functions.php';
require_once 'includes/Services.php';
require_once __DIR__ . '/includes/site_links.php';
require_once __DIR__ . '/includes/site_card_build.php';
require_once __DIR__ . '/includes/site_dupes.php';

$functions = new Functions();
$users = new UserService($functions);
$engine = new CategoryEngine($functions);

/* v2.19.11 P1 · /index.php 统一 301 到 /（GET 且非 CLI）：
   首页只能有一个规范地址，避免 /index.php 与 / 两份内容被搜索引擎视为重复页。
   带查询参数（如 ?q= 搜索）不跳，否则搜索会被丢掉。 */
$navIndexRequestUri = strtolower(strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?'));
if (PHP_SAPI !== 'cli'
    && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET'
    && (strtolower(basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''))) === 'index.php'
        || substr($navIndexRequestUri, -10) === '/index.php')
    && substr($navIndexRequestUri, -10) === '/index.php'
    && empty($_GET)) {
    $navIndexDir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
    $navIndexDir = rtrim($navIndexDir, '/');
    $navIndexSlash = $navIndexDir === '' || $navIndexDir === '.' ? '/' : $navIndexDir . '/';
    header('Location: ' . navSiteBaseUrl() . $navIndexSlash, true, 301);
    exit;
}

$functions->recordVisit();

$currentUser = $users->currentUser();
$viewUserId = $currentUser ? (int) $currentUser['id'] : $users->defaultViewUserId();
$isOwner = $currentUser && (int) $currentUser['id'] === $viewUserId;
$engine->setUserId($viewUserId);

// 头像：仅登录用户在顶部展示自己的头像；访客区域只保留「登录 / 注册」入口，不再渲染占位头像
// 注意：初始字兜底要用站点名，而 $brandName 在第 71 行才解析，因此这段必须放在其后
// 默认头像：未登录、以及头像加载失败时的统一兜底（圆形灰底人形）
$defaultAvatarUrl = 'assets/img/avatar-default.svg';
$displayAvatar = '';
$displayAvatarInitial = '';
if ($currentUser) {
    $displayAvatarInitial = mb_substr($currentUser['username'], 0, 1, 'UTF-8');
    if (!empty($currentUser['avatar'])) {
        $displayAvatar = $functions->getLogoDisplayUrl((string) $currentUser['avatar']);
    }
}

$siteTitle = trim((string) $functions->getSetting('site_title'));
$siteDescription = trim((string) $functions->getSetting('site_description'));
$siteKeywords = trim((string) $functions->getSetting('site_keywords'));
$siteLogoUrl = $functions->getLogoUrl($functions->getSetting('site_logo'));

$showICP = $functions->getSetting('show_icp');
$icpNumber = trim((string) $functions->getSetting('icp_number'));
$showGongan = $functions->getSetting('show_gongan');
$gonganNumber = trim((string) $functions->getSetting('gongan_number'));

$monitorEnabled = $functions->getSetting('monitor_enabled') !== '0';
$showSpeedLabel = $functions->getSetting('show_speed_label') !== '0';
$announcementEnabled = trim((string) $functions->getSetting('announcement_enabled')) === '1';
$announcementContent = trim((string) $functions->getSetting('announcement_content'));

$frontendTheme = (string) $functions->getSetting('frontend_theme');
if (!in_array($frontendTheme, ['system', 'light', 'dark'], true)) {
    $frontendTheme = 'system';
}

$defaultView = (string) $functions->getSetting('default_view');
if (!in_array($defaultView, ['grid', 'list', 'compact'], true)) {
    $defaultView = 'grid';
}

$defaultTarget = $functions->getSetting('default_target') === '_self' ? '_self' : '_blank';
$registerEnabled = $functions->getSetting('register_enabled') !== '0';

$skin = (string) $functions->getSetting('theme_skin');
if (!in_array($skin, ['default', 'purple', 'orange', 'mint'], true)) {
    $skin = 'default';
}

$hotCount = (int) $functions->getSetting('hot_count');
$hotCount = ($hotCount >= 1 && $hotCount <= 24) ? $hotCount : 8;

$bgImage = trim((string) $functions->getSetting('bg_image'));
$seoTitle = trim((string) $functions->getSetting('seo_title'));
$seoDescription = trim((string) $functions->getSetting('seo_description'));

$brandName = $siteTitle !== '' ? $siteTitle : '轩宇-导航';
$brandSubtitle = $siteDescription !== '' ? $siteDescription : '一个简洁实用的导航网站';
$metaTitle = $seoTitle !== '' ? $seoTitle : $brandName . ' - ' . $brandSubtitle;
$metaDescription = $seoDescription; // 留空则由下方按真实数据生成（见「SEO 文案」段）
$currentYear = date('Y');

// 页脚版权：优先当前视图用户的自定义版权，其次后台全局设置，最后默认「© 年份 站点名」
$footerUserCopyright = '';
if ($currentUser && (int) $currentUser['id'] === $viewUserId) {
    $footerUserCopyright = trim((string) ($currentUser['footer_copyright'] ?? ''));
} elseif ($viewUserId > 0) {
    $footerUserCopyright = $users->footerCopyrightOf($viewUserId);
}
$footerCopyrightText = $functions->footerCopyrightText($footerUserCopyright, $brandName);

$brandInitial = $functions->textCut($brandName, 1);

// 头像首字兜底要等 $brandName 解析完才能定：优先用户名字首字，其次站点名首字
if ($displayAvatarInitial === '') {
    $displayAvatarInitial = $brandName !== '' ? mb_substr($brandName, 0, 1, 'UTF-8') : '轩';
}

$db = Database::getInstance()->getConnection();

/* ------------------------------ 数据准备 ------------------------------ */

/**
 * 取当前视图应展示的导航。
 * 如果老库还没执行 v2 升级脚本（缺少 user_id / deleted_at），自动退回公共导航查询，
 * 而不是让前台直接 500。
 */
$rawLinks = [];

try {
    // 访客（未登录或非本人）视图下，排除私密分组下的链接，避免站长私有数据外泄。
    if ($isOwner) {
        $stmt = $db->prepare(
            "SELECT nl.*
             FROM nav_links nl
             WHERE nl.user_id = ? AND nl.is_active = 1 AND nl.deleted_at IS NULL
             ORDER BY COALESCE(nl.clicks, 0) DESC, nl.sort_order ASC, nl.id ASC"
        );
        $stmt->execute([$viewUserId]);
    } else {
        $stmt = $db->prepare(
            "SELECT nl.*
             FROM nav_links nl
             LEFT JOIN categories c ON c.id = nl.category_id
             WHERE nl.user_id = ? AND nl.is_active = 1 AND nl.deleted_at IS NULL
               AND COALESCE(c.is_private, 0) = 0
             ORDER BY COALESCE(nl.clicks, 0) DESC, nl.sort_order ASC, nl.id ASC"
        );
        $stmt->execute([$viewUserId]);
    }
    $rawLinks = $stmt->fetchAll();
} catch (Throwable $error) {
    $viewUserId = 0;
    $isOwner = false;

    $stmt = $db->prepare(
        "SELECT nl.*
         FROM nav_links nl
         WHERE nl.is_active = 1
         ORDER BY COALESCE(nl.clicks, 0) DESC, nl.sort_order ASC, nl.id ASC"
    );
    $stmt->execute();
    $rawLinks = $stmt->fetchAll();
}

/**
 * 空站自愈：站点已有导航数据，但「默认访客视图」指向一个没有数据的用户
 * （常见于 v2 早期安装程序只写了 admins 表、没有 users 记录），
 * 此时自动切到数据量最多的用户，避免访客打开首页是一片空白。
 */
if (!$rawLinks && !$isOwner) {
    try {
        $fallbackStmt = $db->prepare(
            "SELECT nl.user_id, COUNT(*) AS total
             FROM nav_links nl
             LEFT JOIN categories c ON c.id = nl.category_id
             WHERE nl.is_active = 1 AND nl.deleted_at IS NULL AND COALESCE(c.is_private, 0) = 0
             GROUP BY nl.user_id
             ORDER BY total DESC
             LIMIT 1"
        );
        $fallbackStmt->execute();
        $fallbackOwner = $fallbackStmt->fetch();

        if ($fallbackOwner && (int) $fallbackOwner['total'] > 0) {
            $viewUserId = (int) $fallbackOwner['user_id'];
            $engine->setUserId($viewUserId);
            $isOwner = $currentUser && (int) $currentUser['id'] === $viewUserId;

            $stmt = $db->prepare(
                "SELECT nl.*
                 FROM nav_links nl
                 LEFT JOIN categories c ON c.id = nl.category_id
                 WHERE nl.user_id = ? AND nl.is_active = 1 AND nl.deleted_at IS NULL
                   AND COALESCE(c.is_private, 0) = 0
                 ORDER BY COALESCE(nl.clicks, 0) DESC, nl.sort_order ASC, nl.id ASC"
            );
            $stmt->execute([$viewUserId]);
            $rawLinks = $stmt->fetchAll();
        }
    } catch (Throwable $error) {
        // 自愈失败不阻断页面，维持空状态提示。
    }
}

require_once __DIR__ . '/includes/site_card_build.php';
// 只为拿到 navUrlKey()：模板顶部有「无 $link 即 return」保护，不会在这里渲染卡片。
require_once __DIR__ . '/includes/site_card.php';

/**
 * v2.18.5 · 星标按「当前浏览者」计算。
 * 首页展示的是 $viewUserId 的数据，卡片里的 is_starred 属于被展示用户；
 * 登录访客把网址收藏到自己的导航后，一刷新就会回弹成对方的状态。
 * 这里用一条 SQL 取出浏览者自己名下的收藏状态，按 navUrlKey 建映射，
 * 渲染时通过 $starOverride 覆盖模板里的星标；访客与本人视图都不查。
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
        // 老库缺列或查询失败时退回「未收藏」，不影响首页渲染
        $viewerStarMap = [];
    }
}

$links = [];
$linkCountByCategory = [];
$navHomeSeenCanonical = [];

/* v2.19.11 P0-1 · 首页同源去重：同一个归一化 URL 只展示 id 最小的一条
   （$rawLinks 已按 clicks DESC, sort_order ASC, id ASC 排过序，不能信顺序，
   这里显式按 id 取小：先收集再排序去重，保证与全站 nav_link_dupes 口径一致）。 */
$rawLinksSorted = $rawLinks;
usort($rawLinksSorted, static function ($a, $b) {
    return (int) ($a['id'] ?? 0) <=> (int) ($b['id'] ?? 0);
});

foreach ($rawLinksSorted as $row) {
    $card = navBuildCard($row, $functions);

    if ($card === null) {
        continue;
    }

    $navCardCanonical = navCanonicalUrl((string) ($card['safe_url'] ?? ''));

    if ($navCardCanonical !== '' && isset($navHomeSeenCanonical[$navCardCanonical])) {
        continue;
    }

    if ($navCardCanonical !== '') {
        $navHomeSeenCanonical[$navCardCanonical] = true;
    }

    $links[] = $card;
    $categoryId = (int) ($card['category_id'] ?? 0);

    if (!isset($linkCountByCategory[$categoryId])) {
        $linkCountByCategory[$categoryId] = 0;
    }

    $linkCountByCategory[$categoryId]++;
}

$totalSites = count($links);

/* v2.19.8 · T2-#3：「我的收藏」角标按 is_starred = 1 计，不按分类条数。
   取消收藏只切 is_starred、不删行（条目仍留在原分类），
   所以用分类条数当角标永远不会随动作变化。
   $links 就是首页那套可见性查询的结果，直接数其中的 is_starred，不另立口径。 */
$myFavCount = 0;
$myFavCategoryId = 0;

foreach ($links as $favLink) {
    if (!empty($favLink['is_starred'])) {
        $myFavCount++;
    }
}

/* v2.19.0 P1-3：站点总数与列表同源（不再混用全库口径）。
   旧逻辑用「全库 is_active=1」统计（含其他用户与私有分类），与当前视图列表 42 条不一致。
   现在按当前视图用户 + is_active=1 + 分类非私有 + 未删除统计，与列表口径一致。
   两数必然相等，文案因此只保留「当前视图 N 个站点」一个数。 */
$publishedSiteTotal = $totalSites;
try {
    $publishedSiteStmt = $db->prepare(
        "SELECT COUNT(*) FROM nav_links nl
         LEFT JOIN categories c ON c.id = nl.category_id
         WHERE nl.user_id = ? AND nl.is_active = 1 AND nl.deleted_at IS NULL
           AND COALESCE(c.is_private, 0) = 0"
    );
    $publishedSiteStmt->execute([$viewUserId]);
    $publishedSiteTotal = (int) $publishedSiteStmt->fetchColumn();
} catch (Throwable $ignored) {
    // 老库兼容：查询失败时退回当前视图数，不影响渲染
}

// 分类树：默认只保留有链接的分类，父分类计数含子分类；
// 当前登录用户自己新建的空分组是例外（v2.12.0）。
$categoryRows = $engine->all();
$categoryById = [];

foreach ($categoryRows as $category) {
    $categoryById[(int) $category['id']] = $category;
}

$directCount = $linkCountByCategory;
$totalCount = $directCount;

foreach ($categoryById as $id => $category) {
    $parent = (int) ($category['parent_id'] ?? 0);

    if ($parent > 0 && isset($categoryById[$parent])) {
        $totalCount[$parent] = ($totalCount[$parent] ?? 0) + ($directCount[$id] ?? 0);
    }
}

$railGroups = [];

foreach ($categoryRows as $category) {
    $id = (int) $category['id'];

    if ((int) ($category['parent_id'] ?? 0) !== 0) {
        continue;
    }

    $children = [];

    foreach ($categoryRows as $child) {
        $childId = (int) $child['id'];

        if ((int) ($child['parent_id'] ?? 0) === $id && ($totalCount[$childId] ?? 0) > 0) {
            $children[] = [
                'id' => $childId,
                'name' => (string) $child['name'],
                'count' => (int) ($totalCount[$childId] ?? 0),
            ];
        }
    }

    $ownCount = (int) ($totalCount[$id] ?? 0);

    /* v2.12.0：本人刚新建、还没放网址的分组也要在分类索引里露出来。
       否则从分类栏点「新建分组」后刷新页面看不到任何变化，会误以为创建失败。
       公共空分类仍然隐藏，避免把索引撑成一长串无内容的条目。 */
    $isOwnEmptyGroup = $currentUser
        && (int) ($category['user_id'] ?? 0) === (int) $currentUser['id'];

    if ($ownCount <= 0 && !$children && !$isOwnEmptyGroup) {
        continue;
    }

    $railGroups[] = [
        'id' => $id,
        'name' => (string) $category['name'],
        'icon' => (string) ($category['icon'] ?? ''),
        'count' => $ownCount,
        'children' => $children,
    ];
}

/* 左侧分类索引里可能出现两个同名「我的收藏」「个人网站」（一个公共、一个用户自建），
   数量不同但名字一样，用户分不清。只给重名的分组追加归属后缀，
   不重名的保持原样，避免所有分类都挂一堆冗余文字。 */
$railNameCounts = [];

foreach ($railGroups as $group) {
    $key = (string) $group['name'];
    $railNameCounts[$key] = ($railNameCounts[$key] ?? 0) + 1;
}

foreach ($railGroups as $index => $group) {
    if (($railNameCounts[(string) $group['name']] ?? 0) < 2) {
        continue;
    }

    $ownerId = (int) ($categoryById[(int) $group['id']]['user_id'] ?? 0);
    $railGroups[$index]['name'] = $group['name'] . ($ownerId > 0 ? '（我的）' : '（公共）');
}

/* v2.18.1 · 按需加载：首屏每个分组最多渲染 NAV_FIRST_PAGE 条，
   剩下的交给「加载更多」按需请求 api/home_list.php。
   之前首页一次性输出两百多张卡片，首屏 HTML 体积大、大部分内容还在屏幕外。 */
const NAV_FIRST_PAGE = 12;

/* v2.19 G7：首页 HTML 瘦身。首屏只让第一个分组保留 12 条（当前视图），
   其余分组只出标题 + 前 3 条 + 「加载更多」，点击后走已有的 api/home_list.php 补齐，
   不再首屏一次性渲染所有分组的 12 条。 */
const NAV_OTHER_PAGE = 3;

/* v2.18.24 · 问题2：分类 chip 与分组标题必须同一个数。
   旧流程是「先按数据库条数算 chip → 再逐组去重算标题」，chip 读的是
   $totalCount（含重复条目的原始计数），标题读的是去重后实际渲染条数，
   于是同一个「个人网站」出现 9 / 8 两个数；「AI 工具」线上 12 / 11、
   本地 12 / 11，只有「全部」因为走 $visibleSiteTotal 才对得上。
   现在改为两段式：
     ① $buildGroup 只负责「按分类抽出卡片 + 跨父子分组同名择优 + 组内同名去重」，
        得到每组的最终卡片清单，不碰计数；
     ② 计数统一取 ① 的结果（父级自身去重后的卡片数 + 各子分组去重后的条数），
        chips、分组标题、分组卡角标、首页「当前视图」全部引用这一个值。 */
$buildGroup = static function (array $group) use ($links): array {
    $groupCards = [];

    foreach ($links as $card) {
        if ((int) $card['category_id'] === (int) $group['id']) {
            $groupCards[] = $card;
        }
    }

    /* v2.18.22 · 问题5：同名去重必须跨「父分组 + 其全部子分组」生效。
       线上实例：两条「ChatGPT」分属分类 3 与分类 11，但二者同挂在「AI 工具」
       父分组下，视觉上就是一屏内两个同名行、行内除域名外无区分信息。 */
    $children = [];
    $groupNameIndex = [];

    foreach ($groupCards as $idx => $card) {
        $key = mb_strtolower(trim((string) $card['display_name']), 'UTF-8');

        if ($key === '') {
            continue;
        }

        $groupNameIndex[$key] = ['idx' => $idx, 'clicks' => (int) ($card['click_count'] ?? 0)];
    }

    foreach ($group['children'] as $child) {
        $childCards = [];

        foreach ($links as $card) {
            if ((int) $card['category_id'] !== (int) $child['id']) {
                continue;
            }

            $key = mb_strtolower(trim((string) $card['display_name']), 'UTF-8');
            $clicks = (int) ($card['click_count'] ?? 0);

            if ($key !== '' && isset($groupNameIndex[$key])) {
                // 同名：保留点击量更高的一条（相等时保留先出现的父分组条目）
                $kept = $groupNameIndex[$key];

                if ($clicks > $kept['clicks']) {
                    if ($kept['idx'] >= 0) {
                        $groupCards[$kept['idx']] = null;   // 标记父分组那条待删
                        $kept['idx'] = -1;
                    }
                    $groupNameIndex[$key] = ['idx' => -1, 'clicks' => $clicks];
                } else {
                    continue;
                }
            } elseif ($key !== '') {
                $groupNameIndex[$key] = ['idx' => -1, 'clicks' => $clicks];
            }

            $childCards[] = $card;
        }

        if ($childCards) {
            $children[] = [
                'id' => (int) $child['id'],
                'name' => $child['name'],
                'count' => count($childCards),
                // v2.19 G7：子分组首屏只渲染前 3 条，其余由「加载更多」按需拉取
                'cards' => array_slice($childCards, 0, NAV_OTHER_PAGE),
            ];
        }
    }

    /* 清理被同名择优淘汰的占位（null），并重建连续索引 */
    if (in_array(null, $groupCards, true)) {
        $groupCards = array_values(array_filter($groupCards, static fn($c) => $c !== null));
    }

    /* v2.18.22 · 问题5：同分组内同名条目不得并列展示（保留点击更高的一条） */
    if ($groupCards) {
        $seenNames = [];
        $dedupedCards = [];

        foreach ($groupCards as $card) {
            $nameKey = mb_strtolower(trim((string) $card['display_name']), 'UTF-8');

            if ($nameKey === '') {
                $dedupedCards[] = $card;
                continue;
            }

            if (isset($seenNames[$nameKey])) {
                continue;
            }

            $seenNames[$nameKey] = true;
            $dedupedCards[] = $card;
        }

        $groupCards = $dedupedCards;
    }

    $childTotal = array_sum(array_map(static fn($child) => (int) $child['count'], $children));

    return ['cards' => $groupCards, 'children' => $children,
            'count' => count($groupCards) + $childTotal];
};

// 分组卡片区：按分类排序输出，父分类下先放自身链接，再放子分类。
$sections = [];
$usedCategoryIds = [];

foreach ($railGroups as $group) {
    $built = $buildGroup($group);

    if (!$built['cards'] && !$built['children']) {
        continue;
    }

    foreach ($built['cards'] as $card) {
        $usedCategoryIds[(int) $card['id']] = true;
    }

    foreach ($built['children'] as $child) {
        foreach ($links as $card) {
            if ((int) $card['category_id'] === (int) $child['id']) {
                $usedCategoryIds[(int) $card['id']] = true;
            }
        }
    }

    // v2.19 G7：第一个分组保留 12 条，其余分组首屏只给 3 条 + 加载更多
    $pageSize = empty($sections) ? NAV_FIRST_PAGE : NAV_OTHER_PAGE;
    $sections[] = [
        'id' => $group['id'],
        'name' => $group['name'],
        // 计数同步去重后的实际条数，避免标题写 9 却只列 8 张
        'count' => (int) $built['count'],
        'total' => count($built['cards']),
        'cards' => array_slice($built['cards'], 0, $pageSize),
        'children' => $built['children'],
    ];
}

// 分类已被删除但链接仍在的记录，单独归入「未分类」，避免丢失展示。
$orphanCards = [];

foreach ($links as $card) {
    if (!isset($usedCategoryIds[(int) $card['id']])) {
        $orphanCards[] = $card;
    }
}

if ($orphanCards) {
    $sections[] = [
        'id' => 0,
        'name' => '未分类',
        'count' => count($orphanCards),
        'total' => count($orphanCards),
        'cards' => array_slice($orphanCards, 0, NAV_OTHER_PAGE),
        'children' => [],
    ];
}

/* v2.18.23 · 问题4 / v2.18.24 · 问题2：分类 chips 的「全部」与列表区
   「当前视图 N 个」必须同源。这里统一取「去重后实际渲染条数」：
   $sections 的 count 即为去重结果（父分组去重 + 跨子分组同名择优 + 未分类兜底）之和。 */
$visibleSiteTotal = 0;

foreach ($sections as $visibleSection) {
    $visibleSiteTotal += (int) $visibleSection['count'];
}

/* v2.19.8 · T2-#2：首屏实际渲染的卡片数。
   search.js 的联想首屏只索引 DOM 里的 .site-card，而首页按 NAV_FIRST_PAGE / NAV_OTHER_PAGE
   分片渲染，DOM 条数通常少于 $visibleSiteTotal。两个数一起交给前端，
   由前端判断「联想语料是否完整」——不完整时不得对名称/域名命中的词谎报「未找到」。 */
$renderedCardTotal = 0;

foreach ($sections as $renderedSection) {
    $renderedCardTotal += count($renderedSection['cards']);

    foreach ($renderedSection['children'] as $renderedChild) {
        $renderedCardTotal += count($renderedChild['cards']);
    }
}

/* chips 的每个分组计数同样取自 $sections（同一个 $buildGroup 结果），
   找不到对应 section 的分组说明它被完全去重掉了，chip 直接隐藏，
   避免出现「chip 有数字、页面里没有这一组」的悬空入口。 */
$sectionCountById = [];

foreach ($sections as $sectionForCount) {
    $sectionCountById[(int) $sectionForCount['id']] = (int) $sectionForCount['count'];
}

/* v2.19.8 · T2-#3：只把「我的收藏」这一组的展示计数换成 is_starred 计数。
   注意这里不动 $visibleSiteTotal（站点总数口径不因收藏动作变化），
   也不动其它分组计数——避免为了修一个角标改掉整片数字。 */
foreach ($railGroups as $favGroup) {
    if (trim((string) $favGroup['name']) === '我的收藏') {
        $myFavCategoryId = (int) $favGroup['id'];
        $sectionCountById[$myFavCategoryId] = $myFavCount;
        break;
    }
}

$railGroups = array_values(array_filter($railGroups, static function (array $group) use ($sectionCountById): bool {
    return isset($sectionCountById[(int) $group['id']]);
}));

foreach ($railGroups as $index => $group) {
    $group['count'] = $sectionCountById[(int) $group['id']];
    $railGroups[$index] = $group;
}

// 热门访问 TopN（仅统计有点击量的站点）。
$hotLinks = [];

if ($hotCount > 0) {
    foreach ($links as $card) {
        if ($card['click_count'] > 0) {
            $hotLinks[] = $card;
        }

        if (count($hotLinks) >= $hotCount) {
            break;
        }
    }
}

$bodyStyle = '';

if ($bgImage !== '') {
    $bodyStyle = ' style="--bg-image: url(' . $functions->escape($bgImage) . ');"';
}

/* ------------------------------ SEO 文案 ------------------------------
 * v2.18.3 · 描述留空时不再只写副标题（11 个字，搜索结果里几乎等于没有），
 * 改为用真实数据生成 100~160 字的摘要：收录数量 + 分类名 + 能做什么。
 * 站长在后台填了「SEO 描述」就完全以填的为准。 */
$navTotalSites = count($links);
$navCategoryNames = [];

foreach ($sections as $seoSection) {
    if ((int) $seoSection['id'] <= 0) {
        continue;
    }

    $navCategoryNames[] = $seoSection['name'];

    if (count($navCategoryNames) >= 4) {
        break;
    }
}

if ($metaDescription === '') {
    $metaDescription = $brandName . '是一个人工精选的网址导航站，收录 ' . $navTotalSites . ' 个常用网站';

    if ($navCategoryNames) {
        $metaDescription .= '，按' . implode('、', $navCategoryNames) . '等分类整理';
    }

    $metaDescription .= '，每个站点都带简介、访问测速与收藏功能，支持搜索、三视图切换和自定义分组，帮你更快找到需要的网站。';
}

$metaDescription = trim(preg_replace('/\s+/u', ' ', $metaDescription));

/* 结构化数据：目录站最缺的是「这是什么站、里面有哪些条目」的机器可读描述。
   WebSite + SearchAction 让搜索结果直接出现站内搜索框，
   CollectionPage + ItemList 让搜索引擎知道首页是一份列表而不是一篇文章。 */
/* canonical 在 <head> 里才计算，但结构化数据要绝对地址（schema.org 不接受相对路径），
   这里先独立算一份，后面 <head> 复用同样的值。 */
$canonicalBase = navSiteBaseUrl();
$canonicalPath = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
$canonicalPath = preg_replace('#/(index)\.php$#i', '/', $canonicalPath);
$canonicalUrl = $canonicalBase . ($canonicalPath === '' ? '/' : $canonicalPath);

$navStructuredItems = [];

foreach (array_slice($links, 0, 12) as $structuredCard) {
    $navStructuredItems[] = [
        '@type' => 'ListItem',
        'position' => count($navStructuredItems) + 1,
        'url' => $canonicalBase . '/detail.php?id=' . (int) $structuredCard['id'],
        'name' => $structuredCard['display_name'],
    ];
}

$navJsonLd = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'WebSite',
            '@id' => $canonicalBase . '/#website',
            'url' => $canonicalBase . '/',
            'name' => $brandName,
            'inLanguage' => 'zh-CN',
            'publisher' => ['@id' => $canonicalBase . '/#organization'],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => [
                    '@type' => 'EntryPoint',
                    'urlTemplate' => $canonicalBase . '/index.php?q={search_term_string}',
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ],
        [
            '@type' => 'Organization',
            '@id' => $canonicalBase . '/#organization',
            'name' => $brandName,
            'url' => $canonicalBase . '/',
            'logo' => $canonicalBase . '/assets/img/icons/icon-512.png',
        ],
        [
            '@type' => 'CollectionPage',
            '@id' => $canonicalUrl . '#webpage',
            'url' => $canonicalUrl,
            'name' => $metaTitle,
            'description' => $metaDescription,
            'isPartOf' => ['@id' => $canonicalBase . '/#website'],
            'inLanguage' => 'zh-CN',
            'mainEntity' => [
                '@type' => 'ItemList',
                'numberOfItems' => $navTotalSites,
                'itemListElement' => $navStructuredItems,
            ],
        ],
    ],
];
?>
<!DOCTYPE html>
<html lang="zh-CN" data-skin="default">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?php echo $functions->escape($metaTitle); ?></title>
    <meta name="description" content="<?php echo $functions->escape($metaDescription); ?>">
    <meta name="keywords" content="<?php echo $functions->escape($siteKeywords); ?>">
    <meta name="author" content="<?php echo $functions->escape($brandName); ?>">
<?php $navHasQuery = isset($_GET['q']) && trim((string) $_GET['q']) !== ''; ?>
    <meta name="robots" content="<?php echo $navHasQuery ? 'noindex, follow' : 'index, follow'; ?>">
    <meta name="theme-color" content="#ffffff" id="themeColor">
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?php echo $functions->escape($metaTitle); ?>">
    <meta property="og:description" content="<?php echo $functions->escape($metaDescription); ?>">
    <meta name="format-detection" content="telephone=no">

    <?php
        // v2.18.1 · canonical：只取协议+域名+路径，丢掉全部查询参数（category / utm_* / from / q 都不进），
        // 避免「同一页面的几十种参数组合」被搜索引擎当成重复内容。
        $canonicalBase = navSiteBaseUrl();
        $canonicalPath = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
        $canonicalPath = preg_replace('#/(index)\.php$#i', '/', $canonicalPath);
        $canonicalUrl = $canonicalBase . ($canonicalPath === '' ? '/' : $canonicalPath);
        $ogImageUrl = $canonicalBase . '/assets/img/icons/icon-512.png';
    ?>
    <link rel="canonical" href="<?php echo $functions->escape($canonicalUrl); ?>">
    <?php /* v2.19.11 P0-3 · api.iowen.cn 已下线：删除 dns-prefetch / preconnect，不再为第三方图标做预连接 */ ?>
    <meta property="og:image" content="<?php echo $functions->escape($ogImageUrl); ?>">
    <meta property="og:image:width" content="512">
    <meta property="og:image:height" content="512">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:image" content="<?php echo $functions->escape($ogImageUrl); ?>">

    <?php /* v2.18.18 · 全站标识统一：favicon 用令牌蓝盾牌，与品牌块/应用图标同一图形语言，16px 可辨、无白底方块 */ ?>
    <link rel="icon" type="image/svg+xml" href="assets/img/icons/favicon.svg">
    <link rel="icon" type="image/x-icon" href="assets/img/icons/favicon.ico">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/img/icons/favicon-32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="assets/img/icons/favicon-16.png">

    <!-- v2.18.1 · PWA：可添加到手机桌面（manifest 动态生成，图标为静态 PNG） -->
    <link rel="manifest" href="manifest.php">
    <meta name="application-name" content="<?php echo $functions->escape($brandName); ?>">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="<?php echo $functions->escape($brandName); ?>">
    <link rel="apple-touch-icon" href="assets/img/icons/icon-192.png">

    <script>
        /* v2.18.0 · 注册 Service Worker（仅 https / localhost 生效，失败静默） */
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('sw.js').catch(function () {});
            });
        }
    </script>

    <script>
        (function () {
            var root = document.documentElement;
            var fallback = <?php echo json_encode($frontendTheme, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

            try {
                var savedTheme = localStorage.getItem('xy-nav-theme');
                var theme = (savedTheme === 'dark' || savedTheme === 'light')
                    ? savedTheme
                    : ((fallback === 'dark' || fallback === 'light')
                        ? fallback
                        : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'));
                root.setAttribute('data-theme', theme);

                /* v2.18.10：皮肤选择器已下线。保留 localStorage 读取容错 ——
                   老用户浏览器里可能还存着 purple/orange/mint，读到任何值都回落
                   default，避免 data-skin 停留在已下线的取值上。 */
                try {
                    var savedSkin = localStorage.getItem('xy-nav-skin');
                    if (savedSkin && savedSkin !== 'default') {
                        localStorage.setItem('xy-nav-skin', 'default');
                    }
                } catch (err) {}
                root.setAttribute('data-skin', 'default');

                var savedMode = localStorage.getItem('xy-nav-mode');
                if (['grid', 'list', 'compact'].indexOf(savedMode) !== -1) {
                    root.setAttribute('data-mode', savedMode);
                } else {
                    root.setAttribute('data-mode', <?php echo json_encode($defaultView); ?>);
                }
            } catch (e) {
                root.setAttribute('data-theme', 'light');
                root.setAttribute('data-mode', <?php echo json_encode($defaultView); ?>);
            }

            var meta = document.querySelector('meta[name="theme-color"]');
            if (meta) {
                meta.setAttribute('content', root.getAttribute('data-theme') === 'dark' ? '#000000' : '#ffffff');
            }
        })();
    </script>

    <!-- v2.16.1 · 手机端操作条预判：在 CSS 落地前就打上标记，避免首帧闪出按钮。
         判定逻辑与 assets/js/nav.js 里的 isTouchUI() 保持一致。 -->
    <script>
        (function () {
            var mq = window.matchMedia;
            var touch = false;

            if (mq && (mq('(pointer: coarse)').matches || mq('(hover: none)').matches)) {
                touch = true;
            } else if (('ontouchstart' in window) || (navigator.maxTouchPoints || 0) > 0) {
                touch = window.innerWidth <= 1180;
            }

            if (touch) {
                document.documentElement.classList.add('is-touch-ui');
            }
        })();
    </script>

    <link rel="stylesheet" href="assets/css/apple-tokens.css?v=2.19.11">
    <link rel="stylesheet" href="assets/css/nav.css?v=2.19.11">
    <link rel="stylesheet" href="assets/css/category-quick-add.css?v=2.19.11">
    <!-- v2.19.11 P1 · 拼音库彻底按需：只在搜索框获得焦点（focus）/ 输入（input）时才加载，
         不再监听 pointerdown/keydown/focusin/touchstart 全局预热——用户点任意按钮/链接
         都会触发 320KB 下载，等于首屏必下。search.js 的 ensurePinyin() 仍可兜底触发。 -->
    <script>
        (function () {
            var loaded = false;
            window.NAV_LOAD_PINYIN = function () {
                if (loaded || (window.pinyinPro && window.pinyinPro.pinyin)) { return; }
                loaded = true;
                var s = document.createElement('script');
                s.src = 'assets/js/pinyin-pro.min.js?v=2.19.11';
                s.async = true;
                document.head.appendChild(s);
            };
            var bindWarm = function () {
                var inputs = document.querySelectorAll('input[type="search"], .search-input, #searchInput, #siteSearch');
                inputs.forEach(function (input) {
                    if (input.getAttribute('data-pinyin-warm') === '1') { return; }
                    input.setAttribute('data-pinyin-warm', '1');
                    ['focus', 'input'].forEach(function (type) {
                        input.addEventListener(type, function () { window.NAV_LOAD_PINYIN(); }, { once: true, passive: true });
                    });
                });
            };
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', bindWarm);
            } else {
                bindWarm();
            }
        })();
    </script>
    <script src="assets/js/category-quick-add.js?v=2.19.11" defer></script>
    <script>window.NAV_USER_ID = <?php echo $currentUser ? (int) $currentUser['id'] : 0; ?>;</script>
    <script src="assets/js/nav.js?v=2.19.11" defer></script>
    <script src="assets/js/search.js?v=2.19.11" defer></script>
    <noscript>
        <style>
            .site-status,
            .site-speed,
            .mode-switch,
            .float-bar {
                display: none !important;
            }
        </style>
    </noscript>
    <script type="application/ld+json"><?php echo json_encode($navJsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?></script>
</head>
<body data-monitor="<?php echo $monitorEnabled ? '1' : '0'; ?>"
      data-speed-label="<?php echo $showSpeedLabel ? '1' : '0'; ?>"
      data-view="<?php echo (int) $viewUserId; ?>"
      data-owner="<?php echo $isOwner ? '1' : '0'; ?>"
      data-target="<?php echo $functions->escape($defaultTarget); ?>"
      data-logged-in="<?php echo $currentUser ? '1' : '0'; ?>"
      data-nav-total="<?php echo (int) $visibleSiteTotal; ?>"
      data-nav-rendered="<?php echo (int) $renderedCardTotal; ?>"
      data-fav-cat="<?php echo (int) $myFavCategoryId; ?>"<?php echo $bodyStyle; ?>>
    <a class="skip-link" href="#siteMain">跳到网站列表</a>

    <!-- v2.18.1 · 卡片星标图标只定义一次，每张卡用 <use> 引用（单卡省约 200 字节） -->
    <svg class="nav-sprite" aria-hidden="true" focusable="false" style="position:absolute;width:0;height:0;overflow:hidden"><symbol id="nav-i-star" viewBox="0 0 24 24"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></symbol></svg>

    <div class="page-shell">
        <header class="site-header">
            <div class="header-brand">
                <a class="brand" href="index.php" aria-label="<?php echo $functions->escape($brandName); ?> 首页">
                    <span class="brand-mark" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="9"></circle>
                            <path d="m15.4 8.6-2.1 4.7-4.7 2.1 2.1-4.7z"></path>
                        </svg>
                        <?php if ($siteLogoUrl !== ''): ?>
                            <img src="<?php echo $functions->escape($siteLogoUrl); ?>" alt="<?php echo $functions->escape($brandName); ?>" width="48" height="48" loading="lazy" decoding="async" fetchpriority="high" onerror="this.remove();">
                        <?php endif; ?>
                    </span>
                    <span class="brand-info">
                        <?php /* v2.18.1 · 全页唯一的 h1：站点名。class 保持 brand-title，样式不变 */ ?>
                        <h1 class="brand-title" translate="no"><?php echo $functions->escape($brandName); ?></h1>
                        <span class="brand-subtitle"><?php echo $functions->escape($brandSubtitle); ?></span>
                        <span class="brand-stats">
                            当前视图 <strong class="js-visible-count"><?php echo $visibleSiteTotal; ?></strong> 个站点（仅公开）
                            <?php if ($isOwner && $currentUser): ?>· 我的导航<?php endif; ?>
                        </span>
                    </span>
                </a>
            </div>

            <div class="header-tools">
                <div class="mode-switch" role="group" aria-label="显示方式">
                    <button type="button" class="mode-btn" data-mode="grid" aria-label="网格显示" title="网格显示">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true">
                            <rect x="3" y="3" width="7.5" height="7.5" rx="1.6"></rect>
                            <rect x="13.5" y="3" width="7.5" height="7.5" rx="1.6"></rect>
                            <rect x="3" y="13.5" width="7.5" height="7.5" rx="1.6"></rect>
                            <rect x="13.5" y="13.5" width="7.5" height="7.5" rx="1.6"></rect>
                        </svg>
                    </button>
                    <button type="button" class="mode-btn" data-mode="list" aria-label="列表显示" title="列表显示">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true">
                            <path d="M4 6h16M4 12h16M4 18h16"></path>
                        </svg>
                    </button>
                    <button type="button" class="mode-btn" data-mode="compact" aria-label="紧凑显示" title="紧凑显示">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true">
                            <path d="M4 7h6M4 12h6M4 17h6M14 7h6M14 12h6M14 17h6"></path>
                        </svg>
                    </button>
                </div>

                <!-- v2.18.23 · ≤480 时 .mode-switch 三按钮被隐藏（头部太挤），
                     用这个单按钮循环切换，位置与主题按钮同级，不占分类条宽度 -->
                <button type="button" class="tool-btn mobile-mode-cycle" id="mobileModeCycle"
                        aria-label="切换显示方式" title="切换显示方式（网格 / 列表 / 紧凑）">
                    <svg class="mode-icon-mode-grid" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true">
                        <rect x="3" y="3" width="7.5" height="7.5" rx="1.6"></rect>
                        <rect x="13.5" y="3" width="7.5" height="7.5" rx="1.6"></rect>
                        <rect x="3" y="13.5" width="7.5" height="7.5" rx="1.6"></rect>
                        <rect x="13.5" y="13.5" width="7.5" height="7.5" rx="1.6"></rect>
                    </svg>
                    <svg class="mode-icon-mode-list" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true">
                        <path d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                    <svg class="mode-icon-mode-compact" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true">
                        <path d="M4 7h6M4 12h6M4 17h6M14 7h6M14 12h6M14 17h6"></path>
                    </svg>
                </button>

                <button type="button"
                        id="themeToggle"
                        class="tool-btn theme-toggle"
                        aria-label="切换到深色模式"
                        title="切换到深色模式"
                        aria-pressed="false">
                    <svg class="icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M20.5 14.2A8.5 8.5 0 0 1 9.8 3.5 8.5 8.5 0 1 0 20.5 14.2Z"></path>
                        <circle cx="16.6" cy="6.4" r="1.05" fill="currentColor" stroke="none"></circle>
                        <circle cx="19.6" cy="9.2" r="0.8" fill="currentColor" stroke="none"></circle>
                    </svg>
                    <svg class="icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="4.2"></circle>
                        <path d="M12 1.8v2.5M12 19.7v2.5M4.2 4.2l1.8 1.8M18 18l1.8 1.8M1.8 12h2.5M19.7 12h2.5M4.2 19.8 6 18M18 6l1.8-1.8"></path>
                    </svg>
                </button>

                <?php if ($currentUser): ?>
                    <?php /* v2.19.8 · T2-#1：把「我的导航 / 管理后台」提到页头一级，
                             不再只藏在头像下拉里（T1 实测要 3 步才到）。
                             窄屏只留图标，文字由 .header-shortcut-label 在 ≤920px 隐藏，
                             避免挤爆移动端页头。 */ ?>
                    <a class="tool-btn header-shortcut" href="my.php" aria-label="我的导航" title="我的导航">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 4h12v17l-6-4-6 4z"></path></svg>
                        <span class="header-shortcut-label">我的导航</span>
                    </a>
                    <?php if ((int) $currentUser['is_admin'] === 1): ?>
                        <a class="tool-btn header-shortcut" href="admin/index.php" aria-label="管理后台" title="管理后台">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><path d="M4 7h10M18 7h2M4 17h2M10 17h10"></path><circle cx="16" cy="7" r="2"></circle><circle cx="8" cy="17" r="2"></circle></svg>
                            <span class="header-shortcut-label">管理后台</span>
                        </a>
                    <?php endif; ?>
                    <details class="user-menu" id="userMenu">
                        <summary class="tool-btn user-summary" aria-label="账号菜单：<?php echo $functions->escape($currentUser['username']); ?>">
                            <?php if ($displayAvatar !== ''): ?>
                                <img class="user-avatar-img" src="<?php echo $functions->escape($displayAvatar); ?>" alt="<?php echo $functions->escape($currentUser['username']); ?> 头像" width="28" height="28" loading="eager" decoding="async" onerror="this.onerror=null;this.src='<?php echo $defaultAvatarUrl; ?>';">
                                <span class="user-avatar" aria-hidden="true" style="display:none;"><?php echo $functions->escape($displayAvatarInitial); ?></span>
                            <?php else: ?>
                                <span class="user-avatar" aria-hidden="true"><?php echo $functions->escape($displayAvatarInitial); ?></span>
                            <?php endif; ?>
                            <span class="user-name" translate="no"><?php echo $functions->escape($currentUser['username']); ?></span>
                            <svg class="user-caret" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                                <path d="m6 9 6 6 6-6"></path>
                            </svg>
                        </summary>
                        <div class="user-dropdown">
                            <div class="user-account">
                                <?php if ($displayAvatar !== ''): ?>
                                    <img class="user-avatar-img" src="<?php echo $functions->escape($displayAvatar); ?>" alt="<?php echo $functions->escape($currentUser['username']); ?> 头像" width="24" height="24" onerror="this.onerror=null;this.src='<?php echo $defaultAvatarUrl; ?>';">
                                <?php else: ?>
                                    <span class="user-avatar" aria-hidden="true"><?php echo $functions->escape($displayAvatarInitial); ?></span>
                                <?php endif; ?>
                                <span class="user-account-name"><?php echo $functions->escape($currentUser['username']); ?></span>
                                <?php if ((int) $currentUser['is_admin'] === 1): ?><span class="user-account-tag">管理员</span><?php endif; ?>
                            </div>
                            <!-- v2.18.6：8 项全部补 16px 内联 SVG，统一 20px 图标槽；
                                 分 4 组，用 .user-sep 分隔；打开方式状态改为右对齐徽标。 -->
                            <a class="user-item<?php echo $isOwner ? ' is-current' : ''; ?>" href="index.php">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"></rect><rect x="14" y="3" width="7" height="7" rx="1.5"></rect><rect x="3" y="14" width="7" height="7" rx="1.5"></rect><rect x="14" y="14" width="7" height="7" rx="1.5"></rect></svg>
                                <span>全部导航</span>
                            </a>
                            <a class="user-item" href="my.php">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 4h12v17l-6-4-6 4z"></path></svg>
                                <span>我的导航</span>
                            </a>
                            <div class="user-sep" aria-hidden="true"></div>
                            <a class="user-item" href="my.php?open=account" title="头像、昵称、密码与页脚版权">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"></circle><path d="M4 21c0-4 3.6-6.5 8-6.5s8 2.5 8 6.5"></path></svg>
                                <span>账号设置</span>
                            </a>
                            <button type="button" class="user-item user-item-btn" id="quickAddTrigger">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                                <span>快捷收藏</span>
                            </button>
                            <button type="button" class="user-item user-item-btn" id="openModeToggle">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><path d="M15 3h6v6"></path><path d="M10 14 21 3"></path></svg>
                                <span>打开方式</span>
                                <span class="user-mode-badge" id="openModeBadge">默认</span>
                            </button>
                            <div class="user-sep" aria-hidden="true"></div>
                            <?php if ((int) $currentUser['is_admin'] === 1): ?>
                                <a class="user-item" href="admin/index.php">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h10M18 7h2M4 17h2M10 17h10"></path><circle cx="16" cy="7" r="2"></circle><circle cx="8" cy="17" r="2"></circle></svg>
                                    <span>管理后台</span>
                                </a>
                            <?php endif; ?>
                            <a class="user-item" href="about.php">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 11v6M12 7.6v.2"></path></svg>
                                <span>关于本站</span>
                            </a>
                            <div class="user-sep" aria-hidden="true"></div>
                            <a class="user-item is-danger" href="logout.php">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 3H5.5A2.5 2.5 0 0 0 3 5.5v13A2.5 2.5 0 0 0 5.5 21H9"></path><path d="m16 16 4-4-4-4M20 12H9"></path></svg>
                                <span>退出登录</span>
                            </a>
                        </div>
                    </details>
                <?php else: ?>
                    <div class="auth-links">
                        <button type="button" class="tool-btn user-summary user-summary-guest" id="authTrigger"
                                aria-label="登录<?php echo $registerEnabled ? ' / 注册' : ''; ?>"
                                title="登录后可收藏网址、导入浏览器书签、生成分享页">
                            <img class="user-avatar-img" src="<?php echo $defaultAvatarUrl; ?>" alt="" aria-hidden="true" width="28" height="28">
                            <?php /* v2.19.8 · T2-#1：匿名访客必须有可见的「登录 / 注册」文字。
                                     旧版只有 aria-label / title，视觉上是个无名头像，访客找不到登录口。 */ ?>
                            <span class="user-guest-label">登录<?php echo $registerEnabled ? ' / 注册' : ''; ?></span>
                            <svg class="user-caret" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="m6 9 6 6 6-6"></path>
                            </svg>
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </header>

        <?php if ($announcementEnabled && $announcementContent !== ''): ?>
            <?php
            // 内容较长（超过约 40 个字符）时启用滚动动画，较短时直接静态完整显示
            $announceLen = function_exists('mb_strlen') ? mb_strlen($announcementContent, 'UTF-8') : strlen($announcementContent);
            $announceScroll = $announceLen > 40;
            ?>
            <div class="announce-bar" role="status" aria-label="站点公告">
                <span class="announce-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M4 10v3a1 1 0 0 0 1 1h1.6L11 17.5v-11L6.6 10H5a1 1 0 0 0-1 0Z"></path>
                        <path d="M14 8.2a4.6 4.6 0 0 1 0 7.6"></path>
                        <path d="M17.4 5.6a8.4 8.4 0 0 1 0 12.8"></path>
                    </svg>
                </span>
                <span class="announce-tag">公告</span>
                <span class="announce-viewport">
                    <span class="announce-text<?php echo $announceScroll ? ' is-scrolling' : ''; ?>"><?php echo $functions->escape($announcementContent); ?></span>
                </span>
            </div>
        <?php endif; ?>

        <section class="search-section" aria-label="网站搜索">
            <div class="search-bar" role="search">
                <div class="search-engine" id="searchEngine">
                    <button type="button"
                            id="searchEngineToggle"
                            class="search-engine-toggle"
                            aria-label="选择搜索方式"
                            title="选择搜索方式"
                            aria-expanded="false"
                            aria-haspopup="menu">
                        <span id="searchEngineLabel">站内</span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m6 9 6 6 6-6"></path>
                        </svg>
                    </button>
                    <div class="search-engine-menu" id="searchEngineMenu" role="menu" aria-label="搜索方式" hidden>
                        <button type="button" class="search-engine-option" role="menuitemradio" data-engine="site" aria-checked="true">
                            <span class="search-engine-name">站内搜索</span>
                            <span class="search-engine-desc">筛选已收录网站</span>
                        </button>
                        <button type="button" class="search-engine-option" role="menuitemradio" data-engine="baidu" aria-checked="false">
                            <span class="search-engine-name">百度</span>
                            <span class="search-engine-desc">新标签页打开</span>
                        </button>
                        <button type="button" class="search-engine-option" role="menuitemradio" data-engine="bing" aria-checked="false">
                            <span class="search-engine-name">必应</span>
                            <span class="search-engine-desc">新标签页打开</span>
                        </button>
                        <button type="button" class="search-engine-option" role="menuitemradio" data-engine="sogou" aria-checked="false">
                            <span class="search-engine-name">搜狗</span>
                            <span class="search-engine-desc">新标签页打开</span>
                        </button>
                    </div>
                </div>
                <div class="search-box">
                    <svg class="search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                        <circle cx="11" cy="11" r="7"></circle>
                        <path d="m20 20-3.2-3.2"></path>
                    </svg>
                    <label class="visually-hidden" for="siteSearch">搜索网站</label>
                    <input type="text" id="siteSearch" aria-label="搜索网站"
                           class="search-input"
                           placeholder="搜索网站或粘贴网址"
                           autocomplete="off"
                           enterkeyhint="search"
                           spellcheck="false">
                    <button type="button"
                            id="searchClear"
                            class="search-clear"
                            aria-label="清空搜索"
                            title="清空搜索"
                            hidden>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                            <path d="m6 6 12 12M18 6 6 18"></path>
                        </svg>
                    </button>
                    <!-- 「搜索 / 收藏」放在输入框内部同一格：切换时只换按钮不换位置，
                         整条胶囊宽度和右侧留白都不动 -->
                    <div class="search-actions">
                        <button type="button" class="search-submit" id="searchSubmit" title="搜索">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                                <circle cx="11" cy="11" r="7"></circle>
                                <path d="m20 20-3.2-3.2"></path>
                            </svg>
                            <span>搜索</span>
                        </button>
                        <!-- 粘的是网址时，把「搜索」换成「收藏」，一键存进我的导航 -->
                        <button type="button" class="search-submit search-save" id="searchSave" aria-label="收藏此网址" title="收藏此网址" hidden>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 3v12"></path>
                                <path d="m7.5 10.5 4.5 4.5 4.5-4.5"></path>
                                <path d="M4 17v2.5A1.5 1.5 0 0 0 5.5 21h13a1.5 1.5 0 0 0 1.5-1.5V17"></path>
                            </svg>
                            <span>收藏</span>
                        </button>
                    </div>
                </div>
            </div>
            <p class="search-url-hint" id="searchUrlHint" hidden>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M10.6 13.4a4 4 0 0 0 5.7 0l2.8-2.8a4 4 0 0 0-5.7-5.7L11.8 6.5"></path>
                    <path d="M13.4 10.6a4 4 0 0 0-5.7 0l-2.8 2.8a4 4 0 0 0 5.7 5.7l1.6-1.6"></path>
                </svg>
                <span id="searchUrlHintText"></span>
                <button type="button" class="search-url-hint-action" id="searchUrlHintAction">收藏</button>
            </p>
        </section>

        <!-- 搜索引擎管理模态框 -->
        <div class="se-modal" id="seModal" hidden>
            <div class="se-modal-overlay" data-se-close></div>
            <div class="se-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="seModalTitle">
                <div class="se-modal-header">
                    <h2 id="seModalTitle">管理我的搜索引擎</h2>
                    <button type="button" class="se-modal-close" data-se-close aria-label="关闭">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                            <path d="m6 6 12 12M18 6 6 18"></path>
                        </svg>
                    </button>
                </div>
                <div class="se-modal-body">
                    <div class="se-add-form">
                        <input type="text" id="seAddName" placeholder="名称（如：百度）" maxlength="50">
                        <input type="text" id="seAddUrl" placeholder="URL模板，含 {q}，如 https://www.baidu.com/s?wd={q}" maxlength="500">
                        <input type="text" id="seAddIcon" placeholder="图标（emoji 或 URL）" maxlength="500">
                        <button type="button" id="seAddBtn">添加</button>
                    </div>
                    <ul class="se-list" id="seList"></ul>
                    <p class="se-hint">可编辑或删除默认搜索引擎，修改仅对自己生效，不影响其他用户。</p>
                </div>
            </div>
        </div>

        <div class="site-body">
            <aside class="category-rail" id="categoryRail" aria-label="网站分类">
                <div class="rail-title">
                    <span>分类索引</span>
                    <div class="rail-title-actions">
                        <?php if ($currentUser): ?>
                            <!-- v2.12.0：登录用户可在分类抽屉里直接新建分组，与我的导航页共用同一接口 -->
                            <button type="button" class="rail-add xycq-trigger js-category-create"
                                    title="新建分组（与「我的导航」使用同一套字段和校验规则）">
                                <span aria-hidden="true">+</span> 新建分组
                            </button>
                        <?php endif; ?>
                        <button type="button" class="rail-close" id="railClose" aria-label="收起分类">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>
                        </button>
                    </div>
                </div>

                <nav class="rail-nav" id="railNav">
                    <button type="button" class="rail-item is-active" data-category="all" data-name="全部网站">
                        <span class="rail-label">全部</span>
                        <span class="rail-count" data-cat-id="all"><?php echo $visibleSiteTotal; ?></span>
                    </button>

                    <?php foreach ($railGroups as $group): ?>
                        <?php $groupId = (int) $group['id']; ?>
                        <div class="rail-group<?php echo $group['children'] ? ' has-children' : ''; ?>">
                            <button type="button"
                                    class="rail-item"
                                    data-category="<?php echo $groupId; ?>"
                                    data-name="<?php echo $functions->escape($group['name']); ?>"
                                    <?php echo $group['children'] ? 'aria-expanded="false"' : ''; ?>>
                                <span class="rail-label"><?php echo $functions->escape($group['name']); ?></span>
                                <span class="rail-count" data-cat-id="<?php echo $groupId; ?>"><?php echo (int) $group['count']; ?></span>
                                <?php if ($group['children']): ?>
                                    <svg class="rail-caret" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                                        <path d="m9 6 6 6-6 6"></path>
                                    </svg>
                                <?php endif; ?>
                            </button>

                            <?php if ($group['children']): ?>
                                <div class="rail-sub" hidden>
                                    <?php foreach ($group['children'] as $child): ?>
                                        <button type="button"
                                                class="rail-item is-sub"
                                                data-category="<?php echo (int) $child['id']; ?>"
                                                data-name="<?php echo $functions->escape($child['name']); ?>">
                                            <span class="rail-label"><?php echo $functions->escape($child['name']); ?></span>
                                            <span class="rail-count" data-cat-id="<?php echo (int) $child['id']; ?>"><?php echo (int) $child['count']; ?></span>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </nav>
            </aside>

            <div class="rail-backdrop" id="railBackdrop" hidden></div>

            <main class="site-main" id="siteMain">
                <!-- 移动端：横向可滑动的分类条，一次点击即可切换分类 -->
                <!-- v2.18.24 · 问题1/问题6：分类条改为「滚动轨道 + 右侧常驻按钮组」两段式。
                     v2.18.23 把回顶按钮塞进条内，轨道右缘正好顶到 ＋/☰ 左边，
                     横滑到头时 chip 被按钮压住；条内还同时存在 ＋（新建分组）与
                     ☰（分类索引）两枚同语义按钮，加上顶栏 ☰ 与悬浮 ☰ 共四处。
                     现在：轨道独占剩余宽度并带 8px 右呼吸位，按钮组作为兄弟节点
                     永远不叠在滚动层上；分类索引只保留这一处 ☰，＋ 收进抽屉底部。 -->
                <div class="mobile-cats" id="mobileCats" aria-label="网站分类">
                    <div class="mobile-cats-track" id="mobileCatsTrack" role="tablist">
                        <button type="button" class="mcat is-active" role="tab" aria-selected="true"
                                data-category="all" data-name="全部网站">
                            <span>全部</span><span class="mcat-count" data-cat-id="all"><?php echo $visibleSiteTotal; ?></span>
                        </button>
                        <?php foreach ($railGroups as $group): ?>
                            <button type="button" class="mcat" role="tab" aria-selected="false"
                                    data-category="<?php echo (int) $group['id']; ?>"
                                    data-name="<?php echo $functions->escape($group['name']); ?>">
                                <span><?php echo $functions->escape($group['name']); ?></span><span class="mcat-count" data-cat-id="<?php echo (int) $group['id']; ?>"><?php echo (int) $group['count']; ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <!-- v2.18.23 · 问题7：手机端 44px 常驻浮层与 ≥340 宽卡片
                         物理上放不下（18+352+44+6 > 390），回顶入口收进这条吸顶分类条，
                         浮层在 ≤640 整体隐藏，与卡片矩形零相交；
                         回顶随吸顶条常驻视口，滚超一屏出现。 -->
                    <button type="button" class="mobile-quick mobile-to-top" id="mobileToTop"
                            aria-label="回到顶部" title="回到顶部">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 19V5M6 11l6-6 6 6"></path>
                        </svg>
                    </button>
                    <button type="button" class="mobile-cats-more" id="mobileCatsMore" aria-label="查看全部分类" title="全部分类">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                            <path d="M4 6h16M4 12h16M4 18h16"></path>
                        </svg>
                    </button>
                </div>

                <div class="rail-bar">
                    <button type="button" class="rail-open" id="railOpen" aria-label="打开分类索引">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                            <path d="M4 6h16M4 12h16M4 18h16"></path>
                        </svg>
                        分类
                    </button>
                    <span class="rail-current" id="railCurrent">全部</span>
                </div>

                <!-- v2.18.22 · 问题13：热门访问是全局排行，归入全局区——
                     置于「全部网站」标题之前，不再夹在标题与首张分组卡之间造成从属误读 -->
                <?php if ($hotLinks): ?>
                    <section class="hot-strip" aria-label="热门访问">
                        <div class="hot-strip-head">
                            <h2 class="hot-title">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M12 3c1.5 3.2.4 4.9-1 6.4-1.6 1.6-2.6 3-2.4 5 .2 2.4 2.2 4.1 4.4 4.1 3 0 5-2.3 5-5.3 0-4.4-3.5-7.5-6-10.2z"></path>
                                </svg>
                                热门访问
                            </h2>
                            <?php /* v2.18.24 · 问题4：热门条可横滑时给一枚静态提示，
                                     由 JS 在 is-scrollable 时点亮、滑到最右时熄灭。 */ ?>
                            <span class="hot-swipe-hint" id="hotSwipeHint" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M5 12h13M13 6l6 6-6 6"></path>
                                </svg>横滑
                            </span>
                            <span class="hot-nav-group">
                                <button type="button" class="hot-nav-btn" id="hotPrev" aria-label="上一组热门网站">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M19 12H5M11 6l-6 6 6 6"></path>
                                    </svg>
                                </button>
                                <button type="button" class="hot-nav-btn" id="hotNext" aria-label="下一组热门网站">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M5 12h13M13 6l6 6-6 6"></path>
                                    </svg>
                                </button>
                            </span>
                        </div>
                        <div class="hot-list">
                            <?php foreach ($hotLinks as $index => $hot): ?>
                                <a class="hot-item"
                                   href="<?php echo $functions->escape($hot['safe_url']); ?>"
                                   target="<?php echo $functions->escape($defaultTarget); ?>"
                                   rel="noopener noreferrer"
                                   data-id="<?php echo (int) $hot['id']; ?>"
                                   data-clicks="<?php echo (int) $hot['click_count']; ?>"
                                   title="<?php echo $functions->escape($hot['display_name'] . ' · ' . $hot['click_count'] . ' 次点击'); ?>">
                                    <span class="hot-rank"><?php echo $index + 1; ?></span>
                                    <span class="hot-name"><?php echo $functions->escape($hot['display_name']); ?></span>
                                    <span class="hot-count"><?php echo (int) $hot['click_count']; ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>

                <div class="section-head">
                    <div class="section-title">
                        <h2 id="sectionTitle">全部网站</h2>
                        <span class="section-count" id="sectionCount" aria-live="polite">当前视图 <?php echo $visibleSiteTotal; ?> 个</span>
                    </div>
                    <div class="section-aside" id="sectionAside">
                        <button type="button" class="section-tool is-active" data-sort="clicks" aria-pressed="true" title="按点击量排序">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M4 19V9M10 19V5M16 19v-7M22 19h-20"></path>
                            </svg>
                            <span class="section-tool-label">常用优先</span>
                        </button>
                        <button type="button" class="section-tool" data-sort="name" aria-pressed="false" title="按名称排序">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M4 6h9M4 12h7M4 18h9"></path><path d="M17 8l3-3 3 3M20 5v14"></path>
                            </svg>
                            <span class="section-tool-label">名称排序</span>
                        </button>
                    </div>
                </div>

                <div class="filter-bar-wrap" id="filterBarWrap" data-open="0">
                <div class="filter-bar" id="filterBar">
                    <div class="filter-chip" id="filterKeyword" hidden>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.2-3.2"></path></svg>
                        <span>关键词：<strong id="filterKeywordText"></strong></span>
                    </div>
                    <div class="filter-chip" id="filterCategory" hidden>
                        <span>分类：<strong id="filterCategoryText"></strong></span>
                    </div>
                    <button type="button" class="filter-reset" id="filterResetAll">清除筛选</button>
                </div>
                </div>

                <div class="link-sections" id="linkSections">
                    <?php $navEagerCards = 0; foreach ($sections as $sectionIndex => $section): ?>
                        <section class="link-group"
                                 data-category="<?php echo (int) $section['id']; ?>"
                                 data-group-name="<?php echo $functions->escape($section['name']); ?>">
                            <header class="group-head">
                                <h2 class="group-title"><?php echo $functions->escape($section['name']); ?></h2>
                                <span class="group-count" data-group-count="<?php echo (int) $section['id']; ?>" data-group-total="<?php echo (int) $section['count']; ?>"><?php echo (int) $section['count']; ?></span>
                            </header>

                            <?php if ($section['cards']): ?>
                                <div class="site-grid"
                                     data-grid-category="<?php echo (int) $section['id']; ?>"
                                     data-grid-total="<?php echo (int) $section['total']; ?>">
                                    <?php foreach ($section['cards'] as $cardIndex => $link): ?>
                                        <?php
                                        $card_index = $cardIndex;
                                        $is_owner = $isOwner;
                                        $card_eager = ($navEagerCards === 0); // 全页第一张卡参与 LCP，不能懒加载
                                        $navEagerCards++;
                                        $starOverride = ($currentUser && !$isOwner)
                                            ? (int) ($viewerStarMap[navUrlKey((string) ($link['safe_url'] ?? ''))] ?? 0)
                                            : null;
                                        require __DIR__ . '/includes/site_card.php';
                                        ?>
                                    <?php endforeach; ?>
                                </div>
                                <?php if ($section['total'] > count($section['cards'])): ?>
                                    <div class="group-more" data-group-more="<?php echo (int) $section['id']; ?>">
                                        <button type="button"
                                                class="group-more-btn"
                                                data-more-category="<?php echo (int) $section['id']; ?>"
                                                data-more-offset="<?php echo count($section['cards']); ?>"
                                                data-more-total="<?php echo (int) $section['total']; ?>">
                                            加载更多（还有 <?php echo (int) $section['total'] - count($section['cards']); ?> 个）
                                        </button>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>

                            <?php foreach ($section['children'] as $child): ?>
                                <div class="group-subhead">
                                     <h3 class="group-subtitle"><?php echo $functions->escape($child['name']); ?></h3>
                                </div>
                                <div class="site-grid"
                                     data-grid-category="<?php echo (int) $child['id']; ?>"
                                     data-grid-total="<?php echo (int) $child['count']; ?>">
                                    <?php foreach ($child['cards'] as $cardIndex => $link): ?>
                                        <?php
                                        $card_index = $cardIndex;
                                        $is_owner = $isOwner;
                                        $card_eager = ($navEagerCards === 0); // 全页第一张卡参与 LCP，不能懒加载
                                        $navEagerCards++;
                                        $starOverride = ($currentUser && !$isOwner)
                                            ? (int) ($viewerStarMap[navUrlKey((string) ($link['safe_url'] ?? ''))] ?? 0)
                                            : null;
                                        require __DIR__ . '/includes/site_card.php';
                                        ?>
                                    <?php endforeach; ?>
                                </div>
                                <?php if ($child['count'] > count($child['cards'])): ?>
                                    <div class="group-more" data-group-more="<?php echo (int) $child['id']; ?>">
                                        <button type="button"
                                                class="group-more-btn"
                                                data-more-category="<?php echo (int) $child['id']; ?>"
                                                data-more-offset="<?php echo count($child['cards']); ?>"
                                                data-more-total="<?php echo (int) $child['count']; ?>">
                                            加载更多（还有 <?php echo (int) $child['count'] - count($child['cards']); ?> 个）
                                        </button>
                                    </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </section>
                    <?php endforeach; ?>
                </div>

                <div class="empty-state" id="emptyState"<?php echo $totalSites > 0 ? ' hidden' : ''; ?>>
                    <span class="empty-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                            <circle cx="11" cy="11" r="7"></circle>
                            <path d="m20 20-3.2-3.2"></path>
                        </svg>
                    </span>
                    <h3 id="emptyTitle"><?php echo $totalSites > 0 ? '没有找到匹配的网站' : '暂无网站'; ?></h3>
                    <p id="emptyText">
                        <?php if ($totalSites > 0): ?>
                            试试其他关键词或分类。
                        <?php elseif ($isOwner): ?>
                            这是你的导航首页，还没有任何网址。添加第一个就能在这里看到它。
                        <?php elseif ($currentUser): ?>
                            站点还没有收录任何公开网址，去<a class="empty-link" href="my.php">「我的导航」</a>搭建自己的专属导航吧。
                        <?php else: ?>
                            站点正在整理内容。你可以先登录或注册，把自己的常用网址收藏到一个专属导航页。
                        <?php endif; ?>
                    </p>
                    <?php if ($totalSites > 0): ?>
                        <button type="button" class="empty-reset" id="emptyReset">清除筛选</button>
                    <?php elseif ($currentUser): ?>
                        <div class="empty-actions">
                            <a class="empty-primary" href="<?php echo $isOwner ? 'my.php' : 'my.php'; ?>">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" width="15" height="15"><path d="M12 5v14M5 12h14"></path></svg>
                                <?php echo $isOwner ? '添加第一个网址' : '建立我的导航'; ?>
                            </a>
                            <?php if ((int) ($currentUser['is_admin'] ?? 0) === 1): ?>
                                <a class="empty-secondary" href="admin/nav_links.php">批量导入网址</a>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="empty-actions">
                            <button type="button" class="empty-primary" data-empty-auth="register">创建我的导航</button>
                            <button type="button" class="empty-secondary" data-empty-auth="login">已有账号，登录</button>
                        </div>
                    <?php endif; ?>
                </div>
            </main>
        </div>

        <footer class="site-footer">
            <?php if (($showICP === '1' && $icpNumber !== '') || ($showGongan === '1' && $gonganNumber !== '')): ?>
                <div class="footer-legal">
                    <?php if ($showICP === '1' && $icpNumber !== ''): ?>
                        <a href="https://beian.miit.gov.cn/" target="_blank" rel="noopener noreferrer"><?php echo $functions->escape($icpNumber); ?></a>
                    <?php endif; ?>
                    <?php if ($showGongan === '1' && $gonganNumber !== ''): ?>
                        <a href="http://www.beian.gov.cn/" target="_blank" rel="noopener noreferrer"><?php echo $functions->escape($gonganNumber); ?></a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <p class="copyright">
                <?php echo $functions->escape($footerCopyrightText); ?>
                <span class="footer-sep">·</span>
                <span class="footer-version">v<?php echo $functions->escape(defined('APP_VERSION') ? APP_VERSION : '0.0.0'); ?></span>
            </p>
            <?php echo siteQuickLinksHtml(); ?>
        </footer>
    </div>

    <div class="float-bar">
        <button type="button" class="float-btn" id="modeCycle" aria-label="切换显示方式" title="切换显示方式（网格 / 列表 / 紧凑）">
            <svg class="mode-icon-mode-grid" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true">
                <rect x="3" y="3" width="7.5" height="7.5" rx="1.6"></rect>
                <rect x="13.5" y="3" width="7.5" height="7.5" rx="1.6"></rect>
                <rect x="3" y="13.5" width="7.5" height="7.5" rx="1.6"></rect>
                <rect x="13.5" y="13.5" width="7.5" height="7.5" rx="1.6"></rect>
            </svg>
            <svg class="mode-icon-mode-list" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true">
                <path d="M4 6h16M4 12h16M4 18h16"></path>
            </svg>
            <svg class="mode-icon-mode-compact" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true">
                <path d="M4 7h6M4 12h6M4 17h6M14 7h6M14 12h6M14 17h6"></path>
            </svg>
        </button>
        <button type="button" class="float-btn to-top" id="toTop" aria-label="回到顶部" title="回到顶部">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 19V5M6 11l6-6 6 6"></path>
            </svg>
        </button>
    </div>

    <!-- 登录/注册 统一弹窗（v2.4.0 新增）。
         v2.18.1：只输出给未登录访客 —— 已登录用户永远用不到它，
         首屏 HTML 可以省约 2KB；JS 侧对 authModal 缺失有守卫。 -->
    <?php if (!$currentUser): ?>
    <dialog class="auth-modal" id="authModal">
        <div class="auth-modal-head">
            <div class="auth-modal-title">
                <button type="button" class="auth-tab is-active" data-tab="login">登录</button>
                <?php if ($registerEnabled): ?>
                    <button type="button" class="auth-tab" data-tab="register">注册</button>
                <?php endif; ?>
            </div>
            <button type="button" class="auth-close" id="authClose" aria-label="关闭">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>
            </button>
        </div>

        <p class="auth-error" id="authError" role="alert" hidden></p>

        <form class="auth-panel is-active" id="authLoginForm" method="dialog" novalidate>
            <label class="auth-field">
                <span>账号</span>
                <input type="text" id="loginAccount" name="account" autocomplete="username" required placeholder="邮箱或用户名">
            </label>
            <label class="auth-field">
                <span>密码</span>
                <input type="password" id="loginPassword" name="password" autocomplete="current-password" required placeholder="请输入密码">
            </label>
            <button type="submit" class="auth-submit" id="authLoginSubmit">登录</button>
            <a class="auth-forgot" href="forgot.php" target="_blank" rel="noopener">忘记密码？</a>
        </form>

        <?php if ($registerEnabled): ?>
            <form class="auth-panel" id="authRegisterForm" method="dialog" novalidate hidden>
                <label class="auth-field">
                    <span>用户名</span>
                    <input type="text" id="regUsername" name="username" autocomplete="username" required maxlength="24" placeholder="2-24 字符">
                </label>
                <label class="auth-field">
                    <span>邮箱</span>
                    <input type="email" id="regEmail" name="email" autocomplete="email" required placeholder="用于登录与找回密码">
                </label>
                <label class="auth-field">
                    <span>密码</span>
                    <input type="password" id="regPassword" name="password" autocomplete="new-password" required minlength="6" placeholder="至少 6 位">
                </label>
                <label class="auth-field">
                    <span>确认密码</span>
                    <input type="password" id="regPasswordConfirm" name="password_confirm" autocomplete="new-password" required placeholder="再次输入密码">
                </label>
                <button type="submit" class="auth-submit" id="authRegisterSubmit">注册</button>
            </form>
        <?php endif; ?>
    </dialog>
    <?php endif; ?>

    <!-- 收录工具框：识别到网址后弹出，自动填好标题/描述/图标/分组，用户确认才入库。
         v2.18.1：登录用户专属，匿名访客不再输出（省约 4KB 首屏字节）。 -->
    <?php if ($currentUser): ?>
    <dialog class="my-dialog qa-dialog" id="quickAddDialog">
        <div class="my-dialog-head">
            <h3>收录到我的导航</h3>
            <button type="button" class="my-iconbtn" id="quickAddClose" aria-label="关闭">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>
            </button>
        </div>
        <div class="my-dialog-body">
            <p class="my-msg" id="quickAddMsg" role="alert"></p>

            <div class="my-field">
                <label for="quickAddUrl">网址</label>
                <input type="text" id="quickAddUrl" inputmode="url" enterkeyhint="go" placeholder="https://example.com" autocomplete="off" autocapitalize="off" spellcheck="false" aria-label="要收录的网址">
            </div>

            <!-- 抓取结果：图标 + 标题 + 描述，标题与描述可直接改 -->
            <div class="qa-result" id="quickAddPreview" hidden>
                <div class="qa-site-head">
                    <span class="qa-icon" aria-hidden="true">
                        <span class="qa-icon-letter"></span>
                        <img class="qa-favicon" alt="" width="40" height="40">
                    </span>
                    <span class="qa-info">
                        <span class="qa-name"></span>
                        <span class="qa-desc"></span>
                    </span>
                    <span class="qa-status" id="quickAddStatus"></span>
                </div>

                <div class="my-field">
                    <label>网站图标</label>

                    <div class="icon-editor">
                        <span class="icon-preview" id="qaIconPreview" aria-hidden="true">
                            <span class="icon-preview-letter" id="qaIconLetter">?</span>
                            <img id="qaIconImg" alt="" width="48" height="48" hidden referrerpolicy="no-referrer" decoding="async">
                        </span>

                        <div class="icon-editor-main">
                            <div class="icon-editor-actions">
                                <button type="button" class="my-btn is-small" id="qaIconUploadBtn">上传图标</button>
                                <button type="button" class="my-btn is-small" id="qaIconUrlBtn">输入图标URL</button>
                                <button type="button" class="my-btn is-small is-ghost" id="qaIconResetBtn" hidden>恢复默认</button>
                            </div>

                            <input type="file" id="qaIconFile" accept=".png,.jpg,.jpeg,.svg,.ico,image/png,image/jpeg,image/svg+xml,image/x-icon,image/vnd.microsoft.icon" hidden>

                            <div class="icon-url-row" id="qaIconUrlRow" hidden>
                                <input type="url" id="qaIconUrlInput" maxlength="500" autocomplete="off" spellcheck="false" placeholder="https://example.com/icon.png">
                                <button type="button" class="my-btn is-small is-primary" id="qaIconUrlOk">确定</button>
                            </div>

                            <p class="my-note icon-note" id="qaIconNote" aria-live="polite">支持 PNG / JPG / SVG / ICO，超过 256px 会自动压缩。</p>
                        </div>
                    </div>

                    <input type="hidden" id="qaLogo" value="">
                </div>

                <div class="my-field">
                    <label for="quickAddName">名称</label>
                    <input type="text" id="quickAddName" maxlength="100" placeholder="网站名称" autocomplete="off" aria-label="网站名称">
                </div>

                <div class="my-field">
                    <label for="quickAddDesc">描述</label>
                    <input type="text" id="quickAddDesc" maxlength="200" placeholder="一句话说明这个网站（可留空）" autocomplete="off" aria-label="网站描述">
                </div>

                <div class="my-field">
                    <label for="qaTags">标签</label>
                    <div class="tag-input-row">
                        <input type="text" id="qaTags" maxlength="255" autocomplete="off"
                               placeholder="如：AI 工具 效率" aria-describedby="qaTagNote">
                        <button type="button" class="my-btn is-small" id="qaTagAiBtn">AI 生成</button>
                    </div>
                    <div class="tag-preview" id="qaTagPreview"></div>
                    <p class="my-note tag-note" id="qaTagNote">多个标签用空格分隔；留空也可。</p>
                </div>

                <div class="my-field">
                    <label for="quickAddCategory">收录到分组</label>
                    <select id="quickAddCategory" aria-label="收录到分组"></select>
                    <!-- v2.16.0：选中「新建分组…」时在原地展开输入框，避免用 window.prompt（移动端易被拦截） -->
                    <div class="qa-newcat" id="quickAddNewCat" hidden>
                        <input type="text" id="quickAddNewCatName" maxlength="30" placeholder="新分组名称，如：AI 工具" autocomplete="off" aria-label="新分组名称">
                        <button type="button" class="my-btn is-small" id="quickAddNewCatCancel">取消新建</button>
                    </div>
                    <p class="qa-hint" id="quickAddSuggestHint" hidden></p>
                </div>
            </div>
        </div>
        <div class="my-dialog-foot">
            <button type="button" class="my-btn" id="quickAddCancel">取消</button>
            <button type="button" class="my-btn is-primary" id="quickAddSubmit">识别网站信息</button>
        </div>
    </dialog>
    <?php endif; ?>

    <!-- 二维码 -->
    <dialog class="my-dialog" id="qrDialog">
        <div class="my-dialog-head">
            <h3>网址二维码</h3>
            <button type="button" class="my-iconbtn" id="qrClose" aria-label="关闭">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>
            </button>
        </div>
        <div class="my-dialog-body">
            <div class="qr-box">
                <img id="qrImage" alt="网址二维码" width="220" height="220">
            </div>
            <p class="qr-url" id="qrUrl"></p>
        </div>
        <div class="my-dialog-foot">
            <button type="button" class="my-btn" id="qrCopyBtn">复制链接</button>
            <button type="button" class="my-btn is-primary" id="qrClose2">关闭</button>
        </div>
    </dialog>

    <!-- 移动分组（登录用户专属，v2.18.1 匿名不输出） -->
    <?php if ($currentUser): ?>
    <dialog class="my-dialog" id="moveDialog">
        <div class="my-dialog-head">
            <h3>移动到分组</h3>
            <button type="button" class="my-iconbtn" id="moveClose" aria-label="关闭">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>
            </button>
        </div>
        <div class="my-dialog-body">
            <p class="my-msg" id="moveMsg" role="alert"></p>
            <div class="my-field">
                <label for="moveCategory">选择目标分组</label>
                <select id="moveCategory">
                    <option value="0">未分类</option>
                    <?php foreach ($categoryRows as $cat): ?>
                        <?php if ((int) $cat['parent_id'] === 0): ?>
                            <option value="<?php echo (int) $cat['id']; ?>"><?php echo $functions->escape((string) $cat['name']); ?></option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="my-dialog-foot">
            <button type="button" class="my-btn" id="moveCancel">取消</button>
            <button type="button" class="my-btn is-primary" id="moveSubmit">移动</button>
        </div>
    </dialog>
    <?php endif; ?>

    <!-- 编辑网址（登录用户专属，v2.18.1 匿名不输出，省约 4KB） -->
    <?php if ($currentUser): ?>
    <dialog class="my-dialog" id="editLinkDialog">
        <form method="dialog" id="editLinkForm">
            <div class="my-dialog-head">
                <h3>编辑网址</h3>
                <button type="button" class="my-iconbtn" id="editLinkClose" aria-label="关闭">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>
                </button>
            </div>
            <div class="my-dialog-body">
                <p class="my-msg" id="editLinkMsg" role="alert"></p>
                <input type="hidden" id="editLinkId" value="">
                <div class="my-field">
                    <label for="editLinkUrl">网址</label>
                    <div class="my-field-row">
                        <input type="url" id="editLinkUrl" placeholder="https://example.com" autocomplete="off" spellcheck="false" required>
                        <button type="button" class="my-btn" id="editFetchBtn" title="自动获取网站信息">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" width="15" height="15"><path d="M12 3l1.7 4.6L18 9.2l-4.3 1.6L12 15.5l-1.7-4.7L6 9.2l4.3-1.6Z"></path><path d="M18.5 14.5l.8 2.2 2.2.8-2.2.8-.8 2.2-.8-2.2-2.2-.8 2.2-.8Z"></path></svg>
                            <span>抓取</span>
                        </button>
                    </div>
                </div>
                <div class="my-field">
                    <label>网站图标</label>

                    <div class="icon-editor">
                        <span class="icon-preview" id="editIconPreview" aria-hidden="true">
                            <span class="icon-preview-letter" id="editIconLetter">?</span>
                            <img id="editIconImg" alt="" width="48" height="48" hidden referrerpolicy="no-referrer" decoding="async">
                        </span>

                        <div class="icon-editor-main">
                            <div class="icon-editor-actions">
                                <button type="button" class="my-btn is-small" id="editIconUploadBtn">上传图标</button>
                                <button type="button" class="my-btn is-small" id="editIconUrlBtn">输入图标URL</button>
                                <button type="button" class="my-btn is-small is-ghost" id="editIconResetBtn" hidden>恢复默认</button>
                            </div>

                            <input type="file" id="editIconFile" accept=".png,.jpg,.jpeg,.svg,.ico,image/png,image/jpeg,image/svg+xml,image/x-icon,image/vnd.microsoft.icon" hidden>

                            <div class="icon-url-row" id="editIconUrlRow" hidden>
                                <input type="url" id="editIconUrlInput" maxlength="500" autocomplete="off" spellcheck="false" placeholder="https://example.com/icon.png">
                                <button type="button" class="my-btn is-small is-primary" id="editIconUrlOk">确定</button>
                            </div>

                            <p class="my-note icon-note" id="editIconNote" aria-live="polite">支持 PNG / JPG / SVG / ICO，超过 256px 会自动压缩。</p>
                        </div>
                    </div>

                    <input type="hidden" id="editLogo" value="">
                </div>

                <div class="my-field">
                    <label for="editLinkName">名称</label>
                    <input type="text" id="editLinkName" maxlength="100" autocomplete="off" placeholder="网站名称">
                </div>
                <div class="my-field">
                    <label for="editLinkCategory">分组</label>
                    <select id="editLinkCategory">
                        <option value="0">未分类</option>
                        <?php foreach ($categoryRows as $cat): ?>
                            <?php if ((int) $cat['parent_id'] === 0): ?>
                                <option value="<?php echo (int) $cat['id']; ?>"><?php echo $functions->escape((string) $cat['name']); ?></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="my-field">
                    <label for="editLinkDescription">备注</label>
                    <textarea id="editLinkDescription" maxlength="200" autocomplete="off" placeholder="可留空"></textarea>
                </div>
                <div class="my-field">
                    <label for="editTags">标签</label>
                    <div class="tag-input-row">
                        <input type="text" id="editTags" maxlength="255" autocomplete="off"
                               placeholder="如：AI 工具 效率" aria-describedby="editTagNote">
                        <button type="button" class="my-btn is-small" id="editTagAiBtn">AI 生成</button>
                    </div>
                    <div class="tag-preview" id="editTagPreview"></div>
                    <p class="my-note tag-note" id="editTagNote">多个标签用空格分隔；留空也可。</p>
                </div>
            </div>
            <div class="my-dialog-foot">
                <button type="button" class="my-btn" id="editLinkCancel">取消</button>
                <button type="submit" class="my-btn is-primary" id="editLinkSave">保存</button>
            </div>
        </form>
    </dialog>
    <?php endif; ?>

    <!-- 卡片右键 / 长按菜单 -->
    <div class="card-context-menu" id="cardContextMenu" hidden>
        <button type="button" class="ccm-item" data-action="open"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"></path></svg>新标签打开</button>
        <button type="button" class="ccm-item" data-action="copy"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>复制链接</button>
        <button type="button" class="ccm-item" data-action="qrcode"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect><path d="M14 14h3v3M21 14v7M14 21h3M17 17h4"></path></svg>二维码</button>
        <!-- v2.14.0：手机端隐藏常驻操作条后，收藏改由长按菜单承担；不带 ccm-owner，登录用户可见。
             v2.18.6：访客也保留此项（长按共 4 项），点击由 toggleStar() 的 isGuest() 分支提示登录；
             title / aria-label 与 <span> 文案一并由 openCtxMenu() 按 data-starred 同步。 -->
        <button type="button" class="ccm-item" data-action="star" id="ctxMenuStar" title="收藏" aria-label="收藏"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"></path></svg><span>收藏</span></button>
        <button type="button" class="ccm-item ccm-owner" data-action="edit"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4l10-10-4-4L4 16v4z"></path><path d="M14 6l4 4"></path></svg>编辑</button>
        <button type="button" class="ccm-item ccm-owner" data-action="move"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h14M5 12h14M5 20h14"></path><path d="M9 8l3-3 3 3M9 16l3 3 3-3"></path></svg>移动分组</button>
        <button type="button" class="ccm-item ccm-owner ccm-danger" data-action="delete"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M9 7V5h6v2M6 7l1 13h10l1-13"></path></svg>删除</button>
    </div>

    <script>
    /* v2.12.0 · 首页分类栏「新建分组」：登录用户可见，与我的导航页共用同一组件与接口 */
    (function () {
        'use strict';

        document.addEventListener('click', function (event) {
            var target = event.target;
            var btn = target && target.closest ? target.closest('.js-category-create') : null;

            if (!btn || !window.XYCategoryQuickAdd) {
                return;
            }

            XYCategoryQuickAdd.open({
                mode: 'front',
                term: '分组',
                title: '新建分组',
                apiUrl: 'api/category_create.php',
                onCreated: function () {
                    // 分类栏由服务端渲染，刷新后新分组立即出现在索引中
                    window.setTimeout(function () { window.location.reload(); }, 700);
                }
            });
        });
    })();
    </script>

    <?php
    /* v2.18.3 · 支持 index.php?q=关键词 直接出结果。
       WebSite 的 SearchAction 指向这个地址，搜索引擎的「站内搜索框」因此可用；
       用户从搜索引擎/分享链接点进来也能直接看到搜索结果，而不是一个空首页。 */
    $initialQuery = isset($_GET['q']) ? trim((string) $_GET['q']) : '';

    if ($initialQuery !== '') :
    ?>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var input = document.getElementById('siteSearch');

        if (!input) {
            return;
        }

        input.value = <?php echo json_encode(mb_substr($initialQuery, 0, 60, 'UTF-8'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    </script>
    <?php endif; ?>
</body>
</html>
