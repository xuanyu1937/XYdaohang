# 轩宇导航 XYdaohang

> 轻量网址导航站｜个人导航、全局语义拼音搜索、私密分组、拖拽批量管理

![Release](https://img.shields.io/github/v/release/xuanyu1937/XYdaohang)
![PHP](https://img.shields.io/badge/PHP-8.1-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-5.7%20%2F%208.0-4479A1?logo=mysql&logoColor=white)
![License](https://img.shields.io/badge/License-Apache--2.0-green)
![Platform](https://img.shields.io/badge/%E9%83%A8%E7%BD%B2-IIS%20%2F%20Apache%20%2F%20%E5%AE%9D%E5%A1%94-blue)

<p align="center">
<img src="docs/screenshots/home-light.png" alt="轩宇导航首页（浅色主题）" width="880"/>
</p>

<p align="center">
<sub>深色主题与三种卡片版式</sub><br/>
<img src="docs/screenshots/home-dark.png" alt="深色主题" width="430"/>
<img src="docs/screenshots/mode-list.png" alt="列表模式" width="430"/>
</p>

## 📌 导航

- [✨ 功能亮点](#-功能亮点)
- [⚙ 运行要求](#-运行要求)
- [📦 全新安装](#-全新安装)
- [🔄 版本升级](#-版本升级)
- [📁 目录说明](#-目录说明)
- [🔌 开放 API](#-开放-api)
- [⏰ 定时任务](#-定时任务)
- [🔒 安全说明](#-安全说明)

> ## ⚠️ 图标与交付硬规则（v2.19.2 事故后订立，必须遵守）
>
> 因把图标全量收敛到单点外部服务 `api.iowen.cn`，该服务证书过期导致全站图标变字母块（v2.19.2 P0 回归）。以下四条为强制规则，改图标或交付前务必复核：
>
> 1. **不要自评分、不要写分数、不要用截图打分归档、不要「低于 xx 继续改」**。该环节用户已取消，`docs/screens/*/score_*.json` 这类文件不要再产出。
> 2. **任何图片、字体、脚本都不许只依赖一个外部服务**。第三方图标服务（`NAV_ICON_PROXY`）只能是最后一道兜底、且必须可一键关闭；单点依赖一挂就是全站事故。
> 3. **图标加载失败不许 `removeChild`**。图片只允许 `opacity:0` 露出已有的 `.site-icon-letter` 字母块；删节点会让卡片结构、行高、后续换图逻辑一起坏掉。
> 4. **「收敛外站请求」靠本地缓存**（后台「批量补齐本地图标」→ `uploads/icons/`），不是把请求转给第三方代理。图标优先级：本地缓存 → 原站 https → 原站 http → 第三方兜底。
>
> 这套规则同步写在 `assets/js/nav.js` 文件头，两处须保持一致。
- [📜 更新日志](CHANGELOG.md)
- [❓ 常见问题](FAQ.md)
- [📄 许可证](#-许可证)

## ✨ 功能亮点

- **前台原生 HTML + CSS + JS，后端 PHP**：无 Node 构建链，适配虚拟主机与宝塔面板
- **全局搜索**：名称 / 别名 / 标签 / 简介 / 链接地址 / 拼音全拼与首字母联想、实时下拉候选、语义扩展（如「看视频的网站」）、最近搜索与隐私模式
- **快捷收录三步走**：搜索框粘贴网址 → 自动抓取标题、图标、描述并智能推荐分组 → 在收录工具框里校对后再落库；标题自动净化（去掉「- 某某官网」后缀）、重复收录拦截
- **三种卡片版式**：网格（浏览发现）、列表（单行四列、逐行右缘对齐）、紧凑（快速跳转，点击展开操作条）；星标收藏、悬停操作条、移动端长按菜单、右键上下文菜单、二维码分享
- **私密分组**：分组权限隔离（IDOR 防护），个人分组排序独立保存互不影响
- **整理模式**：拖拽排序、多选批量操作（移动 / 打标签 / 删除）、内联编辑、全站撤销恢复（Ctrl+Z）、批量粘贴导入
- **多用户系统**：注册登录、独立个人导航、浏览器书签导入、分享链接一键导入
- **主题与体验**：深浅色模式、多配色皮肤、3D 卡片动效、全站响应式（360px 起可用）
- **链接健康检测**：定时测速，卡片展示延迟与状态，失效自动告警邮件

## ⚙ 运行要求

- PHP 8.1（需 PDO_MySQL，建议启用 curl、mbstring、fileinfo）
- MySQL 5.7 或 8.0（utf8mb4；8.0 已实测）
- IIS 或 Apache；IIS 使用根目录 `web.config`，Apache 使用根目录 `htaccess`（部署时改名为 `.htaccess`）

> 说明：部分主机未启用 mbstring 时功能仍可运行（内部已做兜底），但中文截断只能按字节近似处理，仍建议开启。

## 📦 全新安装

1. 从 [Releases](https://github.com/xuanyu1937/XYdaohang/releases/latest) 下载最新安装包并解压到网站根目录。
2. 浏览器访问 `install.php`，在界面填写数据库、站点名称、管理员账号。
3. 安装程序自动建表（已是 v2 全量结构）、写 `config/database.local.php`、创建管理员并锁定安装。
4. 安装完成后删除 `install.php` 和 `install/` 目录。
5. 确认 `uploads/`、`cache/`、`logs/` 可写。

> 后台用到的 jQuery / Bootstrap / DataTables / Chart.js / SweetAlert2 / Font Awesome / datepicker 已随包放在 `assets/` 下，服务器无外网也能正常使用；页面里保留的 CDN 地址仅在本地文件缺失时兜底。
>
> **v2.18.4 国内网络适配**：兜底 CDN 已换成 `cdn.bootcdn.net` / `cdn.staticfile.org`，默认搜索引擎为百度 / 搜狗 / `cn.bing.com`，图标兜底用 `api.iowen.cn`，更新检查走国内镜像；不依赖 Google、DuckDuckGo、cdnjs、jsdelivr 等境外服务。国内主机可直接部署，无需代理；若 GitHub Releases 页面本身打不开，请用国内镜像站或线下传包，站点运行不依赖 GitHub。

## 🔄 版本升级

> 所有升级操作前请**先备份数据库**（导出 SQL 或整库快照）。

### 通用规则

- 找不到对应段落时：**覆盖代码文件 → 清理 `cache/` → 强制刷新（Ctrl+F5）** 即可
- `upgrade_*.sql` 多为幂等 UPDATE / 索引脚本；`upgrade_v2.18.1.sql` 中的 `ADD COLUMN` 在列已存在时会报 `Duplicate column`，忽略即可
- 数据库变更版本只有两个：`v2.16.0`（`upgrade_v2.16.0.sql`，两个索引）与 `v2.18.1`（`upgrade_v2.18.1.sql`，`skipped` 枚举 + `skip_check` 列）；**v2.18.2 / v2.18.3 / v2.18.4 / v2.18.5 / v2.18.6 / v2.18.7 / v2.18.8 / v2.18.9 / v2.18.10 / v2.18.11 / v2.18.12 / v2.18.13 / v2.18.14 / v2.18.15 / v2.18.16 / v2.18.17 / v2.18.18 / v2.18.19 / v2.18.21 无任何数据库变更**

### 升级到当前版本 v2.19.9（2026-12-27）

| 你的当前版本 | 需要执行的 SQL | 说明 |
| --- | --- | --- |
| v2.18.1 ~ v2.18.6 | 无 | 直接覆盖文件，清 `cache/`、Ctrl+F5 |
| v2.18.0 及更早 | `upgrade_v2.18.1.sql` | 先执行 SQL，再覆盖文件 |
| v2.15.2 及更早 | `upgrade_v2.16.0.sql` + `upgrade_v2.18.1.sql` | 按版本顺序各执行一次 |

> 已在 v2.18.1 执行过 `upgrade_v2.18.1.sql` 的站点，升到 v2.18.2 ~ v2.18.27 及 v2.19.0 / v2.19.1 / v2.19.2 **不需要再执行任何 SQL**。全新安装直接用 `install/install.sql`（v2.18.4 修订已内置 `skip_check` 列与 `skipped` 枚举）。
>
> **v2.19.6 停用图标本地化**：不再把外链 / 空图标下载到本地，后台入口、CLI、服务类一并物理删除；已本地化条目用 `logo_remote` 还原回外链（SQL 见 CHANGELOG）。`logo_remote` 列保留不删。覆盖文件后需在主机执行还原 SQL；其余版本无表结构变更。
>
> **v2.19.9（2026-12-27）**：修复收录申请/留言/访问日志 IP 恒为 `127.0.0.1`——统一 `getClientIp()` 口径（优先 `CF-Connecting-IP` → `X-Real-IP` → `X-Forwarded-For` 取首个公网 IP，逐级校验），申请入库与限流、访问日志、分享去重、访客统计、课表登录 IP 展示全部统一。
> **无需执行 SQL**，覆盖文件后 Ctrl+F5 强刷即可；线上要显示真实 IP 还需 CDN/反向代理回源透传 `X-Forwarded-For`（配置后无需再改代码）。
>
> **v2.19.11（2026-12-27）**：审计收口版——重复收录归一化合并（新增 `nav_link_dupes` 映射表，**代码自动建表，无需执行 SQL**；301 落库、六处同源、各写入入口拦截）、非公开条目真 404 与计数同源、favicon 去 iowen 两级链、`apply(1).php` 直访 301、协议自适应 sitemap/robots、详情页去 jQuery/Bootstrap 改原生 JS、拼音库彻底按需、412px 页头重叠修复、静态资源长缓存（`.htaccess`）；覆盖文件后 Ctrl+F5 强刷即可。IIS 静态长缓存/证书/回源透传等服务器层项需站长面板配置。
>
> **v2.19.8（2026-12-03）**：修复手机端卡片主体偶发空白——全站移除 `content-visibility` / `contain-intrinsic-size`（卡片与分组的渲染跳过导致偶发空白），只删这 4 段规则，不动网格列宽/间距/圆角/颜色/字号。**无需执行 SQL**，覆盖文件后 Ctrl+F5 强刷即可。

**v2.19.x / v2.18.x 版本序列**（完整清单见 [CHANGELOG.md](CHANGELOG.md) / [UPLOAD_LIST.md](UPLOAD_LIST.md)）：

| 版本 | 一句话 |
| --- | --- |
| v2.19.11 | **审计收口版**：重复收录归一化合并（`nav_link_dupes` 自动建表、301 落库、六处同源、批量录入/API/审核拦截）、非公开条目真 404、favicon 去 iowen 两级链、`apply(1).php` 禁直访、协议自适应 sitemap/robots、详情页去 jQuery/Bootstrap、拼音彻底按需、412px 页头重叠修复；**无需执行 SQL** |
| v2.19.10 | **收录申请防刷**：同一 IP 一小时内最多提交 5 次申请（按 `applications` 表实际记录计数，不受清 cookie 绕过）；**无需执行 SQL** |
| v2.19.9 | **首页体验与口径修复 + IP 修复**：页头一级入口、搜索面板误报修复、收藏角标按 is_starred 计数、数字口径标注；统一 `getClientIp()` 代理头优先并校验（收录申请/访问日志/分享去重/访客统计/后台登录 IP）；**无需执行 SQL** |
| v2.19.8 | **修复手机端卡片主体偶发空白**：全站移除 `content-visibility` / `contain-intrinsic-size` 4 段规则（卡片与分组）；**无需执行 SQL** |
| v2.19.7 | **清理归档 + 入场动画重播 + SW 改 SWR**：删除 docs/screens 历史截图与 SCORE/API 旧快照；模式切换重播卡片入场动画（尊重 reduced-motion）；Service Worker 静态资源改 stale-while-revalidate，修复手机端旧缓存卡旧脚本；无数据库变更 |
| v2.19.6 | **停用图标本地化**：后台批量补齐 / 外链本地化入口、CLI、服务类物理删除；已本地化条目按 `logo_remote` 还原外链；渲染兜底链不变 |
| v2.19.5 | **UI/UX 打磨**：边框对比度过 3:1、手机卡片间距归 4/8 节奏、按压反馈、热门条常显翻页按钮、圆角收口令牌、卡片 stagger 入场动画、引擎弹窗统一、索引站标 24px；无数据库变更 |
| v2.19.4 | **站内图标走相对路径**：`getLogoUrl()` 把 `uploads/*` 输出为 `/uploads/*`，不再拼协议域名，避开 https 证书失效导致的 http→https 升级裂图；一处改全站生效，前端加载逻辑未动 |
| v2.19.3 | **图标本地化（数据变更）**：外链 logo 下载到 uploads/icons 并回写，原值存 logo_remote 供回滚；新增后台按钮与 CLI；加载逻辑一行未动（需执行一条 ADD COLUMN） |
| v2.19.2 | **P0 回归修复**：图标去掉 api.iowen.cn 单点依赖，恢复本地缓存→原站https/http→可关闭第三方四级兜底；失败只隐身不删节点 |
| v2.19.1 | P0/P1 改造：前台列表去 SELECT *、visit_logs 日志清理、SVG 口径统一、静态资源长缓存规则、域名规范化占位规则、申请页 SEO |
| v2.18.0 | 图标抓取重写、开放 API 收录自动补图标/分组/标签、首页首屏瘦身、PWA 添加到桌面 |
| v2.18.1 | 自定义 404/500、SEO 四件套、无障碍、图标本地化与后台批量补齐、首页按需加载、匿名短缓存、内网跳过检测（**v2.18.x 中唯一需要执行 SQL 的版本**） |
| v2.18.2 | 修复卡片瘦身移除 `data-url` 导致全站卡片发灰 |
| v2.18.3 | 卡片显示真实网速（毫秒 + 快/一般/慢）；按 claude-seo 审计补 JSON-LD、站点索引页、动态 sitemap、canonical/og、面包屑、`llms.txt` |
| v2.18.4 | 国内网络适配：去 Google / DuckDuckGo / cdnjs / jsdelivr，改搜狗 + `cn.bing.com` + bootcdn/staticfile + 国内更新镜像 |
| v2.18.5 | 星标可取消且按浏览者计算、加载更多测速、文字对比度、后台浅色侧栏、表单可访问名、筛选栏焦点冲突、响应头与 CSP |
| v2.18.6 | 卡片菜单两页统一 7 项并修手机端缺项、手机端 logo 放大、顶部按钮与用户下拉跨页统一、暗色对比度补强 |
| v2.18.7 | 移动端首屏节奏：搜索区到分类标签间距 54→12px、sticky 吸顶无缝隙、桌面间距保持不变 |
| v2.18.21 | 遗留问题11-13修复（悬浮零重叠/截断标点/热门条层级）+ 自审评分制 |
| v2.18.19 | 遗留问题1-6/10修复（布局宽度/边框同源/品牌块归位）+ 自审评分制 |
| v2.18.18 | 全站标识统一（盾牌+令牌蓝）+ 自审评分制 |
| v2.18.17 | 登录态一致性 + 悬浮遮挡 + 边界可见性，自审至 99 分 |
| v2.18.16 | 修复 + 自行部署 + 线上自审闭环 |
| v2.18.15 | 控件系统统一与跨页一致性修复 |
| v2.18.14 | 品牌块视觉统一（美观度迭代第 2 轮） |
| v2.18.13 | 移动端列表塌陷修复 + 热门访问与列表紧凑化 |
| v2.18.12 | UI 细节修复：列表分组卡/内缩线、收藏按钮居中、Logo 铺满、搜索图标不重叠、测速四档配色 |
| v2.18.11 | 视觉协调性修复：搜索框/品牌块/移动端列表（P0）、浮层卡/详情页/索引页暗色/统一header（P1）、主题色/404居中/分组间距/横滑暗示（P2） |
| v2.18.10 | 版式层改造收尾：后台登录页补引入样式表（P0）、皮肤选择器下线（P1）、画布满屏白 + 统一分节语法（P1）、交互与排版九项（P2） |
| v2.18.9 | 无障碍收尾：覆盖页面扩至 28 页，修 `apply.php` 4 个 critical（表单标签关联/select 命名）与 8 处对比度不足 |
| v2.18.8 | 全站苹果风格统一：单一 token 源、交互色收敛 `#0066cc`、渐变/阴影/3D/spring 下线、圆角五档、正文 17px/1.47、状态色中性化 |

> **v2.17.0 已回滚、从未发布**，版本序列从 v2.16.5 直接到 v2.18.0，不是漏发。

**部署方式**：推荐后台「系统工具 → 在线更新」上传整包并勾选「强制覆盖」，更新包不会覆盖 `config/database.local.php` 与 `uploads/`；也可按 [UPLOAD_LIST.md](UPLOAD_LIST.md) 手动覆盖。

### 从 v2.8.x 升级到 v2.9.0

1. 在 phpMyAdmin 左侧先点选站点数据库，再执行 `upgrade_v2.8.1.sql`
   （脚本名带 2.8.1，实际适用 **v2.8.0 / v2.8.1 → v2.9.0**；幂等，全部为 UPDATE / INSERT...SELECT，重复执行不会产生重复数据）。
2. 上传 v2.9.0 文件覆盖旧版本。
3. 清理 `cache/` 目录，前台强制刷新（Ctrl+F5）。

> v2.8.1 之前的旧版脚本误用 `a.password_hash`（admins 表列名为 `password`），执行会报 `#1054 Unknown column`；若你手里是旧脚本请改用仓库内当前的 `upgrade_v2.8.1.sql`（已修正并加宽 password 列）。

### 从 v2.7.0 升级到 v2.8.0

1. 在 phpMyAdmin 左侧先点选站点数据库，再执行 `upgrade_v2.8.0.sql`（幂等，新建 `search_engines` 和 `user_search_engines` 两张表）。
2. 上传 v2.8.0 文件覆盖旧版本。
3. 清理 `cache/` 目录，前台强制刷新（Ctrl+F5）。

### 从 v2.6.x 升级到 v2.7.0

1. 上传 v2.7.0 文件覆盖旧版本。
2. **无需执行升级脚本**（`tags`、`alias` 字段已在 v2.5.0 存在，v2.7.0 无数据库结构变更）。
3. 清理 `cache/` 目录，前台强制刷新（Ctrl+F5）。

### 从 v2.5.x 升级到 v2.6.0

1. 在 phpMyAdmin 左侧先点选站点数据库，再执行 `upgrade_v2.6.0.sql`（幂等）。
2. 上传 v2.6.0 文件覆盖旧版本。
3. 清理 `cache/` 目录，前台强制刷新（Ctrl+F5）。

> v2.6.1、v2.6.2 无数据库结构变更，覆盖代码并清理 `cache/` 即可。

### 从 v2.4.x 升级到 v2.5.0

1. 上传 v2.5.0 文件覆盖旧版本。
2. 用 phpMyAdmin / 命令行执行 `upgrade_v2.5.0.sql`
   —— 仅新增 `nav_links.alias`（别名）、`nav_links.tags`（标签）两个可空列，不删除、不修改任何数据。
3. 清理 `cache/` 目录，前台强制刷新（Ctrl+F5）。
4. 可选：在后台「导航管理 → 编辑」为常用网址补充别名与标签，搜索联想会更精准。

### 更早版本

- **v2.2.x → v2.3.0**：执行 `upgrade_v2.3.0.sql`（新增 `users.footer_copyright` 列），覆盖代码；进入「系统设置 → 备案与版权」配置全站底部版权。
- **v2.1.x → v2.2.x**：执行 `upgrade_v2.2.0.sql`（新增 `users.reset_token_hash`、`users.reset_expires` 两列及索引）。若需「忘记密码」邮件重置，进入「系统工具 → 邮件设置与测试」填写 SMTP。
- **v2.0.x → v2.1.0**：执行 `upgrade_v2.1.0.sql`（新增 `users.avatar`、`categories.user_id`、`categories.is_private` 三列及索引）。
- **v1.1.x → v2.0.0**：覆盖代码（不要上传 `backups/`），执行 `upgrade_v2.0.0.sql`（幂等，只新增表、列、索引与设置项）；刷新后台，进入「系统设置 → 前台体验」按需开启公告、注册、联系页等。

## 📁 目录说明

- `index.php`：前台导航首页（左侧分类索引 + 分组卡片 + 热门区）
- `login.php` / `register.php` / `logout.php` / `my.php`：前台用户登录、注册、退出、个人导航管理
- `share.php`：分享链接预览页（可一键导入他人导航）
- `about.php` / `contact.php`：关于页与联系留言页
- `install.php`：全新服务器安装向导（安装后删除）
- `detail.php`：旧版详情页（保留兼容）
- `apply.php` / `apply(1).php`：收录申请入口（自动抓取已关闭）
- `admin/`：后台管理（含 `users.php` 用户管理、`stats.php` 数据统计、`tools.php` 系统工具）
- `cron/daily_check.php`：链接健康检测定时任务（按 `settings.cron_key` 鉴权）
- `api/`：
  - `site_meta.php`：前台标题异步抓取（公网地址、无跳转、超时、缓存）
  - `track_click.php`：点击量统计（v2 起同时写入 `visit_logs`）
  - `auth.php` / `user_sites.php`：前台用户认证与个人导航增删改排序（支持 `batch_move` / `batch_delete` / `batch_tag` / `batch_add` / `star` / `move` / `quick_add` / `quick_preview` 批量、快捷与收录预览操作）
  - `share.php` / `bookmark_import.php`：分享生成与导入、浏览器书签导入
  - `contact.php`：联系留言
  - `ai_suggest.php` / `health_check.php` / `stats.php`：后台抓取推荐、健康检测、统计
  - `search_index.php`：按当前视图可见性输出搜索索引 JSON（供非首页搜索面板使用）
  - `sites.php`：开放 REST API（Bearer Token 鉴权）
- `assets/`：前台主题样式与脚本；后台第三方依赖（jQuery、Bootstrap、SweetAlert2、DataTables、Chart.js、Font Awesome 等）已全部本地化，服务器无外网也能正常使用后台
- `includes/`：公共函数、配置、模板解析、服务层（`Services.php`）
- `config/`：站点、数据库、邮件、版本配置
- `template/mail/`：邮件通知模板（留言通知等）
- `docs/`：文档与 README 截图
- `backups/`：**本地源码备份，不要上传到线上**
- `install/`：安装用 SQL 与锁文件

## 🔌 开放 API

1. 后台「系统工具 → API 令牌管理」创建令牌，选择权限与过期时间（令牌明文只在创建时显示一次）。
2. 调用示例：
   ```bash
   curl -H "Authorization: Bearer <token>" "https://你的域名/api/sites.php?page=1&size=20"
   ```
3. 权限与范围：
   - `read` 只能读取，`write` 可增删改。
   - 令牌的 `user_id` 为 0 时是**管理级**：可读写公共导航与全部条目。
   - 令牌的 `user_id` 大于 0 时：只能读写该用户自己的条目。
4. 接口：`GET` 列表 / 详情（`?id=`）、`POST` 创建、`PUT` 更新、`DELETE` 删除。请求体支持 JSON 与表单编码。
5. Apache/IIS 的 `/api/sites` 短地址重写规则已写在 `htaccess` / `web.config` 中（可选，也可直接用 `/api/sites.php`）。

## ⏰ 定时任务

- 地址：`/cron/daily_check.php?key=<定时密钥>`（密钥在「系统工具 → 定时任务」生成）
- 宝塔配置：`计划任务 → 访问 URL`，建议每天 1~2 次。
- 已登录后台的管理员直接访问该地址也可执行。
- 检测结果会写入 `nav_links.check_status` / `latency_ms` / `last_checked_at`；存在失效链接且配置了 SMTP 时会发送告警邮件（可在「系统设置 → 前台体验」关闭告警）。

## 🔒 安全说明

- 远程更新、调试页已移除；后台入口仅保留登录页。
- 后台密码使用 `password_hash`；首次用旧明文密码登录会自动迁移。
- 后台登录支持双源：`admins` 表优先，其次 `users` 表中 `is_admin = 1` 的账号。
- 前台用户密码同样使用 `password_hash`，长度 8-72 位；封禁用户无法登录且会被自动登出。
- 所有写操作均有同源校验；Session 使用 HttpOnly + SameSite=Lax。
- 上传口径（全站统一）：**前台用户上传仅允许位图与 ICO**（JPG/PNG/GIF/WEBP/ICO，校验 MIME 与图片魔数，禁 SVG）；**后台远程抓取的 SVG 经校验后仅作 `<img>` 图片引用**，配合 uploads 目录的 nosniff + CSP 隔离，不执行其中脚本。
- 数据库口令支持 `NAV_DB_HOST`、`NAV_DB_NAME`、`NAV_DB_USER`、`NAV_DB_PASS` 环境变量覆盖。
- `config/`、`includes/`、`install/`、`backups/`、`logs/`、`cache/`、`vendor/` 已通过 IIS/Apache 规则禁止直访。
- 备份文件（`系统工具 → 数据备份` 导出的 JSON）**包含用户密码哈希与 API 令牌原文**，请当作敏感资料保管。

## 📜 更新日志

- 完整变更记录见 [CHANGELOG.md](CHANGELOG.md)
- 版本发布与安装包下载见 [Releases](https://github.com/xuanyu1937/XYdaohang/releases)

当前版本：`VERSION` / `config/version.php` / `includes/bootstrap.php` / `includes/ConfigManager.php` / `api/index.php` = **2.19.11**（2026-12-27）；静态资源 `?v=` 与 PWA 缓存名同为 `2.19.11`。

## 📄 许可证

本项目基于 [Apache License 2.0](LICENSE) 开源。
