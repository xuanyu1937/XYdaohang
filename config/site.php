<?php
/**
 * 轩宇-导航 · 站点图标兜底配置
 *
 * NAV_ICON_PROXY：第三方图标服务，用 sprintf 占位 %s 表示站点 host。
 * ⚠️ 该服务（api.iowen.cn）在 v2.19.1 曾证书过期导致全站图标变字母块（P0 事故）。
 *    它只是图标兜底链的【最后一道】，不得当作唯一来源；置空字符串即完全关闭。
 *    主链是原站 favicon（https / http），uploads/icons/ 仅为历史遗留本地兼容路径，见 includes/site_card_build.php。
 */
/* v2.19.11 P0-3 · 彻底下线第三方图标服务（api.iowen.cn）：置空即关闭。
   修复后图标只剩两级：本地缓存 uploads/icons → 原站 favicon.ico → 首字母块，
   不再向 api.iowen.cn 发起任何 DNS 解析 / TTFB 预连接 / 图片请求。
   如需临时恢复第三方兜底可在此填回 sprintf 模板，但不建议。 */
if (!defined('NAV_ICON_PROXY')) {
    define('NAV_ICON_PROXY', '');
}
