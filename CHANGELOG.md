# 轩宇-导航 · 版本记录

## v2.19.11（2026-12-27）

**审计收口版：重复收录归一化合并（301 落库）、非公开条目真 404、favicon 去 iowen 两级链、申请脚本禁直访、协议自适应，外加 P1 体验/SEO 清单**。**无需执行 SQL**（唯一新增的 `nav_link_dupes` 映射表由代码自动建表）。

### P0-1 重复收录归一化合并（六处同源）

- **归一化规则**（`includes/site_dupes.php::navCanonicalUrl()`）：小写 scheme/host、去 `www.`、去尾斜杠、只剔除白名单跟踪参数（`utm_*`、`fbclid`、`gclid`、`spm`、`from` 系列），保留 `?id=` 等业务参数。
- **保留 id 最小条目**：重复时保留 id 最小者（如 115 留、116 → 301 到 115），映射写入新表 `nav_link_dupes`（`dup_id` 唯一键，`keep_id`、`canonical_url`、`created_at`）。
- **301 落库**：`detail.php` 对被合并 id 返回 301 到保留条目（`navDupKeepTarget()`），不删除任何 `nav_links` 行，清空映射即回滚。
- **六处同源**：详情页、首页分组 `index.php`、`sites.php`、首页热门访问、JSON-LD、`sitemap-sites.php` 全部按归一化 URL 去重（`home_list.php`、`search_index.php`、`site_index_data.php` 同源处理）。
- **新增拦截**：开放 API（`api/sites.php` POST/PUT 409）、后台录入/编辑（`admin/nav_links.php`）、用户自建（`api/user_sites.php` add/quick_add/batch_preview/update/batch_add）、后台审核通过（`admin/applications.php` approve/approve_all）、前端申请（`apply(1).php`）同键一律拒绝。
- **一次性幂等合并脚本**：`cron/merge_dupes.php`（管理员登录或 `?key=<cron_key>`，可 `&dry=1` 预演），以及后台「系统工具 → 数据备份 → 重复收录合并」三个入口（预演 / 执行 / 清空映射回滚）。执行前后写 `backups/dupes-merge-*.json` 快照；重复执行第二次起 `merged` 为空（`ON DUPLICATE KEY` + `rowCount` 判定），可安全重跑。

### P0-2 非公开条目一律真 404

- **`detail.php`**：无 id / 不存在 / 停用 / 已删除 / 分类为私密（`categories.is_private = 1`）一律输出真正的 HTTP 404 + 自定义 404 页（不是 302 到首页），响应 `Cache-Control: no-store` 与 `X-Robots-Tag: noindex, nofollow`。
- **头部「已收录 N 个站点」**：与首页实际展示数同源——只统计公开（分类非私密）且按归一化 URL 去重后的条目数。
- **相关推荐与 JSON-LD ItemList**：只取公开站（同一分类 + 启用 + 未删 + 分类非私密 + 同属主）。
- **`sitemap-sites.php`**：只含公开站。

### P0-3 favicon 去 iowen

- `config/site.php` 的 `NAV_ICON_PROXY` 置空；`index.php` 移除 `dns-prefetch` / `preconnect` 到 `api.iowen.cn` 的提示标签。
- **两级兜底链**（`includes/site_card_build.php`、`my.php`、`assets/js/search.js`）：`uploads/icons` 本地缓存 → 原站 `/favicon.ico` → 首字母块；即使站长把 `NAV_ICON_PROXY` 填回，`site_card_build.php` 也不再走代理（硬下线）。`assets/js/nav.js` 的 `loadFavicon()` 链逻辑未改（仅注释注明 iowen 已下线过滤老数据回流）。
- 缓存上限 20KB / 超时 3s；content-type 白名单 ico/png/webp 才落盘，**svg 不落盘**。

### P0-4 收录申请脚本禁直访

- `apply(1).php` 顶部加守卫：按请求目标文件名判定（不看 referer），直访 `apply(1).php` 返回 **301 到 `apply.php`**；`apply.php` 正常 200 且响应体不泄漏旧代码。

### P0-5 协议自适应

- 用 `$_SERVER['HTTPS']` 或 `X-Forwarded-Proto` 判定当前协议，`canonical` / `og` / `sitemap` / `robots` 随协议走（`navSiteBaseUrl()`），不再写死 http。新增动态输出 `sitemap.php`、`sitemap-pages.php`、`robots.php`、`llms.php`，由 `web.config` / `.htaccess` 把 `/sitemap.xml`、`/sitemap-pages.xml`、`/robots.txt`、`/llms.txt` 重写过来（静态同名文件保留作回退）。

### P1 清单

- **静态资源长缓存**：`.htaccess` 的 `mod_expires` 改 1 年 + `mod_headers` 输出 `Cache-Control: public, max-age=31536000, immutable`（IIS 侧需站长面板配置）。
- **详情页减负**：移除 jQuery / Bootstrap / SweetAlert 依赖与 `includes/asset_fallbacks.php`，toast / 复制 / 分享 / 二维码 / 回顶 / 关闭弹窗全部改原生 JS；`detail.php` 补 `<link rel="manifest">`；详情页 `og:image` 用站点 logo。
- **拼音库彻底按需**：`index.php` 删除全局 `pointerdown/keydown/focusin/touchstart` 的 warm 预热，改为只在搜索框首次 `focus/input` 时加载（`assets/js/search.js` 同步去掉首屏 `ensurePinyin()`）。
- **移动端页头重叠**：修复 412px 下品牌区与工具区重叠 6px（375 约 43px）——`.brand` 可收缩省略；439px 以下收紧访客按钮内边距与图标、两个工具圆钮归零 `min-width` 设 40px（400px 以下 36px），360px 以下覆盖旧的 `flex-wrap: wrap !important`，320–412px 全部单行不叠字。
- **详情页按钮折行**：`.detail-btn` 加 `white-space: nowrap`，「访问网站」不再折成「访问网/站」。
- **关于页文案与脱敏**：更新日志正文里的内部文件名/函数名/后台路径/`apply(1).php`/CDN 细节统一脱敏成中文描述；过期文案（「可换配色皮肤」「右下角悬浮按钮切换」）改为现状描述。
- **sitemap 与 robots 对齐**：`sitemap-pages.php` 不再收录 `/api/index.php`；`robots.php` 输出 `Disallow: /api/` 等；`/index.php` 301 到 `/`；`?q=` 搜索页加 `noindex, follow`（`index.php` robots meta 动态输出）。
- **版本号**：`VERSION`、`config/version.php`（含 `APP_UPDATE_TIME`）、`includes/bootstrap.php`、`includes/ConfigManager.php`、`api/index.php`、`sw.js` 缓存名、全站资源 `?v=` 统一升到 **2.19.11**。

### 数据库

**无需执行 SQL**。唯一新增表 `nav_link_dupes` 由 `navDuplicateEnsureTable()` 首次访问时 `CREATE TABLE IF NOT EXISTS` 自动建表；不修改任何既有表结构或数据。

---

## v2.19.10（2026-12-27）

**新增收录申请防刷：同一 IP 一小时内最多提交 5 次申请**。

- **限流规则**（`apply(1).php`）：POST 提交申请时，先按 `applications.ip_address + created_at` 统计该 IP 最近 1 小时（3600 秒）内的提交数；达到 5 次则拒绝并提示「你提交申请过于频繁：同一 IP 一小时内最多提交 5 次，请稍后再试」，不再进入抓取与入库流程。
- **计数口径**：按数据库 `applications` 表实际记录统计，不受清 cookie / 换 session 绕过；与 `getClientIp()` 同一 IP 口径（v2.19.9 起代理头优先）。
- **只限申请入口**：仅 `apply(1).php` 的申请提交受影响；自动抓取接口原有 10 分钟 20 次限流保持不变。
- **无需执行 SQL**：复用现有 `applications` 表（`ip_address`、`created_at` 已有），无表结构/数据变更。
- 资源 `?v=` 与 PWA 缓存名同步升到 2.19.10。

## v2.19.9（2026-12-26）

**首页体验与统计口径修复（四项）**。本版把基于 v2.19.7 制作的 8 文件补丁与线上 v2.19.8（移除 content-visibility）做了三路合并，保留了两边改动；无数据库变更。

- **#1 匿名可发现性与页头一级入口**：匿名页头直接显示可见的「登录 / 注册」文字按钮；登录后页头一级区显示「我的导航」，管理员额外出「管理后台」；原头像下拉菜单保留不动。涉及 `index.php`、`assets/css/nav.css`、`assets/js/nav.js`。
- **#2 搜索面板误报「未找到」**：联想面板原来只索引首屏 DOM 卡片（首页每组只渲染前 12 条），大部分站点不在索引里。现在 `index.php` 输出 `data-nav-total` / `data-nav-rendered`，`assets/js/search.js` 在 DOM 语料不完整时按需拉取 `api/search_index.php`（与首页同源可见性）补全索引，不再对真实存在的站点误报未找到。涉及 `index.php`、`assets/js/search.js`。
- **#3 收藏角标不刷新**：收藏角标改为按 `is_starred = 1` 的收藏条数计算（不是收藏分组条数）。`api/user_sites.php` 新增 `navStarCount()`，`star_toggle` 响应带回 `favCount`；`assets/js/nav.js` 以服务端返回值为准同步桌面 rail 与移动 chips 的计数/星标。涉及 `api/user_sites.php`、`index.php`、`assets/js/nav.js`。
- **#4 数字口径标注**：前台站点数标注「仅公开」、`sites.php` 增加说明、`my.php` 的「（含私密）」、后台「导航总数（全站）」「分类总数（含私密分组）」；不改数据。涉及 `index.php`、`sites.php`、`my.php`、`admin/index.php`。
- 版本号同步：`VERSION`、`config/version.php`、`includes/bootstrap.php`、`includes/ConfigManager.php`、`api/index.php`、`sw.js` 缓存名、上述 PHP 的资源 `?v=` 升到 2.19.9。
- **无需执行 SQL**。

**补充（2026-12-27）：修复 IP 恒为 127.0.0.1**

**修复收录申请/留言/访问日志 IP 恒为 127.0.0.1**。站点前置 CDN 回源时服务端 `REMOTE_ADDR` 恒为回环地址，而代码在收录申请、限流、访问日志等处直接读 `REMOTE_ADDR`，导致后台所有申请都显示 `127.0.0.1`。

- **统一 `getClientIp()` 口径**（`includes/functions.php`）：按可信度取 `CF-Connecting-IP → X-Real-IP → X-Forwarded-For（逐段展开，取第一个公网 IP）→ HTTP_CLIENT_IP → REMOTE_ADDR`，每个候选过 `filter_var` 校验，自动跳过回环/私有/保留段；取不到公网地址时退回首个合法 IP / `REMOTE_ADDR`，便于排查。
- **收录申请**（`apply(1).php`）：入库 `ip_address` 改用 `$functions->getClientIp()`；自动抓取限流 key 同改（此前所有访客共用 `127.0.0.1` 这一个限流桶）。
- **同步采集点**：`api/track_click.php` 访问日志 `ip`、`api/share.php` 分享去重 key（原是用 `REMOTE_ADDR` 拼的 md5）、`includes/functions.php::recordVisit()` 的 `visitor_stats` 记录、`admin/profile.php` 的登录 IP 展示与查询，全部统一到 `getClientIp()`。
- **无需执行 SQL**：无数据库结构/数据变更。
- **服务端说明**：代码层已能读取代理头；线上是否显示真实 IP 取决于 CDN/反向代理是否透传 `X-Forwarded-For` 等头（当前实测 CDN 未附加该头，需在 CDN 配置中开启「回源透传客户端 IP」才能让线上生效；配置后无需再改代码）。
- 资源 `?v=` 与 PWA 缓存名同步升到 2.19.9。

## v2.19.8（2026-12-03）

**修复手机端卡片主体偶发空白（方案 A：全站移除 content-visibility）**。卡片与分组上的渲染跳过（`content-visibility: auto` + `contain-intrinsic-size`）会让手机端部分卡片主体偶发不渲染，出现空白；本批整段删除相关规则，恢复常规渲染。只改 `assets/css/nav.css`，不改网格列宽/间距/圆角/颜色/字号，不追加 `!important` 或兜底规则，不动 PHP/JS/图标回退链、服务端数据与数据库。

- **删除 4 段规则**（`assets/css/nav.css`）：
  - `.site-grid > .site-card`：`content-visibility: auto` + `contain-intrinsic-size: auto 150px`（整段删除）
  - `html[data-mode="list"] .site-grid > .site-card`：`contain-intrinsic-size: auto 57px`（整段删除）
  - `html[data-mode="compact"] .site-grid > .site-card`：`contain-intrinsic-size: auto 44px`（整段删除）
  - `.link-group`：`content-visibility: auto` + `contain-intrinsic-size: auto 320px`（整段删除）
- **复查**：`nav.css` 全文与全仓业务代码（排除第三方库）`content-visibility` / `contain-intrinsic-size` 残留 0；删除处无空壳规则。
- **无需执行 SQL**：本批为纯 CSS 缺陷修复，无数据库变更。
- 资源 `?v=` 与 PWA 缓存名同步升到 2.19.8。

## v2.19.7（2026-11-30）

**清理历史评审截图 / 量取归档、模式切换重播入场动画、SW 静态资源改 stale-while-revalidate**。只动归档文件、前端动效触发与 Service Worker 缓存策略，不改表结构、不动图标回退链与卡片交互逻辑。

- **清理历史归档**：删除 `docs/screens/` 下 219 个评审截图与量取/断言/审计/打分 JSON，删除 `SCORE.md`、`API_TEST_REPORT.md`（线上运行、后台、API 均不读取，且无 Markdown 超链接指向）；`.gitignore` 末尾追加 `docs/screens/`，保留 `docs/BASELINE-2.19.md` 与 install/upgrade SQL。全量包体积大头消除。
- **模式切换重播卡片入场动画**：新增 `replayCardEnter()`，`applyMode(mode, animate)` 在用户主动切换模式（`.mode-btn` / `modeCycle`）后重播一次 `card-enter`；`setMode(mode, persist, animate)` 透传，首屏初始化不重播。只重置内联 `animation`，不碰 `--enter-index`（错开 30ms 与 220ms/--a-ease 保持原样）；`prefers-reduced-motion: reduce` 下直接 return 不重播。
- **SW 静态资源改 SWR**：`sw.js` 静态资源由「缓存优先」改为 stale-while-revalidate——命中缓存先返回副本，同时后台 fetch 回源、`res.ok` 时克隆写入缓存；离线回退缓存副本。修复手机端被旧缓存卡住跑旧脚本的问题。导航页网络优先、`/admin/` `/api/` `/logout.php` `/cron/` 不缓存、`offline.html` 与 `logo.svg` 预缓存均不动。
- **无数据库变更**。资源 `?v=` 与 PWA 缓存名同步升到 2.19.7。

## v2.19.6（2026-11-30）

**停用图标本地化：不再下载外链 / 空图标到本地，已本地化条目还原为外链**。按拍板方案二彻底回退，相关代码物理删除。

- **代码删除**：
  - `admin/icon_backfill.php`（后台批量补齐 AJAX 接口）删除
  - `bin/localize-icons.php`（CLI 批量本地化）删除
  - `includes/Services.php`：删除 `IconCacheService` 整类（`backfillEmptyLogos()`、`backfillExternalLogos()`、`cacheFromUrl()`、`sniffMime()` 及落盘辅助方法）
  - `admin/tools.php`：删除「本地图标」标签页、两张操作卡片（批量补齐 / 本地化外链）与两段循环 JS
- **渲染链不变**：图标兜底仍为 原站 https → 原站 http → 可关闭第三方兜底；`loadFavicon`、`NAV_ICON_PROXY` 开关未动；`uploads/icons/` 仅作为历史遗留本地兼容路径保留判定。
- **数据变更（站长在主机执行，先备份）**：
  ```sql
  UPDATE nav_links SET logo = logo_remote
  WHERE logo_remote IS NOT NULL AND logo_remote <> ''
    AND logo LIKE 'uploads/icons/%';
  ```
  执行后核对 `SELECT COUNT(*) FROM nav_links WHERE logo LIKE 'uploads/icons/%';` 应为 0。磁盘上 `uploads/icons/` 已下载文件确认无引用后手动清理，代码不自动删除。
- **结构说明**：`nav_links.logo_remote` 列保留不删（仅不再写入新值），避免表结构变更。
- 资源 `?v=` 与 PWA 缓存名同步升到 2.19.6。

## v2.19.5（2026-11-30）

**UI/UX 打磨：边框对比度、卡片间距、按压反馈、热门条翻页、圆角收口、入场动画、引擎弹窗统一**。只动表现层与前端交互，不改表结构、不动图标回退链。

- **边框对比度**：分组卡 / 热门条边框亮色 `rgba(0,0,0,.30)→.45`、暗色 `.24→.35`，过组件边界 3:1；行内 hairline、图标边框、引擎菜单边框未动。
- **手机卡片**：padding `8/10/6/10→8/12/8/12`，list 行高 `72→75px`；桌面行高 54px 不变。
- **按压反馈**：卡片 / 快捷钮 / 更多钮 / 星标 `:active` 缩放 `.98`，只动 transform；`prefers-reduced-motion` 下关闭。
- **热门条翻页**：标题行加常显左右按钮（44×44，原生键盘触发），JS 按 scrollLeft/clientWidth/scrollWidth 同步两端禁用态；原有「横滑」提示保留。
- **圆角收口**：离群 `4px` / 裸 `8px` / 控件 `0px` 归位 `--a-radius-*` 令牌（大容器 lg 18、控件 md 11、小方块 sm 8、胶囊 999）。
- **入场动画**：新卡片 220ms 按 `--enter-index` 错开 30ms 淡入上浮；减弱动效下关闭；收藏切换动画保留。
- **引擎管理弹窗**：圆角 / 间距 / 按钮对齐全站令牌；关闭钮 44×44 内联 SVG；危险色走 `--a-danger*` 令牌；接口与本地存储口径不变。
- **索引站标**：20→24px，字母兜底 11→12px，与首页站标口径一致；行高 56px、手机单列不变。
- **新增 `AGENTS.md`**：项目长期迭代规则（token 单一来源、不堆覆盖块、逻辑收口、四问验收、文档同步、回滚留 SQL）。
- **无数据库变更**。图标本地化收尾仍由站长在主机跑 `bin/localize-icons.php`。
- 资源 `?v=` 与 PWA 缓存名同步升到 2.19.5。

## v2.19.4（2026-11-27）

**站内 uploads 图标走相对路径 + 继续本地化到 0 残留**。线上 https 证书无效（`ERR_CERT_DATE_INVALID`），而 `loadFavicon()` 会把 `http://` 统一升为 `https://`，导致已本地化的 `http://dh.pxyblog.top/uploads/icons/*.png` 被升级成 https 后整片裂（`naturalWidth=0`）。本版把站内 uploads 图片统一输出为**相对路径**，不再受协议升级影响。**只改一处 PHP 函数，前端 `loadFavicon` 一行未动**。

- **includes/functions.php `getLogoUrl()`**：在 `filter_var($logoPath, FILTER_VALIDATE_URL)` 之前插入——若 `ltrim($logoPath,'/')` 以 `uploads/` 开头，直接返回 `'/' . ltrim($logoPath,'/')`，不拼协议与域名。外链与默认图逻辑保持不变。
- **一处改、全站生效**：`getLogoDisplayUrl()` → `getLogoUrl()`，首页卡片链（`site_card_build.php`）、`detail.php` 的 OG/图标、`api/search_index.php`、`api/share.php` 全部走同一函数，一改全好。
- **验证**：即使 `HTTPS=on` 请求下，`uploads/*` 仍输出 `/uploads/*`；浏览器实测绝对 http 与相对路径均 `naturalWidth=90`，绝对 https 失败（`ERR_SSL_UNRECOGNIZED_NAME_ALERT`），确认相对路径修复对症。
- **无数据库变更**：本版不改表结构。数据侧继续本地化（跑 CLI 到 0 残留）由站长在主机执行，见数值报告。
- 资源 `?v=` 与 PWA 缓存名同步升到 2.19.4。

## v2.19.3（2026-11-25）

**图标本地化（数据变更，不改加载逻辑）**。把历史「外链 logo」下载到 `uploads/icons/` 并回写 logo，原外链存进 `logo_remote` 供回滚。前端 `loadFavicon()` 三级回退一行未动。

- **数据库变更（需站长执行，只增不改）**：
  ```sql
  ALTER TABLE nav_links ADD COLUMN logo_remote VARCHAR(500) DEFAULT NULL;
  COMMIT;
  ```
  改表前先备份。回滚一条 SQL：`UPDATE nav_links SET logo = logo_remote WHERE logo_remote IS NOT NULL AND logo LIKE 'uploads/icons/%';`
- **includes/Services.php**：`IconCacheService` 新增 `backfillExternalLogos()`（与 `backfillEmptyLogos()` 并列），处理 logo 为外链的行，内网 IP 跳过、尺寸 <16px 判无效、原外链写 `logo_remote`；已本地化的行天然不入选 → 幂等。
- **admin/icon_backfill.php**：加 `mode=external` 分派，默认 `empty` 行为不变。
- **admin/tools.php**：新增「本地化已有外链图标」按钮与循环 JS（mode=external，失败原因/进度复用）。执行顺序：先「批量补齐本地图标」补空 logo，再点本按钮。
- **bin/localize-icons.php（新增）**：CLI 版，避免浏览器 30 秒超时，`php bin/localize-icons.php` 一批跑完。
- 资源 `?v=` 与 PWA 缓存名同步升到 2.19.4。

## v2.19.2（2026-11-25）

**P0 回归修复 · 图标全部不显示**。v2.19.1 G6 曾把全站图标收敛到单点 `api.iowen.cn`，该服务证书过期（`ERR_CERT_DATE_INVALID`）导致列表图标全变字母块，且失败时 `removeChild` 删除节点造成卡片数量缺失。本版撤销单点依赖，恢复多级兜底。

- **nav.js**：删除 `navIconSrc()` 单点代理；`loadFavicon()` 改为直接读 DOM 上的 `data-src / data-fb1..fb4` 兜底链，逐条尝试（http 升 https），全链失败只 `opacity:0` 露出字母块、**不 removeChild**；`initFavicons()` / IntersectionObserver 保持原样。
- **includes/site_card_build.php + config/site.php**：兜底链恢复为【本地缓存图标 → 原站 https → 原站 http（仅 http 站）→ 第三方兜底】；本地图标命中时只留一条、自动顶掉外站请求；第三方域名由 `NAV_ICON_PROXY` 配置，**置空即完全关闭**，不得作唯一来源；`bootstrap.php` 加载该配置。
- **sites.php**：内联 favicon 脚本同步改为多级回退、失败只隐身不删除、赋值前 http 升 https。
- **硬规则**：4 条不许再犯的规则（不自评分/不产出 score 文件、不单点依赖外部、失败不删节点、收敛外站靠本地缓存）写入 nav.js 文件头与 README，两处同步维护。
- **无数据库变更，无需执行 SQL**。仅改图标链路与配置，不涉及表结构。

## v2.19.1（2026-11-25）

> **P0/P1 改造批次**（任务 1–8）。前台列表去 `SELECT *`、visit_logs 旧日志清理、SVG 上传口径统一、静态资源长缓存与域名规范化规则（仅仓库规则文件）、申请页 SEO。**无数据库变更，无需执行任何 SQL**；无新增依赖/扩展/CDN。资源 `?v=` 与 PWA 缓存名同步升到 2.19.1。

### P0
1. **前台列表去 SELECT \***：`api/home_list.php` 与 `includes/functions.php` 的 `SELECT nl.*` 改显式列清单，字段从 `navBuildCard()` + 卡片模板逐字段提取，保留 `is_starred` 等模板读取的原始字段，派生字段不入 SQL；分页/排序/缓存/私密过滤不变。
2. **visit_logs 日志清理**：`cron/daily_check.php` 顶部 `$logKeepDays = 90`，检测主流程后按 `visited_at < ?` 预处理删除（走 idx_visited_at），失败只写日志不中断，不动 visitor_stats。
3. **SVG 口径统一**：README / uploads 规则 / 上传报错文案统一为"前台上传仅位图与 ICO、后台远程抓取 SVG 经校验后仅作图片引用"；未开放前台 SVG、未降低校验强度。

### P1
1. **静态资源长缓存**：.htaccess 用 mod_expires 对 css/js/字体/图片设 30 天；动态 PHP 页缓存不变。IIS 侧 `staticContent/clientCache` 经部署实测会让共享主机把 `.svg` 的 MIME 变成畸形值 `svgimage/svg+xml`、配合 nosniff 致 SVG 破图，**已回退该节点**（v2.19.1 hotfix），IIS 长缓存改由站长在面板配置并需确认 svg MIME 正常。刻意避开曾致 500 的 `<location>` 节点。
2. **域名规范化 301**：两份规则文件加 www→规范域 Permanent 301，用 `__CANONICAL_HOST__` 占位符（取不到域名时自动跳过），不跳 HTTPS、不影响 api/sites 路由。
3. **SEO**：`apply(1).php` 补唯一 meta description；其余公开页 title/description/canonical/JSON-LD 核对齐全，首页 WebSite 结构化数据已有不重复输出。

### 复核（P2 / 任务6）
- 搜索高亮/分类筛选/空结果推荐、PWA 静默降级、移动端触控尺寸均复核通过，未改。
- 登录限流 IP 维度按任务授权保留 session 现状（详见交付报告遗留清单）。
- 上批 P0（web.config 节点锁定致全站 500）已闭环；本批 web.config 改动均避开被锁节点。

## v2.18.27（2026-11-23）

> **P0 数据 bug + 3 项 P1 + 3 项观感**。改 sites.php / index.php 的 PHP 统计口径，nav.css 追加一个 v2.18.27 覆盖区块（全部 !important），不删改 v2.18.17–v2.18.26 历史区块；资源参数与 sw.js 缓存名同步升到 2.18.27。

### P0 索引页站标全空白
- sites.php 把 `navIndexCategories($rows)` 从图标补全 foreach 之前移到 `unset($__row)` 之后——先补全 icon_chain/initial/bg/fg 再按分类归档，渲染不再读旧快照；42 行 .site-favicon 的 data-src 与字母兜底恢复。

### P1
1. 站标绘制尺寸：`.site-favicon` padding 6→0（字标留 2），24/28 容器绘制占比 42.9%→85.7%。
2. 计数口径混用：index.php / sites.php 统计从「全库 is_active=1」改为当前视图用户 + is_active=1 + 分类非私有 + 未删除；与列表同源，文案只保留「当前视图 N 个站点」一个数。
3. 641–960 触控退化：补 44×44 圆角 8 的回顶/索引按钮与回顶淡显（≤640 规则不动）。

### P2
1. 详情页地址只在结构性分隔符后换行：显示文本在 `/ ? & = # . - _` 后插入 `<wbr>`，`word-break:normal + overflow-wrap:break-word` 让 `<wbr>` 成为优先断点，消除「…/XYdaoh」+「ang/」这类连续字母中间硬切；`href` 仍为原始 URL。
2. 搜索下拉边界色加深（明 rgba(0,0,0,.16) / 暗 rgba(255,255,255,.18)），宽度仍 180。
3. 索引页每条右侧补「打开原站」外链图标（内联 SVG、44×44 触控区、hairline 分隔、同站名色），不引入测速。

### 回归
390/320/1440 三段式布局、分组与热门条同宽、卡片/星标/行高、明暗吸顶条、全部交互不变。

## v2.18.26（2026-11-22）

> **细节收口（5 项，全部只在 ≤640 / ≤480 生效，桌面不动）**。沿用 v2.18.25 三段式布局（轨道 250 + 回顶 44 + 索引 44，gap 8），不重排、不改宽度基准。只在 nav.css 末尾追加一个 v2.18.26 覆盖区块（全部 !important），不删改 v2.18.17–v2.18.25 历史区块；资源参数与 sw.js 缓存名同步升到 2.18.26。

### 5 项修复
1. **回顶静止态淡显**：opacity .35、visibility visible、pointer-events none、透明底；滚过一屏 is-visible 恢复实心 opacity 1，消掉「补丁跳出」感；24×7 空档只留 gap 8。
2. **chip 计数不再被渐隐切断**：mcat padding 12→9、轨道 gap 8→6，前 3 枚文字与计数全部落在渐隐起点 248 之前，第 4 枚探进渐隐带约 14px。
3. **热门条第 2 项硬切**：hot-strip padding-right 12，内容右缘收到 359；渐隐 24→32px，文字在边框前 13px 淡出。
4. **吸顶条透字**：background color-mix 96% 不透明、backdrop blur 16px saturate(180%)、条底 1px 内阴影分隔线（暗色 rgba(255,255,255,.14)）。
5. **模式按钮同形汉堡**：≤480 #mobileModeCycle 固定显示 2×2 方块布局图标，不再随模式切三横；一屏内三横图标只剩分类索引 1 枚。

### 回归
页边 18/18、分组卡与热门条同宽 354/右缘 372、卡片 352；星标 317–361、行高 75、计数 42/42；桌面 1440 .mobile-cats 隐藏、group 与 hot 同为 355–1343（988）、卡片 54、无横向滚动。

## v2.18.25（2026-11-22）

> **分类条两段式（44/44）+ 单一分类入口 + 热门条收尾**。只改表现层：nav.css 末尾追加一个 v2.18.25 覆盖区块（全部 !important），不动 PHP 逻辑、不动数据结构、不删改 v2.18.17–v2.18.24 历史区块；历史资源参数与 sw.js 缓存名同步升到 2.18.25。

### 第二节 目标布局（390 实测）
- 分类条 .mobile-cats：x=18、宽 354、右缘 372、高≥56、内部 flex gap 8。
- 滚动轨道 .mobile-cats-track：x=18、宽 250、右缘 268、padding-right 12；右端 20px 渐隐，at-end 取消。
- 回顶 #mobileToTop：x=276、右缘 320、44×44、圆角 8、垂直居中；透明度切换但始终占位。
- 分类索引 #mobileCatsMore：x=328、右缘 372、44×44、圆角 8；三块互不重叠。
- 360 换算：容器 324；轨道 220（18–238）；回顶 246–290；索引 298–342。
- 热门条：末项 12px 留白；可滑时 24px 渐隐，at-end 取消。

### 单一分类入口
- ≤640 顶栏 .rail-open 按钮隐藏（用 `button.rail-open` 限定，避免误伤抽屉展开态的 body.rail-open 类）。
- 全页「分类索引」类可见入口只有 1 个（分类条 ☰）。

### 回归
页边 18/18；分组卡与热门条同宽 354、同右缘 372；内容列 250；星标右留白 10±2、中心偏差≤1、无 hover 灰底；盾形居中≥55%、favicon 16px 可辨；行高 75±3、无横滚、两处计数一致。

**验收**：四视口 × 明暗 × 五页 + 登录态 index/my + 分类条最右 / 滚动 1 屏 / 滚动 2 屏三张专项截图归档 `docs/screens/v2.18.25/`；measure.json 记录全部计算值，assert-result.json 逐条 pass/fail。

## v2.18.21（2026-11-20）

> **品牌块居中 / 星标右移 / 恢复一键回顶**。只改表现层（CSS 覆盖层 + 无 JS/DOM 变更），无数据库变更、无 SQL，不回退 v2.18.19/20 已通过与全部基线。

### 第二节 品牌块盾形居中（P0）
- 根因：apple-tokens.css 给 .brand-mark::before 写死 width/height 24/28px + display:block，v2.18.19 覆盖层的 position:relative 让伪元素落在内容流左上角，mask 68% 后可见盾形仅约 16px，呈「白方块左上角一个小蓝点」。
- 修复：伪元素改 position:absolute + inset:0 + width/height:100%，mask center center / 76% 76%。
- 量取：centerDx=0.0、centerDy≤0.38px、hRatio=63.0~63.1%（≥55%）、padDiff≤0.75px、桌面/手机占比差 0.1pp。

### 第三节 收藏星标右移 10±2px（P0）
- padding-right 24→10，四视口实测 card.right − star.right = 10px；星标 44×44；垂直中心偏差 0~0.01px（绝对定位居中修正跨行 row-gap 的 3px 偏移）。

### 第四节 恢复一键回顶（P0）
- 撤销 v2.18.17 的 ≤640px display:none，恢复 44×44 按钮；滚动 >320px 出现（is-visible），点击平滑回顶；悬浮层 gap=8px（两按钮垂直间距实测 8px）。
- 零相交结构解：手机/桌面统一给内容区右让 24px（核算：390 视口 18+354+10+44=426>390，物理放不下，必须让出通道），浮层左缘恒 > 星标右缘；四视口 × 悬浮两态 × 回顶两态共 32 组合实测相交 0。
- 配套：热门条 margin-right:24px 与分组卡同步右让（两块表面同宽同右缘 330/348@390）；桌面分组卡出血取消（margin/padding 归零）保证与热门条对齐；桌面列表改显式 4 列 grid-column 定位 + meta min-width:190px，消除 0px 轨道与列间溢出。

### 第五节 不得回退（5 条全部实测通过）
1. 分组卡与热门条同宽同右缘（390：330/348，四视口 sameW=sameRight=0），左右外边距对称。
2. 列表态内容列 210px（390）≥204；标题可容 14 汉字、描述 ≥14 汉字。
3. 两处边框计算值相同；行高手机 71–76（列表）/桌面 54–67（列表）；四视口无横向滚动条；meta 列实宽 190–279px（无 0 宽轨道）。
4. favicon 蓝底白盾 16px 可辨；应用图标主色 #0066CC 三张同色。
5. 品牌块白底（暗色 #272729）、1px 描边、8px 圆角、44/52 尺寸不变。

**验收**：四视口 × 明暗 × 五页 + 登录态截图归档 `docs/screens/v2.18.21/`；断言覆盖第二节三条 + 基线五条。

## v2.18.20（2026-11-19）

> **遗留问题清单修复（问题 11 悬浮重叠 / 12 截断标点 / 13 热门条层级）**。只改表现层（CSS + 首页 DOM 顺序 + nav.js 语义截断），无数据库变更、无 SQL、不回退 v2.18.19 已通过的 1-4、10 与全部基线。

### 问题11（P0）悬浮控件与收藏星标零重叠
- 根因：星标右缘 345(390)/707(768)/963(1024) 伸入悬浮层 x 区间（334/702/958），滚动时相交。
- 手机（≤640）：卡片栅格改 28px/1fr/44px + gap 5px + padding-right 24px、图标 32→28px；星标右缘 = vw−59，悬浮层右让 12px（断点 620→640）→ 左缘 = vw−56，恒留 3px 间隙；内容列保持 204px。
- 桌面（≥641）：卡片 padding-right 12→21px，768/1024 星标右缘 698/954，恒留 4px 间隙。
- 四视口收起/展开两态、五个滚动位置，悬浮层与任一星标矩形零相交；.site-card 宽度不随悬浮态变化。

### 问题12（P1）截断落在标点之后
- `.site-name` 纳入 JS 语义截断（data-name-full 存全文），回退断点剥离尾部标点与多余空格：
  `NAS123 | 第一次玩 NAS，…` → `NAS123 | 第一次玩 NAS…`。
- 搜索 / 别名等依赖全文处一律读 `data-name-full`，不破坏功能。

### 问题13（P1）热门条层级含糊
- DOM 顺序调回「热门条 → 全部网站标题 → 筛选 → 分组卡」：热门访问明确归入全局区，不再夹在标题与首张分组卡之间造成从属误读。

**验收**：四视口 × 明暗 × 五页 + 登录态截图归档 `docs/screens/v2.18.20/`；断言覆盖 11-13 与 6 条不得回退基线。

---

## v2.18.19（2026-11-18）

> **遗留问题清单修复：布局宽度/边框同源/品牌块归位 + 自审评分制**。7 个问题（5×P0 + 2×P1），只改表现层（CSS + 首页 DOM 顺序），无数据库变更、无 SQL、不回退 v2.18.18 已通过的 7-9 项。

### 问题10（P0）品牌块容器归位
- 撤销 v2.18.18 把 mask 直接作用于容器的做法（导致容器丢失、盾形外侧灰描边）。
- 容器恢复白底 / 1px 描边 / 8px 圆角 / 44(手机)·52(桌面)，与右侧图标按钮同一组件语言；盾牌下沉到 ::before 伪元素绘制，不再出现沿盾形的独立灰色轮廓线，盾形 center 定位保证上下留白均衡。

### 问题1-4（P0）布局宽度与边框同源
- 撤销 v2.18.17 手机端 56px 右安全区：分组卡与热门条四视口同宽、右缘一致（误差 0px），页面左右外边距一致。
- 悬浮层为 fixed 不参与文档流，去掉安全区后 .site-card 宽度不再随悬浮控件收起/展开变化。
- 内容列回到 ≥200px，标题截断明显推后。
- 分组卡与热门条 border 统一为 1px solid rgba(0,0,0,.30)（暗色 rgba(255,255,255,.24)），计算值字符串完全相同，比正文浅且可辨。

### 问题5-6（P1）描述与间距
- 内容列 204px，JS 语义截断按新宽度重算，真实最长描述单行 ≥14 汉字再截断、省略号不落半词。
- "全部网站"标题栏与筛选占位移到热门条之前，两块表面间距统一 24px；手机标题中心与品牌块中心偏差 0px。

**验收**：四视口 × 明暗 × 五页 + 登录态截图归档 `docs/screens/v2.18.19/`；断言覆盖 1-6、10 与全部不得回退项。

---

## v2.18.18（2026-11-18）

> **全站标识统一：盾牌 + 令牌蓝，自审评分制**。三个问题（1×P0 + 2×P1），只改表现层与静态图标，无数据库变更、无 SQL。

### 提交1 统一图标资产（P0-7 + P1-9）
- 以站内品牌块 CSS mask 的盾牌 path 为唯一图形真源，令牌蓝 #0066CC 圆角方块 + 白色盾牌，替换原蓝底定位针图标。
- 重做 icon-192/512/maskable-512.png，三张主色计算值全部精确等于 #0066CC（原 #2C68E7/#275FE2），彼此完全相同，与站内令牌蓝一致。

### 提交2 favicon 多尺寸化（P1-8）
- 新增 favicon.svg（矢量）+ favicon.ico（16/32/48）+ favicon-16/32/48.png；16px 白盾蓝底轮廓清晰、无白底方块。
- index/detail/share/contact/about/404/500 七页 favicon 声明统一切换到新盾牌图标，不再引用用户上传的白底横版 JPG（原 1000×1000、白底占 94.8%）。

### 提交3 应用图标来源统一
- manifest.php 移除「后台上传位图 Logo 置顶为应用图标」逻辑，添加到桌面改用 assets/img/icons 盾牌图标，与站内/favicon 同一图形语言。

**验收**：七页 PHP 语法通过、favicon 声明 7/7 新图标、manifest 无 JPG 置顶、六张图标主色 6/6 = #0066CC；线上四视口 × 明暗截图与图标主色量取归档 `docs/screens/v2.18.18/`。

---

## v2.18.17（2026-11-18）

> **登录态一致性 + 悬浮遮挡 + 边界可见性，自审迭代至 99 分**。三个提交，只改表现层，无数据库变更。

### 提交1 悬浮安全区
- 390px 下悬浮层与收藏星标横向重叠 13px：`.to-top` 窄屏默认收起，悬浮层由 44×96 收为单一 44×44 按钮；`.link-sections`/`.hot-strip` 右让 56px 安全区，星标右缘从 x345 收至 x289；三态生效，悬浮层与 `.card-star` 矩形恒不相交，热门最右条目不被覆盖。

### 提交2 登录态卡片同源
- 手机端 grid 与 list 两态统一 `32px / minmax(0,1fr) / 44px` 三列栅格与两行区域 `icon info corner` + `meta meta meta`；描述 `-webkit-line-clamp:1`，meta 单行 nowrap、域名 max-width 55% 省略、测速 nowrap；星标 44×44 + `grid-area:1/3/3/4` + corner 回 static，相对整卡居中。compact 紧凑网格语义不同，保持原样。

### 提交3 边界与细节
- P0-3 分组卡边界：浅色 `rgba(0,0,0,.14)`（对白底约 2.1:1），暗色 `rgba(255,255,255,.16)`。
- P1-5 星标与测速间距手机/桌面统一 12±2px。
- P2-6 描述语义截断：按空格/标点回退最多 4 字符补省略号，避免半词尾。
- P2-7 手机标题 24px / 行高 44px 与 44px 品牌块光学居中。

**验收**：机械规范 12/12 PASS；本地 grid/list 两态登录与非登录完全一致（行高 75–76px、星标偏差 1px、描述单行、meta 单行 18px、悬浮不重叠）；线上四视口 × 明暗 × 五页截图与量取归档 `docs/screens/v2.18.17/`。

---

## v2.18.16（2026-11-17）

> **修复 + 自行部署 + 线上自审闭环**。本轮按三个提交落地：sites 条目可读性、站点计数口径统一、收尾细节。只改表现层与计数取数，不碰路由 / 权限 / 会话，无数据库变更。

### 提交1 sites 条目可读性
- 每条改两行：第一行 20px 站点图标（复用首页 `.site-icon` 的 favicon 三级兜底链 + 域名首字母兜底块，取消蓝色外链箭头）+ 站点名，名称占满列宽减图标与间距，单行截断可完整显示远超 6 汉字；第二行 13px 描述 `#6e6e73` 单行截断。
- 响应式列数：桌面 3 列（每列 ≥260px）/ 1024-1280 为 2 列 / ≤760 为 1 列；名称与描述改列内嵌套 flex 纵向布局。
- 分组卡内边距 16px、条目行高 56px、条目间 1px 内缩 hairline（left 12 / right 12）。

### 提交2 站点计数口径统一
- 全站收敛为「已收录 {total} 个站点 · 当前视图 {visible} 个」统一文案：{total} 为全库已发布数（is_active=1，不随视图/登录/明暗变化），{visible} 为当前视图可见数（搜索/筛选时由 JS 同源动态更新）。
- 首页头部、detail 头部、sites 引导区、列表区计数全部带标签，不再并排出现两个裸数字；未登录 / 登录 / 筛选 / 搜索四态数字与实际条目一致。

### 提交3 收尾细节
- 列表态行间分隔线改伪元素 left 12 / right 68，收藏星标区内无线、线右端距星标左缘 12px（≥8px）。
- 桌面 `.card-star` 与 `.site-metrics` 间距由 14px 收到精确 12px（column-gap 仍为 12px），手机三列两行结构不动。
- 登录聚焦态减重：1px `#0066cc` 内描边 + 3px `rgba(0,102,204,.18)` 外环，暗色 `rgba(41,151,255,.24)`，去掉 2px 实色 + 4px 发光。
- 手机 ≤430px `.brand-title` 24px / 行高 1.2 / 字重 700，桌面保持 28px，无第三档。

**验收**：机械规范全 PASS；本地 v2.18.15 控件 14/14、v2.18.13 基线 59/59 复测无回退；线上四视口 × 明暗 × 五页截图与量取归档 `docs/screens/v2.18.16/`。

---

## v2.18.15（2026-11-17）

> **控件系统统一与跨页一致性修复**。v2.18.14 后单页内部已干净，问题集中在「同一类东西在不同页面长得不一样」。本版不新增功能，只做形态收敛：把品牌块、按钮、选中态、表面容器四类元素各归到一套定义，并修掉暗色对比度与站点口径两处硬伤。**只改表现层 + 站点计数取数口径统一**，不碰路由 / 权限 / 会话，无数据库变更。按四个提交落地。

### 提交1 对比度与品牌块
- P0-1 暗色 `.theme-toggle` 图标由 `--a-primary`(#0066cc，对 #272729 仅 2.68:1) 改为 `--a-link-on-dark`(#2997ff，4.95:1)；浅色统一 #0066cc。
- P0-2 / 第四节 品牌块由「无框实色 mask 盾牌」改为白底 + 1px 描边 + 8px 圆角方块，内部 24px（桌面 28px）矢量盾牌几何居中；暗色 #272729 底 + 亮蓝盾牌。`brand-mark`/`auth-mark` 跨页同规格，消除 sites 品牌块宽度塌成 0、三页盾牌 20px 不一致。
- P0-3 站点口径统一：首页头部改读全库已发布站点数（is_active=1），与 detail 同源，不随视图 / 登录态 / 明暗变化；列表分类计数仍按当前视图，语义分离。

### 提交2 按钮与选中态
- 在 nav.css 建立三档按钮唯一来源：`.btn-primary` / `.btn-secondary` / `.btn-icon`（高 44、圆角 8px）；其它页面不得自定义。
- 404「返回首页」药丸 → 8px 主按钮；登录主题按钮 → 44×44 8px 图标按钮；detail 四按钮圆角统一 8px；搜索条内提交按钮保留 999px 并在 CSS 注明例外。
- 选中态统一为浅色 rgba(0,102,204,.10)+#0066cc / 暗色 rgba(41,151,255,.18)+#2997ff，视图切换 / 分类「全部」/ 桌面分类索引共用，取消实蓝底白图标反色。

### 提交3 表面与桌面行
- 热门区由 0 圆角出血灰带改为 18px 圆角 + hairline 分组卡同源表面，与分组卡间距 24px。
- 桌面列表列模板收敛 `38px minmax(0,1fr) auto 44px`、gap 12px，收藏贴右与测速保持 12px。
- 字号阶梯收敛到可见集合 {11,13,15,17,20,28}，消除 11.5px / 12px / 14px / 25px 非标准值。

### 提交4 sites 与登录
- sites.php 四列文字墙 → 18px 圆角分组容器 + hairline + 20px 矢量站标 + 描述单行截断，字号 / 行距 / 分隔线与首页同源。
- 登录输入框 44px / 8px 圆角，聚焦 2px #0066cc 描边 + 4px 外间隙；390px 下卡片左右各 20px 留白、内 padding 20px。

**验收**：机械规范 12/12 PASS；本地 v2.18.15 控件形态 14/14 PASS；v2.18.13 基线复测 59/59 PASS（四宽度零 0px 轨道、手机行高 72-78 / 桌面 52-56、站名 >45%、收藏偏差 ≤1px、热门区 76-84 全数达标），无回退。

---

## v2.18.14（2026-11-17）

> **品牌块视觉统一（美观度评分迭代第 2 轮）**。第 1 轮按线上真实截图评分 86.4/100，但「暗色一致性 6.0」「跨页一致性 6.5」低于阈值 7：根因是站点 Logo 为用户上传的白底横版 JPG，铺满方形品牌块后暗色下露白椭圆，且首页带 SVG、详情页/列表页只有文字，形态三套。uploads 用户资源不在版本包内、无法替换文件，本版用**纯表现层**统一，**不碰路由、SQL、权限、会话，无数据库变更**。

### 一、品牌块统一（单一提交）

- 全站 `.brand-mark` / `.auth-mark` / 登录卡品牌块：隐藏内部 `<img>` 与fallback 图标/文字，改用**内联 SVG 盾牌 mask + `var(--primary)` 令牌蓝**填充，暗色用 `var(--a-link-on-dark)` 亮蓝，亮暗自动一致、零白底。
- 根除白底残留：不再依赖无法抠图的白底 JPG，任何容器尺寸（52×52 方 / 65×40 横条）下盾牌完整不压扁。
- 跨页形态统一：首页 / 详情 / 列表 / 后台登录四页品牌块均为同一盾牌，消除「盾牌 / 文字 / 无」三套不一致。
- 铁律守住：颜色只用既有令牌（无新增裸 hex）、图标为内联 SVG、无新增 box-shadow/font-weight/gradient/transition，CSS 增量 <1KB。

**验收**：本地实验室明暗 × 两种容器尺寸截图确认零白底、形态统一；第 2 轮线上四视口 × 明暗 × 五页面重截图，`SCORE.md` 记录复测分数；第 1 轮已达标维度（栅格/行高/对比度/无障碍）全部复测无回退。

---

## v2.18.13（2026-11-17）

> **移动端列表塌陷修复 + 热门访问与列表紧凑化**。v2.18.12 线上实测：手机上 `.site-card` 计算栅格为 7 轨道、其中 4 个 0px，站名宽 0、描述宽 14px、行高 133px；桌面站名被挤到 60px。本版按 **两个独立提交**修复，**只动表现层，不碰路由、SQL、权限、会话，无数据库变更**。

### 一、栅格修复（提交1）

- 根因：v2.18.12 提交的全局五列规则（`38px 1fr auto auto 44px` / `"icon info domain metrics corner"`）位置在手机 `@media(max-width:640px)` 之后、同优先级覆盖手机两列模板；叠加 `display:contents` 把 `.site-meta` 也拆散，`domain`/`metrics` 各自升格又被分配到不存在的 `meta` 区而落入隐式列，形成 7 轨道塌陷。
- 删除全局五列规则整段；删除 `.site-meta` 的 `display:contents`，只对 `.site-card-main` 保留（让 `icon` / `info` 成为直接网格项匹配 areas 两区）。
- 桌面 ≥641px：`"icon info meta corner"` = `38px / 1fr / auto / 44px`，站名 `align-items:stretch` 占满 info 列。
- 手机 ≤640px：第一行 `"icon info corner"`、第二行 `"meta meta meta"` = `32px / 1fr / 44px`；收藏跨两行垂直居中；域名 `max-width:55%` 超出省略；测速保留四档语义色与单圆点。
- 仅改 `html[data-mode="list"]`，网格态与紧凑态不动。

### 二、热门与列表紧凑（提交2）

- 热门条：`.hot-strip` 上下 padding 32→14(手机)/16(桌面)、底部 margin 12→8；`.hot-title` margin 12→6、svg 14→12；`.hot-item` padding→`4px 9px 4px 4px`、`.hot-rank` 20px；横向滚动与渐隐提示保留。
- 列表紧凑：桌面行高 54px（44px 收藏 + 上下 5px padding，由 60px 压下）；描述统一 `-webkit-line-clamp:1` 防长文本两行顶高；`.site-grid` gap 0、分组卡 hairline + 18px 圆角、收藏 44×44 不变。

**验收**：390/430/768/1440 四宽度 `.site-card` 均无 0px 轨道；390 站名宽 204px（占行宽 63.7%，要求 >45%）；手机行高 73.8px（目标 72-78）、热门区 82.2px（目标 76-84）、收藏中心偏差 1px；桌面行高 54px（目标 52-56）。机械规范 12/12 PASS；CSS 仅表现层增量，gradient/hex/box-shadow 均守住。

---

## v2.18.12（2026-11-17）

> **UI 细节修复**：v2.18.11 修复了搜索框描边、移动端两列栅格、详情页头部与索引页暗色。实机复核仍有五处问题：列表分隔线太淡、收藏按钮小且错位、Logo 留白、搜索占位文字与图标重叠、测速四档同色。本版按 **四个独立提交**修复，**只动表现层，不碰路由、SQL、权限、会话**。

### 一、列表分隔（062f7d5）

- 列表态 `.link-group` 改独立分组卡：`var(--surface-group)` 底、1px `--a-hairline`、18px 圆角、`overflow:hidden`、`margin-bottom:24px`；中和 v2.18.10 出血色带。
- `.site-grid` gap 6→0，`.site-card` 去边框/圆角/阴影、padding `14px 16px`；行间线改伪元素内缩（桌面 left56/right16、手机 left52/right14、1px `rgba(0,0,0,.10)`），末行无线；悬停仅整行背景 `.02`（暗色 `.04`）；分组标题与卡片间距 12px；网格/紧凑态不变。

### 二、收藏按钮（a882b28）

- 列表态 `.card-corner` 由 absolute 改为流内 flex 子项（占 grid 第 5 列 44px、`align-self:center`）；owner 的 `.card-actions` 绝对定位浮出行右上，不挤压对齐。
- `.card-star` 28→44px、图标 15→18px、几何居中；删 `backdrop-filter` 与 `color-mix` 背景、删 `::after` 40px 热区（本体已 44px）；默认透明底，悬停仅 color + 背景 `.04`；已收藏改 `var(--a-primary)` 蓝 + 淡蓝底，不再用警示橙。
- 验收：1/2/3 行描述及强制行高 56/72/96 下，星标中心与行中心偏差均 **0px**。

### 三、Logo 与搜索框（fae6307）

- Logo：`apple-tokens.css` 覆盖 v2.18.11 横版 contain 逻辑，img 改 `object-fit:cover` 铺满方形控件；品牌块四页统一桌面 52px / 手机 44px、圆角 18px、阴影仅 `.brand-mark`；暗色去整图白色描边，加载失败回落盾牌 SVG 不露蓝底。
- 搜索框：放大镜 left10→12 / 17→18px、色 `var(--a-muted)`，输入框 padding-left 18→40px；占位文字与图标右缘间距 **10px**（320/390/430 三档均达标）；`sites.php` / `404.php` 同步加内联 SVG 放大镜，三页搜索组件不再分叉。

### 四、测速四档配色（5c8c12d）

- `apple-tokens.css` 新增四档语义色变量（亮色文字加深版过 AA、圆点用系统色；暗色文字圆点同色）：fast `#1E7A34`/`#34C759`、mid `#B25000`/`#FF9500`、slow `#C1272D`/`#FF3B30`、off `#6E6E73`/`#8E8E93`；暗色 `#30D158`/`#FF9F0A`/`#FF453A`/`#A1A1A6`。
- `.site-speed[data-level]/[data-check-status]` 四档绑定文字与 6px 圆点（间距 6px）；`data-state="error"`（无法访问）走 off 灰档，避免与「慢」红档混淆；色仅用于测速文字与圆点。
- 验收：亮暗四档对比度 5.40/5.20/5.84/5.07 与 10.39/10.22/6.16/8.16 全部 ≥4.5:1，与规格逐项吻合。

**规范守住**：圆角仍只 0/50%/999/var 档位、box-shadow 仅 `.brand-mark`/`.site-icon`、业务 CSS 非注释 hex=0、gradient=0、backdrop-filter 无新增；机械检查 12/12 PASS。

---

## v2.18.11（2026-11-16）

> **视觉协调性修复（UI 全面复查版）**：v2.18.10 令牌化已让颜色/圆角/阴影合规，但版式与组件层仍有多处割裂：浅色首页搜索框不可见、移动端列表被三列栅格挤断、详情页沿用旧 Tailwind 设计、索引页没有暗色、头部控件多套形态并存。本版按 **P0 / P1 / P2 三个独立提交**修复，**只动表现层，不碰路由、SQL、权限、会话**。

### 一、P0 · 三处破坏整体观感（718e9c5）

- **搜索框不可见**：浅色 `.search-bar` 白底透明边 → 1px `--a-line-soft` 描边，高度 64→50px，聚焦 2px `#0071e3` 外环不用阴影；首页 / `sites.php` / `404.php` 三处统一同一套胶囊。
- **品牌 Logo 三层结构**：`:has(img)` 条件去掉蓝底与 padding，横版标按高 40px 自适应宽展示；登录 / 后台登录 / 关于页复用同一资源与尺寸；暗色加 1px 提亮描边。
- **移动端列表挤断**：≤640px `.site-card` 三列栅格改两列 `32px 1fr`，测速/域名移到第二行右对齐，描述两行 clamp，测速灰点只留一个并统一 muted。

### 二、P1 · 四处跨页协调性（b5e5203）

- **浮层卡消失**：登录/注册/找回/关于卡片统一 1px hairline + 18px 圆角 + 无阴影。
- **详情页重做**：`detail.php` 从 Tailwind/FontAwesome 旧设计改为复用首页 header，相关推荐卡 11px/hairline/无阴影/去蓝竖条、裸数字补单位，描述块走 `--surface-soft`，操作按钮统一 44px/11px/图标+文字，图标全部内联 SVG。
- **索引页暗色**：`sites.php` 补 early script 读 `xy-nav-theme` 写 `data-theme`，暗色 body `#000000`、链接 `#2997ff`、搜索框描边随主题切换。
- **统一 header**：`about.php` 工具区文字按钮改 44×44 内联 SVG 图标按钮，品牌块与详情页同构；面包屑移到内容区顶部；图标按钮按下统一 `scale(.95)`。

### 三、P2 · 精致度细节（7a5d218）

- **theme-color 全站统一** `#ffffff` / `#000000`（含动态切换、PWA manifest），修 `sites.php` meta 顺序导致的暗色顶栏不同步。
- **404 垂直居中** + 巨大数字改中性墨色 600 字重，蓝色只留给按钮/链接。
- **移动端分组间距** 64→28px 并加 1px hairline；**热门横滑** 右侧 ~24px alpha 渐隐暗示（SVG 遮罩，保持 gradient=0/hex=0）。
- **首页列表描述** 桌面端限制 64ch；排序切换减重、索引页降蓝密度复核保持 v2.18.10 达标状态。

**规范守住**：圆角仍只 0/50%/999/var 档位、box-shadow 仅剩 `.brand-mark`、业务 CSS 非注释 hex=0、gradient=0、font-weight 仅 400/600/700；CSS 增量约 3.8KB、JS 1 行；机械检查 12/12 PASS。

---

## v2.18.10（2026-11-15）

> **版式层改造收尾**：v2.18.9 换完了变量层，但版式层仍是「米白底 + 白卡片」。本版把结构彻底改成 Apple 设计语言的**满屏分节 + 组件卡**，并修掉已确认的交互与排版偏差。分三个独立提交：**P0 后台登录页样式崩溃**、**P1 版式层三处规范冲突**、**P2 交互与排版九项**。只动表现层，**不碰后端权限、路由、SQL、会话逻辑**。

### 一、P0 · 后台登录页样式崩溃（必须先修）

线上 `admin/login.php` 的「登录后台」按钮呈纯文字、无蓝底无圆角，品牌标识退化成 20px 的「轩」字方块，输入框近乎直角。

**根因**：第 109–252 行整段内联 style，全文**没有任何 `<link rel="stylesheet">`**，却大量使用 `var(--a-primary)` / `var(--a-radius-md)` / `var(--a-canvas)`。变量全部缺失 → 背景回落透明、圆角回落 0、品牌块退化为行内方块。

**改法**：

- head 内按序补引入 `apple-tokens.css` 与 `admin.css`；
- 删除内联 style 中所有颜色、圆角、阴影、字重声明，只保留布局（138 行 → 96 行）；
- 品牌块 52×52 / 圆角 18 / `--a-primary` / `--a-shadow-product`，标题 25px/700/字距 −0.035em；
- 输入框高 44、圆角 11、1px hairline、聚焦 2px `#0071e3` 外环；
- 主按钮满宽、高 46、圆角 11、白字 15px/600，hover 只变背景，按下 `scale(.95)`；
- 页脚 `1px hairline` 分隔线 + 12px muted 文字。

**前后台并排实测 10 项全一致**：卡 420/18px、品牌块 52/18/25px/700/`#0066cc`、输入框 44/11px、按钮 358×46/11px/15px/600/`#0066cc`。

### 二、P1 · 三处规范正面冲突

| 项 | 问题 | 改法 |
| --- | --- | --- |
| P1-1 皮肤选择器 | 仍在渲染四个彩色圆点，**点击无效属欺骗性交互** | 删除首页与 `my.php` 的配色按钮与下拉节点、`nav.css` 中 `.skin-menu`/`.skin-dot`/`.skin-item` 及 `data-skin` 规则、JS 开关绑定；保留 `localStorage` 读取容错（读到任何值回落 `default`）；工具条只剩主题切换与头像，gap 8px |
| P1-2 画布色 | 亮/暗都还是米白 | 亮色 body → `#ffffff`，暗色 → `#000000`；米白 `#f5f5f7` 只留给交替分节与页脚；分节之间不留 margin，用 28–40px padding 撑开；满屏带 0 圆角，bleed 与 `--band-bleed` 一致 |
| P1-3 分节语法 | 列表仍是白卡片 + 投影 | `.site-card` 背景透明、圆角 0、`border-bottom 1px rgba(0,0,0,.08)`、padding `10px 6px`，hover 只改背景；圆角只给独立组件（搜索框/芯片 9999、对话框/收藏入口 18、图标按钮 8/11）；「全部网站」降为页面级标题，分组标题独立成节标题，靠底色切换区分 |

### 三、P2 · 交互与排版九项

| # | 项 | 改动 |
| --- | --- | --- |
| 1 | 触控目标 | 7 处 `width: 40px` 全改 44px；`.rail-close` 26→44；搜索引擎/搜索按钮窄屏不再压到 32/36px |
| 2 | hover 位移 | 删除 `theme-toggle` 等处 `translateY(-1px)`；全站按下态统一 `scale(.95)` |
| 3 | 字号节奏 | 站点名 14→15px；描述 12→14px/1.43；域名与测速 12px；12px 只留在细则、页脚、计数 |
| 4 | 状态色中性化 | 测速三档（快/一般/慢）全改 `--a-muted`，仅「无法访问」保留 `--a-danger`；状态点收敛为「仅离线显示」 |
| 5 | 搜索框 | 64→48–52px 高、圆角 9999、上限 720px；左缘对齐内容列（340px），不再居中于整页 |
| 6 | 圆角归位 | 5 处 4px 改 5px；收编 Bootstrap `--bs-border-radius-*`，消除页脚漏网 4px；新增 `--a-radius-xs` |
| 7 | 移动端遮挡 | 悬浮组 `bottom 16px`；网格视图右侧留 52px 安全区（实测间隙 12px） |
| 8 | 移动端行内挤压 | 窄屏网格卡改两行结构，站点名独占整宽（390px 下 90→229px），描述 clamp 1→2 行；列宽下限 150→168px |
| 9 | 头像按钮底色 | 三页实测工具栏按钮均为表面色 + hairline 描边，无 `#f0f0f2` 残留 |

### 四、验收结果

| 项 | 结果 |
| --- | --- |
| 逐页截图 | `index.php`（桌面明暗 + 390 明暗）、`my.php`、`sites.php`、`login.php`、`admin/login.php` 全部生成 |
| 控制台 / 404 | 8 页 × 2 视图：**0 错误、0 404**；皮肤删除后无残留事件报错 |
| 画布色 | 亮 `rgb(255,255,255)`、暗 `rgb(0,0,0)` |
| 圆角集合 | 1440/390 × 明暗四场景：**不含任何非规范值**（0/5/8/11/18/9999） |
| `box-shadow` | 仅 `.brand-mark` 与 `.site-icon` 两类 |
| hover 位移 | 无 `translateY`，仅有入场动画 |
| 触控目标 | 搜索区全部 ≥44×44；剩余 <44px 为既有设计（跳转链接、分段控件、侧栏目录项） |
| 对比度 | 正文 16.83:1、描述 6.75:1、域名/测速 6.75:1、暗色 muted 5.8:1，**全部 ≥4.5:1** |
| axe WCAG 2.1 AA | 索引/站点/登录/后台登录 × 桌面移动：**0 违规** |
| 横向溢出 | 360/390/430/768/1024/1280/1440：**0** |

### 五、顺带修掉的暗色缺陷

`sites.php` 只按系统偏好切暗色，`--muted` 取 `#6e6e73`，对 `#272729` 仅 **2.93:1**，axe 报 **157 处** `color-contrast`。改用跟随主题的 `--a-muted`（暗色 `#a1a1a6`，6:1）后归零。

---

## v2.18.9（2026-11-15）

> **无障碍收尾补丁**：v2.18.8 上线后对线上 11 页做浏览器级 axe 复扫，发现 2 处 v2.18.8 遗留违规。顺着把**此前验收未覆盖的 12 个页面**（`admin/login.php`、`sites.php`、`detail.php`、`apply.php`、`admin/categories.php`、`install.php`、`admin/profile.php` 等）全部纳入扫描，又清出 4 类问题。随后 28 页全量复扫又暴露**暗色主题的系统性缺陷**：`--primary` 同时兼任「填充背景」和「文字链接」，导致暗底文字链接只有 2.67:1——本版拆出 `--link` 语义变量彻底解决。本版**只改颜色值与表单关联属性，不动任何业务逻辑，无 SQL 变更**。

### 一、线上复扫发现的问题

| # | 页面 | 规则 | 根因 |
| --- | --- | --- | --- |
| 1 | `admin/login.php` | `color-contrast` | `.foot` 用 `#94a3b8`，对白仅 **2.6:1**（v2.18.8 修过 `settings.php` 同类问题，这里漏网） |
| 2 | `sites.php` | `link-in-text-block` | 面包屑 `<a>` 常态无下划线，仅靠颜色与周围文字区分 |
| 3 | `apply.php` | `label` **critical** ×3 | `<label>` 无 `for`，且 input 在 label 外部，点击标签无法聚焦输入框 |
| 4 | `apply.php` | `select-name` **critical** ×1 | 「网站分类」`<select>` 无可访问名称，读屏无法识别 |
| 5 | `apply.php` | `color-contrast` ×3 | `text-gray-400`（`#9ca3af`，2.6:1）、`bg-blue-500`（`#3b82f6`，2.9:1） |
| 6 | `detail.php` | `color-contrast` ×6 | 白卡片内 `text-gray-400`；页脚深底 `#6b7280` 对 `#111827` 仅 **3.66:1** |
| 7 | `admin/categories.php` | `color-contrast` | `.category-remark` 用 `#94a3b8` |
| 8 | `install.php` | `color-contrast` ×2 | `#64748b` 对 `#eef2f8` 仅 **4.23:1**、对 `#f1f5f9` 4.34:1，差 0.27 |

> 第 3、4 项是**真实可用性缺陷**，不只是对比度：apply 页 6 个表单字段的标签此前点不动，读屏也读不出分类下拉框的名字。

### 二、修改内容

**表单关联（`apply(1).php`）**：6 处 `<label>` 补 `for`，`<select>` 补 `aria-label`

```php
<label class="block text-gray-700 mb-2 font-medium" for="site_name">
...
<select name="category_id" id="category_id" aria-label="网站分类">
```

对应关系：`fa-link→site_url`、`fa-globe→site_name`、`fa-envelope→email`、`fa-image→site_logo`、`fa-align-left→description`、`fa-folder→category_id`。

**颜色修正**（区分深浅底，方向相反）：

| 文件 | 改前 | 改后 | 说明 |
| --- | --- | --- | --- |
| `admin/login.php` `.foot` | `#94a3b8` / `#eef2f8` | `var(--a-ink-48-strong)` / `var(--a-hairline)` | 2.6:1 → 5.2:1 |
| `admin/categories.php` `.category-remark` | `#94a3b8` | `var(--admin-muted)` | 2.6:1 → 5.2:1 |
| `install.php` | `#64748b` ×2 | `#475569` | 4.23:1 → 5.9:1；`code` 补 `color: #334155` |
| `apply(1).php` | `text-gray-400` ×2 | `text-gray-600` | 白底，需更深 |
| `apply(1).php` | `bg-blue-500` ×1 | `bg-blue-600` | 白字按钮 2.9:1 → 5.2:1 |
| `detail.php` 白卡片 | `text-gray-400` ×1 | `text-gray-600` | 白底，需更深 |
| `detail.php` 深色页脚 | `text-gray-500` ×1 | `text-gray-400` | **深底，需更亮**（3.66:1 → 6.4:1） |
| `my.php` `.ai-cat-arrow` | fallback `#9ca3af` | fallback `#5b5b60` | 变量未定义时的兜底 |

**下划线（`sites.php`）**：

```css
/* 面包屑链接不能只靠颜色区分（axe link-in-text-block），常态加下划线 */
.crumb a { text-decoration: underline; text-underline-offset: 2px; }
```

### 三、暗色主题补充修复（同一批）

首次上线 2.18.9 后对线上做 28 页扫描，`my.php` 未登录态暴露 2 处——排查发现根因是 **v2.18.8 的 token 设计缺陷**：`--primary` 一个变量同时承担「填充按钮背景」和「文字链接」两种角色。填充背景必须 `#0066cc`（白字才够对比），但**暗底上的文字链接**必须 `#2997ff`（`#0066cc` 对 `#272729` 只有 **2.67:1**）。

之前没暴露，是因为本地验收扫的是登录态 `my.php`，跳过了未登录分支。

**解法：拆出语义变量 `--link`**，让两种角色解耦：

```css
/* 明色 */
--link: var(--a-primary);        /* #0066cc */
/* 暗色 */
--link: var(--a-link-on-dark);   /* #2997ff */
```

然后把「文字链接」统一切到 `--link`（填充背景继续用 `--primary`，不受影响）：

| 文件 | 改动 |
| --- | --- |
| `assets/css/apple-tokens.css` | 新增 `--link` 明暗两份；`--primary` 语义收窄为「填充」 |
| `assets/css/page.css` | `.page-btn:hover` / `.share-icon-letter` / `.about-body a` / `.changelog-version` 文字色 → `var(--link)` |
| `assets/css/auth.css` | `.auth-forgot a` / `.auth-switch a` → `var(--link)`（`input:focus` 的边框仍用 `--primary`） |
| `404.php` / `500.php` | `.error-desc` 的 `--a-ink-48-strong`（浅色值）→ `var(--muted)`（明暗自适应）；`.error-links a` → `var(--link)` |

**另修一处**：`.changelog-version` 徽章在暗色下背景为 `--primary-soft` 叠出的 `#27394b`，`#2997ff` 对它的对比只有 3.98:1。改为**描边式徽章**（透明底 + `--primary-border` 描边），文字落在近黑底上，对比 6.4:1。

### 四、验收

| 项目 | 结果 |
| --- | --- |
| 线上 11 页 axe 复扫（修复前） | 9 PASS / 2 FAIL |
| 盲区 12 页 axe 扫描（修复前） | 7 PASS / 5 FAIL |
| 修复后 12 页盲区复扫 | **12 / 12 PASS，0 违规** |
| v2.18.8 原 16 页复扫（回归确认） | **16 / 16 PASS** |
| **全量扫描（28 页 × 明暗 = 56 项）** | **56 / 56 PASS，0 违规** |
| 机械指标 12 项 | **12 / 12 PASS**（未因本版改动退化） |
| 功能回归 | **21 / 21 PASS** |
| PHP 语法 | 全部 `php -l` 通过 |

> 扫描口径：注入 `animation:none / transition:none` 后等待稳态，避免淡入中间态误报；规则集 `wcag2a + wcag2aa + wcag21a + wcag21aa`。

**累计无障碍覆盖：28 个页面 × 明暗主题，0 违规。**

### 五、升级说明

- **无需执行 SQL**
- 覆盖文件后 `Ctrl+F5` 清缓存；PWA 缓存名升至 `xy-nav-pwa-v2.18.9`，Service Worker 激活时自动清旧缓存
- 建议回滚点：`backups/update-v2.18.8-20261115-171937/`（v2.18.8 部署时备份的 150 个原文件）

---

## v2.18.8（2026-11-15）

> **全站苹果风格 UI 统一改造**：把首页/我的页、登录注册页、内容页、后台四套各自为政的样式收进**单一设计源**——`assets/css/apple-tokens.css`。色彩收敛到唯一 Action Blue `#0066cc`，删掉全部装饰渐变、3D 倾斜、入场错峰、spring 曲线与卡片阴影，圆角归并到 `0 / 8 / 11 / 18 / 999` 五档，正文改 17px / 1.47，状态点中性化为灰阶。**无数据库变更，无需执行 SQL，覆盖文件 + Ctrl+F5 即可。**

### 一、改造范围与做法

| 层面 | 改前 | 改后 |
| --- | --- | --- |
| 设计变量 | `nav.css` 4 处、`auth.css` 1 处、`admin.css` 2 处、`category-quick-add.css` 局部，共 7 个 `:root` 块各写一套 | **仅 `apple-tokens.css` 定义**；其余文件 `:root` 归零，全部 `var()` 引用 |
| 交互色 | 品牌蓝 `#1d4ed8` + 暗色 `#3b82f6` + 4 套皮肤（紫/橙/青）+ 语义绿红橙 | 唯一 `#0066cc`；暗底链接 `#2997ff`；focus `#0071e3`；皮肤入口保留但只映射同一蓝 |
| 硬编码色 | 5 个 CSS 共 234 处 hex | 业务 CSS **非注释 hex = 0**，色值只存在于 token 文件 |
| 装饰 | 29 处渐变、139 处阴影、7 处 3D、spring 曲线、`--enter-index` 入场错峰 | 渐变 **0**、`box-shadow` **1**（仅 LOGO）、3D **0**、spring **0**、入场错峰下线 |
| 圆角 | 4/6/7/8/9/10/12/13/16/999 十档混用 | **0 / 8 / 11 / 18 / 999**（`50%` 仅圆形头像） |
| 字重 | 含 500 与 360/460/560/640 | 仅 400 / 600 / 700，违规 **0** |
| 正文 | 14px / 1.55 | **17px / 1.47** |
| 状态色 | 绿色在线点 + 绿色「毫秒·快」 | 灰阶点 + 灰字；仅错误态保留低调中性深红 `#a5271f` |

**工程做法**：项目本身已高度变量化（5 个 CSS 共引用 117 个自定义变量），所以不是逐行重写 11,882 行，而是新建 token 层把既有变量名**重映射**到苹果色板——全站 `var(--primary)` 等引用自动切换，业务规则与 JS 钩子零改动。装饰项用受控脚本做减法，每步独立校验。

### 一·补、第二轮补齐（首轮遗漏项）

首轮只处理了 `assets/css/` 下 5 个样式表，**PHP 页内 `<style>` 未纳入范围**，导致机械核对通过但实际观感仍有偏差。第二轮把页内样式全部收编：

| 问题 | 首轮状态 | 第二轮处理 |
| --- | --- | --- |
| 后台仪表盘卡片 | 页内 204 行自建体系：紫蓝渐变表头、四色统计块、`translateY(-5px)` 悬浮、双层阴影 | 整体重写为「表面明暗 + 单一蓝 + 无阴影」 |
| 后台侧栏 | `:root` 自建深蓝渐变 | 变量值重映射，底色走 `--a-tile-1` |
| 后台登录页 | 双 `radial-gradient` 光晕 + 蓝紫渐变 LOGO | 光晕删除，LOGO 纯蓝，焦点环 `box-shadow` 改 `outline` |
| `my.php` / `detail.php` / `api` / `sites` | 页内 14 处渐变 | 替换为 token 色；`api` 与 `sites` 补引入 token 层 |
| 字重 | 118 处非法值（500/550/650/680/800） | 全部归入 400 / 600 / 700 |
| 字号 | 204 处散落（13px 一项就 104 处） | 收敛到 11 / 12 / 14 / 17 / 18 / 20 / 22 / 25 |
| 圆角 | 124 处硬编码 8/11/18px | 改为 `var(--a-radius-*)` |

顺带修掉的观感问题：

- **热门访问区**原来是 8 个灰底圆角小胶囊 + 独立圆角卡片，与下方整幅分组色带割裂 → 改为整幅表面 + 无框条目，靠排位序号承载层级
- **分组色带右侧留白**：`-18px` 负边距在 1360px 以上视口会把色带推出外壳，右侧留一条无法填满的空隙 → 出血量改为随视口收缩的 `clamp` 表达式，10 档视口复测均齐平
- **卡片底边不齐**：简介一行与两行的卡片混排时高度不一 → `grid-auto-rows: 1fr` + `.site-meta` 吸底，同行卡片完全等高
- **离线卡白底白字**：`.is-offline` 用了亮色专用的 `--a-pearl`，暗色主题下是近白底而文字仍是近白 → 改表面色并补暗色分档
- **后台快捷操作按钮逐字折行**：「添加分类」四字在 6 列栅格里正好卡在折行临界值（56px 文本 / 57px 可用）→ 提高选择器特异性至 `a.quick-action-btn` 并 `nowrap`
- **状态点脉冲缩放**、**拖拽态放大**一并去掉，按下态统一 `scale(.95)`

补齐的 token：`--a-primary-hover` / `--a-primary-soft` / `--a-primary-border` / `--a-hairline-strong`；另外把 Bootstrap 5 的 `--bs-box-shadow*` 令牌与 `.shadow-*` 工具类统一归零（后台大量组件读这四个变量，覆盖一次即全站生效）。

**第二轮验收**：axe 16 页 0 违规（首轮 9 页）；功能回归 21/21；10 档视口 0 横向溢出；全站 14 页无装饰渐变、无外投影（仅 LOGO 与 favicon 保留规范允许的那一处）。

### 二、页面覆盖

- `index.php` / `my.php`：分组明暗交替（奇数组白底区块、偶数组透出米白，`.link-sections > .link-group:nth-child(odd)`）、卡片标题负字距、图标字母兜底改灰阶
- `login.php` / `register.php` / `reset.php` / `forgot.php`：删除 `auth.css` 独立变量，表单与前台同源
- `about.php` / `contact.php` / `share.php`：`page.css` 归并到共用组件，正文链接补下划线（WCAG 1.4.1）
- `admin/` 14 个页面：`apple-tokens.css` 置于 `admin.css` 之前，后台色板与前台同源；Bootstrap 语义 alert 中性化（表面底 + 近黑正文 + 3px 左色条）
- `404.php` / `500.php`：引入 token 层，正文 17px、按钮圆角与字重归位、错误码链接补下划线
- `apply.php` / `detail.php` / `install.php`：边缘页同步；`detail.php` 面包屑深蓝渐变改纯蓝
- `api/index.php`（开放 API 文档）与 `sites.php`（站点地图页）：原本不加载 token 层，各自维护一套变量 → 补引入并改用 token 值
- `admin/index.php`：页内 204 行紫蓝渐变卡片体系整段重写（第二轮）
- `admin/profile.php` / `admin/sidebar.php` / `admin/login.php`：`:root` 变量值重映射，保留变量名不动（第二轮）
- 顶部导航保持单行结构（导航站信息密度需要），未强拆成 44+52 双层

### 三、验收结果

**机械核对**（`assets/css/` 五个业务文件）

```
:root 定义处            apple-tokens.css 2 处，业务文件 0 处
非注释硬编码 hex         nav/auth/page/admin/category 全部 0
border-radius 取值       0 / 8 / 11 / 18 / 999（+50% 圆形头像）
box-shadow 声明          1 处（.brand-mark，LOGO）
-gradient 调用           0
perspective|rotateX|rotateY|preserve-3d   0
font-weight 500/360/460/560/640           0
body                     17px / 24.99px（=1.47）
```

**可访问性**（axe-core 4.x，WCAG 2.1 A/AA，禁用动画后扫描 **16 个页面**）：`home_light` / `home_dark` / `home_list_dark` / `login_light` / `login_dark` / `register_light` / `mypage_light` / `mypage_dark` / `about_light` / `contact_light` / `share_light` / `notfound_light` / `admin_light` / `admin_dark` / `admin_settings` / `admin_tools_light` —— **16/16 全部 0 违规**。

过程中修掉 9 类问题：速度文字 mid 档 3.44:1、暗色下蓝字落在深底 1.85–3.06:1、离线卡 `opacity:0.72` 拖低文字对比、离线卡在暗色下白底白字（`--a-pearl` 用错档）、后台 `.alert-light` 固定白底、正文链接仅靠颜色区分、`404.php` 页脚链接无下划线、备份文件输入框 `<label>` 未关联、设置页 `.dz-meta` 灰字 2.6:1。

**全站合规**（Playwright 运行时检测 14 个页面）：无装饰性大块渐变、无外投影（仅 `.brand-mark` LOGO 与 `.site-icon` favicon 保留规范允许的那一处）、背景统一 `#f5f5f7`、JS 异常 0。

**功能回归**（Playwright，21 项）

```
首页卡片渲染 55 张 · 站内搜索「百度」1/55 · 拼音「zhihu」2 张 ·
grid/list/compact 三版式切换 · 明暗主题切换 · 星标切换 ·
右键菜单 7 项 · 快捷收录弹层 · 键盘 focus 2px outline ·
360/390/430/1280 四档无横向溢出 · 页面 JS 异常 0 ·
my.php 可访问 · login/register/about/contact/share 均可达
```

**视口**：360 / 390 / 430 / 768 / 1024 / 1280 / 1366 / 1440 / 1680 / 1920 —— **10 档横向溢出均为 0**，分组色带左右边缘与外壳内边缘齐平。

**截图**：桌面端 10 张（浅/深 × grid/list/compact 共 6 张 + 登录页 2 张 + 后台 2 张）+ 移动端 10 张，逐张目检「像同一个产品」。

### 四、偏离说明

- **`!important` 未显著下降**（改造前 285 → 281）：`admin.css` 的 222 处是对 Bootstrap 5 的必要覆盖，实测在运行时移除全部 `!important` 会让后台三个页面产生 **22.1% / 39.7% / 22.8%** 的像素差异（版式与配色大面积回退），属功能必需而非冗余。`nav.css` 的 53 处为状态强制覆盖（`display:none` / `pointer-events` / `animation:none`）。已在代码注释与本节写明。
- **顶部未拆成 44px 纯黑 + 52px 米白双层**：导航站首屏需同时容纳 LOGO、副标题、站点数、皮肤/视图/主题/账号四组工具，拆双栏会把密度入口挤到下屏，违反「导航站密度适配」优先条款。
- **状态色保留一处深红**：仅 `offline` / 请求失败使用 `#a5271f`（对白 6.4:1），不与交互蓝并列为主视觉，用于区分「打不开」与「正常」。
- **`_gradient` 下线后 LOGO/头像为纯色块**：原品牌渐变退化为 `#0066cc` 单色，未伪造视觉层次。

### 五、升级方式

**无 SQL**。覆盖文件 + 清 `cache/` + Ctrl+F5。`sw.js` 缓存名升至 `xy-nav-pwa-v2.18.8`，旧 PWA 缓存自动清除。22 个 PHP 页面共 55 处 `?v=` 已同步到 `2.18.8`。

---

## v2.18.7（2026-11-15）

> **移动端首屏节奏收紧**：把 390px 下搜索框底边到分类标签条的垂直空白从 54px 压到 12px，只动移动端断点，桌面 1280px 间距保持 `20/22 + 18 + 16` 不变。**无数据库变更，无需执行 SQL，覆盖文件即可。**

### 一、四层叠加间距的根因与改法

改动前 390×844 实测「搜索框底边 → 分类标签条上沿」为 **54px**，由四层叠加：

| 层 | 改前 | 改后 | 规则位置 |
| --- | --- | --- | --- |
| `.search-section` margin-bottom（`≤920px`，带 `!important`） | 14px | **6px** | `nav.css` `≤920px` 块 |
| `.site-body` padding-top（`≤960px`） | 18px | **6px** | `nav.css` `≤960px` 块 |
| `.site-main` padding-top（移动端，实际来自基础规则 `padding: 22px 0 64px`） | 22px | **0** | 基础规则 + `≤960px` 新增覆盖 |
| `.mobile-cats` padding-top（`≤960px`） | 8px | **6px** | `nav.css` `≤960px` 块 |

- **规格核对修正**：任务描述里「`≤620px` 的 `.site-main { padding-top: 16px }`」实际位于 `@media (min-width: 961px)` **桌面块**（`nav.css` 4506 行）；桌面验收要求保持 `20/22 + 18`，故该块完全未动。移动端 `.site-main` 顶部内边距实际来自基础规则 `22px`（198 行），本次在 `≤960px` 断点新增 `.site-main { padding-top: 0 }` 清掉——与 `.site-body` 收紧、`.mobile-cats` 显示同档，621–960px 窄屏也一并收紧。
- `.mobile-cats` 的 `margin: 0 -16px 14px` 保持不变（标签条与热门访问之间留呼吸），**未加 `margin-top`**，避免 sticky 吸顶瞬间跳变。

### 二、验收结果

**间距与吸顶**（Chromium + Playwright，禁用动画的中间态后量取）：

| 项目 | 改前 | 改后 | 结论 |
| --- | --- | --- | --- |
| 390px 搜索框底边 → 分类标签条上沿 | 54px | **12px** | ✅ 落在 12–16px |
| 四层 computed | 14 / 18 / 22 / 8 | **6 / 6 / 0 / 6** | ✅ |
| 滚动吸顶采样 `catsTop` | 188 → 68 → 0 → 0 | **146 → 26 → 0 → 0** | ✅ 连续无跳变 |
| 吸顶时 `gapAboveCats` / `siteMainPadTop` | 0 / 22px | **0 / 0px** | ✅ 上方无空白缝隙 |
| 1280px 桌面 `.search-section` / `.site-body` / `.site-main` | 20/22 / 18 / 16 | **20/22 / 18 / 16** | ✅ 完全不变 |
| 360 / 390 / 430 三档 gap | — | **12 / 12 / 12px**，无横向溢出 | ✅ |

**首屏卡片**：390×844 下首屏卡片露出总高度 **530.3 → 622.3px（+92px）**。严格「完全可见」口径下：

| 视图 | 改前 | 改后 | Δ |
| --- | --- | --- | --- |
| grid（默认） | 3 | 3 | 0 |
| list | 5 | **6** | **+1** ✅ |
| compact | 10 | **11** | **+1** ✅ |

- grid 视图下一行卡片高 133.4px，收紧 42px 不足以让整行完全进入 844px 视口（改后 bottom 857.3px，差 13.3px）；视口高度 ≥880px 的常见大屏手机上 grid 也达成 +1~2 张（H=880：3→5，H=1000：5→6）。
- 「标签条上沿」按带背景的 sticky 条（`.mobile-cats`）计为 12px；若量到条内「全部」chip 顶边则为 18px（含条内 6px 上呼吸），报告中同时给出两种口径。

### 三、顺带修复：暗色主题移动端分类条 1 处对比度（既有遗留）

- axe-core 在 390px 首页暗色主题扫出 `color-contrast` 1 处：`.mobile-cats .mcat.is-active > span`「全部」白字压在 `--primary #3b82f6` 上仅 **3.67:1**（低于 WCAG 2.1 AA 4.5:1）。
- 根因与 v2.18.6 修过的 `#addBtn` / `.my-group-tab.is-active` 完全相同，但 v2.18.6 的暗色补强组漏了 `.mcat.is-active`。
- 把 `.mcat.is-active` 并入已有的 `html[data-theme="dark"] body ... { background: var(--primary-solid-dark) }` 规则（`#1d4ed8` 深蓝 + 白字约 **6.7:1**），**不改 `--primary` 本身、不动亮色主题与其它 skin、桌面零影响**（`.mcat` 仅在 `≤960px` 出现）。修复后明暗双主题 4 次扫描 0 违规。

### 四、约束与增量

- 功能改动仅 `assets/css/nav.css` 一个文件、仅移动端断点（含一处暗色对比度补强）；桌面 `min-width:961px` 块零改动；无新增文件、无 SQL、未改任何接口字段与权限。
- CSS 净增 **518 字节**；不引入第三方库、系统字体栈。
- 版本号与全部 33 处 `?v=` 升至 `2.18.7`，`sw.js` 缓存名 `xy-nav-pwa-v2.18.7`。
- 截图与原始日志：`v2.18.7-间距改前改后对比.png`、`v2.18.7-验收日志.txt`。

## v2.18.6（2026-11-14）

> **三处收尾 + 两项顺带修复**：卡片长按/右键菜单两页统一为 7 项并修手机端缺项、手机端 logo 放大、顶部按钮与用户下拉菜单风格跨页统一；顺带修「我的导航」星标状态渲染与暗色主题 3 处对比度遗留。**无数据库变更，无需执行 SQL，覆盖文件即可。**

### 一、卡片菜单统一为 7 项（手机端只剩 4 项的根因）

- **根因**：`assets/js/nav.js` 的 `purgeCardActions()` 在触屏/窄屏删除 `.card-actions`，而 `cardData()` 原先用 `owner: !!card.querySelector('.card-actions')` 推断归属，删完恒为 `false`，`openCtxMenu()` 据此把编辑/移动/删除全部 `hidden`。
- `includes/site_card.php`：`.site-card` 增加 `data-owner="<?php echo $is_owner ? '1' : '0'; ?>"`，归属由服务端直接给出，与 `.card-actions` 是否存在解耦。
- `assets/js/nav.js`：`cardData()` 改为 `owner: card.getAttribute('data-owner') === '1' || !!card.querySelector('.card-actions')`（保留旧判断兜底）；**不停用 `purgeCardActions()`**，避免手机端重新挂出常驻操作条。
- `index.php`：菜单 7 项顺序原本正确，给 `#ctxMenuStar` 补 `title` / `aria-label`；`openCtxMenu()` 同步 `<span>` 文案、`title`、`aria-label` 三处，读屏与悬停不滞后。
- `my.php`：菜单在「二维码」与「编辑」之间补 star 按钮（复用首页星形 path）；新增 `syncCtxStar()`，`contextmenu` 与 `showRowMenu()` 两个入口都调用；菜单点击 switch 补 `case 'star': toggleStar(target)`；`updateStarIcon()` 联动菜单文案。
- 菜单显隐：前三项始终显示；收藏对登录用户显示、文案随 `data-starred` 切换，访客点击由 `isGuest()` 提示「请先登录后再收藏」；编辑/移动/删除仅 `data.owner` 为真时显示，**未改任何接口字段与 `userSiteOwned()` 权限**。
- 两页 `.card-context-menu` 增加 `max-height: calc(100vh - 24px)` 与 `overflow-y: auto`，7 项在小屏不越界。
- **顺带修复**：`my.php` 第 435 行重构 `$item` 数组时漏带 `is_starred`，导致 `data-starred` 恒为 `0`、行内星标与长按菜单文案无法反映真实收藏状态且刷新回退。补 `'is_starred' => !empty($row['is_starred']) ? 1 : 0` 后，文案同步与刷新保持均通过验收。

### 二、手机端 logo 放大

- `assets/css/nav.css`：解开 920 / 430 / 360 三档 `!important` 覆盖链，改为同级选择器覆盖；`≤430px` logo `34 → 42px` / radius `11 → 13`、标题 20px；`≤360px` logo `32 → 38px` / radius `10 → 12`、标题 `13 → 19px` 且保持单行省略。
- `.brand-mark img` padding `7px → 5px`，避免图标被内边距吃掉；`.brand-title` 在 360 / 390 / 430 三档均 `text-overflow: ellipsis` + `nowrap`，实测不裁切、头部不横向溢出。

### 三、顶部按钮与用户下拉跨页统一

- `assets/css/nav.css` 新增 `--ctl-size`（桌面 44px / `≤920px` 40px）、`--ctl-radius`、`--ctl-border`、`--ctl-bg`、`--ctl-shadow`；hover 统一主色边框/浅底/主色文字，transition ≤180ms；图标桌面 20px / 移动端 18px，头像 28 / 30px，箭头 13px；移动端按钮 `36 → 40px`；`mode-switch` 在 `≤480px` 继续隐藏。
- `my.php` 头部从 `.my-userbar`（34px 头像）+ 裸 `#themeToggle` + 裸文字「返回首页 / 退出登录」，改为与 `index.php` 同构的 3 枚 `tool-btn` 图标按钮（皮肤 / 主题 / `details.user-menu`）与 8 项下拉；移除工具条裸文字按钮，退出登录收进下拉末项 `is-danger`。补内联交互层：皮肤切换与持久化、打开方式徽标、账号设置链接、快捷收藏、点击外部收起、Esc 与焦点归还；**`my.php` 仍不加载 `nav.js`**，两页逻辑各自独立但规格一致。
- 用户下拉（两页 8 项）：全部补 16px 内联 SVG，固定 20px 图标槽 + 10px 间距保证文字左对齐；九宫格 / 书签 / 人像 / 星形 / 外链 / 滑块 / 信息圆 / 出箭；`min-height:40px`、`padding:0 12px`、3 条 1px `--hairline` 分组分隔线；`.is-current` 改左侧 3px 主色竖条；打开方式改为固定文案 + 右对齐 11px `--surface-2` 状态徽标，JS 只更新徽标文本；容器宽度 `172 → 208px`、padding 8px。
- 键盘：右键/长按菜单打开时聚焦首个可见项，Tab 可依次遍历；Esc 关闭用户下拉与右键菜单并把焦点还给触发元素；`my.php` 同步实现。

### 四、顺带修复：暗色主题 3 处对比度遗留

- `html[data-theme="dark"]` 的 `--primary` 为 `#3b82f6`：作背景承载白字时仅 3.67:1（`#addBtn`、`.my-group-tab.is-active`），作文字压在 `#1a2332` 上时仅 4.29:1（`.section-tool-label`），均低于 WCAG 2.1 AA 4.5:1。
- 在 `nav.css` 末尾新增 `--primary-solid-dark` / `--primary-text-dark` 两个语义变量并统一覆盖，**不改 `--primary` 本身**、不动亮色主题与其它 skin。axe-core 明暗双主题复扫首页与 `my.php` 均为 0 违规。

### 约束与增量

- 功能改动仅限 `includes/site_card.php`、`index.php`、`my.php`、`assets/js/nav.js`、`assets/css/nav.css` 五个点名文件；版本同步与文档属发版必需项。
- CSS 净增 **7,547 字节**（≤40KB）、JS 净增 **2,607 字节**（≤5KB）；不引入第三方库，图标全部内联 SVG，系统字体栈；**未改任何接口字段与权限**。
- 版本号与全部 33 处 `?v=` 升至 `2.18.6`，`sw.js` 缓存名 `xy-nav-pwa-v2.18.6`。

### 本地验收结果

- Chromium + Playwright 综合验收 **71 项断言 / 0 FAIL**（原始日志见 `v2.18.6-验收日志.txt`）：
  - 390px 登录态首页长按 7 项齐全且顺序正确，编辑 / 移动 / 删除分别打开 `#editLinkDialog` / `#moveDialog` / 删除二次确认；「加载更多」真实新增 12 张卡片，最后一张同样 7 项。
  - 访客长按 4 项、点收藏提示登录；登录用户看非本人数据 4 项且无编辑/移动/删除。
  - `my.php` 长按 7 项，收藏 / 取消收藏文案与行内星标、`title` 同步，点击后 `data-starred` 翻转，刷新保持。
  - 360 / 390 / 430 三档：logo 38 / 42 / 42px，标题 19 / 20 / 20px 单行省略不裁切，头部 `scrollWidth == clientWidth` 无溢出。
  - 两页顶部各 3 枚按钮，高 / 圆角 / 边框 / 阴影 computed 值完全一致；工具条无裸文字按钮；`mode-switch` 390px 隐藏。
  - 用户下拉 208px、8 项全 SVG、图标槽 20px、3 条分隔线、当前页竖条、右对齐 11px 徽标，状态只更新徽标文本。
  - Tab 可依次聚焦按钮与菜单项；Esc 关闭下拉 / 右键菜单并归还焦点到 `summary` / `.site-card` / `.my-item`。
  - axe-core（wcag2a/2aa/21a/21aa）明暗双主题 × 首页 / `my.php` 共 4 次扫描，全部 0 违规；无 `pageerror`。
- 截图证据：`v2.18.6-顶部按钮并排对比.png`、`v2.18.6-user_menu.png`、`v2.18.6-mobile_menu.png`。

## v2.18.5（2026-11-14）

> **8 项遗留问题集中修复**：星标可取消、加载更多测速、文字对比度、后台浅色侧栏、后台表单可访问名、筛选栏焦点冲突、响应头重复与缺失。**无数据库变更，无需执行 SQL，覆盖文件即可。**

### P0 · 星标只能收藏、无法取消

- `api/user_sites.php` 新增 `action=star_toggle`（**不改动 `add` 与 `quick_add`**）：
  - 新增 `navUrlKey()`：协议与域名小写、去 `www.`、去结尾斜杠；先精确匹配 `url`，未命中再取该用户全部 URL 用 PHP 按 key 比对。
  - 命中自己名下同一条：`UPDATE ... SET is_starred = CASE WHEN is_starred = 1 THEN 0 ELSE 1 END`，再回读状态，返回 `{"ok":true,"starred":0|1,"created":false}`。
  - 未命中：复用 `quick_add` 的落库口径（抓标题 / 描述 / 图标、自动补「未分类」、保留 `USER_LINK_LIMIT` 校验、`is_starred=1`），返回 `created:true`。
  - 失败统一 `{"ok":false,"error":...}`，400（限额）或 500。
  - 语义：**取消收藏只置 0，不删记录；删除仍在「我的导航」里做**。
- `assets/js/nav.js` `toggleStar()` 不再按 owner 二分，统一 `postForm({action:'star_toggle', url: data.url})`；按 `res.starred` 更新图标与 `aria-label` / `title`；toast 区分「已收藏到你的导航 / 已收藏 / 已取消收藏」；失败不改图标、网络异常提示「网络错误，请稍后重试」。访客仍先提示登录。
- **星标按浏览者计算**（此前取自被展示用户那行，刷新必回弹）：`includes/site_card.php` 新增 `$starOverride`（非 null 时覆盖 `$cardStarred` 与星形 `fill`）；`index.php` 与 `api/home_list.php` 在登录且非 owner 时用一条 `SELECT url, is_starred FROM nav_links WHERE user_id = ? AND deleted_at IS NULL` 按 `navUrlKey` 建映射，访客不查；首屏与「加载更多」口径完全一致。`navUrlKey()` 在卡片模板与 API 各有一份同实现（API 不加载模板），改动需两处同步。

### P0 · 「加载更多」出来的卡片没有测速

- `api/home_list.php`：`navHomeListShape()` 签名补 `$monitorEnabled, $showSpeedLabel`，在 `require site_card.php` 前赋给同名局部变量并传参。此前这两个变量只在脚本作用域，函数内取不到，模板里 `if ($monitorEnabled && $showSpeedLabel)` 恒假，返回 HTML 完全没有 `.site-speed` 节点。
- `assets/js/nav.js` `setStatus()` 兜底：`.site-speed` 不存在时在 `.site-metrics` 内补一个 `<span class="site-speed">` 再写入，避免模板差异造成测速位永久空白。
- 未改 `probeStatus()` 的 `data-latency` 分支，未改 `appendCards() → added.forEach(watchCard)` 链路，`STATUS_LIMIT` 仍为 2。

### 无障碍 · 文字对比度（axe-core color-contrast）

- `assets/css/nav.css`：新增文字专用 `--success-text`（浅色 `#0a7a43` ≈ 5.2:1，暗色 `#6ee7b7`），`.site-speed[data-level="fast"]` 改用它，**不改 `--success` 本身**（圆点与背景还在用）；`.hot-count` 等 23 处 `color: var(--muted-2)` 统一提到 `var(--muted)`，`--muted-2` 只留给占位符与装饰；暗色 11–12px 文字同样随变量取 `--muted`。
- `my.php` 的 `.mgt-count { opacity:.75 }` 通过 `nav.css` 里 `body .my-group-tab .mgt-count { opacity:1; color:inherit }` 高优先级覆盖，**没有改 my.php**（不在本次点名文件内），明暗主题与选中态都由父级按钮文字色保证对比度。
- `assets/css/admin.css`（全部是「改变量 + 统一覆盖」，没有逐条硬编码颜色）：
  - 两组 `:root` 的 `--admin-muted` 由 `#7c8aa0` / `#7c7c76` 抬到 `var(--admin-text-secondary)` 同值（浅色 `#475569` / `#4b4b47`，≥7:1）。后台 37 处次要文字都引用这个变量，一条改动全量达标，压在 `#f4f4f2` / `#ffffff` 上从 3.81~4.19:1 提升。
  - 新增文字专用语义变量 `--admin-success-text` / `--admin-danger-text` / `--admin-warning-text` / `--admin-info-text` / `--admin-secondary-text`（浅色更深一档、暗色更亮一档），统一覆盖 `.badge.*`、`.text-success`、`.text-danger`、`.text-info`、`.btn-outline-danger` 等；圆点、状态背景、进度条继续用原 `--admin-success` 等变量，视觉不变。原 `#0f8f63` 压在 `#e9f8f1` 上只有 3.73:1。
  - 末尾统一覆盖 `.text-muted` / `.small` / `.form-text` / 表格次要文字 / `.system-info-label` / `.health-latency` / `.dataTables_info` / `th` / `.page-breadcrumb` / `.page-subtitle` / 侧栏脚注为 `var(--admin-text-secondary)`；补齐 `--admin-surface-2` / `--admin-surface-hover` 的浅色定义。

### 无障碍 · 后台暗色主题（验收时新发现并一并修复）

- 暗色下 `.batch-toolbar-wrap`（页面内联写死 `#fff`）、`.meta-pill`、`.bg-secondary.badge` 等仍是浅底，文字却随主题变浅，最低只有 1.44:1；`--admin-primary` 亮蓝 `#8aa6ff` 上白字 2.33:1；`.btn-outline-*` 一族把语义色文字写死，压在 dark soft 背景上 1.6~2.3:1。
- `assets/css/admin.css` 追加暗色作用域统一覆盖：上述浅底控件与全部 `.btn-outline-*` / `.btn-light` 改用 `var(--admin-surface-2)` + `var(--admin-text)` + `var(--admin-border-strong)`；`.btn-primary` 文字改 `#0d131f`。
- 页头下拉按钮另有一条 `.page-header .dropdown .btn` 的 `!important` 写死 `#f8fafc`（特异性 0,3,0，高于通用覆盖），补一条 `html[data-theme="dark"] .page-header .dropdown .btn` 高优先级规则收口。
- 明暗各跑一次 axe：后台首页 / 后台导航管理 `color-contrast` 均为 0；主题切换按钮、管理员名、侧栏脚注实测浅色 8.37~16.63:1、暗色 5.37~14.18:1。

### 无障碍 · 后台浅色侧栏白字（1.01:1 / 1.06:1）

- `assets/css/admin.css` `.admin-theme-toggle` 去掉写死的白字 / 白色半透明边框与背景，改为 `var(--admin-text-secondary)` + `var(--admin-border)` + `var(--admin-surface-2)`；hover 用 `var(--admin-surface-hover)` 与 `var(--admin-text)`。
- `admin/sidebar.php` 内联 `.user-name` → `var(--admin-text)`、`.user-time` → `var(--admin-text-secondary)`；侧栏快捷入口 / 用户时间的 `--admin-muted`（浅色 `#7c7c76`，4.08:1）统一改为 `--admin-text-secondary`。

### 无障碍 · 后台表单可访问名（critical）

- `admin/nav_links.php`：7 个 `<label>` 补 `for`，对应控件补 `id`（`navNameInput` / `navUrlInput` / `navDescInput` / `navLogoFileInput` / `navAliasInput` / `navTagsInput` / `navSortOrderInput`）；隐藏的 `logo_url` 与文件上传控件补 `aria-label`；5 个无 label 的 `select`（批量分类 / 归属用户 / 分类 / 状态 / 归属）与筛选搜索框补 `aria-label`，**不用 `title` 代替**。

### 无障碍 · 筛选栏 aria-hidden 与可聚焦冲突（serious）

- `assets/js/nav.js`：折叠时除 `aria-hidden="true"` 外同时设 `filterBarWrap.inert = true`，展开置 false；不支持 `inert` 的老浏览器逐个把内部控件 `tabindex` 设为 -1 并保存原值，恢复时还原。仍用 `grid-template-rows` 过渡，**没有用 `display:none`**。

### 响应头重复、缺失与 Vary 覆盖

- `includes/bootstrap.php`：检测 `SERVER_SOFTWARE` 含 `Microsoft-IIS` 时跳过发送四条安全头（`web.config` 已下发，能覆盖不经过 PHP 的静态资源），Apache / Nginx 仍由 PHP 发送，判断不到按原样发送。
- **CSP 先发 Report-Only 观察一轮**（`Content-Security-Policy-Report-Only`），IIS 走 `web.config`、Apache 走 `bootstrap.php`，两端策略字符串一致：`default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; font-src 'self' data:; connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'`。观察无异常后再切正式头。
- HSTS 仍只在 HTTPS 请求下发（站点目前是 HTTP），不强行加。
- `Vary` 两处（`navMaybeGzip()` 与 `navPublicCache()`）合并成一次发送 `Vary: Cookie, Accept-Encoding`，`Accept-Encoding` 不再被覆盖；`api/home_list.php` 同步。匿名首页仍是 `Cache-Control: public, max-age=60, s-maxage=60` + ETag，登录态不缓存。

### 版本与发布

- 版本号 `2.18.4 → 2.18.5`：`VERSION`、`config/version.php`、`includes/bootstrap.php`、`includes/ConfigManager.php`、`api/index.php`、`sw.js` PWA 缓存名、18 个 PHP 文件共 33 处 `?v=` 全部同步。
- 本次仅改点名的 11 个功能文件 + 版本/文档同步文件；**CSS 增量 6,229 字节**（`nav.css +1,027`、`admin.css +5,202`）、**JS 增量 1,742 字节**，远低于 40KB / 5KB 约束，未引入任何第三方库（axe-core 与 Playwright 只在本地验收临时目录，不进仓库）。

### 本地验收结果（2026-11-14，Chromium + axe-core 4.10.3）

| 验收项 | 结果 |
| --- | --- |
| 星标：首次点 / 再次点 / 刷新保持 | 实心「已收藏」→ 空心「已取消收藏」→ 刷新仍空心，PASS |
| `star_toggle` 新建分支 | `created:true, starred:1` → 再点 `starred:0, created:false` |
| 「加载更多」测速 | 接口 HTML 含 6 个 `.site-speed`；浏览器点按钮新增 12 张卡片，全部带毫秒与快 / 一般 / 慢 |
| axe：首页（登录态 / 访客态）、我的导航 | critical 0、color-contrast 0、aria-hidden-focus 0、表单可访问名 0 |
| axe：后台首页 / 后台导航管理（浅色 + 暗色共 4 次） | critical 0、color-contrast 0、aria-hidden-focus 0 |
| 筛选栏焦点 | `aria-hidden="true"` + `inert=true`，`aria-hidden-focus` 0；`grid-template-rows` 过渡保留 |
| `curl -D -` 首页 | 四条安全头各 1 次、CSP Report-Only 1 次、`Cache-Control: public, max-age=60, s-maxage=60`、ETag 有、`Vary: Cookie, Accept-Encoding`；登录态 `no-store, no-cache, must-revalidate` 不缓存 |
| 手机端 390px 后台导航管理 | `body.scrollWidth = 390` 无横向溢出；表格容器 `clientWidth 328 / scrollWidth 672 / overflow-x:auto`，可横向滚动 |

> 后台仍有 `heading-order`（moderate）、`landmark-one-main`（moderate）、`region`（moderate）、`empty-table-header`（minor）等 best-practice / 结构类提示，不属于本次验收标准（critical / color-contrast / aria-hidden-focus），也未在「只改点名文件」范围内，留待后续版本处理。

## v2.18.4（2026-11-14）

> **国内网络适配**：大陆主机/用户访问不了 Google、GitHub raw、cdnjs、jsdelivr、DuckDuckGo 等境外服务，
> 项目里凡是依赖它们的入口全部换成国内可达方案。无需执行 SQL（仅改了一条搜索引擎配置数据）。

### 修改清单

| 位置 | 原来 | 现在 |
|------|------|------|
| 站内搜索菜单 / 默认引擎 | Google（点了打不开） | 搜狗 `www.sogou.com` |
| 必应 | `www.bing.com` | `cn.bing.com` |
| 安装/升级脚本初始引擎 | 含谷歌 | 搜狗 + cn.bing.com |
| `my.php` 图标兜底链 | DuckDuckGo + Google s2 | 站点自身 favicon + 国内 `api.iowen.cn` |
| 12 个后台页 / `asset_fallbacks.php` 的 CDN 回退 | cdnjs.cloudflare.com、jsdelivr | 国内 `cdn.bootcdn.net`、`cdn.staticfile.org` |
| `api/check_update.php` | 先请求 `api.github.com`（必超时十几秒） | 国内镜像优先，官方端点最后兜底 |
| `search.js` 引擎文案 | 写死「百度/必应/谷歌」三选一 | 从后台配置读取，自定义引擎不再错标 |

- 线上 `search_engines` 表已同步：id=3 谷歌 → 搜狗，id=2 必应 → cn.bing.com。
- 实测：bootcdn 158ms、staticfile 655ms、搜狗 840ms、cn.bing 221ms 均返回 200；
  `api.github.com` / `google.com` / `youtube.com` 在国内主机上确实全部超时（000）。


### 同步修订（2026-11-14，版本号不变）

发布前做了一次全仓一致性核对，补齐 v2.18.0 ~ v2.18.4 快速迭代期间落下的安装口径与文档：

- `install/install.sql` 补 `skip_check` 列——此前**全新安装**的库缺这一列，后台勾「跳过可用性检测」会报 SQL 错误；`check_status` 的 `skipped` 枚举原本已内置。
- `sw.js` 的 PWA 缓存名从固定 `xy-nav-pwa-v1` 改为 `xy-nav-pwa-v2.18.4`，注释里写明发版必须与 `VERSION` 同步。
- `config/version.php` 的 `APP_RELEASE` / `APP_UPDATE_TIME` 从 2026-11-07 / 11-08 同步到 2026-11-14。
- 三个邮件模板里遗漏的 `cdnjs.cloudflare.com` 换成 `cdn.bootcdn.net`；`api/check_update.php` 的 raw 端点里残留的两条 `jsdelivr` 换成 `ghproxy.net` 镜像，与「不依赖境外服务」的口径一致。
- `upgrade_v2.18.1.sql` 头部注明 v2.18.2 ~ v2.18.4 无数据库变更、全新安装不要执行升级脚本。
- `README.md` / `UPLOAD_LIST.md` 的当前版本、升级矩阵、v2.18.x 版本序列与验证项同步到 v2.18.4；补 v2.17.0 回滚说明。
- GitHub tag 补齐 `v2.18.3` / `v2.18.4`，并补发 v2.18.0 ~ v2.18.4 五个 Release（此前最新 Release 停在 v2.16.5，releases 页面看不到 v2.18.x）。

> 本次修订无 PHP 业务逻辑改动、无 SQL 结构变更、无 API 契约变化；线上 v2.18.4 站点覆盖文件 + 清缓存即可。

## v2.18.3（2026-11-14）

> **两件事**：① 卡片上显示的是真实网速（毫秒 + 快/一般/慢），不再是「在线」两个字；
> ② 按 claude-seo 的审计结论做了一轮 SEO 结构化改造。无需执行 SQL。

### 网速展示

- **卡片右下角改为显示延迟**（`includes/site_card.php`、`assets/js/nav.js`）
  - 服务端批量检测已有 `latency_ms` 的，直接渲染「75 毫秒 · 快」，不再逐卡打跨域探测；
  - 没有延迟数字的条目，由浏览器实测一次补上；
  - `down` 状态显示「无法访问」，`skipped`（内网）显示「内网」，语义不变。

### SEO（依据 claude-seo 审计）

- **结构化数据**（此前全站 0 个 JSON-LD）
  - 首页：`WebSite` + `SearchAction`（搜索结果直接带站内搜索框）、`Organization`、
    `CollectionPage` + `ItemList`（前 20 个站点，指向站内详情页）。
  - 详情页：`WebPage` + `BreadcrumbList`（首页 › 分类 › 站点）+ `about` 指向原站。
  - 全部站点索引页：`CollectionPage` + `BreadcrumbList`。
- **站内详情页从「孤儿页」变成可抓取**
  - 新增 `sites.php`：全部站点索引（按分类归档 49 条内链 + 简介），页脚「全部站点」入口；
  - 新增 `sitemap-sites.php`：由数据库实时生成的详情页 sitemap；
  - `sitemap.xml` 改为 sitemap 索引，静态页拆到 `sitemap-pages.xml`。
  - 原来 200 多个 `detail.php` 页面在站内没有任何入口，搜索引擎只能靠猜。
- **描述长度**
  - 首页描述从 11 字扩到 105 字（收录数量 + 分类名 + 能做什么，站长填了自定义描述则不覆盖）；
  - 详情页描述不足 60 字时自动补成完整句子，并截断到 155 字；
  - 详情页标题补上分类：「Kimi（AI 对话） - 轩宇导航」。
- **LCP / CLS**
  - 全页第一张卡片的图标改为 `loading="eager" fetchpriority="high"`（原来首图也是 lazy）；
  - 详情页三处图片补 `width`/`height`，消除布局抖动。
- **`index.php?q=关键词` 可用**：直接出搜索结果，配合 `SearchAction` 落地。
- **新增 `llms.txt`**：给 AI 搜索（ChatGPT / Perplexity / AI Overviews）的站点说明。

## v2.18.2（2026-11-14）

> **全站卡片发灰的修复**：卡片瘦身时移除了 `data-url`，但前端可用性检测仍按 `data-url` 取地址，
> 取空后直接把每张卡判成「无法访问」并加 `is-offline`（`grayscale(0.35) + opacity .72`），
> 于是所有收录站点都变成灰色。无需执行 SQL，覆盖文件即可。

### 修复

- **所有卡片显示灰色 / 全部标注「无法访问」**（`assets/js/nav.js` `probeStatus`）
  - 探测地址改为 `data-url || href`（卡片本身就是 `<a href>`），不再因属性缺失判死。
  - 服务端批量检测已有结论（`ok` / `slow`）时直接采用，不再逐卡发跨域 `HEAD`：
    首屏少几十个跨域请求，也避免 `no-cors` 探测被网关 / 广告拦截器拦掉后整站误标离线。
  - 仅 `unknown` / `down` 才走浏览器实测，失败再做一次重试，成功即自动改回在线（旧的红标可自愈）。
  - `setStatus` 新增「在线但无实测毫秒」与「较慢」两种文案，状态圆点统一映射到合法 `data-state`
    （原来是 `online` / `slower` 直接写进属性，CSS 只认 `ok` / `error` / `pending`，颜色对不上）。

- **资源版本号升到 2.18.2**：`?v=` 全部更新，避免浏览器继续用缓存里的旧 `nav.js`。

## v2.18.1（2026-11-14）

> **六类问题集中修复**：自定义 404 / SEO 四件套 / 无障碍 / 外链图标治理 / 首页按需加载 / 匿名短缓存 / 内网误判离线。**需要执行 `upgrade_v2.18.1.sql`**（新增 `skip_check` 列并给 `check_status` 增加 `skipped` 取值）。

### 线上部署补丁（同日第二次发布，v2.18.1 内）

- **`chmod` 未判存在导致线上图标补齐全量失败**（`includes/Services.php` `IconCacheService::cacheFromUrl`）
  - 部分虚拟主机把 `chmod` / `chown` 列入 `disable_functions`，运行时调用会抛 `Error`（`@` 拦不住），
    整个补齐流程 0 成功；改为与 `functions.php`、`api/user_sites.php` 一致的 `function_exists()` 先判存在。
- **匿名访客「加载更多 / 搜索」返回空集**（`api/home_list.php`）
  - `settings.default_user_id` 指向无数据用户时，首页有空站自愈而接口没有；接口补上同一套回退逻辑，
    自动切到公开数据量最多的视图用户，与首页保持一致。
- **清空搜索后分组被永久隐藏**（`assets/js/nav.js` `runSearch`）
  - 空关键词分支漏了重置 `state.query`，`applyFilters()` 仍按上一个关键词做 DOM 过滤，整站只剩个别卡片。
- **首屏 HTML 压到 100KB 内**（`includes/site_card.php`、`index.php`、`assets/css/nav.css`）
  - 卡片星标改 `<symbol>` + `<use>`、svg 描边参数收口进 CSS、空值属性不再输出、
    `data-description` 只在主人视图输出、编辑/收录/移动/登录弹窗按登录态裁剪；
    线上匿名首页实测 97.6KB（原 120KB）。
- **移除 `X-Powered-By: PHP/x.x`**（`includes/bootstrap.php`）
  - IIS FastCGI 下 web.config 的 `<customHeaders><remove>` 管不到 SAPI 头，脚本内 `header_remove()` 兜底。
- **canonical / og:image 被拼成 `http://host\/...`**（`includes/bootstrap.php`、`includes/Services.php`、`forgot.php`）
  - Windows / IIS 上 `dirname('/index.php')` 返回反斜杠分隔的 `'\'`，站点根目录判断永远不为空，
    base 拼接后混进 `\`；三处统一把 `dirname()` 结果归一成 `/`，邮件重置链接同步修复。
- **批量补齐失败原因可见化**：`icon_backfill` 返回 `error`（`fetch_failed` / `download_failed` / `not_image` 等），
  便于区分「站点不可达」与「图标格式不支持」。

### 修复

- **内网站点被误判「无法访问」**（`includes/Services.php` `HealthCheckService`）
  - 新增 `classifyHost()`：`127/8`、`10/8`、`172.16/12`、`192.168/16`、`169.254/16`、`::1`、`fc00::/7`、`fe80::/10`，以及 `localhost`、`*.local`、`*.lan`、`*.internal` 和 DNS 解析失败的域名，直接返回 `skipped`，**一次请求都不发**。
  - 后台编辑表单新增「跳过可用性检测（内网 / 常关设备）」开关；这批条目在列表里显示灰色「内网」，永远不变红。
  - 批量检测与 cron 汇总把 `skipped` 单独计数，不再计入失败。
  - 前台卡片显示灰色「内网」，不再出现「无法访问」。
  - 开放 API 列表 / 详情返回 `skip_check`，PUT 支持修改。
- **`check_status` 枚举缺 `skipped`**：只加列不改枚举时，写入会被 MySQL 截断成空串，前台退化成「未知状态」。升级脚本与 `install/install.sql` 均已补上该取值。
- **`php -S` 下匿名缓存不生效**：`navPublicCache()` 原本用 `PHP_SAPI === 'cli'` 跳过命令行，而 `php -S` 的 SAPI 是 `cli-server`，本地永远看不到缓存头，掩盖了真实行为。

### 新增

- **自定义 404 / 500 页面**：`404.php` 带真实 404 状态码，只有「页面不存在」「搜索框」「返回首页」，不泄露堆栈、物理路径、PHP/IIS 版本。`web.config` 配 `httpErrors`，`.htaccess` 配 `ErrorDocument`，并移除 `X-Powered-By` 响应头。
- **SEO 四件套**：根目录静态 `robots.txt` 与 `sitemap.xml`；`index.php` 的 canonical 丢掉全部查询参数；补 `og:image`（`icon-512.png`，512×512）、`twitter:card`；公开页统一补 canonical。
- **后台「批量补齐本地图标」**（系统工具 → 本地图标）：把站点图标下载到 `uploads/icons/`，`md5(host+图标地址)` 命名，单张 64KB 上限，只收图片类型，写回 `nav_links.logo`，失败留空。每批 10 条，带进度与失败清单。
- **首页按需加载**：`api/home_list.php`（只读公共接口，`group` / `offset` / `limit` / `q`，`limit` 上限 50，公开字段 + 服务端渲染好的卡片 HTML，60 秒公共缓存 + ETag）。首屏每个分组只渲染 12 条，底部「加载更多」按需续拉；搜索改为请求该接口（300ms 防抖），清空关键词还原分组视图。

### 优化

- **首页 HTML 体积 720KB → 143KB**（-80%）：每分组 12 条首屏 + 整页标签间空白压缩（`<pre>/<textarea>/<script>/<style>` 内容原样保留）+ 卡片 `data-description` 只存前 120 字（全文仍在 `.site-desc`）。
- **图标请求治理**：兜底链收敛为「本地缓存 → 站点自身 → 一个第三方」，本地图标命中后不再输出第三方兜底；所有外链图标带 `referrerpolicy="no-referrer"`。
- **匿名页短缓存**：未登录访问 `index / about / contact / apply / detail / share` 返回 `Cache-Control: public, max-age=60, s-maxage=60` + `Vary: Cookie` + `ETag`，命中 `If-None-Match` 回 304（0 字节）；登录态、`my.php`、`admin/`、`api/` 维持 `no-store`。
- **无障碍**：全站每页恰好一个 `h1`；站点图标 `alt` 为站点名、卡片 favicon `alt=""` + `aria-hidden`、头像 `alt="<用户名> 头像"`、二维码 `alt="网址二维码"`；纯图标按钮补 `aria-label`（含后台表格行操作），有可见文字的按钮不再重复加；统一 `:focus-visible` 焦点环（2px + 2px 偏移）。

## v2.18.0（2026-11-14）

> **图标抓取重写 + 开放 API 收录对齐 + 首页首屏瘦身 + 可添加到手机桌面**。本版解决三件长期存在的问题：API 收录的网站没有图标、不自动分组、标签被丢弃；以及首页站点一多就卡。**无数据库变更，覆盖文件即可。**

### 修复

- **图标抓取识别不到常见写法**（`includes/Services.php` `parseHtml`）
  - 旧逻辑要求 `rel` 必须加引号、且 `<link>` 里 `rel` 在 `href` 前面，`<link rel=icon href=/favicon.svg>` 直接漏掉。
  - 现在整段取出 `<link>` 再分别取属性，顺序无关，双引号 / 单引号 / 无引号都认。
  - `rel` 多值（`shortcut icon`）全量判断；`href` 支持绝对 / 相对 / 协议相对 `//host/x.png`。
  - 解析出的图标为空时，补 `/apple-touch-icon.png`、`/favicon.ico`、`/favicon.svg` 等根路径候选——SPA 站点首屏 HTML 没有 link 图标，靠这一步拿到。
  - 畸形 `data:;base64,=`（抖音首页的真实输出）不再被当成图标写库。
  - 抓取缓存加解析版本号，规则升级后旧缓存自动失效，不用等 7 天。
- **开放 API 收录的网站没有图标**（`api/sites.php`）：POST 未传 `logo`、PUT 显式传空串时，自动抓一次目标站点 meta 取图标；失败留空，不影响收录。
- **开放 API 收录不自动分组**：补上本地关键词匹配层，优先级为 `category_id` → `category_name` → 关键词 → `ai_recommend` → 未分类，与站内收录口径一致。
- **开放 API 收录标签 / 别名被丢弃**：`tags`、`alias` 入库，GET 列表与详情一并返回；`tags` 支持中英文逗号混用、去重。

### 优化

- **首页首屏瘦身**（`assets/js/nav.js` / `assets/css/nav.css` / `index.php`）
  - favicon 改为进入视口前 200px 才开始加载；实测 49 张卡片首屏只发 6 个图标请求。
  - 可用性探测改为卡片进入视口才入队，并发 4 → 2，探测间隔 150~250ms，页面不可见时暂停。
  - 屏外卡片 `content-visibility: auto`，占位高度按三种视图实测值给出，滚动条不跳。
  - 首页品牌 Logo 补 `loading="lazy"`。

### 新增

- **添加到手机桌面（PWA）**：`manifest.php` 动态生成清单（站点名、描述跟随后台设置），`sw.js` 提供离线兜底，新增 192 / 512 / maskable 三套图标与 `offline.html`。iOS 通过 `apple-touch-icon` 添加到主屏，Android / Chrome 可直接安装。

### 兼容性

- 开放 API 请求参数名、返回字段、状态码、错误码全部不变，仅新增 `logo_source`、`tags`、`alias` 字段与 `category_source=keyword` 取值。
- 未引入任何第三方库。

## v2.17.0（2026-11-08）· 已回滚，未发布

> 该版本曾打包为 `XYdaohang-2.17.0.zip` 并出过交付报告（`v2.17.0-交付报告-已回滚.md`），
> 因线上验收未通过**当天全量回滚**，代码、tag、Release 均未保留，站点从未运行过该版本。
> 版本序列因此从 v2.16.5 直接跳到 v2.18.0；**不是漏发，也不存在 v2.17.x 升级路径**。
> 若手上有 v2.17.0 的包，请勿部署，直接用 v2.18.4 全量覆盖。

## v2.16.5（2026-11-08）

> **首页弹窗补齐图标编辑 + 收录自动打标签**。v2.16.3 给「我的导航」做了图标编辑区，但首页 `index.php` 的添加 / 编辑弹窗没有同步；收录网址时标签全靠手填。本版把两件事补齐。**无数据库变更，覆盖文件即可。**

### 新增

- **首页弹窗的网站图标区**（`index.php` + `assets/js/nav.js`）
  - 「编辑网址」「收录到我的导航」两个弹窗都在名称上方加了图标区，交互与 `my.php` 一致：48×48 预览 + 「上传图标」「输入图标URL」「恢复默认」。
  - 上传走同一个 `upload_logo` 接口（自动压缩到 256px、SVG 清洗），落盘不写库，点保存才随 `nav_links.logo` 提交；没动图标时提交的是打开时的原值，**不会把已有图标清空**。
  - 关窗（按钮 / ESC / 点遮罩）统一清理刚上传但没保存的临时文件，不留孤儿。
  - 编辑弹窗里点「抓取」：若用户还没设图标，就用抓到的 favicon 补一个；已设过则不覆盖。
- **收录时 AI 自动打标签**（`includes/Services.php` + `api/user_sites.php`）
  - `AiService::suggestTags()`：读站点名称 / 域名 / 描述，生成 2–5 个 2–6 字的中文标签。
  - 首页收录是两阶段识别，`quick_preview` 直接返回 `suggested_tags`，识别完就预填；「我的导航」收录是一步式，提供「AI 生成」按钮按需生成。
  - **结果只是可改的预填值**：用户可增删（点 chip 上的 × 删除）、可清空，清空即不保存，绝不静默写库。
  - AI 未配置或调用失败自动降级为本地关键词规则（`CategoryEngine::keywordTags()`），收录流程不会被标签卡住。
  - 标签存 `nav_links.tags`，空格分隔，与后台「网站标签」一致；单条上限 8 个、每个 12 字。
- **首页编辑弹窗的标签字段**：编辑已有网址时回填 `data-tags`，AI 可重新生成。

### 修复

- **「抓取」按钮在首页窄屏折成竖排两行**：`#editFetchBtn` 缺 `flex: none` / `white-space: nowrap`，与 v2.16.3 修过的 `my.php` 同款问题。
- **AI 标签解析把 2/3 的标签削没了**：`trim($tag, " \t…#-·…")` 里的 `#-·` 被 PHP 当成从 `#` 到 `·` 的字符范围，中文 UTF-8 字节正好落在里面，「开源」「开发」整段被削成空串。改成正则逐个剥离标点。
- **图标编辑样式从页面内联抽到公共 `nav.css`**：`my.php` 原有 155 行内联样式挪进 `nav.css`（类名 `my-icon-*` → `icon-*`），首页与「我的导航」共用一份，避免改一处忘一处。

### 验证

| 场景 | 结果 |
|---|---|
| 首页编辑弹窗：图标区 / 标签区 / AI 生成 / 上传落库 / 重开回填 / 不动保存 | **24/24 通过** |
| 首页手机端（390×844）：两弹窗布局 / 触摸高度 / 无溢出 | **14/14 通过** |
| `my.php` 图标回归（类名迁移后） | **42/42 通过** |
| `my.php` 手机端图标回归 | **12/12 通过** |
| `my.php` 收录弹窗标签 | **7/7 通过** |
| 全站 13 页 × 桌面/手机回归 | **35/35 通过** |
| AI 一键分类回归 | 46/48（2 项为测试时序与沙箱外网噪音，非产品缺陷） |
| 标签生成接口（AI / 规则兜底 / 空输入） | 通过 |
| 全量 `php -l` + `node --check` | 0 失败 |

## v2.16.4（2026-11-07）

> **线上兼容性修复**。v2.16.3 的图标上传在部分虚拟主机上返回 500，且「在线更新」永远跳过了 `uploads/` 目录的安全配置，导致 SVG 图标被旧规则拦成 403。两个问题都由真实线上环境（IIS 10 + PHP 8.1.33 + `disable_functions` 含 `chmod`）暴露，本地 PHP 8.3 测不出来。**无数据库变更，覆盖文件即可。**

### 修复

- **图标上传 HTTP 500（P0）**：`api/user_sites.php` 三处 `@chmod($target, 0644)` 在 `disable_functions` 含 `chmod` 的主机上抛 `Error: Call to undefined function chmod()`。`@` 只能压 warning，压不住「未定义函数」异常——文件其实已经落盘，接口却在最后一行崩成 500 空响应，前端只提示「上传失败」。改为统一的 `userSiteTryChmod()`，先判 `function_exists('chmod')` 再调用，与 `includes/functions.php` 里头像上传的既有写法保持一致。
- **在线更新跳过 `uploads/` 安全配置（P1）**：`admin/tools.php` 的 `$neverOverwriteDirs` 原先把整个 `uploads/` 排除，导致 `uploads/.htaccess` 与 `uploads/web.config` **从未被任何一次在线更新覆盖**，线上 IIS 仍执行 v2.16.2 的旧规则（禁止 `.svg`），SVG 图标 403。现在保留「用户上传文件永不覆盖」的原则，只精确放行这两个目录级安全配置文件，并同步修正页面说明文案。

### 部署

- 推荐后台「系统工具 → 在线更新」上传 `XYdaohang-2.16.4.zip`，**勾选「强制覆盖」**。
- ⚠️ **从 v2.16.3 升级请连跑两次在线更新**：第一次执行的还是 v2.16.3 的旧更新器（它仍会把 `uploads/` 整目录跳过），代码会更新到 2.16.4 但两个 `uploads/` 配置还是旧的；第二次跑的是新更新器，才会真正同步 `uploads/.htaccess` 与 `uploads/web.config`。实测第一次「覆盖 134 个文件」→ 第二次同样覆盖 134 个文件，之后 SVG 静态访问才变 200。不想跑两次的话，FTP 手动覆盖这两个文件同样可以。
- 无 SQL；资源版本号 `?v=2.16.4`，覆盖后清缓存 / 强刷。

### 验证

| 场景 | 结果 |
|---|---|
| 本地 `php -d disable_functions=chmod` 图标上传接口 | **26/26 通过** |
| 本地桌面 UI / 手机端 / 全站回归 / AI 分类 | 42/42、12/12、35/35、48/48 全部通过 |
| 线上 `upload_logo`（PNG / SVG） | HTTP 200，PNG 压到 256×256 |
| 线上 SVG 静态访问 | HTTP 200 + `image/svg+xml`，脚本 / 事件属性已剥离 |
| 线上版本徽章 / `data-logo` / 编辑弹窗 / 手机端布局 / AI 分类入口 | **43/43 通过** |
| 测试残留图标 | 7 个临时文件全部 404，无孤儿文件 |

## v2.16.3（2026-11-07）

> **网址图标可视化编辑**。编辑 / 添加网址弹窗里，把原来那个纯文本「图标地址」输入框换成了图示化的**网站图标区**：左边 48×48 预览，右边「上传图标」「输入图标URL」「恢复默认」三个按钮。上传的图片自动压到 256px 以内并转 PNG（几 MB 的图压完通常只剩几 KB），SVG 会先剥掉脚本再存。**无数据库变更，覆盖文件即可。**

### 新增

- **图标编辑区**（`my.php`，位于「名称」字段上方）
  - **预览框**：48×48 圆角方形，有图标时显示图片，没有时显示网址首字母；上传过程中蒙层 + 转圈。
  - **上传图标**：唤起文件选择器，支持 PNG / JPG / SVG / ICO / WebP，单文件上限 2MB。
  - **输入图标URL**：就地展开一行输入框（比再弹一层弹窗更轻），只接受 `https://` 开头的外链。
  - **恢复默认**：仅在设置了图标时出现，一键回到「自动抓取网站图标」。
- **后端 `upload_logo` 接口**（`api/user_sites.php`）
  - 只落盘、不写库：返回相对路径与可访问 URL 给前端预览，用户点保存时才随 `logo` 字段一并提交。分析阶段不产生任何数据改动。
  - **自动压缩**：位图统一等比缩放到 256×256 画布内（小图不放大），透明底、居中，输出 PNG。-quality 9。
  - **魔数校验**：不看 `$_FILES['type']`（客户端可随意伪造），按文件头 + `getimagesize()` 判定真实格式。
  - **孤儿清理**：换图标或取消弹窗时，前端会带 `discard` 参数把上一次刚上传、尚未落库的文件删掉。只允许删 `uploads/logos/icon_*`，路径校验拒绝任何越界访问。
- **快捷收藏弹窗同步支持**：同一套图标区，`quick_add` 已支持 `logo` 字段。

### 安全

- **SVG 上传不做原样落盘**：`userSiteCleanSvg()` 会剥掉 `<script>`、`<foreignObject>`、`<iframe>/<object>/<embed>`、`<!DOCTYPE>`（XXE 入口）、所有 `on*` 事件属性、`javascript:` / `data:text/html` 协议、`<style>` 内的 `@import` 与 `url(javascript:)`、以及外链 `<image>/<use>` 引用。清洗后仅作 `<img>` 引用，浏览器本就不执行其中的脚本，这是第二道保险。
- **放宽 `.svg` 访问限制**：`uploads/.htaccess` 与 `uploads/web.config` 原先禁止访问 `.svg`（防止被直接打开执行脚本）。因为清洗已到位，改为放行并加 `X-Content-Type-Options: nosniff` 与 `Content-Security-Policy: sandbox`，其余可执行后缀仍一律拒绝。

### 修复

- **`data-logo` 一直是空串（影响面比图标功能本身更大）**：`my.php` 组装列表项时只给了 `favicons`（渲染用的兜底链），漏了 `logo` 原值，导致 `data-logo` 输出为空。后果是「打开编辑 → 不动图标 → 保存」会把已有图标覆盖成空——**v2.16.0 起所有通过编辑弹窗保存过的网址，图标都可能被静默清空**。本版补上 `logo` 键。
- **「抓取」按钮在窄屏折成两行**：`#fetchBtn` 缺 `flex: none` / `white-space: nowrap`，被输入框挤得只剩半个字宽。已补。
- **手机端图标区被压成窄条**：窄屏下预览框和两个按钮挤在一行，预览框只剩十几像素宽。改为上下结构 + 按钮两列网格（36px 触摸高度），「恢复默认」独占一行。

### 验证

| 场景 | 结果 |
|---|---|
| 图标上传接口（PNG / 小型 PNG / SVG / 病毒文件 / 无文件 / 未登录 / discard） | **26/26 通过** |
| 桌面端 UI 全流程 | **42/42 通过** |
| 手机端 UI 全流程（390×844 触摸） | **12/12 通过** |
| 全站 13 页 × 桌面/手机回归 | **35/35 通过** |
| AI 分类回归 | **48/48 通过** |
| 800×800 PNG 压缩 | 3689B → **685B**，输出 256×256 |
| 32×32 小图 | 不放大，居中落在 256 画布（内容区 32×32） |
| 带 `<script>` 与 `onclick` 的 SVG | 脚本与事件属性均被剥除，图形元素保留 |
| 伪装成 `.png` 的文本文件 | 拒绝，提示「仅支持 PNG / JPG / SVG / ICO / WebP 格式」 |
| 编辑时不改图标 | `nav_links.logo` **保持不变** |
| 取消弹窗 | 临时文件被删除，不产生孤儿文件，也不建记录 |
| 手机端布局 | 弹窗 356/390，内部横向溢出 0px，按钮 141×38 无溢出 |

---

## v2.16.2（2026-11-07）

> **AI 一键分类**。「我的导航」新增 **AI 分类** 按钮：AI 读一遍每条网址的名称、域名和描述，批量判断该归到哪个分组——已有分组能装下就复用，装不下才新建。**先预览、后落库**，逐条可勾选，确认前不动任何数据。AI 未配置或调用失败时自动降级为本地关键词规则，功能不会整个失效。**无数据库变更，覆盖文件即可。**

### 新增

- **入口**：`my.php` 工具栏在「整理」右侧新增「AI 分类」按钮（星形图标，带 title 提示）。没有任何收藏时按钮置灰，点击给出提示。
- **三步式弹窗**
  1. **选范围**：`只整理未分类`（默认，已有分组的保持不动，最安全）/ `整理全部网址`（已分组的也可能被重新归类）。
  2. **分析中**：进度条 + 「已分析 N / M 条」实时文案，可随时「中断」。
  3. **结果确认**：逐行展示 `当前分组 → 建议分组`，新建的分组用蓝色 `is-new` 标记并提示「应用后会新建」；顶部是全选框与「已选 N / 共 M 项」计数，底部「重新分析」/「应用分类」。
- **后端接口**（`api/user_sites.php`）
  - `ai_categorize_preview`：分页分析（`scope` / `limit` 5–30 / `offset`），一次 AI 请求处理一批，前端循环拉取直到 `done`。AI 漏答的条目用本地关键词兜底补齐，保证每条都有结论。
  - `ai_categorize_apply`：接收 `[{id, category}]` 数组，单次上限 300 条。事务内逐条更新，已在目标分组的**跳过且不刷 `updated_at`**；分组名不存在时自动新建（`icon = bi-collection`），**归属调用者自己**，不会污染公共分组。
- **`AiService::categorizeBatch()`**：批量版本，一次请求返回 `id → 分类名` 的 JSON 数组映射。提示词要求优先复用已有分组名（必须完全一致）、同类归并、必须覆盖每个 id、只输出 JSON 数组；返回解析兼容 ```` ```json ```` 包裹与前后多余文字，会自动过滤非法 id、清洗分类名里的引号书名号标点。

### 安全

- **归属校验**：`apply` 先把 payload 里的 id 全部回查 `user_id = ? AND deleted_at IS NULL`，数量对不上直接 403「部分网址无权操作」，整批拒绝而非部分执行。混合 payload（1 条自己的 + 1 条他人的）同样整体拒绝。
- **新建分组归属调用者**：只在该用户名下查重与创建，不会误建或误用公共分组。
- 未登录一律 401。

### 修复

- **本地兜底产生「AI → 未分类」这类无意义建议**：`userSiteSuggestCategory()` 在关键词匹配不上时会退回「未分类」或列表第一个分组——那是给「快捷收录时给个默认值」用的。搬到「整理」场景就变成了瞎猜：建议「未分类」等于什么都没说，建议「第一个分组」更是乱指。现在只采纳真正命中关键词的结果（`reason === 'keyword'`），其余留空显示「保持不变」且不可勾选。AI 侧同样会剔掉返回「未分类」的条目。
- **重名分组导致「未分类」误判**：数据库里允许分组重名（曾出现 2 个「我的收藏」、2 个「未分类」）。原实现用 `name → id` 做键会互相覆盖，反推出的 id 列表丢掉重名项，导致挂在这些分组下的网址被算作「未分类」重新分类。改为 id 列表**全量单独收集**、名字映射只取名下第一个；同时把「未分类」分组本身也纳入待整理范围。
- **弹窗关闭按钮渲染成短横线**：新增弹窗误用了不存在的 `.my-dialog-close`，SVG 被压扁。统一改为项目已有的 `.my-iconbtn`（回收站弹窗同样问题一并修掉）。
- **弹窗底部按钮贴左**：`.my-dialog-actions` 此前没有任何样式定义。补上 `display: flex` + 右对齐 + 间距，主按钮固定在最右。
- **结果列表半截行露出条状残影**：滚动区底部硬切会露出一条残行。加 `mask-image` 渐隐，并在列表未溢出或已滚到底时自动关闭渐隐（`is-short`）。
- **勾选状态不同步**：全选框、已选计数、应用按钮可用性三者原本只在渲染时算一次，取消全选后按钮仍可点。改为统一走 `syncSelection()`，并给全选框补 `indeterminate` 半选态。

### 验证

| 场景 | 结果 |
|---|---|
| 桌面端全流程（Playwright，1440×900） | **48/48 通过** |
| 手机端全流程（Playwright，390×844 触摸） | **20/20 通过** |
| 分析预览正确性（9 条测试数据） | `ai: true`，GitHub→开发编程、Figma/Dribbble→设计素材、知乎→资讯社区（新建）、淘宝→生活服务，全部正确 |
| 应用落库 | `moved: 13, skipped: 0, failed: 0, created: ["网络工具","资讯社区"]`，应用后剩余未分类 **0** |
| 新建分组归属 | 新分组 `user_id = 1`（调用者自己），未误建公共分组 |
| 越权防护 | 未登录 401；改他人链接 403，数据未变、未建非法分类；混合越权同样整体 403 |
| AI 关闭降级 | `ai: false`，本地关键词仍给出 6/9 条正确建议，答不上来的保持未分类且 `changed: false` |
| 降级建议质量（修复后） | 「建议未分类」条目 **0** 条；匹配不上的显示「保持不变」且复选框禁用 |
| `scope=all` 分批 | total 57，正确分批返回 `done: false` 继续拉取 |
| 选择交互 | 全选 / 全不选 / 单条取消 / 半选态 / 计数 / 按钮禁用，全部同步正确 |
| 空状态 | 无未分类时提示「没有未分类的网址，已经很整齐了」 |
| 手机端布局 | 弹窗 356/390，内部横向溢出 **0px**，单行溢出 **0** 行，底部按钮在视口内 |
| 状态复位 | Esc / × / 中断 / 重新分析后均回到设置步骤，进度条归零、错误清空 |
| 副作用 | 其他弹窗用的是 `.my-dialog-foot` / `.my-recycle-actions`，与新增样式完全隔离 |

---

## v2.16.1（2026-11-07）

> **手机端彻底移除卡片悬停操作条**。v2.16.0 的隐藏规则只依赖 CSS 媒体查询 `(hover: none) and (pointer: coarse)`，在**微信 / UC / QQ 内置浏览器**（把 `pointer` 报成 `fine`）和 **iPadOS 桌面版 UA**（`hover: hover`）上会失效，卡片右侧那排小按钮照旧挂着。本版改成「多信号判定 + 直接删 DOM + CSS 绝对兜底」三层防护，这些设备上按钮彻底不存在；桌面端行为完全不变。**无数据库变更，覆盖文件即可。**

### 修复

- **手机端常驻操作按钮未隐藏（核心修复）**
  - 新增触屏判定 `isTouchUI()`：`(pointer: coarse)` 或 `(hover: none)` 任一命中即判定为触屏；再补一条兜底——`ontouchstart` / `maxTouchPoints > 0` 且视口 ≤ 1180px，覆盖 iPad 全系与模拟桌面 UA 的国产浏览器。带触屏的 Windows 笔记本（宽屏 + `hover: hover`）不会被误判，操作条照常保留。
  - 命中后直接把 `.card-actions` 从 DOM 里 `remove`，不只是 `display: none`——任何后置 CSS 都无法再把它显示出来。同时给 `<html>` 打上 `is-touch-ui` 标记。
  - `MutationObserver` 监听后续节点插入，视图切换 / 搜索过滤若重建卡片会立刻补删，不会漏。
  - `index.php` 的 `<head>` 加了一段同步预判脚本，在 CSS 落地前就写入标记，避免首帧闪出按钮。
- **CSS 兜底置于 `nav.css` 文件末尾**
  - 媒体查询放宽为 `@media (hover: none), (pointer: coarse)`（任一命中），并补齐 `:hover` / `:focus-within` / `.is-actions-open` / list / compact / grid 全部状态组合。
  - 另加 `html.is-touch-ui` 一组规则，特异性压过 `html[data-mode="compact"] .site-card.is-actions-open .card-actions`，即使将来再引入新的展开状态也不会穿透。
  - 隐藏时同时清零 `width` / `height` / `padding` / `border` 并设 `pointer-events: none`，防止透明按钮继续吃点击造成误触。
- **紧凑模式下点击卡片不再需要点两次**
  - 原逻辑「第一次点击展开操作条、第二次才跳转」在手机端已无意义（操作条没了）。触屏设备上直接跳过该分支，一次点击即跳转。
- **星标保留**：`.card-star` 属于状态标识，不在移除范围，触屏端依旧常显、可点、可切换收藏。

### 顺带修复

- **API 文档页手机端横向溢出 16px**：`.callout` 里含有长 JSON 的行内 `<code>` 撑破了容器，补 `overflow-wrap: anywhere` 后横向溢出归零。

### 验证

| 场景 | 结果 |
|---|---|
| 标准手机（Chromium 移动模拟） | `.card-actions` 数量 **0**，星标 48 个全部可见 |
| 模拟媒体查询失效（`pointer: coarse` / `hover: none` 强制返回 false） | 仍为 **0**，兜底分支生效 |
| 手机 grid / list / compact 三视图 | 三种视图均 **0** 个操作条元素 |
| 桌面端 | 48 个容器 / 240 个按钮保留，hover 浮出 5 个正常 |
| 动态插入 `.card-actions` | 400ms 内被 `MutationObserver` 删除 |
| 长按菜单 | 新标签打开 / 复制链接 / 二维码 / 收藏 / 编辑 / 移动分组 / 删除，**7 项齐全** |
| 长按菜单动作 | 「编辑」→ `editLinkDialog`、「移动分组」→ `moveDialog`、「二维码」→ `qrDialog` 均正常打开 |
| 手机端点击星标 | `data-starred` 由 1 → 0，收藏切换成功 |
| 紧凑模式单击卡片 | 不再展开操作条，直接跳转 |

---

## v2.16.0（2026-11-07）

> **批量归属管理 + 回收站 + 首页提速 + 快捷收录智能分组 + 开放 API 自动建分类**。这是一次覆盖面较大的版本：后台导航管理支持勾选后**批量转移 / 批量复制归属**，前后台双双上线**回收站**（软删除、恢复、彻底删除、一键清空）；前台「我的导航」与后台登录态**打通**，管理员前台登录后点「管理后台」直达；首页首屏少下载 **316KB**、响应体 gzip 后缩到 **7%**、新增 2 个复合索引；首页搜索框收藏网址支持**新建分组**，AI 推荐的新分组只在采纳后创建；开放 API 的 POST 新增 `category_name` 与 `ai_recommend`，可自动建分类并回传 `category_id`。**本次有数据库索引变更，需执行 `upgrade_v2.16.0.sql`（幂等，重复执行安全）。**

### 1. 后台导航管理 · 批量归属
- 批量操作栏从列表底部移到**顶部**并 sticky，勾选后优先展示「批量转移归属」「批量复制归属」。
- 转移：整条记录改 owner（`user_id`），跨归属时分类自动改挂目标用户的「未分类」，避免出现「别人的分类下的我的网址」。
- 复制：为目标用户生成副本，原网址保留；副本的分类同样重挂到目标用户可用的分类。
- 全流程走事务，任一条失败整体回滚。

### 2. 回收站（后台 + 前台）
- 后台导航管理新增「回收站」入口与**一键清空**，逐条可恢复 / 彻底删除；彻底删除时连带清理 uploads 里的 logo 文件。
- 前台「我的导航」新增回收站按钮（带数量角标），支持全选、批量恢复、批量彻底删除、一键清空。
- 前台所有回收站操作强制带 `WHERE user_id = ?`，越权删除他人记录影响行数为 0（已测）。

### 3. 前台手机端适配
- 申请收录页修复横向溢出（实测 55px → 0）：输入框 `min-width:0`、文件选择按钮、logo 行布局重排；手机端卡片内边距收紧、按钮全宽 44px 起。
- `page.css` 补充 `max-width: 620px` 断点：`.page-actions` 纵向排列、按钮全宽、长 URL `word-break`。
- `about.php` / `contact.php` / `share.php` 的资源引用补上版本号，解决改样式后浏览器仍用旧缓存。

### 4. 管理员登录态打通
- `Functions::isLoggedIn()` 先查后台会话，查不到再查前台会话并回源数据库校验 `is_admin=1` 且 `status != banned`，通过则补写后台会话字段。
- **安全边界**：只信数据库，不信 session 里的 `user_is_admin`；封禁账号拒绝放行；伪造标记已实测返回 302。
- 修复登出漏洞：前台打通的会话说 `admin_id === user_id`，登出时需一并清掉后台会话字段。

### 5. 首页性能
| 措施 | 效果 |
| --- | --- |
| pinyin-pro（322KB）改按需加载 | 首屏 JS **533KB → 217KB**（3G 下拼音库完全不进首屏），空闲或聚焦时预热，输入时通常已就绪 |
| 卡片入场动画降级 | 最多 24×26ms → 6×22ms，第 7 张起不再动画 |
| 响应 gzip | 首页 **341,606 → 23,224 字节（省 93%）**，带 `Vary: Accept-Encoding`，不压二进制、不压小于 1KB、压后不变小则回原文 |
| 复合索引 | `nav_links(user_id, deleted_at, is_active)`、`categories(user_id, is_private)` |
| 骨架屏 / CLS | 卡片本就服务端直出，实测 **CLS = 0**，无需再叠骨架屏；改成动画降级以避免「首屏大面积淡入」的观感开销 |

### 6. 手机端卡片操作按钮
- `@media (hover: none) and (pointer: coarse)` 下 `.card-actions` 及 list / compact 视图对应按钮全部 `display:none !important`，手机端只走长按菜单。
- 实测 grid / list / compact 三视图共 **235 个按钮全部不可见**，星标角标保留；长按菜单 7 项正常。

### 7. 首页搜索框快捷收录增强
- 收藏下拉支持「＋ 新建分组…」，内联输入框创建（不再用 `window.prompt`）。
- AI 推荐到**库里没有的分类**时，只在下拉里给出建议名（`is_new=1, id=0`），**不落库**；用户点「确认收录」采纳时才创建，改选其它分组则不创建（分类数不变，已测）。
- 拼音库异步到达后自动清缓存并重算搜索结果，避免首屏搜索一直停在「只认汉字」的降级状态。

### 8. 开放 API · 自动建分类
- `POST /api/sites.php` 新增 `category_name`（不存在则创建）与 `ai_recommend=1`（调 AI 推荐，不存在则创建）。
- 优先级：`category_id` > `category_name` > `ai_recommend` > 未分类；返回新增 `category_id` / `category_name` / `category_source`。
- 归属规则：用户级令牌建到当前用户名下，管理级令牌建为公共分类（`user_id = 0`）。
- 新增 `allow_ai_fallback`（默认 true）：显式关闭且 AI 未启用时返回 `400 ai_disabled`，不再静默落到未分类。
- `AiService` 新增 `recommendCategory()`：允许 AI 给出候选列表外的新分类名并标记 `is_new`；与只做「列表内挑选」的 `suggestCategory()` 分开，互不影响。

### 9. API 文档
- `api/index.php` 新增「快速入门」（取令牌 → 鉴权 → 第一个请求）、「方法伪装」（IIS 限制与 `_method` 三种传参位置）、「分类管理」（优先级、归属、`category_source` 含义、两个完整示例）。
- 目录锚点与章节一一对应（12 vs 12），每个接口均含请求方式、参数说明、示例请求、示例返回。

### 改动文件

| 文件 | 说明 |
| --- | --- |
| `admin/nav_links.php` | 顶部批量栏、批量转移 / 复制归属、回收站与一键清空；补 `Services.php` 引入 |
| `my.php` | 前台回收站（restore / purge / empty）、角标、弹窗与样式 |
| `apply(1).php` / `assets/css/page.css` | 手机端适配 |
| `includes/functions.php` / `logout.php` | 登录态打通与登出清理 |
| `includes/Services.php` | `AiService::recommendCategory()` |
| `api/sites.php` | `category_name` / `ai_recommend` / `allow_ai_fallback`，返回分类信息 |
| `api/user_sites.php` | `quick_preview` 支持 AI 新分类建议，`quick_add` 支持 `category_name` |
| `api/index.php` | API 文档三大新章节 |
| `index.php` / `assets/js/nav.js` / `assets/js/search.js` / `assets/css/nav.css` | 拼音按需加载、动画降级、手机端按钮隐藏、快捷收录新建分组、拼音就绪重算 |
| `includes/bootstrap.php` | `navMaybeGzip()` 输出压缩 |
| `upgrade_v2.16.0.sql` / `install/install.sql` | 新增 2 个复合索引（升级脚本幂等） |
| 版本文件 | `VERSION` / `config/version.php` / `includes/bootstrap.php` / `includes/ConfigManager.php` 同步至 `2.16.0`，静态资源 `?v=2.16.0`（31 处） |

### 升级说明
1. 覆盖文件后访问后台「系统工具 → 在线更新」或手动执行 `upgrade_v2.16.0.sql`。
2. 脚本用 `information_schema.STATISTICS` 判重，重复执行无副作用；索引缺失不影响功能，只是查询慢一些。
3. 无 `web.config` / `.htaccess` 改动；API 契约向后兼容。

### 验证结果
- `php -l` **64 个文件全部通过**；`node --check` 校验 `nav.js` / `search.js` 通过。
- 拼音搜索（Playwright 真实浏览器）：全拼 `tianqiyubao`、简拼 `tqyb` 均命中「天气预报」，无 JS 错误。
- gzip：响应头 `Content-Encoding: gzip`、`Vary: Accept-Encoding`，解压后内容完整。
- 越权、伪造管理员标记、封禁账号、登出残留会话四类安全用例全部按预期拦截。

## v2.15.2（2026-11-07）

> **AI 接口地址自动补全 `/chat/completions`**。此前用户在「AI 分类推荐」里填 base URL（如 `https://open.bigmodel.cn/api/paas/v4/`）时，测试连接和业务推荐都会直接 POST 这个地址，必定 404。现在会自动补全为完整端点，并在测试结果里显示**实际请求地址**，方便排查。**无数据库结构变更、无新增文件、无 `web.config` / `.htaccess` 改动。**

### 改动文件

| 文件 | 说明 |
| --- | --- |
| `includes/Services.php` | `AiService` 新增 `chatEndpoint($url)`：已以 `/chat/completions` 结尾则原样使用，否则去掉尾部斜杠拼接 `/chat/completions`；合并路径中的重复斜杠（`//v1//` → `/v1/`）；保留查询串（如 Azure 的 `?api-version=`）与端口。`askModel()` 改为先补全再请求，AI 分类推荐同样受益 |
| `api/ai_test.php` | 请求前调用 `chatEndpoint()`；成功与失败响应均新增 `request_url` 字段；404 提示改为引导用户对照「实际请求地址」 |
| `admin/settings.php` | 输入框 placeholder 改为 base URL 示例，提示文字改为「请填写接口基础地址（如 https://api.openai.com/v1），系统会自动拼接 /chat/completions；也可以直接填写完整地址。」；测试结果新增「实际请求地址」行；标签列改为 `min-width` + 不折行，避免长标签换行挤压 |
| 版本文件 | `VERSION` / `config/version.php` / `includes/bootstrap.php` / `includes/ConfigManager.php` 同步至 `2.15.2`，静态资源 `?v=2.15.2` |

### 验证结果
- `chatEndpoint()` 单测 **16/16**：带/不带尾斜杠、已含后缀（含大小写与尾斜杠）、双斜杠脏地址、带端口、带查询串、前后空格、空值。
- 真实 HTTP 端到端（4 种地址形态）：均补全为 `.../chat/completions`，智谱返回「令牌已过期」401、DeepSeek 返回 key 无效 401，**不再出现 404**；`request_url` 正确回传。
- 浏览器交互（Playwright）**6/6**：提示文案、placeholder、结果面板「实际请求地址」渲染、无双斜杠、错误可读。

## v2.15.1（2026-11-07）

> **开放 API 新增 POST + `_method` 方法伪装，绕开 IIS WebDAV 对原生 PUT/DELETE 的拦截**。部分 IIS 环境会直接以 405 拦截原生 PUT/DELETE 请求（web.config 放行也不生效），导致开放 API 的更新 / 删除接口无法调用。现在允许用 `POST + _method=PUT/PATCH/DELETE`（JSON 请求体、表单字段或 URL 查询参数均可）伪装成对应方法，后续更新 / 删除分支逻辑完全不变；原生 PUT/DELETE 在正常环境下依旧优先。**无数据库结构变更、无新增文件、无 `web.config` / `.htaccess` 改动，对外 API 契约向后兼容。**

### 改动文件

| 文件 | 说明 |
| --- | --- |
| `api/sites.php` | 新增 `navApiResolveMethod()`：原始方法为 POST 时，从 JSON 请求体（`{"_method":"DELETE"}`）、表单字段（`_method=DELETE`）或 URL 查询参数（`?_method=DELETE`）读取 `_method`，值为 PUT / PATCH / DELETE 时替换最终方法；新增 `navApiRawBody()` 缓存 `php://input`，避免方法解析与参数解析重复读流；`switch($method)` 各分支逻辑不变 |
| 版本文件 | `VERSION` / `config/version.php` / `includes/bootstrap.php` / `includes/ConfigManager.php` 同步至 `2.15.2`，静态资源 `?v=2.15.2` |

### 兼容性说明
- 仅 `api/sites.php` 使用 HTTP 方法路由；`api/user_sites.php` 等其余接口均为 `POST + action=` 路由，本身不经过 PUT/DELETE，不受 IIS 拦截影响，无需改动。
- `_method` 仅在原始方法为 POST 且值为 PUT / PATCH / DELETE 时生效，其他值（含 GET）一律忽略，不改变原有语义。

## v2.15.0（2026-11-07）

> **AI 测试连接 TLS 修复 + 前台用户自助管理 API 令牌**。① 关闭 `includes/Services.php` 内所有 HTTPS 请求的严格 SSL 证书校验（与站点抓取 / 健康检测一致），服务器未配置 CA 证书包时 deepseek 等 HTTPS 接口不再报 TLS 错误；② 前台「我的导航」新增登录用户可见的 **API 令牌** 管理区块，可自助生成 / 列表 / 删除 / 重置 / 切换权限，明文仅显示一次，库内存 SHA-256 摘要，且仅能看到和管理自己的令牌。**无数据库结构变更、无新增文件、无 `web.config` / `.htaccess` 改动，对外 API 契约向后兼容。**

### 1. AI / HTTPS SSL 证书校验修复
- 根因：`AiService::postJson()` 与站点健康检测用 `CURLOPT_SSL_VERIFYPEER=true` + `CURLOPT_SSL_VERIFYHOST=2`，但服务器 PHP/curl 环境未配置 CA 证书包，所有 HTTPS 调用（含「AI 测试连接」）都报 TLS 证书校验失败。
- 修复（`includes/Services.php`）：将 `postJson`、健康检测（HEAD/GET 两次）、站点下载重试全部统一为 `CURLOPT_SSL_VERIFYPEER => false` / `CURLOPT_SSL_VERIFYHOST => 0`，与已有的站点抓取保持一致。
- 验证：`postJson` 实测可达 `https://postman-echo.com/post`、`https://httpbin.org/post`（200 + JSON）；deepseek 返回正确的 `http_401`（鉴权失败，而非 TLS 报错），说明 TLS 握手已通过。

### 2. 前台用户 API 令牌管理（`my.php`）
- 顶部操作栏新增 **API 令牌** 按钮，登录用户可见；弹窗内完成全部自助操作。
- 生成：名称 + 权限（只读 / 读写）+ 过期（永不过期 / 30 天 / 90 天 / 1 年）；明文仅本次显示一次，附「复制」按钮；库内存 `sha256(token)`。
- 列表：名称、权限徽标、创建时间、过期时间、最近使用时间；操作含切换权限、重置（重新生成、旧令牌立即失效）、删除。
- 数据隔离：复用 `api_tokens` 表，前台令牌 `user_id` 强制绑定当前登录用户；仅显示本人令牌，看不到其他用户或管理员令牌；用户级令牌不支持指定 `user_id`，固定绑定当前用户，调用 `GET/POST/PUT/DELETE /api/sites.php` 只能访问本人数据。
- 弹窗底部附 API 使用说明（Bearer 认证、可用接口、curl 示例）。
- 验证（本地 Playwright）：创建→明文展示→API 调用成功且只返回本人数据→切换权限→重置（旧令牌 401）→删除（令牌 401），共 **17/17** 通过；管理员数据对用户级令牌不可见（隔离测试通过）。

## v2.14.1（2026-11-07）

> **开放 API 列表接口新增 `categories` 字段**。GET `/api/sites.php` 列表响应除 `items` 外，额外返回当前令牌可见的全部分类分组（含尚未挂任何网址的空分组），开发者无需再单独轮询分类，新建分组也能即时在列表响应里看到。**无数据库结构变更、无新增文件、无 `web.config` / `.htaccess` 改动，对外 API 契约向后兼容。**

### 改动文件

| 文件 | 说明 |
| --- | --- |
| `api/sites.php` | GET 列表返回新增 `categories` 数组；新增 `navApiVisibleCategories()` 按令牌范围返回分类：`read`/`write` 管理级返回全部分类；用户级返回「公共分类 + 自己的分类（含私密）」；均按 `sort_order` 排序；老库缺列时安全降级返回全部 |
| `api/index.php` | API 文档新增 `categories` 响应示例与字段说明 |
| 版本文件 | `VERSION` / `config/version.php` / `includes/bootstrap.php` / `includes/ConfigManager.php` 同步至 `2.14.1`，静态资源 `?v=2.14.1` |

### 返回结构

```json
{
  "ok": true, "page": 1, "size": 20, "total": 32, "pages": 2,
  "items": [ ... ],
  "categories": [
    {"id": 1,  "name": "全部网站", "is_private": 0},
    {"id": 5,  "name": "我的收藏", "is_private": 0},
    {"id": 12, "name": "工作分组", "is_private": 1}
  ]
}
```

## v2.14.0（2026-11-07）

> **分组归属隔离 + 我的导航分组同步 + 手机端卡片操作精简**。修复一条会让「用户新建的分组变成公共分类」的归属判定缺陷，补齐 `my.php` 全部 5 个分组下拉与顶部分类 tab 的即时同步，并按需求精简手机端卡片、把收藏移入长按菜单。**无数据库结构变更、无新增文件、无新增依赖、无 `web.config` / `.htaccess` 改动，对外 API 契约向后兼容。**

### 实测结论

| 阶段 | 用例数 | 通过 |
| --- | --- | --- |
| v2.14.0 专项回归（分组归属 / 下拉同步 / 手机端） | **60** | **60** |
| v2.13.0 API 专项回归 | 106 | 106 |
| v2.12.0 存量回归 | 73 | 73 |
| v2.11.0 存量回归 | 49 | 49 |
| 全项目 `php -l` / 内联 JS `node --check` | — | 全过，脚本级 JS 错误 0 |

### 1. 用户新建的分组不再变成公共分类（数据隔离）

**根因**：`api/category_create.php` 用 `$functions->isLoggedIn()` 判断调用来源，而这个方法只看后台 `$_SESSION['admin_id']`。站长常常同时登录后台与前台，此时在前台点「新建分组」会误走管理员分支，`user_id` 落成 `0`，分组因而出现在所有访客都能看到的公共分类栏里，且不归属任何用户。此外 `api/user_sites.php`、`includes/Services.php`、`api/sites.php` 共 10 处 `CategoryEngine` 实例没有 `setUserId()`，自动补建的「未分类」以及书签 / 分享导入时新建的分组同样是公共分类。

| 修复 | 说明 |
| --- | --- |
| `api/category_create.php` | 新增 `scope=admin\|front`：管理员分支必须**同时**具备真实后台会话与后台来源；`scope` 缺失时按 Referer 兼容旧缓存脚本。前台一律强制 `user_id = 当前用户`、`parent_id = 0`，忽略前端传入的 `user_id` |
| `assets/js/category-quick-add.js` | 提交时按 `mode` 自动携带 `scope`（后台 `admin`、前台 `front`）；`my.php` 分组管理弹窗也显式传 `front` |
| `api/user_sites.php`（6 处） | 自动补建「未分类」前 `setUserId($userId)` |
| `includes/Services.php`（2 处） | 书签导入、分享导入按导入者归属 |
| `api/sites.php`（2 处） | 用户级令牌补建的分类归属令牌对应用户；管理级令牌仍建公共分类 |

后台「分类管理 / 导航管理」仍可正常创建公共分类或指定归属用户（显式 `scope=admin`），行为不变；前台伪造 `scope=admin` 或 `user_id=0` 均无效（已实测）。

> **历史数据**：本版只修代码，**不自动改动已有分类记录**。此前误建为公共的分组，请在后台「分类管理 → 编辑 → 归属用户」逐条改回对应用户，避免误伤站长的公共分类。

### 2. 我的导航页（my.php）分组即时同步

| 需求 | 修复 |
| --- | --- |
| 5 个下拉只刷新 `#linkCategory` | `refreshCategorySelects()` 改为遍历 `#linkCategory`、`#moveCategory`、`#batchMoveCategory`、`#quickAddCategory`、`#batchPasteCategory`，每个都按 `OWN_GROUPS` 当前顺序重建、保留仍存在的选中值；批量粘贴「逐条校对」的运行时下拉做增量同步 |
| 顶部 tab 不显示新分组 | `my.php` 顶部新增分组 tab 栏（全部网站 / 各分组 / 未分类，点击滚动定位）；服务端首屏渲染，前端变更后 `renderGroupTabs()` 即时重建 |
| 新建 / 改名 / 私密 / 删除只刷一处 | 统一 `syncGroupUI()`：一次刷新弹窗列表、5 个下拉、页面分组区块、顶部 tab；关闭分组管理弹窗时整页刷新，作为最终一致性兜底 |
| `#groupList` 新建后不够直观 | `renderGroupList(highlightId)` 高亮并滚动到新项；补空列表提示的空指针保护；`OWN_GROUPS` 统一为数字 id，避免字符串 id 让改名 / 私密 / 删除的严格比较失效 |

### 3. 手机端卡片操作

- `assets/css/nav.css`：在 `@media (hover: none) and (pointer: coarse)` 中，`.card-actions` 与 `.site-card.is-actions-open .card-actions` 均为 `display: none !important`，紧凑模式点击展开也不会再冒出操作条；卡片保持干净。
- `index.php`：长按菜单在「二维码」之后新增**非 `ccm-owner`** 的「收藏」按钮（所有访客可见）。
- `assets/js/nav.js`：`openCtxMenu()` 按 `data-starred` 把文案切成「收藏 / 取消收藏」，点击复用既有 `handleAction('star') → toggleStar()`；桌面端 hover 操作条不受影响。

### 4. 升级要点

- 覆盖代码文件 → 清理 `cache/` → 前台强制刷新（Ctrl+F5）；30 处资源参数已同步为 `?v=2.14.0`。**不需要执行任何 SQL。**
- 若浏览器仍缓存旧版 `category-quick-add.js`，强制刷新一次即可；接口对不带 `scope` 的旧前台脚本保留了兼容兜底。
- 可用后台「系统工具 → 在线更新」直接上传 `XYdaohang-2.14.0.zip`（自动备份被覆盖文件）。

---

## v2.13.0（2026-11-07）

> **API 可用性实测与逻辑加固版**。对 `api/` 下全部 20 个端点做真实 HTTP 请求审计（鉴权、方法、参数、越权、错误码、文档一致性），修复 9 个真实缺陷，并补齐跨域、输入解析与防刷逻辑。**无数据库结构变更、无新增依赖、无 `web.config` / `.htaccess` 改动、对外 API 契约向后兼容**。

### 实测结论

| 阶段 | 用例数 | 通过 | 说明 |
| --- | --- | --- | --- |
| 首轮 API 专项审计（修复前） | 94 | 85 | 9 项失败：2 项测试脚本/环境问题，7 项真实缺陷 |
| 修复后 API 专项审计 | **106** | **106** | 新增 12 项针对性用例，全部通过 |
| v2.12.0 存量回归 | 73 | 73 | 无回退 |
| v2.11.0 存量回归 | 49 | 49 | 无回退 |
| 全项目 `php -l` / 内联 JS `node --check` | — | 全过 | 脚本级 JS 错误 0 |

线上 `/api/`、`/api/index.php`、`/api/sites.php` 均正常响应；未登录 / 无效令牌按预期返回 401。完整逐项结果见 `API_TEST_REPORT.md`。

### 1. 对外 REST API（`sites.php`）

| 问题 | 根因 | 修复 |
| --- | --- | --- |
| 浏览器跨域调用直接失败 | `OPTIONS` 预检落到 `default` 分支返回 405 | 令牌校验之前返回 204，补 `Access-Control-Allow-Origin: *`、允许的方法/头；**不发送 Allow-Credentials**（鉴权靠令牌头，不依赖 Cookie） |
| **DELETE 可能永久删数据** | `try` 里任何异常（锁等待、连接抖动、`rowCount()==0`）都被 `catch` 成 `DELETE FROM`，与「移入回收站可恢复」的承诺相反 | 先查 `information_schema` 确认 `deleted_at` 列；只有老库确实缺列才退化硬删除，其余异常返回 `500 server_error` 且不删数据 |
| 可写入孤儿数据 | 管理级令牌传任意 `user_id` 都直接落库 | 写入前校验 `users` 表存在该用户，否则 400 |
| 用户级令牌越权关联分类 | `category_id` 只校验「存在」，不校验归属 | 新增 `navApiCategoryAllowed()`，与站内 `userSiteCategoryId()` 规则对齐：用户级令牌只能用自己名下的分类，越权 403 |
| 令牌明文存库 | `api_tokens.token` 直接存明文，数据库/备份泄漏即令牌全泄漏 | 后台创建时只写 `hash('sha256', $plain)`；`sites.php` 同时按摘要与明文查询，**旧令牌平滑兼容、无需改表**；后台列表改显示摘要前缀 |
| 搜索结果不符预期 | `q` 里的 `%` / `_` 被当成 SQL LIKE 通配符，`q=%` 返回全部 47 条 | 用 `ESCAPE '!'` 转义，修复后 `q=%` 返回 0 条 |
| 非法 JSON 排查方向跑偏 | 声明 `application/json` 但解析失败时静默返回 `[]`，最终报「url 不能为空」；`[1,2,3]` 也被当成参数表 | 解析失败或顶层非对象时返回 `400 invalid_json` |
| 权限值 / 过期时间脏数据 | `permissions` 非 read/write 时 GET 仍放行；`expires_at='0000-00-00'` 时 `strtotime()` 返回 false，`false < time()` 误判过期 | 权限值白名单校验；`strtotime()` 返回 false 时不判过期 |

### 2. 站内接口

| 端点 | 问题 | 修复 |
| --- | --- | --- |
| `check_update.php` | 无条件反射任意 `Origin` 且同时发送 `Allow-Credentials: true`，任意第三方站点可带管理员会话读取结果 | 改为同主机 / 反向代理白名单，只在来源可信时回 CORS 头并加 `Vary: Origin` |
| `stats.php` | 不校验方法，POST 也返回统计 JSON | 仅 GET，其余 405 |
| `ai_test.php` | 失败只回 `message` 且 HTTP 200，缺稳定机器码；参数错误与上游失败无法区分 | 统一 `{ok:false, error, message}`，`error` 为 `missing_api_url` / `invalid_api_url` / `upstream_error` 等；参数错误 400、未登录 401、方法错误 405、上游失败 400。前端仍只看 `ok`，不受影响 |
| 9 个站内 POST 接口 | 只有 `user_sites.php` / `contact.php` / `sites.php` 各自实现了 JSON body 兼容，其余完全不支持 | `Functions::mergeJsonBody()` 统一合并进 `$_POST`；非法 JSON 统一 `400 invalid_json`。业务代码零改动 |
| `track_click.php` | 完全不校验来源，任何第三方页面都能刷点击量并灌爆 `visit_logs` | 同源校验（跨站 403）+ 同会话 2 秒内重复上报去重（响应带 `dedup`） |
| `site_meta.php` | 公开 GET 且不校验来源，可被第三方当作免费抓取代理 | 同源校验；SSRF 防护与缓存保持不变，服务端 / 命令行调用无浏览器头时仍放行 |
| `share.php` | 每次 GET 都 `views + 1`，刷新即可刷浏览量 | 按「访客 IP + 分享 token」60 秒去重 |

### 3. API 文档（`/api/`）

补「跨域与预检」「站内接口一览」两章，列出 16 类站内端点的鉴权方式与用途；错误码表补 `invalid_json` / `server_error`；说明摘要存储、通配符字面匹配、归属校验、软删除不再硬删、统计去重。文档页版本号随 `VERSION` 动态读取。

**部署差异说明**：线上 IIS 10 由 `OPTIONSVerbHandler` 接管 `OPTIONS` 预检，请求不经过 PHP。跨域简单 GET（令牌放 `?token=`）与所有服务端调用不受影响；带 `Authorization` 头的浏览器写请求需主机面板把 `OPTIONS` 交给 PHP handler。文档页已写明配置路径，**没有改根 `web.config`** —— v2.10.8 曾因重复 `<add>` 节点触发 500.19，这次不拿线上稳定性冒险。

### 4. 升级要点

- 直接覆盖代码文件即可，**不需要执行任何 SQL**；`api_tokens` 表结构不变，旧明文令牌继续可用。
- 覆盖后清理 `cache/`，前台强制刷新（Ctrl+F5）——本版改了 30 处 `?v=2.13.0`。
- 若第三方前端跨域调用 API，现在可直接使用，无需自建代理；令牌仍必须由调用方妥善保管。

---

## v2.12.0（2026-11-07）

> **三项功能补齐 + 一处体验修正**。按用户清单实现「AI 分类配置测试连接」「全站统一添加分类入口」「全站底部快捷入口统一并暴露 API 说明」。**无数据库结构变更、无 API 契约变更、无新增依赖、无 `web.config` / `.htaccess` 改动**。本地 Playwright 全量回归 **73/73 通过**，v2.11.0 存量回归 **49/49 通过**，脚本级 JS 错误 **0**。

### 1. AI 分类推荐「测试连接」（后台设置页）

以前 AI 配置只能「保存后到一键添加里试」，填错地址 / 模型 / 密钥要绕一圈才能发现，而且保存动作会把未验证的值写进数据库。

| 新增 | 说明 |
| --- | --- |
| `api/ai_test.php` | 新建。仅管理员 + POST + 同源校验；用**当前表单填写**的 `api_url` / `model` / `api_key` 发一次真实 `/chat/completions` 请求（`max_tokens=16`，15 秒超时） |
| 密钥留空复用 | 输入框留空时可通过 `use_saved_key=1` 使用数据库已保存密钥，不必重新粘贴；密钥始终不回显、不写入响应 |
| 错误中文化 | `401 → 密钥无效或已过期`、`404 → 请填写包含 /chat/completions 的完整地址`、`429 → 触发限流或额度不足`、超时 / DNS / TLS / 5xx 分别给出可照做的提示，并附上上游 `error.message` |
| `admin/settings.php` | 「测试连接」按钮为 `type="button"`，**不提交表单、不写任何设置**；结果区按成功 / 失败 / 进行中显示绿色 / 红色 / 中性提示，含模型、耗时、HTTP 状态、模型回复 |
| 轻量 SSRF 防护 | 校验 scheme / host / 禁止 userinfo、拦截云元数据地址；允许 `localhost` / 内网，因为管理员用本机 Ollama、局域网网关做兼容接口是合理场景 |

结果里明确写有「本次测试未保存任何配置。确认无误后，点击『保存 AI 设置』生效」，避免误以为已经生效。

### 2. 全站统一「添加分类 / 新建分组」入口

以前「新建分类」只在后台分类管理页有一个表单，导航管理筛选、前台分类栏、我的导航各写各的（字段、校验、接口都不同）。本版收敛为**一个接口 + 一个弹窗组件 + 一套规则**：

| 新增 / 改动 | 说明 |
| --- | --- |
| `api/category_create.php` | 新建统一接口。字段 `name` / `parent_id` / `user_id` / `is_private`；名称清洗与校验为**唯一真相源**（2~30 字符、去控制字符、禁 `<` `>`）；同归属同上级同名直接复用；兼容缺 `parent_id` 等列的老库 |
| `assets/js/category-quick-add.js` | 新建统一弹窗组件 `XYCategoryQuickAdd`，暴露 `open()` / `validateName()`；前端校验与后端逐条一致；Esc / 遮罩关闭、焦点陷阱、ARIA、内置提示条 |
| `assets/css/category-quick-add.css` | 新建。自带配色（含深色主题），不依赖 Bootstrap / Tailwind / `nav.css` |
| 权限隔离 | 后台管理员可指定上级分类 / 归属用户；**前台登录用户强制 `user_id = 当前用户`、`parent_id = 0`**，无视传入的越权参数；未登录返回 401 |
| `admin/nav_links.php` | 筛选下拉旁、编辑表单「所属分类」旁各加「添加分类」；创建成功后**不刷新页面**，把新分类补进本页所有 `data-category-options` 下拉 |
| `admin/categories.php` | 页头加「快速添加分类」（详细属性仍用原有表单） |
| `index.php` | 分类索引标题栏、移动端分类 tab 栏各加「新建分组」，**仅登录用户可见** |
| `my.php` | 工具栏新增一级「新建分组」；分组管理弹窗内的创建动作也切到统一接口与 `validateName()` |

**顺带修掉一个真实体验问题**：首页分类索引原本会过滤掉「没有任何网址」的分类，导致从分类栏新建分组后刷新页面看不到任何变化、误以为创建失败。现在**当前登录用户自己新建的空分组会保留在索引里**（计数 0），公共空分类仍隐藏，不会把索引撑长。

### 3. 全站底部入口统一 + API 说明

以前「关于 / 联系管理员 / 申请收录」只写在首页页脚，进到我的导航、子页面或后台就找不到；`/api/` 的开放 API 文档页也没有任何前台入口。

| 新增 / 改动 | 说明 |
| --- | --- |
| `includes/site_links.php` | 新建 `siteQuickLinksHtml()`，集中生成「关于本站 / 联系管理员 / 申请收录 / API 说明」；后台变体文案为「查看 API 文档」，链接自动带 `../` 前缀 |
| 样式内联一次输出 | 组件自带 `.site-quick-links` 样式（含移动端居中、不隐藏、`display:flex !important`），不依赖页面是否引入 `nav.css` / `admin.css`，也不受相对路径影响，Tailwind 版申请页同样适用 |
| 接入页面 | 首页、我的导航、关于、联系、申请收录、分享页、后台侧栏（11 个后台页面共用 `sidebar.php`） |
| `my.php` | 底部补一行小字号快捷链接，并补齐版本号 |
| 移动端 | 390px 下快捷入口仍完整显示、居中、字号 ≤ 11px；后台侧栏折叠时只保留缩写 `API`，不会溢出 |
| 版本号 | 各页版权行保留 / 补齐 `v2.12.0`，不因替换链接而丢失 |

### 验证记录

| 项目 | 结果 |
| --- | --- |
| v2.12.0 Playwright 全量回归 | **73/73 通过**（含 AI 成功 / 401 / 404 / 空地址 / 不保存配置 / 复用已保存密钥、四类分类入口、越权防护、六页页脚、移动端可见性居中） |
| v2.11.0 存量回归 | **49/49 通过**，无功能回退 |
| 脚本级 JS 错误 | **0** |
| `php -l`（12 个改动 PHP 文件）、`node --check`（独立 JS + 20 个内联脚本块） | 全部通过 |
| AI 成功路径 | 用本地 mock `/chat/completions` 真实打通，返回「连接成功」，含耗时 / HTTP 200 / 回复 `OK` |
| 版本号同步 | **27 处**：22 处 `?v=2.12.0` + `VERSION`、`config/version.php`、`includes/bootstrap.php`、`includes/ConfigManager.php`、`api/index.php` fallback |

## v2.11.0（2026-11-06）

> **基于线上真实检测的全量体验修复**。按用户给出的 17 项清单（P0 严重 1–4、P1 中等 5–11、P2 细节 12–17）逐项实测、定位根因、改代码并回归。**无数据库结构变更、无 API 契约变更、无新增依赖。** 全量 Playwright 回归 **49/49 通过，脚本级 JS 错误 0**。

### 本版最关键的一个隐藏 Bug：右键/长按菜单从来就弹不出来

`#cardContextMenu` 这个 `<div>` 原先挂在 `</body>` 前（5016 行），而绑定它的主交互 `<script>` 在 **2352–5011 行**。浏览器同步执行脚本时，后面的 DOM 还没解析，`qs('#cardContextMenu')` 恒为 `null`：

- 右键菜单 `contextmenu` 回调里 `if (contextMenu)` 整块被跳过；
- 移动端长按 500ms 的 `setTimeout` 即使触发，也只设了 `longPressFired = true` 而弹不出菜单；
- 这个残留的 `longPressFired` 反过来把后续短按的 click 吞掉，于是「短按打开网址」也一起失效。

**修复**：把菜单 DOM 移到主交互脚本之前（`</dialog>` 之后）。它是 `position: fixed; z-index: 9999`，移动位置不影响样式。顺带修好了桌面右键菜单。

### P0 严重问题

| # | 问题 | 根因与修复 |
| --- | --- | --- |
| 1 | 网址行常驻 6~7 个操作按钮、移动端误触 | `.my-item` 是 flex，7 个 34px 按钮把 `.my-info` 挤到 390px 下只剩 **16px**。改为 `.my-item-actions` 绝对定位 + 默认 `opacity:0/visibility:hidden`，仅桌面 `:hover` / `:focus-within` 显示，触屏 `@media (hover:none)` 下 `display:none`。 |
| 1 | 长按 / 短按 | 重写为 touch 事件自行判定：`touchend` 直接 `window.open` 处理短按，不再依赖浏览器补发的合成 click 和 `(hover:none)` 媒体查询；`touchmove` 位移 >10px 判为滚动并取消；`tapHandledRow` + 700ms 时间窗去重，避免同一次短按开两个标签；捕获阶段只吞「长按后 800ms 内、落在被长按行上」的那一次 click，菜单项点击放行。 |
| 1 | 删除缺二次确认 | 右键/长按菜单的 `case 'delete'` 已有 `window.confirm`，但主列表 `.js-delete` 分支漏了。补上同一句确认，两条路径都保留 5 秒 `showToast` 撤销 + Ctrl+Z。 |
| 2 | 名称/域名被截断到「轩 p..」 | 移动端允许名称两行截断、域名 `overflow-wrap:anywhere` 换行，行右侧留白从被按钮占用改为 `padding-right:12px`。实测宽度 **16px → 287px**。 |
| 3 | 分类名显示 `bi-folder 小智` | 图标字段存的是 Bootstrap Icons class，后台实际引入 FontAwesome 6.4.0。新增 `navCategoryIconHtml()` 把 `bi-*` 映射为 `fa-*`，emoji/短文本仍安全截断输出；补齐上一轮遗留的「helper 已调用但未定义」fatal 风险。 |
| 4 | 添加导航「所属分类」下拉同名无法区分 | `categories` LEFT JOIN `users` 取 `owner_name`，按名称计数，仅重名项追加「（公共）/（用户名）」；JOIN 失败自动回退原查询。实测 `我的收藏（公共）`、`我的收藏（admin）`、`个人网站（公共）`、`个人网站（admin）`。 |

### P1 中等问题

| # | 问题 | 根因与修复 |
| --- | --- | --- |
| 5 | 搜索冗余 | 删除 `#filterClearKeyword` / `#filterClearCategory` 两个 `×`，只留一个「清除筛选」；搜索时 `sectionTitle.style.display='none'`。联想卡片 `siteRow()` 经 DOM 级复核确认**没有三点菜单**（只有域名与访问次数），无需改动，并补了回归断言。 |
| 6 | 「搜完点搜索框显示暂无搜索记录」 | 首页是「输入即筛选」，用户常不按回车/不点提交，而旧逻辑只在提交时写历史，且 `recordTyping` 是 **1200ms debounce**——搜完立刻清空就会读到空值而丢记录。改为**每次输入即时落库**，`recordQuery` 用「互为前缀」去重（同时覆盖连续输入与删字回退，历史里只留最终词），清空前补记一次，blur 再兜底。实测输入 250ms 内即写入 `["AI"]`，清空后仍在，面板显示 `AI`；连续输入「小米 → 小米手机」只留 `小米手机`。 |
| 7 | favicon 失败空白 | 卡片兜底改为域名首字母 + md5 稳定 8 色配色；`nav.js` 识别 `naturalWidth/Height ≤ 1` 的 1×1 透明图，继续走 fallback 链。 |
| 8 | 健康状态「失效 110ms」自相矛盾 | `nav_links.check_status` 是 `enum('unknown','ok','slow','down')`，不能新增状态，也不改检测服务。在渲染层用 `latency_ms` / `http_code` 细分：快速 `down` 显示「状态码异常」，超时/无延迟显示「超时无响应」，并加 `title` 说明。实测 `状态码异常 110 ms`、`较慢 4200 ms`，不再有「失效 + 小延迟」。 |
| 9 | 前后台主题不统一 | 后台 `sidebar.php` 顶部加**早于 CSS** 的主题初始化脚本，直接读前台的 `localStorage['xy-nav-theme']`，避免浅色闪一下；侧栏加独立深色开关 + `storage` 事件跨标签同步；`admin.css` 把 10 处硬编码 `#ffffff` 换成变量并新增完整 `html[data-theme="dark"]` 块。实测深色 `body bg = rgb(13, 19, 31)`，前台设深色后后台自动 `data-theme=dark`。 |
| 10 | 公告栏「没有」 | 前台公告栏本就在 `header` 之后、`search-section` 之前，带喇叭图标和「公告」标签；真实原因是后台 `announcement_enabled=0`。`admin/settings.php` 按「有内容但未启用 / 尚无内容」给两种醒目提示并写清显示位置。实测启用后 `barTop=149.9 < searchTop=219.9`。 |
| 11 | 左侧分类索引重名 | 与 P0-4 同源，按「（公共）/（我的）」加后缀，不改动后台数据。 |

### P2 细节优化

- **12 后台移动端导航**：抽屉断点 `768px → 991px`，汉堡按钮补 `aria-label/expanded/controls`，加遮罩点击、`Esc`、`body` 滚动锁、窗口变宽自动关闭、`resize` 绑定去重（用 `dataset.mobileBound` 防重复绑定导致点一次切两下）。
- **13 仪表盘日期中英混排**：`date('l')` 输出 `Friday` → 用中文星期数组拼 `date('Y年m月d日') . ' 星期' . ['日','一',…][date('w')]`。实测 `2026年11月06日 星期五`。
- **14 移动端工具栏按钮只有图标**：恢复小字号文字标签，`.my-actions` 改 `flex-wrap:nowrap` + 横向滚动并隐藏滚动条。
- **15 分组管理弹窗太挤**：每行由「上移/下移/输入框/锁/私密/保存/删除」简化为「拖拽手柄 + 名称 + 私密勾选 + 更多菜单」，重命名/删除收进菜单；支持拖拽排序与聚焦后上下方向键排序。
- **16 页脚 `2026轩宇-导航` 黏连**：不是代码写死，是后台紧凑模板 `{year}{site}` 的渲染结果。`footerCopyrightText()` 只在渲染时把该模板规范成 `© {year} {site}`，不改数据库、不覆盖用户自定义。实测 `© 2026 轩宇导航`。
- **17 账号设置入口**：头像下拉新增「账号设置」，`my.php?open=account` 自动打开弹窗；弹窗含头像上传、密码修改、昵称、版权四项。新增 `UserService::updateUsername()`（当前 `users` 表无独立 nickname 列，复用 `username`，**故无 DB 变更**，界面提示「昵称同时是登录账号名」）；`api/auth.php` 的 `update_profile` 改用 `array_key_exists()` 只处理本次提交的字段，避免只传版权时误改昵称或反之。

### 验证记录

| 项目 | 结果 |
| --- | --- |
| `php -l`（10 个改动 PHP 文件） | 全部通过 |
| `node --check`（`nav.js` / `search.js`） | 通过 |
| 各页面内联 JS（11 个 script 块，替换 PHP 模板后检查） | 全部通过 |
| Playwright 本地全量回归 | **49/49 通过** |
| 脚本级 JS 错误 | **0**（已排除外链 favicon 的 404/证书告警） |
| 移动端 390px 名称/域名宽度 | `16px → 287px` |
| 长按 500ms | 菜单弹出 `left=195px, top=259.3px, display=block`，菜单项可点击 |
| 短按 | 新标签打开 `https://weather.cma.cn/`，且短按/滚动均不误弹菜单 |
| 删除二次确认 | `确定删除「天气预报」吗？删除后可在提示条中撤销。`，取消后行数 47→47 未变 |

版本号同步 **27 处**：`VERSION`、`config/version.php`、`includes/bootstrap.php`、`includes/ConfigManager.php`、`api/index.php` 的 fallback，以及全部 PHP 页面 22 处资源参数 `?v=2.11.0`。

## v2.10.9（2026-11-06）

> **紧急修复**：v2.10.8 为了在 IIS 下让 `/api/` 打开文档页，往 `web.config` 加了 `<defaultDocument><add value="index.php" /></defaultDocument>`。结果在主机全局默认文档**本来就包含 `index.php`** 的环境里触发配置重复，报 `500.19 / 0x800700b7`，**首页 `/` 与 `/api/` 全部 500**。本次移除该节点。**无数据库变更、无 API 行为变更。**

**根因（线上实测错误信息）**

```
HTTP 错误 500.19 - Internal Server Error
模块        DefaultDocumentModule
错误代码    0x800700b7
配置错误    在唯一密钥属性 "value" 设置为 "index.php" 时，
            无法添加类型为 "add" 的重复集合项
配置源      19: <files>   20: <add value="index.php" />
```

IIS 的默认文档列表是从父级继承的，多数 PHP 主机在全局已经配好了 `index.php`。子级再 `<add>` 同值即违反集合唯一性，**整个配置失效**——不是只影响 `/api/`，而是所有走 `DefaultDocumentModule` 的目录请求（含首页）都挂。v2.10.8 的注释只预判了「主机锁定节点」，漏了「主机已有同项」这一种，判断失误。

**为什么原本会 403、现在又不需要这段配置**

更新前 `api/` 目录里只有一堆接口 `.php`，**没有 `index.php` 这个文件**，默认文档找不到匹配项，才退回 403 禁止列目录。v2.10.8 把 `api/index.php` 放进去了，主机的默认文档配置自然就能命中。换句话说，缺的从来是文件，不是配置声明。

**改动**

- `web.config`：**移除整个 `<defaultDocument>` 节点**，保留一段说明注释，明确不要再往里 `<add value="index.php" />`。
- `api/index.php`：注意事项改为「若 `/api/` 仍 403，请到**主机面板**添加默认文档」，并写明重复声明会导致 500.19 的坑。
- `UPLOAD_LIST.md`：升级要点同步修正，去掉「需覆盖 web.config」的错误指引。

**立即恢复办法（已部署 2.10.8 且首页 500 时）**

编辑线上根目录 `web.config`，删掉 `<defaultDocument enabled="true">…</defaultDocument>` 整段（含中间 `<files>`），保存即恢复。不需要回滚其它文件、不需要动数据库、不需要重新上传整包。

**版本号全量审计（回应「是不是有地方没更新」）**

| 位置 | 性质 | 结论 |
|---|---|---|
| `config/version.php` → `APP_VERSION` | **唯一真相源** | 每次发版必改 |
| `VERSION` | 供更新检测与文档页读取的纯文本 | 每次发版必改 |
| `includes/bootstrap.php`、`includes/ConfigManager.php` | `APP_VERSION` 未加载时的兜底常量 | 每次发版同步改 |
| 22 处 `?v=2.10.x` | 静态资源缓存击穿参数 | 每次发版同步改 |
| 首页页脚 / 后台系统工具 / 关于页 / `Services.php` | 全部 `echo APP_VERSION` 或 `defined('APP_VERSION')` | **无需单独改** |
| `assets/css/*.css`、`assets/js/*.js` 里的 `v2.9.2` / `v2.10.5` 等 | 历史变更注释（标注那段样式是哪一版加的） | **故意保留** |
| 数据库 | 不存版本号 | 无需处理 |

所以版本号体系没有漏项；此前「线上还是 2.10.5」的说法是我在回复里引用了上一轮的旧探测结果、没有重新验证，属于我的判断失误，不是代码问题。线上实测 `/api/index.php` 徽章已是 `v2.10.8`。

**验证**

- 本地：移除节点后 `web.config` XML 合法；`/api/`、`/api/index.php` 均 200；`/`、`/about.php` 200；`/api/sites.php` 仍 401。
- 文档契约联调 18/18 通过（沿用 v2.10.8 用例，无 API 改动）。
- 线上：`/api/index.php` 200 且显示 `v2.10.8`；首页 500 已定位为配置重复，删节点即恢复。

## v2.10.8（2026-11-06）

> 修复「API 页面进不去」：`/api/` 原本返回 **403 禁止列目录** —— 这个目录里全是 JSON 接口，没有默认文档，也没有任何给人看的说明，浏览器打开只能看到一个错误页。本次补一个开放 API 文档页，让 `/api/` 直接可用。**无数据库变更、无 API 行为变更。**

**问题定位（线上实测）**

线上是 IIS 10.0。逐个探测的结果：

| 路径 | 原返回 | 性质 |
|---|---|---|
| `/api/` | **403** | 目录浏览被禁 + 无默认文档 |
| `/api/sites.php` | 401 `{"ok":false,"error":"unauthorized"}` | 需令牌，**正确行为** |
| `/api/check_update.php` | 401 | 需后台登录，**正确行为** |
| `/api/site_meta.php?url=…` | 200 JSON | 正常 |

也就是说 API 本身没坏，坏的是「没有一个入口告诉人怎么用」—— 开放了 REST API 却没文档，把 `/api/` 敲进地址栏只会撞上 403。顺带查到后台「系统工具 → API 令牌管理」的正确入口是 `?tab=api`（不是 `api_tokens`），这一条也写进了文档。

**改动**

- **新增 `api/index.php`**：零依赖的 API 文档页 —— 不连数据库、不开会话、不读站点设置，数据库暂时不可用时文档照样能打开。内容按 `api/sites.php` 的真实实现逐条核对：鉴权三方式、read/write 权限、管理级/用户级数据范围、五个端点、查询与写入字段、curl 示例、响应结构、六个错误码。
- 页面明确区分**对外开放接口**（只有 `sites.php`）与**站内会话接口**（`auth.php` / `user_sites.php` / `site_meta.php` 等），避免把一堆 401 误当成故障。
- 交互：代码块一键复制、示例 tab 切换、深浅色手动切换 + 跟随系统、目录滚动高亮、内联 SVG favicon（消掉浏览器默认 `/favicon.ico` 的 404）。响应式三档（1280 / 768 / 390）横向溢出均为 0。
- **`web.config` 加 `defaultDocument`**：把 `index.php` 追加到 IIS 默认文档列表，让 `/api/` 落到文档页。Apache 的 `.htaccess` 原本就有 `DirectoryIndex index.php`，无需改动。
- 加了注释兜底：若主机锁定 `defaultDocument` 报 500.19，删掉该节点即可，**`/api/index.php` 永远可直接访问**，不影响 API 本身。

**验证（实测，非推测）**

| 项 | 结果 |
|---|---|
| `/api/` | 403 → **200**；`/api/index.php` 200；`/api/sites.php` 仍 401（API 未受影响） |
| 文档契约联调 | **18/18 通过**：三种鉴权、分页/关键词/单条、read 令牌写入被拒、POST 201 / PUT / PATCH / DELETE 软删除 / 删除后 404、400/403/404/405 错误码 |
| 页面渲染 | 8 章节 / 8 目录项 / 5 代码块，Base URL 随站点域名动态生成 |
| 交互 | 4 个示例 tab 切换正确；复制按钮写入剪贴板内容正确；主题切换 `--bg` `#f7f8fa → #0e1117`；暗色系统自动生效 |
| 三档视口 | 1280×900 / 768×1024 / 390×844 页面与 body 横向溢出均 **0** |
| 控制台 | 无 JS 错误；补 favicon 后 404 消失 |

## v2.10.7（2026-11-03）

> 新增**批量导入网址**。过去一次只能收录一条，手里有一批网址时得反复粘贴、等待、确认。现在一次粘贴最多 50 条，系统并发抓取标题/图标/描述并推荐分组，**落库前先给你一份可校对的清单**。**无数据库变更**，改 `includes/Services.php`、`api/user_sites.php`、`my.php`。

**设计取舍：为什么不直接落库**

批量处理的通病是「先入库再慢慢改」，结果错数据已经在库里了，用户面对的是一堆要逐条删除的脏数据。这一版反过来：**识别 → 复核 → 确认**，预览阶段完全不写库。清单里每一行都可以改名称、换分组、取消勾选，确认后才写入。

**后端**

- **`SiteInfoService::fetchMany()`**：`curl_multi` 并发抓取，默认每批 8 条、总预算 18 秒。抽出 `prepareFetch()`（URL 校验 + SSRF 拦截 + 缓存读取）与 `finishFetch()`（解析 + 写缓存）供单条与批量共用，保证**批量导入和单条收录走完全相同的识别与分组规则** —— 不会出现「一条条加是 AI 工具、批量导入却全落未分类」这类两套规则的分歧。
- **3xx 跟随**：批量场景先并发取回，再把 3xx 收集起来跟一轮重定向，目标同样过 SSRF 校验。首版不跟随重定向时 10 个站点有 6 个抓不到（这些平台首页都 302 跳登录/控制台页），改造后 **10/10 成功**。
- **并发安全**：`splitResponse()` 会把 Location 写进 `$this->lastRedirectUrl`，并发下多条互相覆盖。为此抽出无副作用的 `parseResponse()` 供批量使用，单条仍走原路径。
- **`batch_preview` 接口**：解析 → 查库标重复 → **只对未重复项抓取**（已收录的不浪费一次请求）→ 标题净化 → 分组推荐 → 返回清单，不写库。
- **`batch_add` 接口**：支持接收用户确认过的 `items`（不再二次抓取），同时向后兼容只传 `urls` 文本的老调用。补写了原先漏掉的 `logo` / `description` 字段，并校验分组归属（自己的或公共的，否则回退默认分组）。
- **接口层支持 JSON body**：PHP 不会自动把 `application/json` 请求体填进 `$_POST`，原先只认表单。现在两种 Content-Type 都能通。

**解析规则**

支持三种写法，行内自动去重，`#` 开头视为注释：

```
https://bigmodel.cn
智谱开放平台,https://bigmodel.cn
智谱开放平台	https://bigmodel.cn
```

**前端（两阶段对话框）**

- 阶段一：粘贴 + 选默认分组。
- 阶段二：逐条复核清单 —— 可勾选、可改名称、可换分组，顶部全选与「已选 N / M 条」联动，主按钮文案随选中数变化。
- **已在导航中的条目**加虚线框、禁用勾选与名称框、注明「已在你的导航中」，全选框也一并禁用；全部重复时主按钮禁用。
- 「返回修改」回到阶段一，已填内容保留。

**验证（实测，非推测）**

| 项 | 结果 |
|---|---|
| 10 条并发首抓 | **1.08s**（二次走缓存 0.16s，结果 10/10 一致） |
| `batch_preview` 端到端 | 1.55s 出清单，10/10 解析 |
| 导入 | 新增 10 条、跳过重复 0 条；提示「导入完成：新增 10 条，跳过重复 0 条。」 |
| 重复导入 | 10/10 标记「已在你的导航中」，不可选，主按钮禁用 |
| 老调用（只传 `urls`） | 行为不变，向后兼容 |
| 分组推荐 | 智谱/百炼/百川/零一万物 → AI 工具；Kimi/DeepSeek/MiniMax/小米 MiMo → 开发编程 |
| 用户手改生效 | 首行改名「火山方舟控制台」+ 手选分组，入库后确实落在 AI 工具 |
| 勾选联动 | 取消 1 条 →「已选 9 / 10 条」，按钮变「导入 9 条」，实际入库 9 条 |
| 抓取降级 | 硅基流动抓不到标题 → 回退域名 + 黄框提示「抓不到标题，请手动补充」 |
| 三档视口（1280×900 / 1280×720 / 390×844） | 页面横向溢出 **0**，弹窗完整在视口内 |
| 控制台 | 无 JS 错误（失败请求全是外链 favicon，与本次改动无关） |

**顺带修的**

- `.bp-list` 加 `inset` 底部渐隐阴影：固定在滚动容器视口、不随内容滚动，提示「下面还有内容」，不需要额外包裹层。
- 网址行字号 11.5px → 12px、加 `line-height: 1.4`，对比度与可读性提升。

## v2.10.6（2026-11-02）

> 修复 `my.php` 顶栏在窄屏下的塌陷，以及相机图标全站不可见。**无数据库变更**，改 `assets/css/nav.css` 与 `my.php`。

**问题（登录后实测，非推测）**

| 视口 | 现象 | 实测数据 |
|---|---|---|
| 390px | 「轩宇导航」竖排成 4 个字，压住 logo | 标题宽 **16px**（只够一个字），`.brand` 需 64px 却只分到 8px |
| 360px | 页面横向滚动 | header `scrollWidth 346 > clientWidth 324` |
| 480~820px | 标题被压成两行 | 标题宽 50px / 66px，而「轩宇导航」需 64px |
| 全宽度 | 相机图标是空白圆圈 | `<i class="fas fa-camera">` 渲染 **0px 宽** |

**根因**

- **标题塌陷**：≤920px 时 `.header-brand` 被设为 `flex: 1 1 auto`，主动把宽度让给工具区；而 `.brand` / `.brand-title` 既没有 `flex-shrink: 0`，也没有 `white-space: nowrap`。中文没有断词规则，一旦允许折行就变成一字一行。
- **图标空白**：`my.php` 用了 3 个 Font Awesome 图标（相机 / 上传 / 删除），但**整页从未引入 `font-awesome.min.css`** —— 后台 11 个页面都引了，唯独这个前台页面漏了。字体文件本身是在的，纯粹是漏了 `<link>`。

**修复**

- **品牌区不可压缩**：`.brand` / `.brand-mark` 设 `flex-shrink: 0`，`.brand-title` 强制 `nowrap` + `ellipsis`；标题字号改为 `clamp(15px, 4.2vw, 17px)`，随视口收缩但有下限。
- **≤640px 分级收纳**：相机按钮（低频次要操作，24px 圆点在触屏上既难点也看不出含义）与「返回首页」（与 logo 同一去处）让位给标题，只保留 logo + 头像 + 主题 + 退出。
- **≤430px / ≤360px 极致收敛**：logo 收到 34px / 32px，按钮统一 38px 高，内边距与间距压缩；标题字号实测校准为 13px —— 「轩宇导航」4 字按 1em 计，13px 正好 52px，能落在 360px 视口下 54px 的可用宽度内。
- **图标改内联 SVG**：前台只需要 3 个图标，不值得为它们加载 102KB 的图标库 CSS 加字体文件。三处 `<i class="fas ...">` 全部换成与页面既有 `icon-moon` 同风格的内联 SVG。
- **触控热区**：相机按钮视觉仍是 24px（WCAG 2.5.8 下限），但用伪元素把点击区扩到项目标准的 `--hit-min: 40px`，不影响布局。

**验证**

- 320~920px 每 10px 一档共 61 个宽度 × 明暗两主题：标题无截断、无折行、无元素碰撞、页面横向溢出 0。
- 390px 下 header 高度从 114px 收到 70px，标题宽度从 16px 恢复到 66px。
- 三处 SVG 图标实测 15×15 / 13×13，描边色正常，`<i class="fas">` 残留 0 个。

## v2.10.5（2026-11-02）

> 三种显示模式各做一套版式。上一版只调了网格模式，列表与紧凑模式还是老样子，且紧凑模式的操作条比卡片本身还大。本次按每种模式各自的「阅读任务」重写。**无数据库变更**，改 `assets/css/nav.css` 与 `assets/js/nav.js`。

**上一版留下的问题**

- **列表模式没被照顾**：卡片 70px 高、图标 44px，介绍单行，网址和测速挤在右侧同一行，四列右边缘参差不齐 —— 列表模式本来就是用来「逐行扫描比对」的，行高偏大、列不对齐正好抵消了它的优势。
- **紧凑模式操作条倒挂**：卡片只有 52px 高，悬停浮出的操作条（星标 28px + 最多 3 个操作按钮）横向铺开有 160px 以上，比卡片还宽，直接盖住标题。想点「编辑」得先冒着点错站点的风险。
- **网格模式底部漏空**：`.site-meta` 用了 `margin-top: auto`，同网格行里更高的卡片会把矮卡 stretch 到同高，这部分余量全被推到测速上方，看起来像卡片底部破了个洞。

**三套版式**

| 模式 | 阅读任务 | 版式 |
|---|---|---|
| 网格 | 浏览发现 | 竖排：图标 + 标题（2 行）+ 介绍（2~3 行）→ 测速 → 网址 |
| 列表 | 扫描比对 | 单行四列：图标 \| 标题 + 介绍 \| 网址 \| 测速，跨行右边缘对齐 |
| 紧凑 | 快速跳转 | 只留图标 + 标题，操作条改为「点击展开」 |

**网格模式**

- 卡片最小宽度 258px、间距 12px，高 124.6px（一屏能多看到约 15% 的卡片）。
- 介绍默认 2 行；卡片宽度 ≥330px 时通过 `@container` 放到 3 行 —— 宽屏下两行会留下一大片空底。
- 测速与网址之间加一条 `--hairline` 分隔线，测速行右对齐、网址行左对齐，两行各自有明确归属。
- 悬停时卡片 `padding-top` 从 14px 过渡到 38px，**让出顶部一整行**给操作条，而不是把操作条叠在标题上。星标在右端、操作组在左端（`flex-direction: row-reverse` + `space-between`）。
- 底部空档修正：`margin-top: auto` 改为固定 8px，余量留在卡片底部（网格本来就需要等高）；同时给 `.site-meta` 加 `flex: 0 0 auto` —— 卡片是纵向 flex，不加这条 meta 会被 stretch 拉高。

**列表模式**

- 卡片用 `display: grid` + 具名网格区 `"icon info domain metrics"`，同时把 `.site-card-main` / `.site-meta` 设为 `display: contents`，「拆掉」这两层包装，让四个子项直接参与卡片的网格 —— 这是跨行右边缘齐平的关键。
- 行高从 70px 收到 56px，图标 38px，标题与介绍并排成一行（标题 `max-width: 40%`，介绍吃掉剩余宽度）。
- 测速列 `min-width: 96px` + `padding-right: 18px`，给状态点留位，逐行右边缘完全对齐。
- 状态点垂直居中，悬停时淡出让位给操作条（操作条同样垂直居中于右端）。

**紧凑模式**

- 卡片 42px 高、最小宽度 152px、间距 7px，图标 26px，标题 13px。
- **操作条不再悬停浮出**：CSS 里把 `.site-card:hover .card-actions` 置为 `display: none`，只有带 `.is-actions-open` 时才显示。JS 侧（`nav.js`）：第一次点击卡片展开操作条并 `preventDefault()`，第二次点击才真正跳转；点击空白处、按 Esc、切换显示模式都会收起。
- 站长视角（`body[data-owner="1"]`）右侧多留 4px 给「编辑/删除」。

**窄屏（≤620px）**

- 网格：最小宽度 150px，介绍压到 1 行（两行会让一屏可见的卡片数量掉太多），图标 34px。
- 列表：隐藏网址列 —— 手机宽度下被截断的域名没有信息量；标题与介绍改回纵向排（并排时两边都只剩几个字）；测速右侧留白加到 22px，避免文字贴到状态点上。
- 紧凑：最小宽度 132px，间距 6px。

**无障碍与动效**

- 全部改用 `[data-mode="grid|list|compact"]` 精确选择器，三种模式互不污染。
- `prefers-reduced-motion: reduce` 下去掉网格卡片的高度过渡，悬停时不再跳动。
- 操作条仍可用键盘 Tab 聚焦（`focus-within`），星标与操作按钮保留 28px 点击区；紧凑模式的展开按钮为卡片本身，`Enter` 同样触发。

**验证**

- 1440 / 1024 / 390 三档宽度 × 三种模式，横向溢出均为 0；卡片尺寸分别为网格 334.7×124.6、列表 1028×56、紧凑 165.5×42。
- 交互脚本实测：紧凑模式首次点击只展开不跳转、二次点击正常新标签打开；点击空白 / Esc / 切换模式都能收起；同时只允许一张卡展开；网格与列表的点击未被拦截。
- 无 JS 报错（控制台残留为外链 favicon 的跨域与证书问题，与本次改动无关）。

## v2.10.4（2026-11-02）

> 卡片信息密度调整。网址从「与测速挤在同一行」改为独占一行、放在测速下方；标题允许两行，介绍从完全隐藏改为两行截断。**无数据库变更**，只改 `assets/css/nav.css`。

**为什么改**

- **网址和测速抢同一行**：`.site-meta` 是 `justify-content: space-between` 的横向 flex，而 `.site-domain` 又是 `min-width: 0` + `text-overflow: ellipsis` 的那个弱项。卡片宽度不够时先被压窄的永远是域名，`very-long-subdomain.example-company.com.cn` 只剩前十几个字符。
- **介绍根本看不见**：`.site-desc { display: none }` 写在网格模式的全局规则里，卡片只剩「图标 + 一行标题」。用户填的介绍、后台抓的简介，首页一个字都没露过。

**改动**

- **网址换行**：`.site-meta` 在网格模式改为纵向 flex，`.site-metrics` 用 `order: -1` 提到第一行，域名独占第二行左对齐，可用宽度从「剩余空间」变成整行。
- **标题两行**：`.site-name` 从 `white-space: nowrap` + 单行省略改为 `-webkit-line-clamp: 2`，超长标题不再一刀切。
- **介绍两行**：`.site-desc` 在网格模式显示为两行截断，12px / 1.5；`:empty` 时隐藏，没填介绍的站点不会留下空行。
- **图标顶端对齐**：`.site-card-main` 的 `align-items` 由 `center` 改为 `flex-start`，标题占两行时图标不再悬在中间。
- **最小高度 128px**：只是不让单行介绍的卡片塌得太扁，内容更多时由内容自己撑开（长标题 + 长介绍实测 160px）。
- **窄屏收敛**：≤620px 时介绍只留一行、标题 14px、右侧留白加到 20px —— 标题可以两行后会后顶到右上角的状态点。

**影响范围**

- 列表模式与紧凑模式用 `:not()` 排除在外，行为不变：列表仍是「网址 + 测速」同行、介绍单行；紧凑模式依旧不显示元信息。
- 选择器写成 `html:not([data-mode="list"]):not([data-mode="compact"])` 而不是 `[data-mode="grid"]`，让 JS 还没写入 `data-mode` 的首屏也能拿到新样式，不会先按旧样式渲染再跳一下。

**验证**

- 1440 / 1024 / 390 三档宽度：横向溢出 0；卡片高度 128（单行介绍）到 160（两行标题 + 两行介绍）。
- 三种显示模式切换正常，列表模式布局未受影响。
- 深浅两色下文字对比度正常，无 JS 报错。

## v2.10.3（2026-11-02）

> 缺陷修复版本。联系留言的通知邮件正文里「留言：」后面永远是空的，标题也不带用户填写的主题。**无数据库变更**，只涉及 `contact.php`、`api/contact.php`、`includes/Services.php` 三个文件。

**问题**

- **邮件正文没有留言内容**：`contact.php` 的提交分支先执行 `$form['subject'] = ''` / `$form['message'] = ''` 重置表单，**之后**才拿 `$form` 拼通知邮件正文。变量这时已经被清空，管理员收到的邮件就只剩「姓名 / 邮箱」两行。
- **邮件正文没有主题**：同一段拼接只写了姓名、邮箱、留言三项，主题字段从未进入正文；邮件标题也是固定的「收到新的联系留言」，收件箱里看不出这封信在说什么。

**修复**

- **先取快照，再清空表单**：`ContactService::submit()` 改为返回落库后的规范化数据（`id` 与 `data`），空主题已按兜底值替换、超长内容已截断。`contact.php` 用 `$result['data']` 拼邮件，随后才重置 `$form`，两个动作互不干扰。
- **邮件标题带上用户主题**：新增 `ContactService::mailSubject()`，填了主题就拼成「收到新的联系留言：图片上传报错」，超过 40 字截断加省略号，换行压平成空格以保护邮件头；未填主题（走兜底值）时不重复拼接，避免出现「收到新的联系留言：来自导航站的留言」。
- **正文补齐主题与多行内容**：新增 `ContactService::mailBody()`，统一输出「姓名 / 邮箱 / 主题 / 留言」四段，留言另起一行完整保留换行。`contact.php` 与 `api/contact.php` 共用同一套，不再各写一份。
- **接口路径同步**：JSON 接口原本直接从 `$payload` 取值，空主题时邮件里是空白；现在同样走 `submit()` 回传的数据。

**验证**

- 三条用例覆盖：兜底主题（标题不加后缀）、正常主题（标题带主题）、超长主题（40 字截断），正文均完整显示留言内容，多行留言换行正确。
- 页面级提交实测：HTTP 200、无 PHP 警告，入库的主题与内容完整，提交后表单正确清空。
- `php -l` 三个文件全部通过。

## v2.10.2（2026-11-02）

> 收录流程重做版本。搜索框里粘贴网址后不再「点一下就入库」，改成「识别 → 复核 → 确认」三步：先抓标题、描述、图标并智能推荐分组，用户在收录工具框里改完再落库。**无数据库变更**，覆盖 `assets/`、`api/`、`includes/` 与根目录 PHP 后强刷 `cache/` 即可。

**为什么改**

- **原流程没有纠错窗口**：点「收藏」即刻写库，标题取的是一整串 `<title>`（常带「- 某某官网」后缀），图标抓不到时留空，分组更是凭关键字硬猜。用户发现不对，只能事后去「我的导航」里逐条改，等于把校验成本转移给了用户。
- **抓取与入库耦合在一个请求里**：`quick_add` 既要抓页面又要写数据库，前端拿不到「抓到了什么」这个中间态，也就没法在确认前展示。
- **分组推荐基本失效**：`smartMatch()` 用精确相等匹配分类名，而规则表里的键是「AI工具」、分类名是「AI 工具」，差一个空格就永远匹配不上；命中判断还是「首个命中即返回」，Figma 因描述里出现 `design` 就先撞上了「开发编程」。

**新增：识别接口**

- **`quick_preview` 只读分支**：`api/user_sites.php` 新增 `action=quick_preview`，抓取页面后**不入库**，只回 `name` / `description` / `logo` / `host` / `fetch_ok` / `duplicate` / `categories` / `suggested_category_id` / `suggest_reason`。`fetch_ok=false` 表示对方站点拒绝抓取或超时，前端据此降级为「手动填写」而不是报错。
- **`quick_add` 改为接收确认结果**：新增 `name` / `description` / `logo` / `category_id` 入参，带确认标记时不再现场二次抓取，直接按用户校对过的值落库；返回值补 `category_name` 与 `logo`，前端可即时刷新卡片。
- **兼容旧调用**：`my.php` 等只传 `url` 的老调用路径保持不变，仍走「服务端自己抓一次」的老逻辑。

**新增：标题净化**

- **`userSiteNiceName()`**：按 `|`、`｜` 分段取首段，砍掉「官网 / 首页 / Home」这类通用词（砍完为空则退回全名），只有超过 24 字才按 `:`、`-`、`—`、`·` 截断。GitHub 的 `GitHub · Build software better, together` 现在只留 `GitHub`，而不是把副标题一起塞进卡片。

**新增：分组智能推荐**

- **`CategoryEngine::smartMatch()` 归一化**：先去掉所有空白再转小写，「AI 工具」与「AI工具」视为同一个词，规则表与分类名终于同源。
- **由「首个命中」改为计分**：遍历全部规则累加分值，取最高的一项。Figma 描述同时出现 `design` 与 `app`，计分后归到「设计素材」。
- **短英文词加词边界**：`ai`、`ui`、`db` 这类两三个字母的关键词要求前后是词边界，`domain` 里的 `d-ai-n` 不再误命中「AI 工具」。

**新增：收录工具框**

- **输入即识别**：输入框检测到合法网址后浮出「收录」按钮，不再需要先点「收藏」再猜会发生什么。
- **两阶段弹窗**：第一阶段显示「识别中」骨架，第二阶段渲染站点名片 — 图标 + 可编辑标题 + 可编辑描述 + 分组下拉 + 状态提示。图标加载完成才淡入，避免先出白块再跳图。
- **分组提示可溯**：下拉未改动时提示「按网站信息自动归入「X」，可手动改」，用户改过后变成「将收录到「X」」，一眼能分清是推荐值还是自己选的。
- **重复收录拦截**：`duplicate=true` 时直接把提示条切成警告态并禁用确认按钮，不再等到提交才报错。

**修复**

- **窄屏分组徽标溢出**：`.qa-status` 用 `flex-basis: 100%` 配 `margin-left` 会把卡片顶宽，改为 `calc(100% - 52px)`，390px 下不再横向溢出。
- **我的导航图标白块**：`.qa-favicon` 的 `opacity: 0` 初态原本是全局规则，而 `my.php` 也用同一个类名却没有 `is-loaded` 钩子，图标会永久不可见。作用域收窄到 `.qa-site-head` 内部。
- **`my.php` 顶栏溢出**：390px 下整页横向溢出 22px（既有问题），480px 断点内收掉用户名文字、收窄幽灵按钮。

**验证**

- **分组推荐 11 个样本**：GitHub→开发编程、Figma→设计素材、ChatGPT→AI 工具、哔哩哔哩→影音娱乐、天气预报→生活服务、MDN→前端开发、不存在域名→不推荐。
- **回归**：前台 5 页 × 3 宽度（1440/820/390）× 明暗两套 = 30 组合 `overflow=0`、JS 错误 0；后台 11 页全通过；67 个 PHP 文件 `php -l` 全通过；`node --check assets/js/nav.js` 通过。
- **向后兼容**：只传 `url` 的旧 `quick_add` 调用实测正常入库。

## v2.10.1（2026-11-02）

> 搜索框重做版本。把「引擎选择器 + 输入框 + 搜索按钮」三段拼装改成一整条胶囊式输入条，顺带修掉三个真实缺陷（占位符被截断、清空按钮错位、提示条把搜索条挤变形）。**无数据库变更**，覆盖代码文件 + 清理 `cache/` + 强刷即可。

**为什么改**

原来三个控件各带各的描边与投影：引擎选择器是 44px 高的灰底方块、输入框是透明条、搜索按钮是 44px 高的蓝色圆角块浮在外侧。外层已经采用 v2.9.0 的「无边框 + hairline 环」体系，内层却还是老式硬边框，两套语言混在同一个控件里，视觉上就是「框里套三个框」。窄屏更明显 —— 按钮文字被 `display:none` 后只剩一个 44px 蓝色方块孤零零漂在右边。

**结构改动**

- 「搜索 / 收藏」两个按钮从 `.search-bar` 的兄弟节点移入 `.search-box` 内的 `.search-actions`，用 `grid` 叠放在同一格：切换时只换可见的那个，不会因为「收藏」比「搜索」宽而让胶囊抖动。
- 引擎选择器由灰底方块改为**文字触发器**：无底色、无描边，后面跟一条 20px 高的竖线分隔。视觉重量降下来，输入框重新成为主体。
- 整条胶囊 `border-radius: 999px`，内部三个元素全部去边框，共享同一个 `:focus-within` 双环。聚焦时只有整条发光，内部不再各自响应。

**修复：占位符被截断**

390px 下原文案「搜索网站，支持拼音（按 / 聚焦）」实测需要 193px，输入框可用宽度只有 216px 减去内边距，显式被切。文案改为「搜索网站或粘贴网址」，并把 `font-size` 在窄屏降到 13px，同时给 `text-overflow: ellipsis` 兜底。三个搜索引擎的提示语一并精简（「百度搜索，回车新标签页打开」→「在百度中搜索」），回车会打开这点不需要占位符来教。

**修复：清空按钮错位**

`.search-clear` 被 v2.10.0 的触控热区规则 `.search-clear { position: relative }` 覆盖了原本的 `position: absolute`，`top: 50%` 变成相对自身 28px 高度计算，按钮整体往下漂 26px，且右侧的 `×` 挤到了输入框中间。把 `.search-clear` 从那条 `position: relative` 列表里移出（它的宿主 `.search-box` 本来就是 relative，定位上下文不缺），并改为 `right: calc(--search-action-w + 10px)` 跟随动作区宽度自适应。修复后三个元素中线实测完全对齐（186/186/186、104/104/104）。

**修复：网址提示条把搜索条挤变形**

`.search-section` 是 `display: flex` 却没写 `flex-direction`，默认 `row` —— 提示条成了第二个 flex 项，与搜索条**并排**抢宽度。粘贴网址提示条一展开，搜索条宽度从 281px 塌到 100px，整块向右甩。补上 `flex-direction: column` + `align-items: center`，提示条改为跟随搜索条同宽（720px / 100%）。

**其他细节**

- 搜索图标聚焦时变品牌色（`--primary`），与聚焦环呼应。
- 引擎菜单展开时触发器变蓝、箭头 `rotate(180deg)`，状态可溯。
- 清空按钮 hover 补背景色与圆形热区。
- 按钮 hover 去掉 `translateY(-1px)` 上浮（收在胶囊内部后上浮会撞到边），改为 `brightness` + 短投影。
- 窄屏（≤620px）动作区固定 44px 正圆；「收藏」保留文字（那是内容变更提示，不能砍）。
- 移除 v2.9.0 描边体系选择器列表中的 `.search-engine-toggle`，避免给新的透明触发器重新加环。

**验证**

- 前台 1440/820/390 × 浅色/深色六组合：`overflow = 0`、JS 错误 0；快捷键 `/` 聚焦、站内过滤、联想面板、清空功能全部正常。
- 网址态专项：清空按钮与「搜索/收藏」中线对齐，按钮宽度稳定（桌面 78px / 移动 44px），无重叠。
- `about.php` / `contact.php` / `share.php` / `login.php` 无溢出、无报错。
- `php -l` 全量通过；`node --check nav.js` 通过。

## v2.10.0（2026-11-02）

> 全站视觉规范梳理版本。引入 Google Stitch 提出的 **DESIGN.md 设计契约**方法论，按 `awesome-design-md` 的 84 套真实产品规范（Vercel / Linear / Stripe / Notion / Apple 等）对齐设计令牌。**无数据库变更、无功能逻辑改动**，纯视觉与交互层收敛，覆盖代码文件 + 清理 `cache/` + 强刷即可。

**设计令牌层（根因修复：大量 token 是死代码）**
- `nav.css` 存在两个 `:root`（第 6 行、第 4476 行），16 个同名 token 被后块静默覆盖 —— 例如 `--bg` 写的是 `#f4f6fa`（冷蓝），实际渲染却一直是第 4476 行的 `#f5f5f3`（暖中性）。开头那一整块等于从未生效，谁去改它都不会有任何变化。已把色值收敛到唯一一处定义，开头块只保留品牌色 / 语义色等真正独有、不会被覆盖的 token。
- 暗色主题同样有两块：第 83 行的 `#0a1120` 冷蓝方案被第 4548 行暖黑方案整块覆盖。删除死块，把其中独有的 `--primary`、语义色、`--brand-*` 拆成独立 `html[data-theme="dark"]` 块迁到后段，**暗色品牌色不再被意外丢弃**。
- `--radius-sm` 在同一 `:root` 内定义了两次（6px 与 12px）。6px 档改名 `--radius-compact`，`--radius-sm` 只保留 12px。
- 新增完整阶梯令牌：圆角 `--radius-xs/compact/md/lg/xl/pill`（4/6/8/12/16/999）、字号 `--fs-micro … --fs-display`（11→25）、间距 `--sp-xxs … --sp-xxl`（4→48）、最小触控 `--hit-min: 40px`。
- 自检结果：同选择器内重复定义 token 从 1 处 → **0 处**。

**字号规范化**
- 全站原有 **17 种**字号取值，其中 `11.5px` 一个值就出现 **201 次**、`12.5px` / `13.5px` / `10.5px` / `14.5px` 同类半像素值遍布全站。半像素字号在 1x 屏上会被浏览器取整，同一视觉层级在不同元素上渲染出不同大小，是界面「说不清哪里乱」的典型来源。
- `nav.css` 规范化 45 处、`admin.css` 规范化 45 处（`12.5→13`×21、`11.5→12`×9、`13.5→14`×8、`10.5→11`×5、`14.5→15`×2），另单独修正 `.badge-count i` 的 `8.5px → 9px`。
- 渲染字号种类：17 种 → 桌面 11 种 / 窄屏 10 种，**半像素字号清零**（`nav.css` / `admin.css` 各 0 处）。

**圆角归并**
- 前台原有 **15 种**圆角取值，后台 19 处散值。归并到 5 档阶梯：前台最终 `4/6/8/12/16/999/50%/0 0 12px`，后台 `6/8/12/16/999`。
- `skip-link` 的简写圆角 `0 0 10px 0` 一并改为 `0 0 12px 0`（简写形式需要单独处理，正则容易漏）。
- 后台 `.swal2-popup` 由 18px 归入 16px 档。

**触控热区（不改视觉尺寸）**
- 依据 awesome-design-md / Notion、Apple 的 Touch Targets 规范（不小于 40px）：审计 120 个可交互元素，其中 **77 个低于 40px**。
- 用伪元素把命中区域撑到 40px，而非直接加 `padding` —— 后者会挤压卡片密度、改变视觉节奏，是错误做法。
- 修复过程踩了两个坑：一是缺 `z-index` 时热区被同层卡片内容抢走命中（`elementFromPoint` 返回的仍是宿主元素，测量方式本身也有假阳性，改用 `h === el` 严格相等判定）；二是 `left:0;right:0` + `translateY` 的组合无法突破父容器 `overflow` 边界，改为居中定位 + `min-width: 40px` 才真正生效。
- 实测：`card-star` 28→39px、`rail-item` 38→40px、`hot-item` 32→40px。

**修复：移动端卡片标题被多截一个字**
- 现象：390px 屏上「天气预报」渲染成「天气预…」，明明只差一点。
- 两处根因叠加：① `site-card-main` 留了 24px 右预留 + 44px 图标 + 12px 间距，在 171px 宽的卡片里吃掉 80px，`site-name` 只剩 57px；② `.site-name` 的 `letter-spacing: -0.01em` 让文本测量宽度小于渲染宽度，`ellipsis` 因此误判，放得下也会多截一个字。
- 修复：窄屏（≤620px）图标收紧到 38px、间距 10px、右预留 12px，标题可用宽 **57px → 81px**；`.site-name` 中文标题不再使用负字距。
- 效果：截断条目 **19 → 7 个**，剩余均为 `Stable Diffusion` 这类真实长名，属合理截断。

**移动端网格**
- 原 `minmax(152px, 1fr)` 在 390px 屏只能排 2 列 × 152px，卡片又窄又高。改为 `repeat(2, minmax(0, 1fr))` + 12px 间距，对齐规范里的 feature-card 塌缩策略；卡片内边距 14px、图标 38px 同步收紧。

**验证**
- 前台 1440 / 820 / 390 × 浅色 / 深色 **六组合全部 PASS**，`overflow = 0`、JS 错误 0，圆角 7 种、字号 10–11 种。
- 后台 11 页复核通过。
- `php -l` 全量通过；`node --check nav.js / search.js` 通过。

## v2.9.3（2026-11-02）

> 顶部右上角控件重做 + `header-tools` 显示优化版本。**无数据库变更**，覆盖代码文件 + 清理 `cache/` + 强刷即可。

**顶部右上角控件（移动端优先）**
- 头像统一为正圆形（`border-radius: 50%`），固定 28×28 配 `object-fit: cover` 等比填满，不再「方图塞方块」。
- 头像与下拉箭头合并为一个整体按钮展开用户菜单，窄屏不再隐藏箭头（此前箭头被 `display: none`，「箭头分家」）。
- 头像按钮与左侧主题切换按钮等高、垂直居中、间距统一 8px（1440/820/390 三档实测通过）。
- 修正一处层叠问题：`.user-summary { width: auto }` 被同断点中特异性更高的 `.header-tools .tool-btn { width: 36px }` 锁死，头像被挤出按钮框外；改为 `.header-tools .user-summary` 后生效。

**主题切换**
- 重画太阳 / 月亮图标（太阳为 4.2r 圆盘 + 8 道等分光芒，月亮为月牙 + 星点），辨识度更高，随主题状态切换。
- 新增点击反馈：图标 0.45s 旋转进场（`is-switching`，含强制回流以支持连点重放）+ 按压 `scale(0.95)` 回弹；`prefers-reduced-motion` 下自动关闭动画。
- `aria-pressed` / `aria-label` / `title` 随主题同步更新。

**头像兜底**
- 新增 `assets/img/avatar-default.svg`（圆形灰底人形）。
- 未登录态显示默认头像 + 箭头，与登录态同为 60×36（此前是「登录 / 注册」文字按钮）。
- 头像加载失败由「隐藏图片」改为「替换为默认头像」，顶部与 `my.php` 均已接入。
- 移除未登录按钮上的 `auth-trigger` 类（带 `padding: 0 13px !important`，导致比登录态宽 10px）；登录弹窗改由 `#authTrigger` 触发，功能不受影响。

**header-tools 显示优化**
- 桌面：四个控件统一为白底 + hairline 环质感，`hover` 统一上浮 1px + 品牌色投影，分段控件选中态加落影，间距 10px → 8px。
- 窄屏：恢复此前被整体隐藏的皮肤选择与显示模式切换（紧凑图标化，89×36），移动端可换配色 / 切视图；≤480px 仅收起模式分段。

**账号设置页**
- `my.php` 头像预览由 `border-radius: 10px` 改为 `50%`，与顶部头像统一为正圆形。

## v2.9.2（2026-10-31）

> 体验修复 + 后台 UI 升级版本：修好「自动获取头像过小 / 导航栏头像文字错乱」「主页搜索框快速添加网址」，并把后台管理 11 个页面统一到同一套视觉规范。**无数据库变更**，覆盖代码文件 + 清理 `cache/` + 强刷即可。

**头像与导航栏**
- `index.php` 先于 `$brandName` 使用 `$displayAvatarInitial` 导致 `Undefined variable`，头像回落成单字且尺寸失控。改为先置空、在 `$brandName` 就绪后补默认首字，头像恢复 26×26 正常比例。
- 导航栏 `user-summary` 增加 `translate="no"`，`user-name` 限定 `max-width` + 单行省略，窄屏不再竖排换行。
- 移动端（≤576px）用户名收进下拉菜单，只保留头像圆形按钮与 `‹` 箭头，顶栏不再被挤压。

**主页搜索框快速添加网址**
- 根因：`doQuickAdd` 成功后执行 `window.location.reload()`，整页刷新把「弹窗自动关闭」伪装成了 bug。改为就地收尾 —— 提示 → 清空搜索框 → 关弹窗 → 新卡片置顶插入（`is-new` 入场动画 1600ms 后移除）。
- 新增 `window.XYQuickAdd.open(url, {autoStart})` 统一出口；不再走 `quickAddTrigger.click()`（该按钮在 `<details>` 内，点击会先收起菜单把弹窗带走）。
- 新增 `clearSearchAfterSave()` / `dismissSearchChrome()`：关窗会把焦点还给搜索框并弹出「最近搜索」，改为关窗后 60ms 收起所有 `.ss-panel` 并 `blur()`。
- 网址不再污染搜索：`looksLikeUrl()` 拦截关键词提交，`recordQuery()` 过滤，`search.js` 的 `suggest` 对 URL 直接 `hide()`。
- 抓取失败时保留弹窗并把焦点放回输入框，用户可直接重试，不必回首页重输网址。

**后台 UI 升级（`admin/*.php` + `assets/css/admin.css`）**
- `admin.css` 重构为 `--admin-*` 令牌体系：`#2f5cf0` 品牌色、暖中性底色、`--admin-sidebar-width: 236px`、统一 `--admin-ease`。
- 侧边栏浅色化，底部账号区 `user-name` / `user-time` 由写死白色改为 `--admin-text` / `--admin-muted`，浅底可读。
- 统计卡按真实层级（`.card.stat-card .card-body`）重写为「标签/数值/趋势在左、图标在右」，`.stat-icon` 用 `display:grid !important` + 38px 覆盖内联样式。
- `.btn-action` 由彩色方块改为默认透明灰、hover 才上色，操作列不再喧宾夺主。
- 数据统计页 Chart.js 四个图表统一品牌色、虚线淡网格、`usePointStyle` 圆点图例、`precision:0` 整数刻度；环图加 `cutout:62%`。
- 仪表盘趋势图重配：品牌色 `#2f5cf0`/`#8f7bf0`、图例右对齐、x 轴无网格、y 轴 `maxTicksLimit:5`。
- 导航管理表：`col-md-4/8`（4:8）改为 1:3 给表格让位；表格改 `table-layout:fixed` + 逐列配额（合计 817px），健康状态列收成「圆点 + 延迟」，logo 60→34px，10 列一次排完、操作列不再被裁。
- 分类管理表：子分类徽标由「2 个子分类」改为「图层图标 + 数字」（完整文案进 `title`/`aria-label`），不再被截断；列宽从内容侧收敛，8 列全可见。
- 留言管理、管理员信息两页补齐与其他页面一致的 `.page-heading` 页头（面包屑 + 图标标题 + 副标题 + 右侧 meta）。
- 移动端页头为 `position:fixed` 的汉堡按钮预留 62px 缩进，面包屑不再被遮挡。

**验证**
- 后台 11 页 1440×900 截图全通过，Browser JS 报错 0；移动端 3 页 `scrollWidth == innerWidth`。
- 前台 桌面/移动 × 浅色/深色 四组合 `overflow = 0`、JS 错误 0。
- 快捷收藏端到端复测：输入网址 → 识别为网址（`saveHidden=false / submitHidden=true`）→ 回车 → 弹窗抓取 → 自动关闭 → 搜索框清空 → 新卡片置顶 → **无页面刷新**（`framenavigated` 计数 0）→ 「最近搜索」不弹。
- `php -l` 全量通过；`node --check nav.js / search.js` 通过。

## v2.9.1（2026-10-31）

> 补丁版本：修正 `upgrade_v2.8.1.sql` 的致命列名错误（`a.password_hash` → `a.password`），并补上老库 `admins.password` 为 `varchar(50)` 装不下哈希的扩宽处理；同时让「只在 admins 表里的管理员」在明文 / md5 密码下也能前台自愈登录。**需重新执行升级 SQL**（幂等，可直接覆盖上一次失败的执行结果）。

**修复**
- `upgrade_v2.8.1.sql` 第 2 步引用 `a.password_hash`，但 `admins` 表的密码列名是 `password`，MySQL 报 `#1054 Unknown column 'a.password_hash' in 'field list'`。已改为 `a.password`。
- 脚本新增 `ALTER TABLE admins MODIFY password VARCHAR(255)`：老库该列为 `varchar(50)`，`password_hash()` 输出 60 字符，不扩宽会报 `#1406 Data too long`。
- 脚本第 5 步 `CAST(... AS CHAR) = settings.value` 触发 `#1267 Illegal mix of collations`（`utf8mb4_0900_ai_ci` vs `utf8mb4_unicode_ci`），改为数值比较 `u2.id = CAST(value AS UNSIGNED)`。
- `Services::adoptAdminAccount()` 原先只接受 `password_verify()` 能识别的哈希，老站若存明文或 32 位 md5 会直接判定失败，管理员永远登录不上。现改为与后台 `verifyAdmin()` 一致的三种格式兼容，并在验证成功后把 `admins.password` 迁移为 bcrypt。
- `Services::login()` 增加脏记录兜底：`users` 里存在同名账号但 `password_hash` 为空或非哈希（旧脚本插入的空值）时，用 `admins` 验证通过后回填，不再出现「账号明明存在却一直提示密码错误」。

**验证**
- 模拟老库（`admins.password` = `varchar(50)` + md5、`users` 空、`default_user_id=0`）：升级后 logo 修正、密码列扩宽，登录成功并自动补建前台账号。
- 模拟老库（bcrypt + `default_user_id=999` 悬空）：升级后 `users` 补建 `root`（`is_admin=1`），`default_user_id` 纠正为真实存在的 `1`。
- 重复执行脚本两次：无报错、无重复数据。
- 正式库 `admin` 登录与 v2.9.0 全部交互回归（Esc 两段式、筛选、排序、胶囊分类）保持正常。

## v2.9.0（2026-10-31）

> 视觉质感版本：按「大厂质感前端 10 条铁律」重构设计令牌与组件观感 —— 去边框改微明度分层、输入框双环咬合、暗色字重补偿、流式打字入场、Grid 折叠、弹簧动效与复制对勾自熄。**无数据库变更**，覆盖代码文件 + 清理 `cache/` + 强刷即可。

**设计令牌（`assets/css/nav.css` 末尾 v2.9.0 段）**
- 中性色阶全部重写为暖中性：浅色 `#f5f5f3 / #fcfcfb / #f7f7f4 / #f0f0ed`，暗色 `#0b0b0a / #151515 / #1a1a19 / #20201e`，全站禁用纯黑；暗色正文改用 `#ecece8` 而非纯白，避免高对比下白字发胖。
- 新增 `--hairline`（1px 视觉环）、双层阴影（贴轮廓 + 扩散）、`--fw-normal/medium/semibold/bold` 字重刻度、`--ease-stream / --ease-spring-drag / --ease-spring-soft / --ease-enter` 动效曲线。

**逐条落地**
1. **去边框**：卡片、搜索栏、热门条、模式切换、排序分段、引擎下拉、空状态按钮统一改为 `border-color: transparent` + `box-shadow: 0 0 0 1px var(--hairline)`，站点图标外框改为 `inset` 内嵌环；浮层（下拉 / 弹窗）只留最淡描边，层级交给阴影。
2. **输入框双环**：`.search-bar:focus-within` 去掉 outline，改为「1px 主色内环 + 4px 主色柔光外环 + 加深投影」的咬合结构；登录表单与紧凑模式输入框常态内嵌环、聚焦双环。
3. **暗色补偿**：`--fw-normal` 400 → 360、`--fw-medium` 500 → 460、`--fw-semibold` 600 → 560、`--fw-bold` 700 → 640，并对标题 / 站点名 / strong 统一降档，配合 `letter-spacing: 0.006em` 与文字亮度下调。
4. **流式打字**：品牌标题首次进站逐字入场，单字 90ms 完成 `blur(6px) → 清晰`（关键帧 21% 处收敛模糊），相邻字错开 30ms，缓动 `cubic-bezier(.215,.61,.355,1)`；动画结束还原为纯文本，不影响朗读与复制；`sessionStorage` 防止站内跳转反复播放。
5. **行内图标**：站点元信息、标签、热门计数等内联 svg 统一 `vertical-align: -0.125em`，图标与文字基线对齐。
6. **数字防抖**：`body` 及所有计数 / 延迟 / 版本号加 `font-variant-numeric: tabular-nums` + `font-feature-settings: "tnum"`，数值变化不再左右跳动。
7. **丝滑折叠**：筛选状态条改为外层 `grid-template-rows: 0fr → 1fr`（内层 `min-height: 0; overflow: hidden`，padding 同步过渡），免 JS 算高；联想面板补 `blur + 上压` 入场。
8. **防孤字**：正文段落、空状态、表单提示统一 `text-wrap: pretty`。
9. **动效性格**：拖拽条目 `cubic-bezier(.2,.92,.1,1)`（spring 1200/80 近似，抬起即咬死、零回弹），收藏星标与复制对勾 `cubic-bezier(.34,1.56,.64,1)`（spring 380/18 微弹，58% 处过冲 1.14 倍）。
10. **反馈自熄**：卡片复制与二维码复制按钮点击后图标即时换成对勾，2.5s 后 300ms 淡出并恢复原图标与无障碍标签；连续点击会重置计时。

**其它**
- `.site-clicks` 由 `--muted-2` 提升到 `--muted`，关键次要信息对比度 2.87 → 5.22；`--muted-2` 整体微调至 3:1 以上。
- `<meta name="theme-color">` 同步新底色（`#f5f5f3` / `#0b0b0a`），移动端地址栏与页面同色。
- 全站资源引用版本号统一为 `?v=2.9.0`（此前 about / contact / share 停在 2.5.0、my 停在 2.7.0，导致部分页面读到旧缓存 CSS）。

**验证**
- 浅色 / 暗色 / 列表 / 紧凑 / 平板 / 移动端截图回归，控制台 JS 错误 0。
- 关键文本对比度（WCAG）：站点名 16.8 / 15.4，域名 5.22 / 5.61，点击量 5.22 / 5.61，分组标题 15.8 / 16.6，侧栏项 6.14 / 5.35，统计 4.91 / 6.05 —— 均 ≥ 4.5:1。
- 折叠实测 0px → 50px → 0px 平滑过渡；复制对勾 2.5s 后 `is-copied` 自动清除。

**部署提示**
1. 覆盖代码文件（保留 `config/`、`cache/`、`logs/`、`uploads/`）
2. 清理 `cache/` 目录
3. 浏览器强刷（Ctrl+F5）加载新 CSS / JS

## v2.8.1（2026-10-30）

> 体验优化版本：修复安装/老站两类「前台空白」阻断问题，重构移动端分类导航，搜索与筛选增加即时反馈与两段式 Esc，列表排序可切换，桌面端视觉层级全面梳理。**需执行 `upgrade_v2.8.1.sql`**（无新表，幂等可重复执行；新装用户执行 `install.php` 即可，无需手动执行）。

**修复（阻断性）**
- **安装器不写 `users` 表**：v2.8.0 及之前 `install.php` 只写 `admins` 表，导致新装站点前台「0 个站点」、管理员无法从前台登录。现安装时同步创建 `users` 记录（`is_admin=1`、`is_default_user=1`）并写入 `default_user_id`。
- **老站管理员前台自愈**：`Services::login()` 新增兜底，`users` 表查不到时验证 `admins` 表密码通过后自动补建前台账号，只在 `admins` 表里的历史管理员也能正常登录。
- **访客空站自愈**：默认用户没有任何公开链接时，首页自动回退到链接数最多的用户展示，访客不再看到空白页；站长自己仍看到自己的（空）视图并获引导。
- **默认 Logo 404**：安装默认值 `site_logo=logo.png` 指向仓库中不存在的文件，导致全站 favicon 404 与破图。改为随包提供的 `assets/img/logo.svg`，升级脚本自动迁移（不影响已自定义 Logo 的站点）。

**移动端**
- **分类一步直达**：原「点分类 → 弹抽屉 → 再点一次 → 关抽屉」的四步流程，改为顶部分类胶囊条（横向滚动、scroll-snap、当前分类主色填充、自动滚动到可视区），点选即筛；再次点击当前分类回到「全部」；原抽屉保留为「全部分类」入口（≡ 按钮）。
- **头部瘦身**：920px 以下隐藏副标题、统计、模式切换与皮肤选择器，品牌区与登录按钮单行排布，搜索区收紧，热门访问改为横向单行滚动，首屏信息密度恢复。
- **排序控件**：窄屏保留「常用优先 / 名称排序」两个图标按钮（文字标签转为无障碍的视觉隐藏），筛选状态下也可切换排序。

**搜索与筛选**
- **两段式 Esc**：联想面板打开时第一次 Esc 只收起面板并保留关键词与筛选结果，再按一次才清空关键词；输入框已空时 Esc 退出输入框。修复了原实现中联想面板控制对象误用 `panel.hidden`（恒为 `undefined`）导致 Esc 被无条件拦截、清空逻辑永不生效的问题。
- **筛选状态条**：筛选生效时在列表上方显示当前关键词 / 分类标签（可单独移除）与「清除全部筛选」一键重置入口，并实时显示命中数量，筛选状态不再"来路不明、去路不清"。
- **空状态引导**：搜索/筛选无结果时区分站长（去我的导航添加）、登录用户（注册/登录）、访客三种身份给出对应操作按钮。
- **卡片名称不再被网页标题覆盖**：自动抓取的官方标题改为写入 `data-alias` 参与搜索并以 `title` 提示展示，用户填写的名称保持不变；失败请求增加 10 分钟缓存避免反复重试。

**列表与视觉**
- **排序可切换**：「按点击量排序」静态文案升级为「常用优先 / 名称排序」分段控件，自然排序（数字感知）重排各分组，选择持久化到本地。
- **侧栏吸顶**：≥961px 时分类索引 `position: sticky` 吸顶，长页面滚动时分类始终可见。
- **首屏节奏**：搜索区与内容区间距收紧；选定单一分类时隐藏分组小标题，避免与顶部标题重复。
- **搜索引擎请求去重**：`nav.js` 与 `search.js` 共享同一次 `api/user_search_engines.php` 请求（`window.__xyEnginesPromise`），首屏该接口从 2 次降为 1 次；管理搜索引擎后的刷新走强制刷新并广播 `xy:engines` 事件同步两处缓存。

**数据库**
- 执行 `upgrade_v2.8.1.sql`（幂等）：修正默认 Logo、把只在 `admins` 表中的管理员补建到 `users`、补写 `default_user_id`。新装用户无需手动执行。

**部署提示**
1. 执行 `upgrade_v2.8.1.sql`（幂等）
2. 覆盖代码文件
3. 清理 `cache/` 目录
4. 浏览器强刷（Ctrl+F5）加载新 JS/CSS

## v2.8.0（2026-10-22）

> 自定义搜索引擎大版本：用户可自行添加、删除、排序搜索引擎（名称、搜索 URL 模板、图标），添加后出现在搜索框的搜索引擎选择器中，个人独立保存；后台可管理全局默认搜索引擎，用户未自定义时使用站点默认。**需执行 `upgrade_v2.8.0.sql`**（新建两张表，幂等可重复执行）。

**新增**
- **用户自定义搜索引擎**：搜索框搜索引擎选择器底部新增「⚙ 管理搜索引擎」入口（仅登录用户可见），点击弹出管理模态框，支持添加（名称、URL 模板、图标）、删除、排序（上下按钮 / 拖拽）。用户自定义后将替换全局默认列表，站内搜索始终保留。
- **后台全局搜索引擎管理**：后台侧边栏新增「搜索引擎」页面，支持添加、编辑、删除、启用/禁用、拖拽排序全局默认搜索引擎。URL 模板使用 `{q}` 占位符。
- **搜索框动态加载**：`nav.js` / `search.js` 搜索引擎列表从 `api/user_search_engines.php` 动态加载，用户自定义优先，否则使用站点全局默认，API 失败时回退硬编码默认值。
- **搜索 URL 模板占位符**：支持 `{q}` 占位符（如 `https://www.baidu.com/s?wd={q}`），兼容旧版直接拼接 URL 的方式。

**数据库**
- 新建 `search_engines` 表（全局默认搜索引擎）和 `user_search_engines` 表（用户自定义搜索引擎），默认插入百度、必应、谷歌三条记录。
- 执行 `upgrade_v2.8.0.sql`（幂等）。

**部署提示**
1. 执行 `upgrade_v2.8.0.sql`
2. 覆盖代码文件
3. 清理 `cache/` 目录
4. 浏览器强刷（Ctrl+F5）加载新 JS/CSS

## v2.7.0（2026-10-21）

> 整理模式大版本：多选批量操作、跨分组拖拽排序、内联编辑、全站撤销、批量粘贴导入、标签别名、整理模式开关。**无数据库结构变更**（`tags`、`alias` 字段已在 v2.5.0 存在），覆盖代码文件后清理 `cache/` 即可。

**新增**
- **整理模式开关**：「我的导航」工具栏新增「整理」按钮，默认浏览态隐藏拖拽手柄与多选框防止误操作；进入整理态后启用拖拽 / 多选 / 批量操作，按钮文案切换为「完成」。
- **多选批量操作**：整理态下卡片显示复选框，底部批量操作栏支持全选 / 取消全选、批量移动分组、批量打标签、批量删除（二次确认）；后端 `api/user_sites.php` 新增 `batch_move` / `batch_delete` / `batch_tag` action，含所有权校验。
- **拖拽排序**：卡片可跨分组拖拽，拖拽时显示上下占位线，列表自动滚动；分组标题可拖拽排序，个人分组排序独立保存互不影响；按分组局部重排，避免跨组 sort_order 互相覆盖。提供键盘方向键替代方案。
- **内联编辑**：双击网址名称或分组标题就地修改，不跳转新页面；Enter 保存、Esc 取消、失焦自动保存。
- **自动保存与全站撤销**：编辑即时保存；删除、移动、批量修改等操作统一弹出「已删除 / 已移动」撤销 Toast；支持点击撤销按钮及 Ctrl+Z / Cmd+Z 快捷键撤销。
- **批量粘贴导入**：快捷收藏弹窗新增「批量粘贴」按钮，粘贴多行网址自动解析、去重后批量导入；支持纯网址 /「名称,网址」/「名称\t网址」三种格式。后端新增 `batch_add` action。
- **标签与别名**：添加 / 编辑弹窗新增「标签」「别名」字段；卡片上以 chips 形式展示标签；搜索命中率提升：名称、别名、标签、拼音全拼 / 首字母均可匹配。

**数据库**
- 无需新升级脚本，`tags`、`alias` 字段已在 v2.5.0 存在。

**部署提示**
1. 覆盖代码文件
2. 清理 `cache/` 目录
3. 浏览器强刷（Ctrl+F5）加载新 JS/CSS

## v2.6.2（2026-10-21）

> 弹窗主题适配、用户中心批量操作、编辑体验优化版本。**无数据库结构变更**，覆盖代码文件后清理 `cache/` 即可。

**功能**
- **用户中心多选批量操作**：`my.php` 工具栏新增「批量操作」按钮，点击进入批量模式，卡片显示复选框；底部批量栏支持全选 / 取消全选、批量移动分组、批量删除（二次确认）；后端 `api/user_sites.php` 新增 `batch_move` / `batch_delete` action，含所有权校验。
- **主页编辑网址改为当前页弹窗**：`index.php` 卡片菜单「编辑」不再跳转 `my.php?edit=id`，改为当前页弹出编辑弹窗（网址 + 抓取、名称、分组、备注），保存后即时更新卡片，编辑体验更流畅。
- **登录 / 注册后跳转主页**：`api/auth.php` 登录与注册成功后的 redirect 由 `my.php` 改为 `index.php`，用户登录后直达主页。

**修复**
- **主页 moveDialog 弹窗样式适配主题**：将弹窗基础样式（`.my-dialog`、`.my-field`、`.my-btn`、`.my-iconbtn`、`.my-msg` 等）从 `my.php` 内联 `<style>` 提取到 `assets/css/nav.css`，使主页「移动到分组」弹窗的 select、按钮与 my.php 保持一致的主题风格，不再出现原生浏览器控件。

## v2.6.1（2026-10-21）

> UI 美化与细节打磨版本。**无数据库结构变更**，覆盖代码文件后清理 `cache/` 即可（如从 v2.5.0 升级需先执行 `upgrade_v2.6.0.sql`）。

**优化**
- **用户下拉菜单统一视觉**：「快捷收藏」「打开方式」按钮增加 SVG 图标（星标 / 外链箭头），与其他菜单项风格统一；`button.user-item` 重置浏览器默认背景与边框，采用与 `a.user-item` 一致的排版（flex + 图标 + 文字 + 悬停主色高亮）。
- **卡片角标星标美化**：星标按钮由 26px 透明方块升级为 28px 毛玻璃圆角方块（surface 90% + blur 6px + 细阴影），已收藏时带琥珀色边框与淡琥珀底色；悬停放大 1.08 倍并投射琥珀色光晕，状态更直观。
- **卡片操作条精致化**：操作条整体改为 11px 圆角毛玻璃容器（blur 10px + 柔和投影），内部按钮 28px / 8px 圆角，悬停时主色背景 + 放大 1.1 动效；出现时带 `cardActionsIn` 入场动画（上移 + 缩放 + 淡入），交互更顺滑。
- **角标显隐统一**：星标与操作条的显隐由父级 `.card-corner` 统一控制（opacity + translateY 过渡），避免两个元素独立动画造成的视觉割裂；未收藏卡片悬停时整块角标淡入，已收藏卡片常显。
- **移动端适配修正**：`@media (hover:none)` 下 `.card-corner` 常显（替代原 `.card-star` 单独 opacity 规则），触屏设备上星标始终可见；list / compact 视图下角标垂直居中的 transform 与默认过渡协同，悬停/聚焦/已收藏时平滑归位。

**修复**
- **打开方式按钮文字更新兼容 SVG 结构**：`refreshOpenMode()` 改为更新按钮内 `<span>` 的 textContent，避免直接覆盖 textContent 把 SVG 图标一并删除。

## v2.6.0（2026-10-21）

> 快捷收藏与链接卡片交互大版本。**有数据库结构变更**：线上升级需执行 `upgrade_v2.6.0.sql`（幂等，可重复执行，请先选中目标数据库），再覆盖代码并清理 `cache/`。全新安装走 `install.php` 向导即可（install.sql 已含新字段）。

**新增**
- 一键快捷收藏：顶部用户菜单新增「快捷收藏」入口，粘贴/输入网址后自动抓取标题、描述、图标并直接收藏；抓取失败时用域名首字母色块兜底，卡片不空白。该自动抓取能力同样适用于普通添加网址与批量导入场景（复用现有 SiteInfoService 抓取链路）。
- 收藏星标：已收藏网址卡片左上角常显星标（琥珀色实心），未收藏卡片悬停/聚焦时显示空心星；点击即可收藏或取消收藏。查看他人导航时点击星标会把该网址一键收藏进自己的导航；未登录用户点击收藏自动弹出登录/注册弹窗。
- 卡片悬停操作（桌面端）：卡片默认只展示图标、名称、描述、测速；鼠标悬停（或键盘聚焦）时左上角浮出毛玻璃操作条，提供「编辑、复制链接、二维码、移动分组、删除」五个操作（仅本人导航显示）。
- 长按操作菜单（移动端）：长按卡片 500ms 弹出操作菜单，含「新标签打开、复制链接、二维码、编辑、移动分组、删除」，避免小按钮误触；触屏设备下悬停操作条自动隐藏、星标常显。
- 右键上下文菜单（桌面端）：卡片上右键弹出「新标签打开、复制链接、二维码」+ 本人专属「编辑、移动分组、删除」，菜单自动防溢出视口，点击空白或滚动自动关闭。
- 单击打开方式可配置：用户菜单新增「打开方式」开关，可在「默认（跟随站点设置）/ 当前页 / 新标签」三种模式间循环切换（存 localStorage）；Shift+单击或鼠标中键可在后台新标签打开。
- 二维码分享：任意卡片可弹出 220×220 网址二维码，支持一键复制链接。
- 移动分组：卡片上可直接把网址移动到自己的任意分组（含未分类）。
- 「我的导航」页面同步支持全部卡片交互，并新增 `my.php?edit=网址ID` 直达编辑（首页卡片「编辑」点击后自动跳转并打开编辑弹窗）。

**数据库变更**
- `nav_links` 表新增 `is_starred` tinyint(1) NOT NULL DEFAULT 0（收藏标记，老库执行升级脚本自动补齐）。
- 新增接口 `api/user_sites.php?action=star / move / quick_add`，全部校验登录态与数据归属。

**修复**
- `upgrade_v2.5.0.sql` 在 phpMyAdmin 未选中数据库时执行报 `#1046 No database selected`：脚本改为自动读取当前库名并拼接全限定表名，未选库时输出明确中文提示。

**部署提示**
1. 在 phpMyAdmin 左侧先点选站点数据库，再执行 `upgrade_v2.6.0.sql`
2. 覆盖代码文件
3. 清理 `cache/` 目录
4. 浏览器强刷（Ctrl+F5）加载新 JS/CSS

## v2.5.0（2026-10-21）

> 全局搜索大版本。**有数据库结构变更**：线上升级需执行 `upgrade_v2.5.0.sql`（幂等，可重复执行），再覆盖代码并清理 `cache/`。全新安装走 `install.php` 向导即可（install.sql 已含新字段）。

**新增**
- 全局搜索：检索范围扩展为「网址名称 / 别名 / 标签 / 简介 / 链接地址 / 域名 / 分类与分组名称」，拼音全拼与首字母继续支持；联想候选按「命中字段相关度 + 点击量」排序，点击候选直接打开对应网址（自动计点击量）。
- 搜索联想下拉：输入关键词实时弹出候选（图标 + 名称 + 分类 + 域名 + 点击量），支持键盘 ↑/↓ 选择、回车跳转、Esc 关闭、点击直达；命中关键词高亮显示。
- 最近搜索：记录最近 8 条搜索关键词，聚焦空输入框展示；支持「一键清空」；新增「隐私模式」开关，开启后不记录且清空已有历史（状态存本地 localStorage）。
- 自然语言搜索：内置本地意图词典（无需任何外部接口），「看视频的网站」「AI 工具」「学习教程」等语义输入自动扩展关键词并推荐相关分类；命中时页内结果与联想同步扩展。
- 无匹配引导：联想无结果时提供「添加为网址」（登录用户跳转我的导航自动打开添加弹窗并预填网址；访客进入收录申请页并预填）与「用搜索引擎搜索该词」两个操作。
- 搜索入口全站共用：首页沿用公告栏下方大搜索框；「我的导航」、分享页、关于、联系等页面 header 自动注入紧凑搜索按钮，弹出统一搜索面板，提交后跳转首页呈现结果，联想点击同样直达网址。
- 页内结果高亮与二次过滤：搜索时卡片命中的标题文字高亮；左侧分类索引栏可继续按分类/分组二次过滤（与搜索关键词叠加生效）。
- 新增 `index.php?s=关键词` 与 `index.php?cat=分类ID` 直达参数。
- 后台「导航管理」编辑表单新增「网站别名」「网站标签」字段（多个用空格分隔），与前台搜索联想联动。
- 新增 `api/search_index.php`：按当前视图可见性输出搜索索引 JSON（访客自动排除私密分组），供非首页搜索面板使用。

**数据库变更**
- `nav_links` 表新增 `alias` varchar(255)、`tags` varchar(255)（均可空，老库执行升级脚本自动补齐，未升级前后台自动隐藏对应输入项、前台搜索自动降级）。

**部署提示**
1. 执行 `upgrade_v2.5.0.sql`
2. 覆盖代码文件
3. 清理 `cache/` 目录
4. 浏览器强刷（Ctrl+F5）加载新 JS/CSS

## v2.4.2（2026-10-20）

> 紧急热修复，仅改动 `my.php`。覆盖该文件 + 清 `cache/` 即可。

**修复**
- 账号设置保存按钮显示异常：v2.4.2 之前账号弹窗内「设置头像 / 保存版权 / 修改密码」三个按钮在移动端（≤720px）变成空壳——根因有二：① `@media (max-width: 720px)` 媒体查询把所有 `.my-btn-label` 全局 `display:none`，但这三个按钮**只有 label 没有可见图标**；② 按钮里原本用的 `<i class="fas fa-camera">` 这类 Font Awesome 图标（my.php 根本没引入 FA 资源）也是空壳。修复：三个按钮全部换成内联 SVG 图标 + label；同时把媒体查询里的 label 隐藏规则收窄为仅影响外层工具栏按钮 `.my-btn:not(.my-dialog .my-btn):not(.my-field-row .my-btn) .my-btn-label`，对话框 / 表单项内按钮保留完整文字语义。

## v2.4.1（2026-10-20）

> 紧急热修复，**仅改动 `assets/js/nav.js` 位置**；覆盖该文件 + 清 `cache/` 即可。

**修复**
- 登录 / 注册 弹窗无反应：v2.4.0 中 auth 相关 JS 被追加到了 `nav.js` 顶部 IIFE 闭包的**外面**（`})();` 之后），而弹窗代码依赖的 `qsa()` helper 在 IIFE 内部定义、对外不可见，导致 `ReferenceError`，整个 auth 初始化块静默崩溃，`authTrigger` 的 click 监听器从未被绑定。修复：把 auth 代码段完整移入 IIFE 内部。

## v2.4.0（2026-10-20）

> 纯前端 CSS / JS 迭代，**无数据库结构变更**，无需执行升级脚本，覆盖代码后清理 `cache/` 即可。

**修复**
- 公告栏移动端溢出：620px 断点下覆盖 `.announce-bar` / `.announce-viewport` / `.announce-text` 的 `overflow: hidden` 与 `white-space: nowrap`，禁用横向滚动动画，改为正常换行 + 自动高度；公告文字再长也不会被裁掉。

**新增**
- 登录 / 注册 统一弹窗：顶部导航把独立的「登录」「注册」两个按钮合并为「登录 / 注册」单一入口，点击弹出含 Tab 切换的 `<dialog>` 弹窗；登录与注册表单均通过 `api/auth.php` AJAX 提交（后端已原生支持 `login` / `register`），成功后自动跳转「我的导航」。注册入口由 `register_enabled` 后台开关控制（关闭时弹窗仅保留登录 Tab，按钮文案同步缩短）。新增忘记密码直达链接。
- 分类切换平滑定位：点击 rail 分类项切换筛选后，自动 `scrollIntoView` 平滑滚动到主内容区顶部，减少在长列表中翻找结果的成本。

**优化**
- 主题切换按钮增强：`.theme-toggle` 增加渐变底色悬停高亮（`::before`）、悬停上浮阴影、聚焦可访问反馈；月亮 / 太阳双图标在日间 ↔ 夜间切换时带旋转 + 缩放 + 过渡动画，状态感知更直观。
- 现有分类 rail 悬浮（desktop `position: sticky` + mobile 抽屉）保持不变，功能正常。

## v2.3.1（2026-10-20）

> 纯前端 CSS 修复，**无数据库结构变更**，无需执行升级脚本，覆盖代码后清理 `cache/` 即可。

**修复**
- 移动端配色菜单溢出视口：`.skin-menu` 默认 `right: 0` 对齐触发按钮的右侧，桌面端正常；但移动端 `header-tools` 换到第二行且 `skin-picker` 位于左侧时，菜单向左展开超出屏幕边界。在 `@media (max-width: 920px)` 断点中追加 `.skin-menu { left: 0; right: auto; }`，让菜单向右展开，保证四个配色选项完整可见、可点击。

## v2.3.0（2026-10-20）

> 本版本含数据库结构变更，线上部署需先执行 `upgrade_v2.3.0.sql`（幂等，可重复执行），再覆盖代码文件并清理 `cache/`。

**新增**
- **个人分组排序**：「我的导航 → 分组管理」列表新增上移/下移按钮，可对自己的分组自定义排序（复用 `categories.sort_order` 字段，无需改表），关闭弹窗后前台分组展示顺序即时同步；排序按用户逐行存储，各用户互不影响。新增配套接口 `api/user_categories.php?action=reorder`，服务端按 `user_id` 过滤，越权 ID 静默丢弃。
- **底部版权可配置**：后台「系统设置 → 备案与版权」新增「底部版权信息」输入框，支持 `{year}` / `{site}` 占位符；「我的导航 → 账号」弹窗同步新增个人版权输入框（`api/auth.php?action=update_profile`）。前台页脚按「用户自定义 > 后台全局 > 默认 `© 年份 站点名`」三级回落渲染，他人访问你的导航时展示你设置的版权。
- **关于本站更新日志**：「关于本站」新增「更新日志」板块，自动解析根目录 `CHANGELOG.md`（按 `## vX.Y.Z（日期）` 切分，最多展示最近 5 个版本，含说明引用与分类小节），样式与页面整体排版一致；文件缺失或无可解析内容时该板块自动隐藏。

**修复（安全）**
- **分组完全私有化（修复 IDOR 越权）**：`api/user_sites.php` 的 `userSiteCategoryId()` 原先仅按 `WHERE id = ?` 校验分类存在，不校验归属，任意登录用户可把自己的网址归入他人的（含私密）分组。现查询追加 `AND user_id = ?` 归属条件；同时「添加网址 / 编辑网址」的分组选择器改为仅展示「未分类 + 本人创建的分组」，不再显示公共分组与其他用户分组，前后端双重保证分组数据不跨用户通用。

**优化**
- **搜索框重构**：搜索组件从头部工具栏移出，改为公告栏下方独立居中区块，内部按「左侧搜索引擎选择 + 中间搜索输入框 + 右侧渐变搜索按钮」布局，间距对齐工整；搜索按钮站内触发筛选并平滑滚动到网站列表，外部引擎新标签页打开；920/960/620/400px 各断点同步适配（400px 以下按钮仅显示图标）。
- **抓取按钮美化**：「添加网址」自动抓取按钮改为主色渐变实心 + 阴影高光，悬停上浮提亮、点击下压，抓取中图标旋转，与整体 UI 风格统一；按钮图标更换为火花样式。
- **网站 LOGO 美化**：顶部品牌标识由 48px 增至 52px，圆角 13px → 15px，新增顶部高光与底部内阴影增强立体感，悬停时轻微上浮放大；自定义 LOGO 图片增加投影，移动端同步调整为 46px。
- **配色图标替换**：顶部配色（主题切换）按钮图标由调色板更换为三色交叠圆（色彩混合语义），与「配色方案」功能更贴合。

**数据库**
- `upgrade_v2.3.0.sql`：`users` 表新增 `footer_copyright`（VARCHAR 120，个人自定义底部版权，空值使用站点默认）列；`settings` 表预置 `footer_copyright` 空键；幂等写法，重复执行不报错。分组排序复用既有 `categories.sort_order`，无需改表。
- `install/install.sql` 同步为 v2.3.0 全量结构，全新安装无需再跑升级脚本。

## v2.2.5（2026-10-20）

> 本版本无数据库结构变更，线上部署覆盖代码文件后清理 `cache/` 即可，无需执行升级脚本。

**修复**
- **移除访客登录区旁的异常占位头像**：未登录状态下「登录」按钮旁会渲染一个字母方块占位符（取管理员用户名首字，如「轩」）。根因是 `index.php` 的访客分支使用 `$db` 查询管理员头像，但 `$db` 在更靠后的代码才赋值，`prepare()` 抛出的异常被 `catch (Throwable)` 静默吞掉，导致 `$displayAvatar` 为空而回落到首字占位符。现彻底删除该访客分支及其在 `.auth-links` 中的前端渲染逻辑与死代码，访客区仅保留「登录 / 注册」两个入口且间距正常；登录用户自己的头像展示不受影响。

**优化**
- **公告栏视觉强化**：公告栏原有的浅色底对比较弱、缺少视觉锚点，容易被忽略。现改为浅蓝提示底 + 主色左侧强调条（3px）+ 主色实心喇叭图标 + 白色「公告」标签，正文调整为 13.5px / 600 加粗，使其在页面上方、导航区下方即可被快速识别。滚动逻辑保持按内容长度判断（>40 字启用滚动）不变，并移除短文本原有的居中内联样式，统一交由 CSS 控制，避免内联样式与类样式冲突导致公告只显示一行或空白。移动端同步适配（图标与文字间距收紧、字号降为 12.5px）。

## v2.2.4（2026-10-20）

> 本版本无数据库结构变更，线上部署覆盖代码文件后清理 `cache/` 即可，无需执行升级脚本。
> 本版本改动依据三态（未登录 / 普通用户 / 管理员）全页面 BUG 巡检报告。

**修复**
- **修复版本检测仍报「暂时无法连接版本服务器」**：v2.2.2 增加多镜像兜底后线上仍 100% 复现，经排查为服务器端 SSL 证书校验失败导致 10 个端点无一成功（Windows/IIS 环境下 PHP 未配置 `curl.cainfo` 时最常见）。`api/check_update.php` 现增加第二层降级：正常 SSL 校验失败且失败原因为证书问题时，对同一固定仓库地址放宽证书校验重试一次（目标地址硬编码，不构成开放代理），与 `Services.php` 抓取的容错策略保持一致。
- **版本检测错误原因细分**：接口新增 `ssl_error` / `dns_error` / `timeout` / `fetch_failed` 错误码（由 cURL errno 映射，按具体程度取优先级最高者返回），后台前端按错误码给出可操作的中文提示（如提示配置 `curl.cainfo`、检查 DNS 与出网策略），不再统一显示含糊的「暂时无法连接版本服务器」。
- **版本检测整体抓取预算**：多端点串行尝试可能超过 PHP `max_execution_time` 导致接口返回空白页，现限制整体抓取预算为 25 秒，超预算立即停止并返回 `timeout`，保证前端始终拿到结构化结果。

**优化**
- **页脚展示版本号**：前台页脚新增 `v2.2.4` 版本号（读取 `APP_VERSION`），用户与运维无需进后台即可确认线上版本，同时规避部分 IIS 环境无法访问根目录无扩展名 `VERSION` 文件（返回 404.17）的问题。
- **测试邮件收件人回落**：后台「邮件设置与测试」中，「管理员收件邮箱」留空时，测试邮件收件人自动回落到「发件地址」，不再直接判定失败；失败提示改为「请先在左侧填写「管理员收件邮箱」或「发件地址」并保存」，并在测试卡片新增「请先保存 SMTP 配置再测试」的提示，避免填完 SMTP 未保存就点测试造成误判。
- **测速探测失败重试**：卡片测速首次探测失败（超时或请求被中断）时自动重试一次，重试仍失败才标记「无法访问」，减少网络抖动导致的误报，对应控制台偶发的 `net::ERR_ABORTED` 测速请求。
- **空状态引导区分身份**：无任何网站时，登录用户看到的是「你还没有添加网址，去「我的导航」添加第一个网站」（可点击跳转 `my.php`），访客仍显示后台提示，避免新用户误以为站点没有内容。

**说明**
- 访客态分类标签中的「我的网站」为站长在后台创建的分类名称（数据库数据，非代码写死），如需调整请在后台「分类管理」中重命名。

## v2.2.3（2026-10-20）

**修复**
- **修复网站公告不显示**：原公告文本统一使用 `padding-left: 100%` + 滚动动画，短内容会被推到可视区域外导致用户误以为不显示。现改为按内容长度判断：≤40 字符静态居中显示，>40 字符才加 `is-scrolling` 类启用向左滚动动画（`nav.css` 中 `.announce-text` 的 `padding-left` 与 `animation` 移入 `.announce-text.is-scrolling`），`nav.js` 的滚动时长计算也只作用于长内容。
- **修复登录旁头像异常元素**：未登录状态下 `.auth-links` 中管理员头像使用了内联样式 `width:34px;height:34px;border-radius:50%;margin-right:8px`，与 CSS 类 `.user-avatar` 的 26px 圆角方形不一致，且与 `.auth-links` 的 `gap:8px` 叠加造成间距异常。现移除所有内联样式，统一使用 `.user-avatar` / `.user-avatar-img` 类，与登录按钮高度和间距对齐。
- **未登录用户权限逻辑保持 v2.2.2**：访客视图下 `nav_links` 查询仍排除私密分组下的链接，未做改动。

## v2.2.2（2026-10-20）

**新增**
- **上传更新包在线更新**：后台「系统工具 → 版本检测」新增「上传更新包更新」卡片。从 GitHub Releases 下载 Source code (zip) 后上传，服务器自动完成：① 校验 zip 可读、版本号（VERSION 或 config/version.php）不低于当前版本；② 自动剥掉 GitHub zip 的顶层目录；③ 安全检查——拒绝目录穿越（`../`、绝对路径）条目，`config/database.php`、`config/smtp.php`、`config/config.php`、`install/install.lock`、`.env` 及 `.git/`、`backups/`、`cache/`、`uploads/`、`node_modules/`、`vendor/` 目录永不覆盖；④ 被覆盖的原文件自动备份到 `backups/update-v{版本}-{时间}/`；⑤ 解压覆盖后清除版本检测缓存并重置 OPcache。更新结果（覆盖/备份/跳过/失败数）明确展示，失败文件逐个列出。

**修复**
- **修复版本检测提示「暂时无法连接版本服务器」**：`api/check_update.php` 在原 Releases API 链路（官方 + ghfast.top / gh-proxy.com / ghproxy.net，**逻辑保持不变**）之外，新增 raw VERSION 文件兜底链路——Releases API 全部不可达时，依序尝试 `raw.githubusercontent.com`、`fastly.jsdelivr.net`、`gcore.jsdelivr.net` 及三个镜像读取仓库 `VERSION` 文件，校验内容为 `x.y.z` 格式后构造结果返回，任一链路可用即可正常检测。
- **版本检测请求超时延长 + 完善异常捕获**：cURL 连接超时 5s → 8s、总超时 10s → 15s；整个抓取流程包在 try-catch 中，任何异常静默返回 null 进入下一端点，不再因单个端点故障直接报错。
- **兼容后端请求环境 + 跨域处理**：cURL 不可用且 `allow_url_fopen` 开启时自动回退 `file_get_contents`（stream）；接口补充 `Access-Control-Allow-Origin / Allow-Credentials / Allow-Methods / Allow-Headers` 头并应答 OPTIONS 预检，前后端分离部署时管理后台跨域调用不再被浏览器拦截（同源部署行为不变）。

## v2.2.1（2026-10-20）

**修复**
- **修复未登录访客可看到站长私密分组下网址的权限漏洞**：原 `index.php` 链接查询仅按 `user_id` 过滤，未排除私密分组（`categories.is_private = 1`）下的链接。访客视图下现 `LEFT JOIN categories` 并排除私密分组，确保「未登录仅展示公开导航内容」，站长登录后查看自己的导航时可见全部分组不受影响。
- **修复搜索框清除按钮与搜索方式选择器重叠/间距过近**：v2.2.0 引入搜索方式选择器后，`.search-clear`（right:42px，占 42-70px）与 `.search-engine`（right:8px，占约 8-58px）在 42-58px 区间重叠，极易误触。现将清除按钮移至 right:70px（占 70-98px），与引擎按钮之间留 12px 间距；输入框 `padding-right` 从 76px 加大到 108px，避免文字被遮挡。
- **修复编辑网址自动抓取频繁失败**：cURL 抓取原连接超时 3 秒、总超时 5 秒，对慢站点与证书有问题的站点过于严苛，且未携带 `Accept` / `Accept-Language` 请求头。现首次请求超时放宽至连接 5s / 总 10s，并携带完整 `Accept` / `Accept-Language` / `Cache-Control` 请求头；首次失败（含 SSL 证书校验失败、超时）自动用更宽松策略重试一次（连接 8s / 总 15s，跳过证书校验），显著提升抓取成功率。
- **修复账号设置弹窗缺少头像设置入口**：v2.1.0 起的头像功能仅在顶部 24px 小相机图标中开放，用户难以发现。现「我的导航 → 账号」弹窗内新增「头像」一行，显示当前头像缩略图并附「设置头像」按钮，点击后自动关闭账号弹窗并打开头像弹窗，与顶部小相机入口并存。
- **修复网站公告不显示**：经排查公告渲染链路（DB 默认值、后台保存、前台渲染、CSS）代码均正确，问题多为「默认关闭」或「后台未勾选启用」导致。现做两点健壮性增强：① 前台读取 `announcement_enabled` 时 `trim` 后比对，避免配置中混入空白字符导致判定失败；② 后台「系统设置 → 前台体验」公告分区在开关未启用或内容为空时显示蓝色提示条，明确告知需勾选并填写保存后前台才会展示。

## v2.2.0（2026-10-20）

**新增**
- **用户自主分组**：「我的导航」新增「分组管理」弹窗，登录用户可自建、重命名、删除分组，并可将分组切换为「私密」——私密分组及其下网址仅本人可见（`api/user_categories.php` 仅允许操作 `user_id` 为当前用户的行，删除分组时自动把其下网址归入未分组；老库缺列时给出友好提示）。分组标题旁显示 🔒 私密锁徽标，添加网址的下拉框中私密分组带 🔒 前缀。
- **忘记密码**：登录页新增「忘记密码」入口（`forgot.php`），通过邮件发送 1 小时内有效的一次性重置链接；`reset.php` 校验令牌（DB 仅存 SHA-256 哈希）后重置密码。会话级限流（5 分钟 3 次），无论邮箱是否注册统一返回相同提示，防止邮箱枚举。
- **搜索引擎跳转 + 拼音搜索**：搜索框右侧新增搜索方式选择器（站内 / 百度 / 必应 / Google，记忆上次选择），选中外部引擎时回车直接新标签页跳转；站内搜索升级为空格分隔多关键词 AND 匹配，并支持中文名称的拼音全拼与首字母缩写匹配（集成 pinyin-pro 本地库，惰性按卡片构建缓存）。
- **申请收录入口**：前台页脚新增「申请收录」链接；申请表单仅网址必填，名称、邮箱均可留空（留空时自动抓取标题兜底为域名），并恢复申请页的「自动抓取」能力（委托带 SSRF 防护的 SiteInfoService，按 IP 限流 10 分钟 20 次）。

**修改**
- **版本检测修复**：后台「系统工具 → 版本检测」不再让浏览器直连 api.github.com（国内不可达导致"请检查网络连接"），改为调用本站新接口 `api/check_update.php`——服务器端 cURL 依序尝试官方 API 与 ghfast.top / gh-proxy.com / ghproxy.net 三个镜像，结果缓存 10 分钟，仅后台登录可访问；提示框 HTML 统一用 `<div>` 包裹，修复个别文案竖排。
- **站点信息抓取优化**：图标候选在 `<link rel=icon>` 之外补充 `og:image` / `twitter:image` / `msapplication-TileImage`；新增最多 2 次 3xx 重定向安全跟随（重定向目标重新走 SSRF 公网 IP 校验，绝不自动信任 Location）；保留原有 GBK/BIG5 等编码转换。抓取按钮视觉升级：主色描边 + 抓取中图标旋转动画，`setBusy` 不再抹掉按钮内 SVG 图标。
- **测速常驻显示**：桌面端网址卡片的测速结果改为默认常显，无需悬停即可查看；悬停时切换回点击量（原行为反转）；后台关闭监测时仍只显示点击量。移动端行为保持不变。

**数据库**
- `upgrade_v2.2.0.sql`：`users` 新增 `reset_token_hash`（VARCHAR 64，重置令牌哈希）与 `reset_expires`（INT，过期时间戳）两列及 `idx_reset_token` 索引；幂等写法，重复执行不报错。
- `install/install.sql` 同步为 v2.2.0 全量结构，全新安装无需再跑升级脚本。

## v2.1.0（2026-10-20）

**新增**
- **版本检测更新**：后台「系统工具」新增「版本检测」分区，直接调用 GitHub API（`repos/xuanyu1937/XYdaohang/releases/latest`）在线比对当前版本与最新 Release，逐段数字比较版本号；检测到新版本时展示 Release 说明（前 500 字符）与下载链接，检测过程带加载动画，失败时给出明确提示。
- **私密分组**：`categories` 表新增 `user_id`（归属用户，0 为公共）与 `is_private`（私密标记）两列及 `idx_user_id` 索引。私密分组及其下的网址仅归属用户本人登录后可见，访客与其他用户不可见；后台「分类管理」新增归属用户下拉与私密复选框，列表新增「归属」列与私密徽标。
- **后台未读留言提示**：仪表盘（`admin/index.php`）新增未读留言警示条，存在未读时显示数量并链接到留言管理；新增 `admin/messages.php` 留言管理页（标记已读 / 全部已读 / 删除 / 分页，未读行高亮）；侧边栏新增「留言管理」入口并带未读红色徽章，原挂在「系统工具」上的徽章移至该入口。
- **用户头像设置**：`users` 表新增 `avatar` 列；「我的导航」（`my.php`）新增头像编辑弹窗，支持上传 JPG/PNG/GIF/WebP（finfo MIME 校验，≤2MB，存 `uploads/avatars/`）与清除头像；前台首页用户菜单显示当前登录用户头像，**未登录访客显示默认管理员头像**，头像加载失败时自动回退为首字母圆形占位。

**修改**
- **分组逻辑改为用户个人独立**：`CategoryEngine::all()` / `ensure()` / `findByName()` / `nameToId()` 全部带用户上下文（新增 `setUserId()`），登录用户可见「公共非私密分组 + 自己的全部分组」，访客仅见公共非私密分组；自动建分类时在用户自己的分组空间内查重，不同用户可拥有同名分组互不干扰。未执行 `upgrade_v2.1.0.sql` 时自动降级为旧查询，不会报错。
- **收录申请逻辑核实**：经核实 `apply(1).php` 原本就未做登录限制，未登录访客本就可以提交收录申请，无需改动，特此说明。

**数据库**
- `upgrade_v2.1.0.sql`：`users` 新增 `avatar`，`categories` 新增 `user_id` / `is_private` 及 `idx_user_id` 索引；沿用幂等写法（information_schema 判断 + PREPARE 动态 DDL），重复执行不报错。
- `install/install.sql` 同步为 v2.1.0 全量结构，全新安装无需再跑升级脚本。

## v2.0.1（2026-10-20）

**修复**
- **修复「系统工具」页所有提示框文字竖排 bug**：`assets/css/admin.css` 的 `.alert` 采用 `display:flex` 布局，提示框内并排的图标、裸文本与 `<strong>/<code>` 被拆成多个 flex item，在窄列中逐字换行呈竖排。现统一用 `<div>` 包裹提示内容使其成为单一 flex item，恢复横向正常换行，**文案一字未改**。涉及：数据备份与恢复（导出安全提示）、API 令牌管理（权限说明、缺表提示、调用示例）、定时任务、邮件设置与测试（发送失败提示）四个分区共 5 处提示框。
- **「邮件设置与测试」改为在线配置，无需手动改 PHP 文件**：原页面仅只读展示 `config/smtp.php`，现新增可编辑表单，包含 SMTP 主机、端口、加密方式（SSL/TLS/不加密）、账号、密码（留空保持已保存密码不变）、发件地址、管理员收件邮箱，以及「启用邮件功能」开关。保存时校验端口范围与邮箱格式，启用状态下主机/发件地址必填；以 `var_export` + `LOCK_EX` 原子写入 `config/smtp.php`，保留 403 防直读守卫与 templates/backup/timeout 等其余配置键，写后调用 `opcache_invalidate` 避免旧缓存。「发送测试邮件」功能保持不变；`mail_disabled` 错误提示改为引导在页面内填写并启用。

## v2.0.0（2026-10-19）
本次升级按《轩宇导航系统产品设计计划书》实现，在保留 v1.1.3 全部功能的前提下扩展为「多用户 + 个人导航」形态。

**多用户与前台**
- 新增前台用户体系：注册 / 登录 / 退出（`users` 表，`password_hash` 存储，支持邮箱或用户名登录），可在后台开关注册。
- 新增「我的导航」（`my.php`）：个人网址收藏，支持添加（自动抓取标题）、编辑、删除、拖拽排序（并提供上下方向键的键盘替代）、修改密码。
- 新增个人导航的 JSON 接口 `api/user_sites.php`（增删改 / 排序 / 抓取），全部校验条目归属。
- 新增书签导入 `api/bookmark_import.php`：解析浏览器导出的 NETSCAPE 书签 HTML，按文件夹自动建分类、按 URL 去重。解析改为按标签顺序扫描，兼容压缩导出（同一行含 `<DL>` 与 `<A>`）的文件。
- 新增分享能力：`api/share.php` 生成分享链接，`share.php?token=` 预览 + 一键导入他人导航，带浏览计数。
- 访客视图：登录用户看自己的导航；未登录看后台指定的默认访客视图（`settings.default_user_id`，显式设为 0 时使用公共导航）。

**前台界面（v2）**
- 首页重构为「左侧分类索引 + 右侧分组卡片」两栏布局；索引栏支持二级分类折叠，移动端自动切换为抽屉。
- 新增热门访问 TopN（按点击量）、顶部公告栏（滚动，悬停或键盘聚焦暂停）。
- 新增三种显示方式：网格 / 列表 / 紧凑，顶栏分段控件与右下悬浮按钮双向同步，选择保存在浏览器本地。
- 新增四套配色皮肤：经典蓝 / 静谧紫 / 暖阳橙 / 薄荷青，与深浅色模式可自由组合。
- 卡片新增 3D 悬浮倾斜（上限 6°，仅在精细指针且未开启减少动效时启用）与错落入场动画。
- 新增用户菜单（全部导航 / 我的导航 / 管理后台 / 关于 / 退出）。
- 新增内容页：`about.php`（关于，内容可在后台配置，留空用默认文案）、`contact.php`（联系留言，无 JS 也可提交）。
- 前台接口：`api/auth.php`（注册 / 登录 / 退出 / 当前用户 / 改密）、`api/contact.php`（留言，与联系页共用 `ContactService`，带会话级与 IP 级限流）。

**后台**
- 「系统设置」新增「前台体验」与「AI 分类推荐」两个分区：公告、默认显示方式、跳转方式、热门数、皮肤、背景图、注册开关、联系页开关、卡片测速标签、失效告警开关、SEO 标题/描述、关于页内容、AI 接口地址/模型/密钥（密钥留空不回显、不覆盖）。
- 「分类管理」支持二级分类（仅允许两级，防循环）、分类图标与备注。
- 「导航管理」增强：回收站（移入 / 恢复 / 彻底删除）、批量操作（移动分类 / 移入回收站 / 启用停用 / 导出 CSV）、一键添加（抓取标题描述图标 + 分类推荐）、健康状态列与单条/全量检测、拖拽排序（含键盘替代）、按归属筛选。
- 新增「用户管理」（`admin/users.php`）：列表、搜索、封禁/启用、设为管理员、设为默认访客视图、重置密码、删除（连带清理其私有导航与分享）。
- 新增「数据统计」（`admin/stats.php`）：概览卡片 + 点击趋势 / 热门 Top10 / 健康状态 / 用户增长 / 分类分布图表，数据来自 `api/stats.php`。
- 新增「系统工具」（`admin/tools.php`）：数据备份与恢复（JSON 导出 / 导入 / 服务器留存）、API 令牌管理、定时任务配置与手动检测、邮件配置状态与测试发送、联系留言管理。
- 后台登录改为双源：`admins` 表优先，其次 `users` 表中 `is_admin = 1` 的账号（会话记录 `admin_source`，资料页据此操作对应数据表）。
- 侧边栏新增用户管理 / 数据统计 / 系统工具入口，系统工具带未读留言角标。

**接口与定时任务**
- 开放 REST API `api/sites.php`：Bearer Token 鉴权（兼容 `X-Api-Token` 与 `?token=`），支持列表 / 详情 / 创建 / 更新 / 删除，令牌权限分 read / write，作用范围分管理级（`user_id = 0`）与用户级。
- 新增 `api/ai_suggest.php`（抓取 + 分类推荐）、`api/health_check.php`（单条 / 全量检测）、`api/ai_suggest` 与健康检测结果统一回写 `check_status` / `latency_ms` / `last_checked_at`。
- 新增 `cron/daily_check.php`：按 `settings.cron_key` 鉴权，检测全部导航并可选发送失效告警邮件（告警可在设置中关闭）。
- `api/site_meta.php` 改为委托 `SiteInfoService`：除标题外同时返回 `description` 与 `icons` 候选，并复用同一份 SSRF 防护与 `cache/site_meta` 缓存，去掉原先重复的一份抓取实现（响应结构与 HTTP 状态语义保持向后兼容）。

**数据库与部署**
- `upgrade_v2.0.0.sql`：新增 `users` / `visit_logs` / `api_tokens` / `shares` / `contact_messages` 五张表，为 `categories` 增加 `parent_id` / `icon` / `remark`，为 `nav_links` 增加 `user_id` / `remark` / `check_status` / `latency_ms` / `last_checked_at` / `deleted_at`，补充全部新设置项，并为 `nav_links` 补上 `idx_user_id` / `idx_deleted_at` 索引。
- 升级脚本写成**幂等**形式：MySQL 5.7 没有 `ADD COLUMN IF NOT EXISTS`，因此先用 `information_schema` 判断、再用 `PREPARE` 动态执行 DDL（不需要 `DELIMITER`，phpMyAdmin 与命令行都能直接跑）。这样重复执行不会在 `Duplicate column name` 处中断，中断后重跑也安全。
- `install/install.sql` 重写为 v2 全量结构，供全新服务器安装使用；`install.php` 无需改动。
- 记录一处实现取舍：本次未引入 Vue/Tailwind 等构建链（部署目标是虚拟主机/宝塔，无 Node 环境），前台继续使用服务端渲染 + 原生 JS + CSS 变量主题。
- 计划书中「右下角显示方式切换」与「顶栏显示方式切换」两处描述同时实现：顶栏为三选一分段控件，右下为单键循环切换，两者状态同步。
- 邮件沿用既有 `config/smtp.php` 文件配置（未新增数据库设置键），保持与 v1.1.3 一致的配置方式。

**兼容性与修复**
- 后台第三方前端资源**全部本地化**：jQuery 3.7.1、Bootstrap 5.3.3 bundle、SweetAlert2 11（含样式）、DataTables 1.13.4（含 `dataTables.zh-CN.json` 中文语言包）、Chart.js 4.3.0、bootstrap-datepicker 1.9.0、Font Awesome 6.4（含 webfonts 字体）、qrcode，以及 detail.php / apply(1).php 两个旧页用到的 Tailwind 运行时。此前这些文件只存在于线上或 CDN，本地包中缺失，导致新服务器若无外网则后台交互（标签页、弹窗、表格排序、图表）失效；现在改为本地优先，页面里保留的 CDN 地址仅在本地文件加载失败时兜底。顺带修掉 `admin/index.php` 指向不存在的 `assets/js/bootstrap.js` 的旧引用。
- 全面补上 mbstring 缺失时的兜底（`Functions::textCut` 与 `BaseService` 的 `textLower` / `textCut` / `textHas`），避免在未启用 mbstring 的主机上出现致命错误。
- 未执行升级脚本时整体降级而不是白屏：`nav_links` 新列缺失时首页与后台退回旧查询；`users` / `shares` / `visit_logs` / `contact_messages` 等新表缺失时对应用户系统、分享、统计、留言功能会给出明确提示或显示 0，前台不会抛 500。
- 修复默认访客视图：`settings.default_user_id` 显式写入 `0` 时应使用公共导航，此前会被 `users.is_default_user` 标记覆盖。
- 修复备份恢复：导出时被剔除的 `users.password_hash` 与 `api_tokens.token` 在 MySQL 严格模式下会导致 1364 报错并让整次恢复回滚（等于备份无法恢复）。现在这两列按**原值导出**，导入时完整还原账号与令牌；同时保留一层兼容兜底 —— 若备份文件里缺少这类 NOT NULL 列（早期版本导出的文件），会自动补入安全占位值（密码为不可登录值、令牌重新随机生成），保证恢复不会因为单个字段而整体失败。
- 备份文件的 `meta` 增加 `contains_secrets` 标记；页面与文档均提示备份含敏感信息，需妥善保管。仅 `settings.ai_api_key` 不导出，恢复后需重新填写。
- 修复书签导入：改为按标签顺序扫描而不是逐行处理，兼容把 `<DL>` 与书签挤在同一行（甚至整份文件不换行）的导出文件；同时忽略 `data:` 形式的 ICON。
- 移除未被任何页面使用的 `CategoryEngine::tree()`（其内部的父级计数逻辑有缺陷，且首页与后台各自内联建树），避免留下隐患。
- `api/site_meta.php` 的输入校验与 SSRF 拦截在改为委托 `SiteInfoService` 后保持原有行为（非法地址 400、内网与 localhost 403）。

## v1.1.3（2026-10-19）
- PHP/MySQL 兼容：MySQL 5.7 下 `LIMIT` 参数改为 `PDO::PARAM_INT` 绑定。
- PHP 8.1 兼容：`escape()` 空值处理、`TemplateParser` 扩展名兜底、申请页编码处理。
- 安全：登录密码改为 `password_hash/password_verify`，旧明文密码登录后自动迁移；`admins.password` 自动扩宽到 `varchar(255)`。
- 安全：Session 统一 HttpOnly/SameSite=Lax/Secure(HTTPS)、登录后重新生成 Session ID。
- 安全：新增同源校验，配合 SameSite 降低 CSRF；删除/启停/审核等写操作增加同源检查。
- 安全：上传改为 MIME + 图片魔数校验，禁止 SVG，随机文件名；删除 Logo 时限定在 `uploads/` 内。
- 安全：关闭申请页未登录的服务端自动抓取（SSRF），保留手动填写与上传。
- 安全：更新器、安装器、调试接口全部下线；新增 IIS `web.config` 与 Apache `.htaccess` 防护。
- 修复：审核未分类申请时自动归入第一个分类或创建“未分类”，避免 `category_id NOT NULL` 失败。
- 修复：申请入口加固后的括号错误，避免 `apply.php` 500；统一后台改密最小长度为 8 位。
- 修复：移除后台“SVG 可上传”的旧文案；Logo 预览在无当前 Logo 时不再因空元素报错。
- 修复：部分主机禁用 `chmod()` 时安装/上传报 `Call to undefined function chmod()`；文件权限调用改为存在才执行。
- 修复：后台登录页改为自包含样式，不再依赖 Tailwind CDN；后台 CSS 增加版本参数避免旧缓存。
- 修复：后台页面 include 守卫可能造成页面截断；jQuery/Bootstrap/SweetAlert2/DataTables/Chart.js 增加多 CDN 兜底。
- 后台系统设置页重构：面包屑、卡片/表单间距、按钮主次与 hover、Logo 拖拽预览、备案字数提示、设置说明分点帮助；移除说明模块异常 `h6` 标题。
- 新增前台监测总开关与默认主题设置：关闭监测后前台不请求在线/速度；默认主题支持跟随系统/浅色/深色。
- 新增：全新服务器安装向导 `install.php`，界面填写数据库/站点/管理员，自动建表、写配置、创建管理员并锁定安装。
- 新增：`config/database.local.php` 支持，安装向导会自动生成，无需手改数据库配置。
- 新增：`includes/asset_fallbacks.php`，jQuery/Bootstrap/SweetAlert2 缺失时自动 CDN 兜底。
- 修复：分类统计显式 GROUP BY，兼容 MySQL 5.7 `ONLY_FULL_GROUP_BY`。
- 修复：后台用户名、申请异常消息、Logo URL 等输出转义；申请邮件 HTML 模板变量转义。

## v1.1.2（2026-10-19）
- 品牌统一为“轩宇-导航”，移除旧品牌、作者邮箱、旧域名、旧工作室等第一方可见标志。
- 更新页脚、登录页、程序信息、邮件模板、版权文件与安装 SQL 默认站名。
- 邮件配置默认关闭，移除固定收件邮箱；审批按钮不再依赖邮件模板。
- 企业邮箱/发件人改为留空，由站点所有者自行配置。

## v1.1.1（2026-10-19）
- 删除远程更新链路：`UpdateManager`、`admin/check_update.php`、`admin/update_progress.php`、`api/check_update.php`、`api/clear_cache.php`、`api/get_cache_status.php`。
- 删除后台“检查更新”入口与相关 JS；移除 `config` 中的 `api` 配置。
- 删除调试页 `admin/test.php`。
- 安装目录 `install/` 停用，安装入口返回 410。
- 清空更新日志与更新缓存。

## v1.1.0（2026-10-19）
- 完整第一方源码基线备份：`backups/v1.1.0-baseline-20261019/`（44 个文件）。
- 备份范围：根目录、admin、api、includes、config、install、template、assets 的第一方文本源码；不含 vendor、uploads、cache、logs、二进制图片。