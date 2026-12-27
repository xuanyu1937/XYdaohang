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

if (!function_exists('navPublicLinkCondition')) {
    /**
     * v2.19.11 修复（#345/#349）· 全站唯一的「公开条目」谓词 SQL 片段。
     *
     * 公开集合 = 首页访问用户可见的条目：is_active=1 + 未删除 + 分类非私密；
     * 用户归属（n.user_id = 视图用户）由各调用点按语义自行追加。
     * detail.php / 头部计数 / 相关推荐 / JSON-LD ItemList / sitemap-sites.php
     * / llms.txt 全部复用这一片段，避免 detail 自己写一套判定再次漏拦。
     *
     * @return string 直接拼进 WHERE 的片段（以 AND 开头的条件组）
     */
    function navPublicLinkCondition($n = 'n', $c = 'c')
    {
        $n = preg_replace('/[^A-Za-z0-9_]/', '', (string) $n);
        $c = preg_replace('/[^A-Za-z0-9_]/', '', (string) $c);

        return " {$n}.is_active = 1 AND {$n}.deleted_at IS NULL AND COALESCE({$c}.is_private, 0) = 0 ";
    }
}

if (!function_exists('navDupKeepTarget')) {
    /**
     * 查「这条 id 是否已被合并到别的条目」。
     * 返回保留条目 id；没有合并关系返回 0。
     *
     * v2.19.11 修复（#345②）· 保留目标必须【存在且公开】（启用 + 未删除 + 分类非私密）：
     * 目标已被删/停用/转入私密分类的旧映射一律视为失效，返回 0，
     * 让源条目走正常判定（公开则展示、非公开则 404），不再 301 到死链。
     */
    function navDupKeepTarget(PDO $db, $id)
    {
        $id = (int) $id;

        if ($id <= 0 || !navDuplicateTableExists($db)) {
            return 0;
        }

        try {
            $stmt = $db->prepare(
                'SELECT keep_id FROM nav_link_dupes WHERE dup_id = ? LIMIT 1'
            );
            $stmt->execute([$id]);
            $keepId = (int) $stmt->fetchColumn();

            if ($keepId <= 0) {
                return 0;
            }

            // 保留目标必须仍然存在且公开，否则映射视为失效
            $check = $db->prepare(
                'SELECT 1 FROM nav_links n
                 LEFT JOIN categories c ON c.id = n.category_id
                 WHERE n.id = ? AND ' . navPublicLinkCondition('n', 'c') . ' LIMIT 1'
            );
            $check->execute([$keepId]);

            return $check->fetchColumn() ? $keepId : 0;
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
     * 规则（v2.19.11 修复 #345② 后）：
     *   - 只在【公开集合】内做合并（navPublicLinkCondition），非公开条目不参与、
     *     不写映射（它们在 detail.php 直接 404，不需要 301）；
     *   - 同一归一化 URL 下，id 最小者保留；其余写映射 → detail.php 301 到保留条目；
     *   - 写映射前保留目标已天然公开（分组源即公开集合），满足 #351 边界
     *     「目标在公开集合内才留 301」；
     *   - 清理失效映射：keep 目标已不公开/不存在的旧映射一律删除
     *     （修 #345 的 35→25、36→30、54→53、101→34、106→32 这类死链）；
     *     源条目公开与否不影响映射保留（#351 边界 1：116 软删但 116→115 照常 301）；
     *   - 不删任何 nav_links 行（可回滚：删掉 nav_link_dupes 对应记录即恢复）。
     *
     * @return array{merged: array<int, array{dup:int, keep:int, canonical:string}>, skipped: int, cleaned: array<int, array{dup:int, keep:int}>}
     */
    function navDupMergeAll(PDO $db, $dryRun = false)
    {
        $result = ['merged' => [], 'skipped' => 0, 'cleaned' => []];

        if (!navDuplicateEnsureTable($db)) {
            return $result;
        }

        // ① 清理失效映射（无论 dryRun 都先算出来；dryRun 只报告不删）。
        //    #351 边界 1：只按【keep 目标】公开性判断——源条目非公开（如已软删的 116）
        //    不影响 116→115 这类有效映射保留（源 301 到公开目标正是预期行为）。
        //    #455 评审：判定直接复用 navPublicLinkCondition()，与 navDupKeepTarget
        //    同一口径（分类行缺失视为公开），全站只留一处定义。
        try {
            $dupRows = $db->query(
                'SELECT d.dup_id, d.keep_id FROM nav_link_dupes d
                 LEFT JOIN nav_links nk ON nk.id = d.keep_id
                 LEFT JOIN categories kc ON kc.id = nk.category_id
                 WHERE nk.id IS NULL OR NOT (' . navPublicLinkCondition('nk', 'kc') . ')'
            )->fetchAll(PDO::FETCH_ASSOC);

            foreach ($dupRows as $row) {
                $dupId = (int) $row['dup_id'];
                $keepId = (int) $row['keep_id'];
                $result['cleaned'][] = ['dup' => $dupId, 'keep' => $keepId];
            }

            if (!$dryRun && $result['cleaned']) {
                $db->exec('DELETE FROM nav_link_dupes WHERE dup_id IN ('
                    . implode(',', array_map('intval', array_column($result['cleaned'], 'dup')))
                    . ')');
            }
        } catch (Throwable $error) {
            // 清理失败不影响合并主流程
        }

        // ② 只对公开条目做同键合并（非公开条目 detail.php 直接 404，无需映射）
        try {
            $rows = $db->query(
                'SELECT n.id, n.url FROM nav_links n
                 LEFT JOIN categories c ON c.id = n.category_id
                 WHERE' . navPublicLinkCondition('n', 'c') . '
                 ORDER BY n.id ASC'
            )->fetchAll(PDO::FETCH_ASSOC);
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

        // v2.19.11 修复（#345②）· 手动标记同样只允许把条目并入「存在且公开」的保留目标
        try {
            $check = $db->prepare(
                'SELECT 1 FROM nav_links n
                 LEFT JOIN categories c ON c.id = n.category_id
                 WHERE n.id = ? AND' . navPublicLinkCondition('n', 'c') . ' LIMIT 1'
            );
            $check->execute([$keepId]);

            if (!$check->fetchColumn()) {
                return false;
            }
        } catch (Throwable $error) {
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
