<?php
/**
 * 开放 API · 站点管理（REST）
 *
 * 鉴权：HTTP 头 Authorization: Bearer <token>（兼容 X-Api-Token，以及在 URL 上带 ?token=）
 *
 *   GET    ?category=&user_id=&q=&page=&size=   列表（需 read 或 write）
 *   GET    ?id=                                 单条详情
 *   POST   创建                                 需 write
 *          可选分类参数（优先级从左到右，命中即止）：
 *            category_id     已有分类 id
 *            category_name   分类名称，不存在自动创建（用户级令牌归属自己 / 管理级为公共）
 *            ai_recommend=1  交给 AI 按名称+描述推荐，推荐分类不存在时自动创建
 *          返回体带 category_id / category_name / category_source 便于核对。
 *   PUT    更新（body: id + 字段）               需 write
 *   DELETE ?id= （或 body: id）                  需 write
 *
 * 方法兼容：当服务器（如 IIS WebDAV）拦截原生 PUT/DELETE 时，可用 POST + _method 字段伪装：
 *   POST  {"_method":"PUT",    ...}  /  POST _method=PUT    /  POST ?_method=PUT
 *   等效于对应的 PUT / PATCH / DELETE，后续分支逻辑不变。
 *
 * 权限范围：api_tokens.user_id = 0 表示管理级（可操作公共与全部条目）；
 *          > 0 时仅能读写该用户自己的条目，且只能使用自己名下的分类。
 *
 * v2.13.0：令牌在库里以 SHA-256 摘要保存（兼容旧明文行）；支持 OPTIONS 预检
 *          与无凭证 CORS；LIKE 通配符转义；非法 JSON 明确报错；DELETE 不再
 *          因任何异常退化为硬删除。
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/Services.php';
require_once __DIR__ . '/../includes/site_dupes.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
if (stripos($_SERVER['SERVER_SOFTWARE'] ?? '', 'Microsoft-IIS') === false) {
    header('X-Content-Type-Options: nosniff');
}
header('X-Robots-Tag: noindex, nofollow');
@ini_set('display_errors', '0');

/**
 * 跨域支持（v2.13.0）：对外 API 用 Bearer 令牌鉴权，不依赖 Cookie，
 * 因此允许任意来源携带自己持有的令牌调用，但绝不发送 Allow-Credentials。
 * 预检必须在令牌校验之前返回 204，否则浏览器拿不到 2xx，
 * 前端跨域调用会在真正发请求之前就被拦下，表现为「API 不可用」。
 */
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Authorization, X-Api-Token, Content-Type, Accept, X-Requested-With');
header('Access-Control-Max-Age: 600');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$functions = new Functions();
$db = Database::getInstance()->getConnection();

/**
 * 从多种位置取出访问令牌。
 */
function navApiToken()
{
    $candidates = [];

    if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
        $candidates[] = (string) $_SERVER['HTTP_AUTHORIZATION'];
    }

    if (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $candidates[] = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }

    if (!empty($_SERVER['HTTP_X_API_TOKEN'])) {
        $candidates[] = 'Bearer ' . (string) $_SERVER['HTTP_X_API_TOKEN'];
    }

    if (function_exists('getallheaders')) {
        $headers = getallheaders();

        if (is_array($headers)) {
            foreach ($headers as $name => $value) {
                $lower = strtolower((string) $name);

                if ($lower === 'authorization') {
                    $candidates[] = (string) $value;
                } elseif ($lower === 'x-api-token') {
                    $candidates[] = 'Bearer ' . (string) $value;
                }
            }
        }
    }

    if (!empty($_GET['token'])) {
        $candidates[] = 'Bearer ' . (string) $_GET['token'];
    }

    foreach ($candidates as $candidate) {
        if (preg_match('/^Bearer\s+(.+)$/i', trim($candidate), $match)) {
            return trim($match[1]);
        }
    }

    return '';
}

/**
 * 读取请求体（支持 JSON 与表单编码；PUT/DELETE 只能走这里）。
 */
/**
 * 读取并缓存请求体原始内容。
 * php://input 在部分环境下只能读取一次，这里缓存结果，供「方法解析」与「参数解析」复用，
 * 避免先为 _method 覆盖读一次、再为参数解析读一次把流读空。
 */
function navApiRawBody()
{
    static $raw = null;
    static $loaded = false;

    if ($loaded) {
        return $raw;
    }

    $loaded = true;
    $raw = (string) @file_get_contents('php://input');

    return $raw;
}

/**
 * 解析最终生效的请求方法，兼容「用 POST + _method 伪装 PUT/DELETE/PATCH」的写法。
 *
 * 部分服务器（如 IIS 的 WebDAV 模块）会拦截原生 PUT/DELETE 请求，
 * 即便 web.config 已放行也无法生效，导致 REST 的更新 / 删除接口无法调用。
 * 为保持接口可用，约定：原始方法为 POST 时，允许通过以下任一位置携带 _method
 * 字段把方法「升级」为 PUT / PATCH / DELETE：
 *   - JSON 请求体： {"_method":"DELETE", ...}
 *   - 表单字段：     _method=DELETE
 *   - URL 查询参数： ?_method=DELETE
 * 其余情况（非 POST，或 _method 不是上述值）保持原始方法不变。
 *
 * @return string 最终生效的请求方法（大写）
 */
function navApiResolveMethod()
{
    $rawMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

    if ($rawMethod !== 'POST') {
        return $rawMethod;
    }

    $override = null;
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));

    if (strpos($contentType, 'application/json') !== false) {
        // JSON 请求体：解析一次取 _method，复用已缓存的原始内容
        $decoded = json_decode(navApiRawBody(), true);
        if (is_array($decoded) && isset($decoded['_method'])) {
            $override = strtoupper((string) $decoded['_method']);
        }
    } elseif (isset($_POST['_method'])) {
        $override = strtoupper((string) $_POST['_method']);
    }

    // URL 上的 ?_method 作为兜底（JSON / 表单都没有时）
    if ($override === null && isset($_GET['_method'])) {
        $override = strtoupper((string) $_GET['_method']);
    }

    if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
        return $override;
    }

    return $rawMethod;
}

function navApiInput()
{
    $ctype = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));

    if (strpos($ctype, 'application/json') !== false) {
        $raw = navApiRawBody();
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        // 参数表必须是 JSON 对象；数组 / 标量 / 语法错误都视为非法请求体。
        // 否则 [1,2,3] 会被当成空参数表，返回误导性的「url 不能为空」。
        if (is_array($decoded)) {
            $isList = $decoded === [] ? false : (
                function_exists('array_is_list')
                    ? array_is_list($decoded)
                    : array_keys($decoded) === range(0, count($decoded) - 1)
            );

            if (!$isList) {
                return $decoded;
            }
        }

        return null;
    }

    if ($_POST) {
        return $_POST;
    }

    $raw = navApiRawBody();

    if (is_string($raw) && $raw !== '') {
        $parsed = [];
        parse_str($raw, $parsed);

        return $parsed;
    }

    return [];
}

function navApiFail($functions, $message, $status = 400, $code = 'bad_request')
{
    $functions->jsonResponse(['ok' => false, 'error' => $code, 'message' => $message], $status);
}

/**
 * 分类归属校验：管理级令牌可用任意存在的分类；用户级令牌只能使用自己名下的分类。
 * 规则与站内 api/user_sites.php 的 userSiteCategoryId() 保持一致，
 * 避免开放 API 出现「用户级令牌把条目挂到他人私有分类」的越权关联。
 */
function navApiCategoryAllowed($db, $categoryId, $tokenUserId, $isAdminScope)
{
    if ($categoryId <= 0 || $isAdminScope) {
        return true;
    }

    try {
        $stmt = $db->prepare('SELECT id FROM categories WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([(int) $categoryId, (int) $tokenUserId]);

        return (bool) $stmt->fetch();
    } catch (Throwable $error) {
        // 老库没有 categories.user_id 列时不做归属判断，避免误伤既有数据
        return true;
    }
}

/**
 * 返回当前令牌可见的全部分类分组列表（不随列表筛选条件变化）。
 * - 管理级令牌：全部分类（含所有用户的分类）
 * - 用户级令牌：公共分类（user_id=0 且 is_private=0）+ 自己的分类（含私密）
 * 按 sort_order 排序；老库缺少 user_id / is_private 列时退化为返回全部分类。
 */
function navApiVisibleCategories($db, $tokenUserId, $isAdminScope)
{
    if ($isAdminScope) {
        $sql = 'SELECT id, name, is_private FROM categories ORDER BY sort_order ASC, id ASC';
        $params = [];
    } else {
        $sql = 'SELECT id, name, is_private FROM categories WHERE (user_id = 0 AND is_private = 0) OR user_id = ? ORDER BY sort_order ASC, id ASC';
        $params = [$tokenUserId];
    }

    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
    } catch (Throwable $error) {
        // 老库（未执行 upgrade_v2.1.0.sql）缺少 categories.user_id / is_private 列时，
        // 不做归属过滤，直接返回全部分类，避免误伤既有数据。
        $stmt = $db->prepare('SELECT id, name, is_private FROM categories ORDER BY sort_order ASC, id ASC');
        $stmt->execute();
    }

    $categories = [];

    foreach ($stmt->fetchAll() as $cat) {
        $categories[] = [
            'id' => (int) $cat['id'],
            'name' => (string) $cat['name'],
            'is_private' => ((int) ($cat['is_private'] ?? 0) === 1) ? 1 : 0,
        ];
    }

    return $categories;
}

/**
 * v2.16.0 · 截断字符串（按字符而不是字节，避免中文被腰斩）。
 */
function navApiTrim($value, $limit)
{
    $value = trim((string) $value);

    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, (int) $limit, 'UTF-8');
    }

    return substr($value, 0, (int) $limit);
}

/**
 * v2.16.0 · 宽松布尔值判断，兼容 JSON true / 1 / "1" / "true"。
 * 注意 "0" / "false" / 空字符串都视为 false。
 */
function navApiTruthy($value)
{
    if (is_bool($value)) {
        return $value;
    }

    if (is_int($value) || is_float($value)) {
        return (int) $value === 1;
    }

    return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
}

/**
 * v2.16.0 · 取分类名称，供创建接口回传，方便调用方确认最终落到了哪个分类。
 */
function navApiCategoryName($db, $categoryId)
{
    if ((int) $categoryId <= 0) {
        return '';
    }

    try {
        $stmt = $db->prepare('SELECT name FROM categories WHERE id = ? LIMIT 1');
        $stmt->execute([(int) $categoryId]);
        $row = $stmt->fetch();

        return $row ? (string) $row['name'] : '';
    } catch (Throwable $error) {
        return '';
    }
}

/**
 * v2.18.0 · 规范化标签：英文逗号分隔，去重、去空、每项截断，总长 255（与站内一致）。
 */
function navApiTags($value)
{
    if (is_array($value)) {
        $value = implode(',', array_map('strval', $value));
    }

    $value = str_replace(['，', ';', '；'], ',', (string) $value);
    $tags = [];

    foreach (explode(',', $value) as $tag) {
        $tag = navApiTrim($tag, 30);

        if ($tag !== '' && !in_array($tag, $tags, true)) {
            $tags[] = $tag;
        }
    }

    return navApiTrim(implode(',', $tags), 255);
}

/**
 * v2.18.0 · logo 为空时按网址抓一次 meta，取第一个可用图标。
 * 任何失败（超时 / 打不开 / 无图标）都返回空串，绝不中断收录主流程。
 * 复用 SiteInfoService::fetch()，与站内 api/user_sites.php 的抓取口径保持一致。
 */
function navApiFetchLogo(Functions $functions, $url)
{
    if ($url === '') {
        return '';
    }

    try {
        $siteInfo = new SiteInfoService($functions);
        $meta = $siteInfo->fetch($url);

        if (!empty($meta['icons']) && is_array($meta['icons']) && !empty($meta['icons'][0])) {
            return navApiTrim($meta['icons'][0], 500);
        }
    } catch (Throwable $error) {
        // 静默失败：logo 留空即可
    }

    return '';
}

/**
 * v2.18.0 · 关键词匹配可见分类（站名 + 描述 + 域名）。
 * 与 api/user_sites.php 的 userSiteSuggestCategory() 使用同一个 smartMatch 规则，
 * 保证「站内收录」和「开放 API 收录」分组结果一致。
 *
 * @return int 命中的分类 id；未命中返回 0
 */
function navApiKeywordCategory(Functions $functions, $userId, $text)
{
    try {
        $engine = new CategoryEngine($functions);
        $engine->setUserId($userId);
        $rows = $engine->all($userId);
        $categories = [];

        foreach ($rows as $row) {
            $categories[] = ['id' => (int) $row['id'], 'name' => (string) $row['name']];
        }

        if (!$categories) {
            return 0;
        }

        $matched = $engine->smartMatch($text, array_column($categories, 'name'));

        if ($matched === null) {
            return 0;
        }

        foreach ($categories as $category) {
            if ($category['name'] === $matched) {
                return (int) $category['id'];
            }
        }
    } catch (Throwable $error) {
        // 匹配失败不阻断收录，继续走 AI / 未分类
    }

    return 0;
}

function navApiNormalizeUrl($url){
    $url = trim((string) $url);

    if ($url === '' || strlen($url) > 500) {
        return '';
    }

    if (!preg_match('#^https?://#i', $url)) {
        $url = 'https://' . ltrim($url, '/');
    }

    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return '';
    }

    $parts = parse_url($url);

    if (!$parts || empty($parts['host']) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
        return '';
    }

    return $url;
}

$token = navApiToken();

if ($token === '') {
    navApiFail($functions, '缺少访问令牌，请在请求头中提供 Authorization: Bearer <token>', 401, 'unauthorized');
}

if (!preg_match('/^[A-Za-z0-9]{16,64}$/', $token)) {
    navApiFail($functions, '令牌格式不正确', 401, 'unauthorized');
}

// v2.13.0 起令牌在库里以 SHA-256 摘要保存，数据库泄漏也不会直接暴露令牌。
// 同时兼容旧版明文存储的令牌：分别用摘要与明文各查一次，平滑升级、无需改表。
$stmt = $db->prepare(
    'SELECT id, name, permissions, user_id, expires_at FROM api_tokens
     WHERE token = ? OR token = ? LIMIT 1'
);
$stmt->execute([hash('sha256', $token), $token]);
$tokenRow = $stmt->fetch();

if (!$tokenRow) {
    navApiFail($functions, '令牌无效', 401, 'unauthorized');
}

if (!empty($tokenRow['expires_at'])) {
    $expiresTs = strtotime((string) $tokenRow['expires_at']);

    // strtotime 对 '0000-00-00' 等脏数据返回 false，旧写法 false < time() 为真会误判过期
    if ($expiresTs !== false && $expiresTs < time()) {
        navApiFail($functions, '令牌已过期', 401, 'token_expired');
    }
}

$scope = strtolower(trim((string) $tokenRow['permissions']));

if (!in_array($scope, ['read', 'write'], true)) {
    navApiFail($functions, '令牌权限配置无效，请在后台重新生成令牌', 403, 'forbidden');
}

$tokenUserId = (int) $tokenRow['user_id'];
$isAdminScope = $tokenUserId === 0;
$canWrite = $scope === 'write';

// 记录最近使用时间（失败不影响主流程）
try {
    $db->prepare('UPDATE api_tokens SET last_used_at = NOW() WHERE id = ?')->execute([(int) $tokenRow['id']]);
} catch (Throwable $error) {
    // 忽略
}

// 解析最终请求方法：原始方法是 POST 时，允许用 _method 字段伪装成 PUT / PATCH / DELETE，
// 绕开 IIS WebDAV 等环境对原生 PUT/DELETE 的拦截（详见 navApiResolveMethod()）。
$method = navApiResolveMethod();
$input = in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) ? navApiInput() : [];

if ($input === null) {
    navApiFail($functions, '请求体不是合法的 JSON，请检查 Content-Type 与内容', 400, 'invalid_json');
}

if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && !$canWrite) {
    navApiFail($functions, '当前令牌只有只读权限', 403, 'forbidden');
}

/**
 * 校验目标条目是否在令牌权限范围内。
 */
function navApiOwned($db, $id, $tokenUserId, $isAdminScope)
{
    $stmt = $db->prepare('SELECT id, user_id FROM nav_links WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([(int) $id]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    if ($isAdminScope) {
        return $row;
    }

    return (int) $row['user_id'] === (int) $tokenUserId ? $row : false;
}

switch ($method) {
    case 'GET':
        $id = (int) ($_GET['id'] ?? 0);

        if ($id > 0) {
            $row = navApiOwned($db, $id, $tokenUserId, $isAdminScope);

            if ($row === null) {
                navApiFail($functions, '记录不存在', 404, 'not_found');
            }

            if ($row === false) {
                navApiFail($functions, '无权访问该记录', 403, 'forbidden');
            }

            $stmt = $db->prepare(
                'SELECT nl.id, nl.name, nl.url, nl.logo, nl.description, nl.category_id, nl.user_id,
                        nl.clicks, nl.is_active, nl.check_status, nl.latency_ms, nl.sort_order, nl.created_at,
                        nl.tags, nl.alias, nl.skip_check,
                        c.name AS category_name
                 FROM nav_links nl
                 LEFT JOIN categories c ON nl.category_id = c.id
                 WHERE nl.id = ? LIMIT 1'
            );
            $stmt->execute([$id]);
            $detail = $stmt->fetch();

            if (!$detail) {
                navApiFail($functions, '记录不存在', 404, 'not_found');
            }

            $functions->jsonResponse([
                'ok' => true,
                'item' => [
                    'id' => (int) $detail['id'],
                    'name' => (string) $detail['name'],
                    'url' => (string) $detail['url'],
                    'logo' => (string) ($detail['logo'] ?? ''),
                    'description' => (string) ($detail['description'] ?? ''),
                    'category_id' => (int) $detail['category_id'],
                    'category_name' => (string) ($detail['category_name'] ?? ''),
                    'user_id' => (int) $detail['user_id'],
                    'clicks' => (int) $detail['clicks'],
                    'is_active' => (int) $detail['is_active'] === 1,
                    'check_status' => (string) $detail['check_status'],
                    'latency_ms' => $detail['latency_ms'] === null ? null : (int) $detail['latency_ms'],
                    'created_at' => (string) $detail['created_at'],
                    'tags' => (string) ($detail['tags'] ?? ''),
                    'alias' => (string) ($detail['alias'] ?? ''),
                    'skip_check' => (int) ($detail['skip_check'] ?? 0) === 1,
                ],
            ]);
        }

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $size = min(100, max(1, (int) ($_GET['size'] ?? 20)));
        $offset = ($page - 1) * $size;
        $category = (int) ($_GET['category'] ?? 0);
        $keyword = trim((string) ($_GET['q'] ?? ''));

        $conditions = ['nl.deleted_at IS NULL'];
        $params = [];

        // 令牌范围：管理级可指定 user_id（-1 表示不过滤），用户级固定为自己的数据
        if ($isAdminScope) {
            $requested = isset($_GET['user_id']) ? (int) $_GET['user_id'] : -1;

            if ($requested >= 0) {
                $conditions[] = 'nl.user_id = ?';
                $params[] = $requested;
            }
        } else {
            $conditions[] = 'nl.user_id = ?';
            $params[] = $tokenUserId;
        }

        if ($category > 0) {
            $conditions[] = 'nl.category_id = ?';
            $params[] = $category;
        }

        if ($keyword !== '') {
            // 转义 LIKE 通配符：否则 q=% 会匹配全部记录，q=_ 会匹配任意单字符，
            // 搜索结果与用户输入完全不符。用 ESCAPE '!' 避免 MySQL 反斜杠转义的歧义。
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $keyword) . '%';
            $conditions[] = "(nl.name LIKE ? ESCAPE '!' OR nl.url LIKE ? ESCAPE '!' OR nl.description LIKE ? ESCAPE '!')";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $where = ' WHERE ' . implode(' AND ', $conditions);

        $countStmt = $db->prepare('SELECT COUNT(*) AS total FROM nav_links nl' . $where);
        $countStmt->execute($params);
        $total = (int) ($countStmt->fetch()['total'] ?? 0);

        $stmt = $db->prepare(
            'SELECT nl.id, nl.name, nl.url, nl.logo, nl.description, nl.category_id, nl.user_id,
                    nl.clicks, nl.is_active, nl.check_status, nl.latency_ms, nl.sort_order, nl.created_at,
                    nl.tags, nl.alias, nl.skip_check,
                    c.name AS category_name
             FROM nav_links nl
             LEFT JOIN categories c ON nl.category_id = c.id' . $where . '
             ORDER BY nl.sort_order ASC, nl.id ASC LIMIT ?, ?'
        );

        foreach ($params as $index => $value) {
            $stmt->bindValue($index + 1, $value, PDO::PARAM_STR);
        }

        $stmt->bindValue(count($params) + 1, $offset, PDO::PARAM_INT);
        $stmt->bindValue(count($params) + 2, $size, PDO::PARAM_INT);
        $stmt->execute();

        $items = [];

        foreach ($stmt->fetchAll() as $row) {
            $items[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'url' => (string) $row['url'],
                'logo' => (string) ($row['logo'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'category_id' => (int) $row['category_id'],
                'category_name' => (string) ($row['category_name'] ?? ''),
                'user_id' => (int) $row['user_id'],
                'clicks' => (int) $row['clicks'],
                'is_active' => (int) $row['is_active'] === 1,
                'check_status' => (string) $row['check_status'],
                'latency_ms' => $row['latency_ms'] === null ? null : (int) $row['latency_ms'],
                'created_at' => (string) $row['created_at'],
                'tags' => (string) ($row['tags'] ?? ''),
                'alias' => (string) ($row['alias'] ?? ''),
                'skip_check' => (int) ($row['skip_check'] ?? 0) === 1,
            ];
        }

        $functions->jsonResponse([
            'ok' => true,
            'page' => $page,
            'size' => $size,
            'total' => $total,
            'pages' => (int) ceil($total / $size),
            'items' => $items,
            'categories' => navApiVisibleCategories($db, $tokenUserId, $isAdminScope),
        ]);
        break;

    case 'POST':
        $url = navApiNormalizeUrl($input['url'] ?? '');

        if ($url === '') {
            navApiFail($functions, 'url 不能为空且必须是合法的 http/https 地址');
        }

        // v2.19.11 · 同 URL 重复收录拦截（归一化后同键即拒绝）
        $dupCheck = navDupDetectAndRecord($db, $url);
        if ($dupCheck['dup']) {
            navApiFail($functions, '该网址已收录（id=' . (int) $dupCheck['id'] . '），同一网址不重复收录', 409, 'duplicate_url');
        }

        $name = trim((string) ($input['name'] ?? ''));

        if ($name === '') {
            navApiFail($functions, 'name 不能为空');
        }

        if (function_exists('mb_substr')) {
            $name = mb_substr($name, 0, 100, 'UTF-8');
        }

        $description = trim((string) ($input['description'] ?? ''));

        if (function_exists('mb_substr')) {
            $description = mb_substr($description, 0, 200, 'UTF-8');
        }

        $categoryId = (int) ($input['category_id'] ?? 0);
        $categoryNameOut = '';
        $categorySource = 'none';

        if ($categoryId > 0) {
            $check = $db->prepare('SELECT id FROM categories WHERE id = ? LIMIT 1');
            $check->execute([$categoryId]);

            if (!$check->fetch()) {
                navApiFail($functions, 'category_id 不存在');
            }

            if (!navApiCategoryAllowed($db, $categoryId, $tokenUserId, $isAdminScope)) {
                navApiFail($functions, '无权使用该分类，请改用自己名下的分类', 403, 'forbidden');
            }

            $categorySource = 'category_id';
        } else {
            // 分类归属：用户级令牌归属自己；管理级令牌归属公共（user_id = 0）
            $categoryOwner = $isAdminScope ? 0 : $tokenUserId;

            // v2.16.0 ② · category_name：按名称指定分类，不存在则自动创建
            $categoryNameInput = navApiTrim((string) ($input['category_name'] ?? ''), 50);

            if ($categoryNameInput !== '') {
                $engine = new CategoryEngine($functions);
                $engine->setUserId($categoryOwner);
                $categoryId = $engine->ensure($categoryNameInput, 'bi-collection');
                $categorySource = 'category_name';
            }

            // v2.18.0 ③ · 本地关键词匹配：站名 + 描述 + 域名 去匹配令牌可见分类。
            // 放在 AI 之前：免费、无网络依赖，命中就不用再花一次 AI 调用。
            if ($categoryId <= 0) {
                $hostLabel = (string) parse_url($url, PHP_URL_HOST);
                $hostLabel = $hostLabel !== '' ? preg_replace('/^www\./i', '', $hostLabel) : '';
                $keywordCategoryId = navApiKeywordCategory($functions, $categoryOwner, $name . ' ' . $description . ' ' . $hostLabel);

                if ($keywordCategoryId > 0) {
                    $categoryId = $keywordCategoryId;
                    $categorySource = 'keyword';
                }
            }

            // v2.16.0 ④ · ai_recommend：让 AI 根据名称 + 描述推荐分类
            if ($categoryId <= 0 && navApiTruthy($input['ai_recommend'] ?? null)) {
                $ai = new AiService($functions);

                if (!$ai->enabled()) {
                    // 明确告诉调用方「没做成」的原因，而不是静默落到未分类
                    if (!navApiTruthy($input['allow_ai_fallback'] ?? true)) {
                        navApiFail($functions, 'AI 分类推荐未启用（后台需开启 AI 并配置密钥）', 400, 'ai_disabled');
                    }
                } else {
                    $engine = new CategoryEngine($functions);
                    $engine->setUserId($categoryOwner);
                    $visibleNames = [];

                    foreach ($engine->all() as $cat) {
                        $visibleNames[] = (string) $cat['name'];
                    }

                    $result = $ai->recommendCategory($name, $description, $visibleNames);

                    if (!empty($result['ok']) && !empty($result['category'])) {
                        $categoryId = $engine->ensure(navApiTrim((string) $result['category'], 50), 'bi-collection');
                        $categorySource = 'ai_recommend';
                    } else {
                        $categorySource = 'ai_no_match';
                    }
                }
            }

            if ($categoryId <= 0) {
                $engine = new CategoryEngine($functions);
                // v2.14.0：用户级令牌补建的分组归属令牌对应用户；管理级令牌仍建公共分组
                $engine->setUserId($categoryOwner);
                $categoryId = $engine->ensure('未分类', 'bi-collection');

                if ($categorySource === 'none') {
                    $categorySource = 'default';
                }
            }
        }

        $categoryNameOut = navApiCategoryName($db, $categoryId);

        // 管理级令牌默认写入公共导航；用户级令牌写入自己名下
        $owner = $isAdminScope ? (int) ($input['user_id'] ?? 0) : $tokenUserId;

        if ($owner > 0) {
            // 旧实现直接把任意 user_id 写进 nav_links，不存在的用户会产生永远查不到的孤儿数据。
            $ownerCheck = $db->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
            $ownerCheck->execute([$owner]);

            if (!$ownerCheck->fetch()) {
                navApiFail($functions, 'user_id 对应的用户不存在');
            }
        }

        $logo = trim((string) ($input['logo'] ?? ''));

        if (function_exists('mb_substr')) {
            $logo = mb_substr($logo, 0, 500, 'UTF-8');
        }

        // v2.18.0：调用方没传 logo 时，按网址抓一次 meta 自动补图标（失败留空，不阻断收录）
        $logoSource = $logo !== '' ? 'request' : 'none';

        if ($logo === '') {
            $logo = navApiFetchLogo($functions, $url);

            if ($logo !== '') {
                $logoSource = 'fetched';
            }
        }

        // v2.18.0：tags（英文逗号分隔）/ alias 入库，长度口径与站内 api/user_sites.php 一致
        $tags = navApiTags($input['tags'] ?? '');
        $alias = navApiTrim($input['alias'] ?? '', 255);

        $sortStmt = $db->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 AS next_sort FROM nav_links WHERE user_id = ?');
        $sortStmt->execute([$owner]);
        $sort = (int) ($sortStmt->fetch()['next_sort'] ?? 1);

        $isActive = array_key_exists('is_active', $input)
            ? (in_array($input['is_active'], ['1', 1, true, 'true'], true) ? 1 : 0)
            : 1;

        $stmt = $db->prepare(
            'INSERT INTO nav_links (name, url, logo, description, category_id, user_id, sort_order, is_active, tags, alias, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([$name, $url, $logo, $description, $categoryId, $owner, $sort, $isActive, $tags, $alias]);

        $functions->jsonResponse([
            'ok' => true,
            'message' => '创建成功',
            'id' => (int) $db->lastInsertId(),
            // v2.16.0：回传最终使用的分类，调用方无需再查一次
            'category_id' => $categoryId,
            'category_name' => $categoryNameOut,
            'category_source' => $categorySource,
            // v2.18.0：回传自动补的图标与标签，便于调用方确认
            'logo' => $logo,
            'logo_source' => $logoSource,
            'tags' => $tags,
            'alias' => $alias,
        ], 201);
        break;

    case 'PUT':
    case 'PATCH':
        $id = (int) ($input['id'] ?? ($_GET['id'] ?? 0));

        if ($id <= 0) {
            navApiFail($functions, '缺少 id');
        }

        $owned = navApiOwned($db, $id, $tokenUserId, $isAdminScope);

        if ($owned === null) {
            navApiFail($functions, '记录不存在', 404, 'not_found');
        }

        if ($owned === false) {
            navApiFail($functions, '无权修改该记录', 403, 'forbidden');
        }

        $fields = [];
        $values = [];

        if (array_key_exists('name', $input)) {
            $name = trim((string) $input['name']);

            if ($name === '') {
                navApiFail($functions, 'name 不能为空');
            }

            $fields[] = 'name = ?';
            $values[] = function_exists('mb_substr') ? mb_substr($name, 0, 100, 'UTF-8') : $name;
        }

        if (array_key_exists('url', $input)) {
            $url = navApiNormalizeUrl($input['url']);

            if ($url === '') {
                navApiFail($functions, 'url 不合法');
            }

            // v2.19.11 · 改 URL 后也不允许撞上已收录的同键条目
            $dupCheck = navDupDetectAndRecord($db, $url, $id);
            if ($dupCheck['dup']) {
                navApiFail($functions, '该网址已收录（id=' . (int) $dupCheck['id'] . '），不能改成重复网址', 409, 'duplicate_url');
            }

            $fields[] = 'url = ?';
            $values[] = $url;
        }

        if (array_key_exists('description', $input)) {
            $description = trim((string) $input['description']);
            $fields[] = 'description = ?';
            $values[] = function_exists('mb_substr') ? mb_substr($description, 0, 200, 'UTF-8') : $description;
        }

        if (array_key_exists('logo', $input)) {
            $logo = trim((string) $input['logo']);

            // v2.18.0：显式传空串时按网址（本次传入的或库里的）补抓一次图标
            if ($logo === '') {
                $logoUrl = array_key_exists('url', $input) ? navApiNormalizeUrl($input['url']) : '';

                if ($logoUrl === '') {
                    try {
                        $urlStmt = $db->prepare('SELECT url FROM nav_links WHERE id = ? LIMIT 1');
                        $urlStmt->execute([$id]);
                        $urlRow = $urlStmt->fetch();
                        $logoUrl = $urlRow ? (string) $urlRow['url'] : '';
                    } catch (Throwable $error) {
                        $logoUrl = '';
                    }
                }

                $logo = navApiFetchLogo($functions, $logoUrl);
            }

            $fields[] = 'logo = ?';
            $values[] = function_exists('mb_substr') ? mb_substr($logo, 0, 500, 'UTF-8') : $logo;
        }

        // v2.18.0：tags / alias 仅在请求里出现时更新，没传保持原值
        if (array_key_exists('tags', $input)) {
            $fields[] = 'tags = ?';
            $values[] = navApiTags($input['tags']);
        }

        if (array_key_exists('alias', $input)) {
            $fields[] = 'alias = ?';
            $values[] = navApiTrim($input['alias'], 255);
        }

        if (array_key_exists('category_id', $input)) {
            $categoryId = (int) $input['category_id'];

            if ($categoryId > 0) {
                $check = $db->prepare('SELECT id FROM categories WHERE id = ? LIMIT 1');
                $check->execute([$categoryId]);

                if (!$check->fetch()) {
                    navApiFail($functions, 'category_id 不存在');
                }

                if (!navApiCategoryAllowed($db, $categoryId, $tokenUserId, $isAdminScope)) {
                    navApiFail($functions, '无权把条目改到该分类下', 403, 'forbidden');
                }
            } else {
                $engine = new CategoryEngine($functions);
                $categoryId = $engine->ensure('未分类', 'bi-collection');
            }

            $fields[] = 'category_id = ?';
            $values[] = $categoryId;
        }

        // v2.18.1 · 跳过可用性检测（内网 / 常关设备）
        if (array_key_exists('skip_check', $input)) {
            $skipCheck = navApiTruthy($input['skip_check']) ? 1 : 0;
            $fields[] = 'skip_check = ?';
            $values[] = $skipCheck;

            if ($skipCheck === 1) {
                // 立即把状态改为 skipped，避免列表里还挂着旧的 down
                $fields[] = "check_status = 'skipped'";
                $fields[] = 'latency_ms = NULL';
            }
        }

        if (array_key_exists('is_active', $input)) {
            $fields[] = 'is_active = ?';
            $values[] = in_array($input['is_active'], ['1', 1, true, 'true'], true) ? 1 : 0;
        }

        if (array_key_exists('sort_order', $input)) {
            $fields[] = 'sort_order = ?';
            $values[] = (int) $input['sort_order'];
        }

        if (!$fields) {
            navApiFail($functions, '没有需要更新的字段');
        }

        $values[] = $id;

        $stmt = $db->prepare('UPDATE nav_links SET ' . implode(', ', $fields) . ', updated_at = NOW() WHERE id = ?');
        $stmt->execute($values);

        $functions->jsonResponse(['ok' => true, 'message' => '更新成功', 'id' => $id]);
        break;

    case 'DELETE':
        $id = (int) ($input['id'] ?? ($_GET['id'] ?? 0));

        if ($id <= 0) {
            navApiFail($functions, '缺少 id');
        }

        $owned = navApiOwned($db, $id, $tokenUserId, $isAdminScope);

        if ($owned === null) {
            navApiFail($functions, '记录不存在', 404, 'not_found');
        }

        if ($owned === false) {
            navApiFail($functions, '无权删除该记录', 403, 'forbidden');
        }

        // 与后台一致：移入回收站（deleted_at），可在后台恢复。
        // 旧实现把 try 里的任何异常都 catch 成 DELETE FROM：一次锁等待、连接抖动
        // 甚至 rowCount()==0 都会把数据永久删除，与「可恢复」的承诺完全相反。
        // 现在先确认库结构，只有确实没有 deleted_at 列的老库才退化硬删除。
        $hasSoftDelete = false;

        try {
            $colCheck = $db->query(
                "SELECT COUNT(*) AS total FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nav_links' AND COLUMN_NAME = 'deleted_at'"
            );
            $hasSoftDelete = $colCheck && (int) ($colCheck->fetch()['total'] ?? 0) > 0;
        } catch (Throwable $error) {
            $hasSoftDelete = false;
        }

        if (!$hasSoftDelete) {
            $db->prepare('DELETE FROM nav_links WHERE id = ?')->execute([$id]);
            $functions->jsonResponse([
                'ok' => true,
                'message' => '删除成功（当前数据库不支持回收站）',
                'id' => $id,
            ]);
        }

        try {
            $stmt = $db->prepare(
                'UPDATE nav_links SET deleted_at = NOW(), is_active = 0 WHERE id = ? AND deleted_at IS NULL'
            );
            $stmt->execute([$id]);
        } catch (Throwable $error) {
            navApiFail($functions, '删除失败，请稍后重试（数据未被删除）', 500, 'server_error');
        }

        $functions->jsonResponse(['ok' => true, 'message' => '已移入回收站', 'id' => $id]);
        break;

    default:
        navApiFail($functions, '不支持的请求方法', 405, 'method_not_allowed');
}
