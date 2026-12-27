<?php
/**
 * 轩宇-导航 · sitemap 索引（v2.19.11 协议自适应）
 *
 * /sitemap.xml 由 web.config / .htaccess 重写到本文件；<loc> 协议跟随当前请求
 * （navSiteBaseUrl()，读 HTTPS / X-Forwarded-Proto），不再写死 http。
 */
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');

$base = navSiteBaseUrl();
$lastmod = (defined('APP_RELEASE') && APP_RELEASE !== '') ? APP_RELEASE : date('Y-m-d');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<!-- v2.19.11 · 站点地图索引。静态页在 sitemap-pages.php，站点详情页由 sitemap-sites.php 实时生成。 -->' . "\n";
echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
echo "    <sitemap>\n";
echo '        <loc>' . htmlspecialchars($base . '/sitemap-pages.php', ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n";
echo '        <lastmod>' . $lastmod . "</lastmod>\n";
echo "    </sitemap>\n";
echo "    <sitemap>\n";
echo '        <loc>' . htmlspecialchars($base . '/sitemap-sites.php', ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n";
echo '        <lastmod>' . $lastmod . "</lastmod>\n";
echo "    </sitemap>\n";
echo "</sitemapindex>\n";
