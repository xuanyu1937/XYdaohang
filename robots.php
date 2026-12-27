<?php
/**
 * 轩宇-导航 · robots.txt（v2.19.11 协议自适应）
 *
 * /robots.txt 由 web.config / .htaccess 重写到本文件，Sitemap 行的协议跟随
 * 当前请求（navSiteBaseUrl()），不再写死 http。
 * 与 sitemap-pages.php 对齐：站点 sitemap 已不收录 /api/ 路径。
 */
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: public, max-age=3600');

$base = navSiteBaseUrl();

$lines = [
    'User-agent: *',
    'Allow: /',
    'Disallow: /api/',
    'Disallow: /admin/',
    'Disallow: /includes/',
    'Disallow: /config/',
    'Disallow: /install/',
    'Disallow: /cron/',
    'Disallow: /login.php',
    'Disallow: /my.php',
    'Disallow: /forgot.php',
    'Disallow: /reset.php',
    'Sitemap: ' . $base . '/sitemap.xml',
];

echo implode("\n", $lines) . "\n";
