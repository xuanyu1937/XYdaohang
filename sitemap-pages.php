<?php
/**
 * 轩宇-导航 · 静态页 sitemap（v2.19.11 协议自适应）
 *
 * 为什么改成动态：sitemap 里的 <loc> 协议必须与当前站点一致（HTTP 环境就是 http，
 * 上 HTTPS 后自动变 https），写死在静态 XML 里切证书就会全量失效。
 * 统一走 navSiteBaseUrl()（读 HTTPS / X-Forwarded-Proto / 443 端口），与 canonical 同源。
 *
 * 对齐：v2.19.11 起不再收录 /api/index.php（robots.txt 的 Disallow: /api/ 是自相矛盾的）。
 * lastmod 改为当前版本发布日期，不再停在 2026-11-14。
 */
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');

$base = navSiteBaseUrl();
$lastmod = (defined('APP_RELEASE') && APP_RELEASE !== '') ? APP_RELEASE : date('Y-m-d');

$pages = [
    ['path' => '/', 'changefreq' => 'daily', 'priority' => '1.0'],
    ['path' => '/sites.php', 'changefreq' => 'weekly', 'priority' => '0.8'],
    ['path' => '/about.php', 'changefreq' => 'monthly', 'priority' => '0.5'],
    ['path' => '/contact.php', 'changefreq' => 'monthly', 'priority' => '0.5'],
    ['path' => '/apply.php', 'changefreq' => 'monthly', 'priority' => '0.5'],
];

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

foreach ($pages as $page) {
    echo "    <url>\n";
    echo '        <loc>' . htmlspecialchars($base . $page['path'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n";
    echo '        <lastmod>' . $lastmod . "</lastmod>\n";
    echo '        <changefreq>' . $page['changefreq'] . "</changefreq>\n";
    echo '        <priority>' . $page['priority'] . "</priority>\n";
    echo "    </url>\n";
}

echo "</urlset>\n";
