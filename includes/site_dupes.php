<?php
/**
 * 轩宇-导航 · 站点 URL 归一化与收录去重（v2.19.11）
 *
 * 背景（2026-12-27 外网审计 P0-1）：
 *   线上出现同 URL 两条收录（Chat2DB id=115 与 116），首页分组 / 热门访问 /
 *   sites.php / sitemap-sites.php / JSON-LD 五处同时输出两份。
 *
 * 口径（与 astrbot #305/#307 对齐）：
 *   ① 唯一键 = 归一化 URL：小写 scheme/host、去 www.、去尾斜杠；
 *      查询串只剔除【白名单跟踪参数】（utm_*、fbclid、gclid、spm、from），
 *      其余参数原样保留（?id= 这类业务参数不得误伤）。
 *   ② 重复时【保留 id 最小的一条】，其余映射到保留条目；
 *      详情页被合并 id 一律 301 到保留条目（sitemap/JSON-LD 发过的链接不硬 404）。
 *   ③ 映射落库：nav_link_dupes（纯增量表，老库首次访问自动建表，无需手工 SQL）。
 *   ④ 新增拦截：apply / 后台新增 / 用户自建 / API 写入 / 后台审核通过 同键重复即拒绝。
 *   ⑤ 六处同源：detail.php、index.php 分组、sites.php、热门访问、JSON-LD、sitemap-sites.php。
 */

if (!function_exists('navCanonicalUrl')) {
    /**
     * 归一化 URL，作为去重唯一键。
     * 与 navUrlKey() 的区别：只去白名单跟踪参数，不吞业务参数。
     */
    function navCanonicalUrl($url)
    {
        $raw = trim((string) $url);

        if ($raw === '') {
            return '';
        }

        $hasScheme = (bool) preg_match('#^https?://#i', $raw);
        $parts = parse_url($hasScheme ? $raw : 'http://' . $raw);

        if (!is_array($parts) || empty($parts['host'])) {
            return strtolower(preg_replace('#^https?://#i', '', $raw));
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? 'http'));
        $host = preg_replace('/^www\./i', '', strtolower((string) $parts['host']));
        $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        $path = rtrim((string) ($parts['path'] ?? ''), '/');

        $query = '';
        if (isset($parts['query']) && $parts['query'] !== '') {
            $kept = [];
            foreach (explode('&', (string) $parts['query']) as $pair) {
                if ($pair === '') {
                    continue;
                }
                $name = strstr($pair, '=', true);
                $name = $name === false ? $pair : $name;
                $lowerName = strtolower(urldecode($name));

                // 白名单：跟踪类参数一律剔除
                if (strpos($lowerName, 'utm_') === 0) {
                    continue;
                }
                if (in_array($lowerName, ['fbclid', 'gclid', 'spm', 'from'], true)) {
                    continue;
                }
                $kept[] = $pair;
            }
            if ($kept) {
                $query = '?' . implode('&', $kept);
            }
        }

        return $scheme . '://' . $host . $port . $path . $query;
    }
}

if (!function_exists('navDuplicateTableExists')) {
    /** 判断 nav_link_dupes 表是否存在（同请求内缓存在静态变量里）。 */
    function navDuplicateTableExists(PDO $db, $reset = false)
    {
        static $exists = null;

        if ($reset === true) {
            $exists = null;
            return false;
        }

        if ($exists !== null) {
            return $exists;
        }

        try {
            $db->query('SELECT 1 FROM nav_link_dupes LIMIT 1');
            $exists = true;
        } catch (Throwable $error) {
            $exists = false;
        }

        return $exists;
    }
}

if (!function_exists('navDuplicateEnsureTable')) {
    /**
     * 惰性建表：仅当缺表时 CREATE TABLE IF NOT EXISTS。
     * 不改任何既有表结构；老库首次运行会自动拥有这张表（无需手工 SQL）。
     */
    function navDuplicateEnsureTable(PDO $db)
    {
        if (navDuplicateTableExists($db)) {
            return true;
        }

        try {
            $db->exec(
                "CREATE TABLE IF NOT EXISTS `nav_link_dupes` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `dup_id` int(11) NOT NULL,
                    `keep_id` int(11) NOT NULL,
                    `canonical_url` varchar(700) NOT NULL DEFAULT '',
                    `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uniq_dup_id` (`dup_id`),
                    KEY `idx_keep_id` (`keep_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
            navDuplicateTableExists($db, true);
            return true;
        } catch (Throwable $error) {
            return false;
        }
    }
}

if (!function_exists('navDupKeepTarget')) {
    /**
     * 查「这条 id 是否已被合并到别的条目」。
     * 返回保留条目 id；没有合并关系返回 0。
     */
    function navDupKeepTarget(PDO $db, $id)
    {
        $id = (int) $id;

        if ($id <= 0 || !navDuplicateTableExists($db)) {
            return 0;
        }

        try {
            $stmt = $db->prepare('SELECT keep_id FROM nav_link_dupes WHERE dup_id = ? LIMIT 1');
            $stmt->execute([$id]);
            $keepId = (int) $stmt->fetchColumn();
            return $keepId > 0 ? $keepId : 0;
        } catch (Throwable $error) {
            return 0;
        }
    }
}

if (!function_exists('navDupFindSameCanonical')) {
    /**
     * 按归一化 URL 找「未被合并、仍在用」的同键条目。
     *
     * @return array<int, array{id:int, url:string}> 按 id 升序
     */
    function navDupFindSameCanonical(PDO $db, $canonicalUrl, $excludeId = 0, $userId = null)
    {
        $canonicalUrl = (string) $canonicalUrl;
        $excludeId = (int) $excludeId;

        if ($canonicalUrl === '') {
            return [];
        }

        $sql = 'SELECT id, url FROM nav_links WHERE deleted_at IS NULL';
        $params = [];

        if ($userId !== null) {
            $sql .= ' AND user_id = ?';
            $params[] = (int) $userId;
        }

        try {
            $stmt = $db->prepare($sql . ' ORDER BY id ASC');
            $stmt->execute($params);
        } catch (Throwable $error) {
            return [];
        }

        $hits = [];

        foreach ($stmt->fetchAll() as $row) {
            $id = (int) $row['id'];

            if ($id === $excludeId) {
                continue;
            }

            if (navCanonicalUrl((string) $row['url']) !== $canonicalUrl) {
                continue;
            }

            // 已被合并掉的条目不算「仍在用」的同键条目
            if (navDupKeepTarget($db, $id) > 0) {
                continue;
            }

            $hits[] = ['id' => $id, 'url' => (string) $row['url']];
        }

        return $hits;
    }
}

if (!function_exists('navDupDetectAndRecord')) {
    /**
     * 新增/修改入库前的重复拦截。
     *
     * 返回 ['dup' => bool, 'id' => 已存在条目 id 或 0]。
     */
    function navDupDetectAndRecord(PDO $db, $url, $excludeId = 0, $userId = null)
    {
        $canonical = navCanonicalUrl($url);

        if ($canonical === '') {
            return ['dup' => false, 'id' => 0];
        }

        $hits = navDupFindSameCanonical($db, $canonical, $excludeId, $userId);

        if (!$hits) {
            return ['dup' => false, 'id' => 0];
        }

        return ['dup' => true, 'id' => (int) $hits[0]['id']];
    }
}

if (!function_exists('navDupMergeAll')) {
    /**
     * 一次性幂等合并：把同键的多余条目并入 id 最小的一条，并写入 nav_link_dupes。
     *
     * 规则：同一归一化 URL 下，id 最小者保留；其余写映射 → detail.php 301 到保留条目。
     * 不删任何 nav_links 行（可回滚：删掉 nav_link_dupes 对应记录即恢复）。
     *
     * @return array{merged: array<int, array{dup:int, keep:int, canonical:string}>, skipped: int}
     */
    function navDupMergeAll(PDO $db, $dryRun = false)
    {
        $result = ['merged' => [], 'skipped' => 0];

        if (!navDuplicateEnsureTable($db)) {
            return $result;
        }

        try {
            $rows = $db->query('SELECT id, url FROM nav_links WHERE deleted_at IS NULL ORDER BY id ASC')
                ->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $error) {
            return $result;
        }

        $groups = [];

        foreach ($rows as $row) {
            $canonical = navCanonicalUrl((string) $row['url']);

            if ($canonical === '') {
                continue;
            }

            $groups[$canonical][] = (int) $row['id'];
        }

        foreach ($groups as $canonical => $ids) {
            sort($ids, SORT_NUMERIC);

            $keepId = (int) array_shift($ids);

            foreach ($ids as $dupId) {
                if ($dupId === $keepId) {
                    continue;
                }

                if (!$dryRun) {
                    try {
                        $stmt = $db->prepare(
                            'INSERT INTO nav_link_dupes (dup_id, keep_id, canonical_url, created_at)
                             VALUES (?, ?, ?, NOW())
                             ON DUPLICATE KEY UPDATE keep_id = VALUES(keep_id), canonical_url = VALUES(canonical_url)'
                        );
                        $stmt->execute([$dupId, $keepId, $canonical]);
                        // 幂等：已存在的映射（ON DUPLICATE KEY 未新增行）不计入本次 merged
                        if ($stmt->rowCount() === 0) {
                            $result['skipped']++;
                            continue;
                        }
                    } catch (Throwable $error) {
                        $result['skipped']++;
                        continue;
                    }
                }

                $result['merged'][] = ['dup' => $dupId, 'keep' => $keepId, 'canonical' => $canonical];
            }
        }

        return $result;
    }
}

if (!function_exists('navDupMark')) {
    /** 手动标记一条记录并入另一条（后台「合并重复收录」用）。 */
    function navDupMark(PDO $db, $dupId, $keepId)
    {
        $dupId = (int) $dupId;
        $keepId = (int) $keepId;

        if ($dupId <= 0 || $keepId <= 0 || $dupId === $keepId) {
            return false;
        }

        if (!navDuplicateEnsureTable($db)) {
            return false;
        }

        try {
            $stmt = $db->prepare(
                'INSERT INTO nav_link_dupes (dup_id, keep_id, canonical_url, created_at)
                 VALUES (?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE keep_id = VALUES(keep_id)'
            );
            $stmt->execute([$dupId, $keepId, '']);

            return true;
        } catch (Throwable $error) {
            return false;
        }
    }
}
