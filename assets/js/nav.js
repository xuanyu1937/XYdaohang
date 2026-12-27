/* ==========================================================================
   轩宇-导航 · 前台交互（v2.0.0）
   - 明暗主题 / 配色皮肤 / 显示方式（网格·列表·紧凑）
   - 左侧分类索引栏（二级折叠、移动端抽屉）
   - 分组化搜索与分类筛选
   - favicon 多级兜底、可用性与响应速度检测
   - 官网标题异步校正、点击量统计
   - 卡片 3D 悬浮倾斜、回到顶部

   ⚠️ 不许再犯的硬规则（v2.19.2 · 因 api.iowen.cn 单点证书过期致全站图标变字母块事故订立）
   1. 不要自评分、不要写分数、不要用截图打分归档、不要「低于 xx 继续改」。
      用户已取消这个环节，docs/screens 各子目录下的 score_*.json 不要再产出。
   2. 任何图片、字体、脚本都不许只依赖一个外部服务。第三方图标服务只能是最后一道
      兜底、且必须可一键关闭；单点依赖一挂就是全站事故（本次根因）。
   3. 图标加载失败时不许 removeChild。图片只允许 opacity:0 露出已有的 .site-icon-letter
      字母块；删节点会让卡片结构、行高、后续换图逻辑一起坏掉。
   4. 要「收敛外站请求」，不是把请求转给第三方代理。优先级：历史遗留本地兼容路径
      （uploads/icons/）→ 原站 https → 原站 http → 第三方兜底；后台不再批量下载图标到本地。
   本文件与 README 的规则同步维护；任何图标改动不得违背以上四条。
   ========================================================================== */

(function () {
    'use strict';

    var root = document.documentElement;
    var body = document.body;

    var themeToggle = document.getElementById('themeToggle');
    var themeColorMeta = document.getElementById('themeColor');
    var searchInput = document.getElementById('siteSearch');
    var searchClear = document.getElementById('searchClear');
    var searchSubmit = document.getElementById('searchSubmit');
    var searchEngine = document.getElementById('searchEngine');
    var searchEngineToggle = document.getElementById('searchEngineToggle');
    var searchEngineMenu = document.getElementById('searchEngineMenu');
    var searchEngineLabel = document.getElementById('searchEngineLabel');
    var railNav = document.getElementById('railNav');
    var railOpen = document.getElementById('railOpen');
    var railClose = document.getElementById('railClose');
    var railBackdrop = document.getElementById('railBackdrop');
    var railCurrent = document.getElementById('railCurrent');
    var mobileCats = document.getElementById('mobileCats');
    var mobileCatsTrack = document.getElementById('mobileCatsTrack');
    var mobileCatsMore = document.getElementById('mobileCatsMore');
    var sectionTitle = document.getElementById('sectionTitle');
    var sectionCount = document.getElementById('sectionCount');
    var sectionAside = document.getElementById('sectionAside');
    var emptyState = document.getElementById('emptyState');
    var emptyTitle = document.getElementById('emptyTitle');
    var emptyText = document.getElementById('emptyText');
    var emptyReset = document.getElementById('emptyReset');
    var filterBar = document.getElementById('filterBar');
    var filterBarWrap = document.getElementById('filterBarWrap');
    var filterKeyword = document.getElementById('filterKeyword');
    var filterKeywordText = document.getElementById('filterKeywordText');
    var filterCategory = document.getElementById('filterCategory');
    var filterCategoryText = document.getElementById('filterCategoryText');
    var filterResetAll = document.getElementById('filterResetAll');
    // 记录初始空状态文案：登录用户与访客的引导语不同，由服务端渲染后在这里缓存
    var emptyDefaultTitle = emptyTitle ? emptyTitle.textContent : '';
    var emptyDefaultText = emptyText ? emptyText.textContent : '';
    var toTop = document.getElementById('toTop');
    var modeCycle = document.getElementById('modeCycle');
    var hotStrip = document.querySelector('.hot-strip');
    var userMenu = document.getElementById('userMenu');

    var MODES = ['grid', 'list', 'compact'];

    /* ----------------------------------------------------------------------
       v2.16.1：手机端彻底移除卡片悬停操作条

       背景：只靠 CSS 的 @media (hover: none) and (pointer: coarse) 在部分环境
       会失效——微信 / UC / QQ 内置浏览器常把 pointer 报成 fine，iPadOS 桌面版
       UA 更是 hover: hover。这些设备上卡片右侧那排小按钮会一直挂在外面。

       做法：多信号判定，命中后直接把 .card-actions 从 DOM 删掉，任何 CSS
       覆盖都救不回来；后续若视图切换重建卡片，用 MutationObserver 补刀。
       星标 .card-star 是状态标识而非操作按钮，必须保留，不在移除范围内。
       ---------------------------------------------------------------------- */

    function hasTouchInput() {
        return ('ontouchstart' in window) || (navigator.maxTouchPoints || 0) > 0;
    }

    function isTouchUI() {
        var mq = window.matchMedia;

        if (mq && (mq('(pointer: coarse)').matches || mq('(hover: none)').matches)) {
            return true;
        }

        /* 兜底：能触摸 + 窄视口。阈值放宽到 1180，覆盖 iPad 竖屏 / 横屏；
           带触屏的笔记本（1366 以上、hover 可用）不会命中，操作条照常保留。 */
        return hasTouchInput() && window.innerWidth <= 1180;
    }

    function purgeCardActions() {
        var nodes = document.querySelectorAll('.card-actions');
        var i;

        for (i = nodes.length - 1; i >= 0; i--) {
            if (nodes[i].parentNode) {
                nodes[i].parentNode.removeChild(nodes[i]);
            }
        }

        return nodes.length;
    }

    (function initTouchUI() {
        if (!isTouchUI()) {
            return;
        }

        root.classList.add('is-touch-ui');
        purgeCardActions();

        /* 视图切换 / 搜索过滤若重建卡片，补一刀 */
        if (!window.MutationObserver || !document.body) {
            return;
        }

        var observer = new MutationObserver(function (records) {
            var need = false;
            var i;
            var j;
            var added;
            var node;

            for (i = 0; i < records.length && !need; i++) {
                added = records[i].addedNodes;

                for (j = 0; j < added.length; j++) {
                    node = added[j];

                    if (node.nodeType !== 1) {
                        continue;
                    }

                    if ((node.classList && node.classList.contains('card-actions'))
                        || (node.querySelector && node.querySelector('.card-actions'))) {
                        need = true;
                        break;
                    }
                }
            }

            if (need) {
                purgeCardActions();
            }
        });

        observer.observe(document.body, { childList: true, subtree: true });
    })();

    // 默认搜索引擎（兜底，API 加载失败时使用）
    var SEARCH_ENGINES = {
        site:   { label: '站内', placeholder: '搜索网站或粘贴网址', url: '' },
        baidu:  { label: '百度', placeholder: '在百度中搜索', url: 'https://www.baidu.com/s?wd=' },
        bing:   { label: '必应', placeholder: '在必应中搜索', url: 'https://cn.bing.com/search?q=' },
        sogou:  { label: '搜狗', placeholder: '在搜狗中搜索', url: 'https://www.sogou.com/web?query=' }
    };

    var cardObserver = null;

    if ('IntersectionObserver' in window) {
        cardObserver = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) {
                    return;
                }

                cardObserver.unobserve(entry.target);
                activateCard(entry.target);
            });
        }, { root: null, rootMargin: '300px 0px', threshold: 0.01 });
    }

    var cards = toArray(document.querySelectorAll('.site-card'));
    var groups = toArray(document.querySelectorAll('.link-group'));
    var hotItems = toArray(document.querySelectorAll('.hot-item'));
    var totalCards = cards.length;

    var state = { category: 'all', query: '' };
    var searchTimer = null;
    var prefersReducedMotion = window.matchMedia &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var MOBILE_QUERY = '(max-width: 960px)';

    function toArray(list) {
        return Array.prototype.slice.call(list);
    }

    function qsa(selector, scope) {
        return toArray((scope || document).querySelectorAll(selector));
    }

    function store(key, value) {
        try {
            localStorage.setItem(key, value);
        } catch (error) {
            /* 隐私模式下 localStorage 不可用时仅当前页面生效 */
        }
    }

    function isMobileLayout() {
        return window.matchMedia && window.matchMedia(MOBILE_QUERY).matches;
    }

    /* ----------------------------------------------------------------------
       主题
       ---------------------------------------------------------------------- */

    function applyTheme(theme) {
        var next = theme === 'dark' ? 'dark' : 'light';
        root.setAttribute('data-theme', next);

        if (themeColorMeta) {
            themeColorMeta.setAttribute('content', next === 'dark' ? '#000000' : '#ffffff');
        }

        if (themeToggle) {
            var label = next === 'dark' ? '切换到浅色模式' : '切换到深色模式';
            themeToggle.setAttribute('aria-label', label);
            themeToggle.setAttribute('title', label);
            themeToggle.setAttribute('aria-pressed', next === 'dark' ? 'true' : 'false');
        }
    }

    applyTheme(root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light');

        if (themeToggle) {
            themeToggle.addEventListener('click', function () {
                var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
                applyTheme(next);
                store('xy-nav-theme', next);

                // 点击反馈：图标做一次旋转进场，让「已切换」这件事看得见
                themeToggle.classList.remove('is-switching');
                // 强制回流，保证连续点击也能重放动画
                void themeToggle.offsetWidth;
                themeToggle.classList.add('is-switching');
                window.setTimeout(function () {
                    themeToggle.classList.remove('is-switching');
                }, 520);
            });
        }

    /* ----------------------------------------------------------------------
       显示方式：网格 / 列表 / 紧凑
       ---------------------------------------------------------------------- */

    /* 重播卡片入场动画：applyMode 只改 data-mode 不重建 DOM，
       CSS 的 card-enter 不会二次触发；用户主动切换模式时手动重播一次。
       只重置内联 animation（样式表上的 card-enter 220ms/--a-ease 与
       --enter-index 错开逻辑保持原样），不碰卡片上已有的 --enter-index 变量。 */
    function replayCardEnter() {
        /* 尊重减少动态效果偏好：开启时完全不重播 */
        if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        var cards = qsa('.site-grid > .site-card');
        if (!cards.length) {
            return;
        }

        /* 先统一置 none，强制一次回流，再清空内联值让样式表动画重新生效 */
        cards.forEach(function (card) {
            card.style.animation = 'none';
        });
        void cards[0].offsetWidth;
        cards.forEach(function (card) {
            card.style.animation = '';
        });
    }

    function applyMode(mode, animate) {
        var next = MODES.indexOf(mode) === -1 ? 'grid' : mode;
        root.setAttribute('data-mode', next);

        qsa('.mode-btn').forEach(function (button) {
            button.classList.toggle('is-active', button.getAttribute('data-mode') === next);
        });

        if (modeCycle) {
            modeCycle.setAttribute('title', '当前：' + modeLabel(next) + '（点击切换）');
        }

        /* 通知卡片交互：切换模式后收起紧凑模式里已展开的操作条 */
        document.dispatchEvent(new CustomEvent('nav:modechange', { detail: { mode: next } }));

        if (animate) {
            replayCardEnter();
        }
    }

    function modeLabel(mode) {
        if (mode === 'list') {
            return '列表显示';
        }

        if (mode === 'compact') {
            return '紧凑显示';
        }

        return '网格显示';
    }

    function setMode(mode, persist, animate) {
        applyMode(mode, animate);

        if (persist !== false) {
            store('xy-nav-mode', root.getAttribute('data-mode'));
        }
    }

    qsa('.mode-btn').forEach(function (button) {
        button.addEventListener('click', function () {
            setMode(button.getAttribute('data-mode'), true, true);
        });
    });

    if (modeCycle) {
        modeCycle.addEventListener('click', function () {
            var current = root.getAttribute('data-mode');
            var index = MODES.indexOf(current === null ? 'grid' : current);
            var next = MODES[(index + 1) % MODES.length];
            setMode(next, true, true);
        });
    }

    /* 首屏初始化：不传 animate，避免重复触发入场动画 */
    setMode(root.getAttribute('data-mode') || 'grid', false);

    /* ----------------------------------------------------------------------
       分类索引栏
       ---------------------------------------------------------------------- */

    function toggleGroup(group, open) {
        var sub = group.querySelector('.rail-sub');
        var item = group.querySelector(':scope > .rail-item') || group.querySelector('.rail-item');

        group.classList.toggle('is-open', open);

        if (sub) {
            sub.hidden = !open;
        }

        if (item) {
            item.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
    }

    function openRail() {
        body.classList.add('rail-open');

        if (railBackdrop) {
            railBackdrop.hidden = false;
        }

        if (railClose) {
            railClose.focus();
        }
    }

    function closeRail() {
        if (!body.classList.contains('rail-open')) {
            return;
        }

        body.classList.remove('rail-open');

        if (railBackdrop) {
            railBackdrop.hidden = true;
        }
    }

    if (railOpen) {
        railOpen.addEventListener('click', openRail);
    }

    if (railClose) {
        railClose.addEventListener('click', closeRail);
    }

    if (railBackdrop) {
        railBackdrop.addEventListener('click', closeRail);
    }

    if (railNav) {
        railNav.addEventListener('click', function (event) {
            var item = event.target.closest ? event.target.closest('.rail-item') : null;

            if (!item) {
                return;
            }

            var group = item.closest('.rail-group');
            var caretClick = event.target.closest && event.target.closest('.rail-caret');

            // 点击折叠箭头只负责展开/收起，不改变当前分类。
            if (caretClick && group) {
                toggleGroup(group, !group.classList.contains('is-open'));
                return;
            }

            setCategory(item.getAttribute('data-category'), true);

            if (group && group.classList.contains('has-children')) {
                toggleGroup(group, true);
            }

            if (isMobileLayout()) {
                closeRail();
            }
        });
    }

    if (mobileCats) {
        mobileCats.addEventListener('click', function (event) {
            var chip = event.target.closest ? event.target.closest('.mcat') : null;

            if (!chip) {
                return;
            }

            // 再次点击当前分类时返回「全部」，方便单手快速切回。
            var target = chip.classList.contains('is-active') && chip.getAttribute('data-category') !== 'all'
                ? 'all'
                : chip.getAttribute('data-category');

            setCategory(target, true);
        });
    }

    if (mobileCatsMore) {
        mobileCatsMore.addEventListener('click', openRail);
    }

    function syncMobileChips(category) {
        if (!mobileCats) {
            return;
        }

        qsa('.mcat').forEach(function (chip) {
            var active = chip.getAttribute('data-category') === category;
            chip.classList.toggle('is-active', active);
            chip.setAttribute('aria-selected', active ? 'true' : 'false');

            if (!active || !mobileCatsTrack) {
                return;
            }

            var chipLeft = chip.offsetLeft;
            var chipRight = chipLeft + chip.offsetWidth;
            var viewLeft = mobileCatsTrack.scrollLeft;
            var viewRight = viewLeft + mobileCatsTrack.clientWidth;

            if (chipLeft < viewLeft + 8) {
                mobileCatsTrack.scrollTo({ left: Math.max(0, chipLeft - 12), behavior: 'smooth' });
            } else if (chipRight > viewRight - 8) {
                mobileCatsTrack.scrollTo({ left: chipRight - mobileCatsTrack.clientWidth + 12, behavior: 'smooth' });
            }
        });
    }

    function markActiveRail(category) {
        var activeItem = null;

        qsa('.rail-item').forEach(function (item) {
            var active = item.getAttribute('data-category') === category;
            item.classList.toggle('is-active', active);

            if (active) {
                activeItem = item;
            }
        });

        // 移动端横向分类条同步选中态，并把它滚动到可视区域内。
        syncMobileChips(category);

        // 选中子分类时同步展开其父分组。
        if (activeItem && activeItem.classList.contains('is-sub')) {
            var parentGroup = activeItem.closest('.rail-group');

            if (parentGroup) {
                toggleGroup(parentGroup, true);
            }
        }

        if (railCurrent) {
            var label = activeItem
                ? (activeItem.getAttribute('data-name') || '全部')
                : '全部';

            railCurrent.textContent = label;
        }

        return activeItem;
    }

    /* ----------------------------------------------------------------------
       筛选：搜索 + 分类，按分组控制可见性
       ---------------------------------------------------------------------- */

    function gridInScope(grid, category) {
        if (category === 'all') {
            return true;
        }

        if (grid.getAttribute('data-grid-category') === category) {
            return true;
        }

        // 选中一级分类时，其下二级分类的网格也应一并展示。
        var group = grid.closest('.link-group');

        return !!(group && group.getAttribute('data-category') === category);
    }

    // 分类名映射：搜索时命中「分类/分组名称」（rail 侧栏自带 data-category / data-name）
    var categoryNameById = {};

    qsa('.rail-item').forEach(function (item) {
        var id = item.getAttribute('data-category');

        if (id && id !== 'all') {
            categoryNameById[id] = item.getAttribute('data-name') || '';
        }
    });

    function cardHaystack(card) {
        var catId = card.getAttribute('data-category') || '';

        return [
            card.getAttribute('data-name') || '',
            card.getAttribute('data-title') || '',
            card.getAttribute('data-domain') || '',
            card.getAttribute('data-host') || '',
            card.getAttribute('data-description') || '',
            card.getAttribute('data-url') || '',
            card.getAttribute('data-tags') || '',
            card.getAttribute('data-alias') || '',
            categoryNameById[catId] || ''
        ].join(' ').toLowerCase();
    }

    /* 自然语言语义扩展：search.js 加载后提供意图词典（单关键词时生效） */
    function semanticTermsOf() {
        if (!window.XYSearchSemantic || !state.query || state.query.indexOf(' ') !== -1) {
            return null;
        }

        try {
            var terms = window.XYSearchSemantic(state.query);

            return (terms && terms.length) ? terms : null;
        } catch (error) {
            return null;
        }
    }

    function cardMatches(card) {
        if (!state.query) {
            return true;
        }

        var terms = state.query.split(/\s+/).filter(function (term) {
            return term.length > 0;
        });

        if (terms.length === 0) {
            return true;
        }

        var haystack = cardHaystack(card);

        var direct = terms.every(function (term) {
            if (haystack.indexOf(term) !== -1) {
                return true;
            }

            return cardPinyin(card).indexOf(term) !== -1;
        });

        if (direct) {
            return true;
        }

        // 语义扩展：如「看视频的网站」→ 命中 视频/影视/电影 等扩展关键词
        var semanticTerms = semanticTermsOf();

        if (!semanticTerms) {
            return false;
        }

        return semanticTerms.some(function (term) {
            return haystack.indexOf(term) !== -1 || cardPinyin(card).indexOf(term) !== -1;
        });
    }

    // v2.16.0 · 拼音库改为按需加载后，这里不能再在脚本解析时一次性定值，
    // 否则 pinyin-pro 晚于 nav.js 到达时永远为 false，拼音搜索直接失效。
    function pinyinSupportedNow() {
        return typeof window.pinyinPro !== 'undefined' &&
            typeof window.pinyinPro.pinyin === 'function';
    }


    function cardPinyin(card) {
        if (card.__pinyinCache !== undefined) {
            return card.__pinyinCache;
        }

        var cache = '';

        if (pinyinSupportedNow()) {
            var source = (card.getAttribute('data-name') || '') + ' ' +
                (card.getAttribute('data-title') || '');

            if (/[\u3400-\u9fff]/.test(source)) {
                try {
                    var full = window.pinyinPro.pinyin(source, {
                        toneType: 'none',
                        type: 'string'
                    }).toLowerCase().replace(/[^a-z0-9]+/g, '');

                    var abbr = window.pinyinPro.pinyin(source, {
                        pattern: 'first',
                        toneType: 'none',
                        type: 'string'
                    }).toLowerCase().replace(/[^a-z0-9]+/g, '');

                    cache = full + ' ' + abbr;
                } catch (error) {
                    cache = '';
                }
            }
        }

        card.__pinyinCache = cache;
        return cache;
    }

    function applyFilters() {
        var visibleTotal = 0;
        /* v2.18.10：与左侧分类索引同源的总数。索引给的是该分类的全部站点数，
           而 visibleTotal 只是首屏已渲染的卡片数（大分类会被"加载更多"分页），
           两者混用会出现"索引 104、标题 20"的口径分裂。 */
        var declaredTotal = 0;
        var filtering = state.category !== 'all' || state.query !== '';

        groups.forEach(function (group) {
            var groupVisible = 0;
            var grids = qsa('.site-grid', group);

            grids.forEach(function (grid) {
                var inScope = gridInScope(grid, state.category);
                var gridVisible = 0;

                qsa('.site-card', grid).forEach(function (card) {
                    var show = inScope && cardMatches(card);
                    card.hidden = !show;

                    if (show) {
                        gridVisible++;
                    }
                });

                grid.hidden = gridVisible === 0;
                groupVisible += gridVisible;
            });

            // 二级分组标题跟随其后的网格一起显示/隐藏。
            toArray(group.children).forEach(function (node) {
                if (!node.classList.contains('group-subhead')) {
                    return;
                }

                var next = node.nextElementSibling;
                node.hidden = !next || next.hidden;
            });

            var groupHidden = groupVisible === 0;
            group.hidden = groupHidden;
            visibleTotal += groupVisible;

            if (!groupHidden) {
                var headCounter = qsa('.group-count', group)[0];
                var headTotal = headCounter
                    ? parseInt(headCounter.getAttribute('data-group-total') || '', 10)
                    : NaN;
                declaredTotal += isNaN(headTotal) ? groupVisible : headTotal;
            }

            var counter = qsa('.group-count', group)[0];

            if (counter) {
                /* v2.18.10：分组计数与左侧分类索引必须同源。
                   索引显示的是该分类的站点总数，而此前这里被覆盖成
                   「首屏可见卡片数」，于是索引 104、分组 20，看起来像两个数。
                   现在：未筛选时显示 data-group-total（PHP 输出的分类总数，
                   与索引同源）；只有在关键词/分类筛选时才显示匹配数。 */
                if (!filtering) {
                    var declTotal = parseInt(counter.getAttribute('data-group-total') || '', 10);
                    counter.textContent = isNaN(declTotal) ? groupVisible : declTotal;
                } else {
                    counter.textContent = groupVisible;
                }
            }
        });

        if (sectionTitle) {
            if (state.query) {
                /* v2.11.0：搜索结果本身就按分组展示，分组名即层级。
                   再叠一个「搜索结果」总标题属于重复，这里直接隐藏，
                   右侧「N 个网站」计数保留，作为结果量反馈。 */
                sectionTitle.style.display = 'none';
            } else {
                sectionTitle.style.display = '';

                if (state.category !== 'all') {
                    var activeItem = qsa('.rail-item.is-active')[0];
                    sectionTitle.textContent = activeItem
                        ? (activeItem.getAttribute('data-name') || '全部网站')
                        : '全部网站';
                } else {
                    sectionTitle.textContent = '全部网站';
                }
            }
        }

        if (sectionCount) {
            /* 关键词搜索时显示真实命中数；分类浏览时显示与左侧索引一致的总数。 */
            sectionCount.textContent = '当前视图 ' + (state.query ? visibleTotal : declaredTotal) + ' 个';
        }
        /* v2.18.16 提交2：头部「当前视图 N 个」与 sectionCount 同源，随筛选/搜索同步。 */
        var jsVisibleCount = document.querySelector('.js-visible-count');
        if (jsVisibleCount) {
            jsVisibleCount.textContent = state.query ? visibleTotal : declaredTotal;
        }

        /* 排序切换在筛选状态下仍然可用：用户在筛选结果里也可能想换排序方式 */

        if (hotStrip) {
            hotStrip.hidden = filtering;
        }

        if (emptyState) {
            emptyState.hidden = visibleTotal !== 0;
        }

        if (visibleTotal === 0 && emptyState) {
            if (state.query) {
                if (emptyTitle) emptyTitle.textContent = '没有找到匹配的网站';
                if (emptyText) emptyText.textContent = '换个关键词试试，或清除筛选查看全部网站。';
            } else if (state.category !== 'all') {
                if (emptyTitle) emptyTitle.textContent = '该分类下暂无网站';
                if (emptyText) emptyText.textContent = '切换其他分类看看，或查看全部网站。';
            } else {
                // 用页面初始文案（区分登录用户/访客）作为兜底，不再写死后台提示
                if (emptyTitle) emptyTitle.textContent = emptyDefaultTitle;
                if (emptyText) emptyText.textContent = emptyDefaultText;
            }
        }

        if (emptyReset) {
            emptyReset.hidden = totalCards === 0;
        }

        syncFilterBar();
    }

    /**
     * 筛选状态条：把「当前在筛选什么、命中多少条」讲清楚，并提供一键清除入口。
     */
    function syncFilterBar() {
        if (!filterBar) {
            return;
        }

        var hasKeyword = !!state.query;
        var hasCategory = state.category !== 'all';
        var filtering = hasKeyword || hasCategory;

        /* 折叠用 Grid 0fr → 1fr 过渡（见 nav.css），这里只切 data-open，不碰 hidden，
           否则 display:none 会让过渡失效 */
        if (filterBarWrap) {
            (function (wrap, open) {
                wrap.setAttribute('data-open', open ? '1' : '0');
                wrap.setAttribute('aria-hidden', open ? 'false' : 'true');

                /* v2.18.5 · aria-hidden="true" 里还留着可聚焦的「清除筛选」按钮，
                   axe 会报 aria-hidden-focus；inert 把整块移出 Tab 顺序，
                   同时保留 grid-template-rows 折叠过渡（不能用 display:none）。
                   老浏览器没有 inert 时逐个把内部控件 tabindex 设为 -1，并记住原值。 */
                if ('inert' in wrap) {
                    wrap.inert = !open;
                    return;
                }

                var focusables = wrap.querySelectorAll('button, [href], input, select, textarea, [tabindex]');

                for (var i = 0; i < focusables.length; i++) {
                    var el = focusables[i];

                    if (open) {
                        var saved = el.getAttribute('data-inert-tabindex');

                        if (saved !== null) {
                            el.setAttribute('tabindex', saved);
                            el.removeAttribute('data-inert-tabindex');
                        } else {
                            el.removeAttribute('tabindex');
                        }
                    } else {
                        var previous = el.getAttribute('tabindex');

                        if (previous !== null) {
                            el.setAttribute('data-inert-tabindex', previous);
                        }

                        el.setAttribute('tabindex', '-1');
                    }
                }
            })(filterBarWrap, !!filtering);
        }

        /* 选定单一分类时，顶部大标题已经说明分类，再隐藏各分组的小标题避免重复；
           关键词筛选可能同时命中多个分组，保留分组标题仍有意义 */
        if (root) {
            root.classList.toggle('is-single-category', hasCategory);
        }

        if (filterKeyword) {
            filterKeyword.hidden = !hasKeyword;
        }

        if (filterKeywordText && hasKeyword) {
            filterKeywordText.textContent = searchInput ? searchInput.value.trim() : state.query;
        }

        var activeItem = qsa('.rail-item.is-active')[0];
        var catName = activeItem ? (activeItem.getAttribute('data-name') || '') : '';

        if (filterCategory) {
            filterCategory.hidden = !hasCategory || !catName;
        }

        if (filterCategoryText && catName) {
            filterCategoryText.textContent = catName;
        }
    }

    function clearAllFilters() {
        if (searchInput) {
            searchInput.value = '';
        }

        state.query = '';
        updateSearchClear();
        restoreGroups();
        setCategory('all', true);
    }

    /* v2.11.0：筛选栏只保留一个「清除筛选」按钮，不再与 chip 内的 × 重复。
       两个 chip 现在是纯状态展示，清空统一走 clearAllFilters()。 */
    if (filterResetAll) {
        filterResetAll.addEventListener('click', clearAllFilters);
    }

    function setCategory(category, shouldApply) {
        state.category = category || 'all';
        markActiveRail(state.category);

        if (shouldApply !== false) {
            applyFilters();

            // 分类切换后平滑滚动到结果区域顶部（快速定位，减少翻找）
            var target = document.getElementById('siteMain');
            if (target && typeof target.scrollIntoView === 'function') {
                target.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }
    }

    function updateSearchClear() {
        if (searchClear) {
            searchClear.hidden = !searchInput || searchInput.value.length === 0;
        }
    }

    /* ----------------------------------------------------------------------
       服务端搜索（v2.18.1）
       首页只渲染每组前 12 条，原来的纯 DOM 过滤只能搜到已加载的那部分，
       关键词改为请求 api/home_list.php?q=，命中结果替换掉分组区，
       清空关键词时把原始分组 DOM 还原回来（不用重新请求）。
       ---------------------------------------------------------------------- */

    var searchState = { seq: 0, active: false, saving: null };

    function searchResultsBox() {
        var box = document.getElementById('searchResults');

        if (!box) {
            box = document.createElement('div');
            box.id = 'searchResults';
            box.className = 'link-sections';
            box.hidden = true;

            var sections = document.getElementById('linkSections');

            if (sections && sections.parentNode) {
                sections.parentNode.insertBefore(box, sections);
            }
        }

        return box;
    }

    function restoreGroups() {
        var sections = document.getElementById('linkSections');
        var box = document.getElementById('searchResults');

        if (box) {
            box.hidden = true;
            box.innerHTML = '';
        }

        if (sections) {
            sections.hidden = false;
        }

        searchState.active = false;

        var empty = document.getElementById('emptyState');
        if (empty) {
            empty.hidden = true;
        }
    }

    function renderSearchResults(keyword, data) {
        var sections = document.getElementById('linkSections');
        var box = searchResultsBox();

        if (!box) {
            return;
        }

        if (sections) {
            sections.hidden = true;
        }

        box.innerHTML = data.html || '';
        box.hidden = false;
        searchState.active = true;

        var found = toArray(qsa('.site-card', box));
        found.forEach(function (card) {
            cards.push(card);
            watchCard(card);
        });

        initFavicons();

        var empty = document.getElementById('emptyState');
        if (empty) {
            empty.hidden = found.length > 0;
        }

        if (emptyTitle && found.length === 0) {
            emptyTitle.textContent = '没有找到匹配的网站';
            emptyText.textContent = '换个关键词试试，或清除筛选查看全部网站。';
        }

        if (sectionCount) {
            sectionCount.textContent = '当前视图 ' + (data.total || 0) + ' 个';
        }
        var jsVisibleCount2 = document.querySelector('.js-visible-count');
        if (jsVisibleCount2) {
            jsVisibleCount2.textContent = data.total || 0;
        }

        if (sectionTitle) {
            sectionTitle.style.display = 'none';
        }
    }

    function runSearch(keyword) {
        var text = (keyword || '').trim();

        if (text === '') {
            // v2.18.1 修复：清空时必须同步重置 state.query，否则 applyFilters
            // 仍按上一个关键词做 DOM 过滤，分组会被永久隐藏只剩个别卡片。
            state.query = '';
            restoreGroups();
            applyFilters();
            return;
        }

        if (text.length > 60) {
            text = text.slice(0, 60);
        }

        var seq = ++searchState.seq;

        fetch('api/home_list.php?q=' + encodeURIComponent(text) + '&limit=50', {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        }).then(function (resp) {
            if (!resp.ok) { throw new Error('HTTP ' + resp.status); }
            return resp.json();
        }).then(function (data) {
            // 只认最后一次输入，防止慢请求把新结果覆盖掉
            if (seq !== searchState.seq || !data || !data.ok) {
                return;
            }

            state.query = text.toLowerCase();
            renderSearchResults(text, data);
        }).catch(function () {
            if (seq === searchState.seq) {
                // 接口挂了退回本地过滤，至少还能用已有卡片搜
                state.query = text.toLowerCase();
                applyFilters();
            }
        });
    }

    function commitSearch() {
        if (!searchInput) {
            return;
        }

        if (searchTimer) {
            clearTimeout(searchTimer);
            searchTimer = null;
        }

        runSearch(searchInput.value);
    }

    /* ----------------------------------------------------------------------
       搜索方式：站内 / 百度 / 必应 / Google（支持用户自定义 & 全局默认）
       ---------------------------------------------------------------------- */

    function readStoredEngine() {
        try {
            return localStorage.getItem('xy-nav-engine') || 'site';
        } catch (error) {
            return 'site';
        }
    }

    var currentEngine = SEARCH_ENGINES[readStoredEngine()] ? readStoredEngine() : 'site';

    /**
     * 渲染搜索引擎菜单
     */
    function renderEngineMenu() {
        if (!searchEngineMenu) {
            return;
        }

        // 清空现有选项
        searchEngineMenu.innerHTML = '';

        Object.keys(SEARCH_ENGINES).forEach(function (key) {
            var engine = SEARCH_ENGINES[key];
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'search-engine-option' + (key === currentEngine ? ' is-active' : '');
            btn.setAttribute('role', 'menuitemradio');
            btn.setAttribute('data-engine', key);
            btn.setAttribute('aria-checked', key === currentEngine ? 'true' : 'false');

            var nameSpan = document.createElement('span');
            nameSpan.className = 'search-engine-name';
            nameSpan.textContent = engine.label;

            var descSpan = document.createElement('span');
            descSpan.className = 'search-engine-desc';
            descSpan.textContent = engine.url ? '新标签页打开' : '筛选已收录网站';

            btn.appendChild(nameSpan);
            btn.appendChild(descSpan);
            searchEngineMenu.appendChild(btn);
        });

        // 添加"管理搜索引擎"入口（仅登录用户可见）
        if (typeof window.NAV_USER_ID !== 'undefined' && window.NAV_USER_ID > 0) {
            var manageBtn = document.createElement('button');
            manageBtn.type = 'button';
            manageBtn.className = 'search-engine-option search-engine-manage';
            manageBtn.setAttribute('role', 'menuitem');
            manageBtn.innerHTML = '<span class="search-engine-name">⚙ 管理搜索引擎</span><span class="search-engine-desc">添加、编辑、排序</span>';
            manageBtn.addEventListener('click', function () {
                closeEngineMenu();
                openSeModal();
            });
            searchEngineMenu.appendChild(manageBtn);
        }

        // 重新绑定选项点击事件
        qsa('.search-engine-option:not(.search-engine-manage)', searchEngineMenu).forEach(function (option) {
            option.addEventListener('click', function () {
                applyEngine(option.getAttribute('data-engine'));
                closeEngineMenu();

                if (searchInput) {
                    searchInput.focus();
                }
            });
        });
    }

    /**
     * 共享的搜索引擎请求：nav.js 与 search.js 都会用到同一份数据，
     * 挂在 window 上复用同一个 Promise，避免首屏重复请求同一接口。
     */
    function fetchEngines(force) {
        if (force || !window.__xyEnginesPromise) {
            window.__xyEnginesPromise = fetch('api/user_search_engines.php', {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            })
                .then(function (resp) {
                    if (!resp.ok) throw new Error('HTTP ' + resp.status);
                    return resp.json();
                });
        }

        return window.__xyEnginesPromise;
    }

    /**
     * 从 API 加载搜索引擎列表（用户自定义优先，否则全局默认）
     */
    function loadSearchEngines(force) {
        fetchEngines(force === true)
            .then(function (data) {
                window.__xyEngines = data;

                if (!data.ok || !data.engines || !data.engines.length) {
                    return;
                }

                // 重建 SEARCH_ENGINES
                var newEngines = {};
                data.engines.forEach(function (e) {
                    var key = e.id;
                    newEngines[key] = {
                        label: e.name,
                        placeholder: e.url_template
                            ? '在 ' + e.name + ' 中搜索'
                            : '搜索网站或粘贴网址',
                        url: e.url_template
                    };
                });

                SEARCH_ENGINES = newEngines;

                // 校正当前选中的引擎
                if (!SEARCH_ENGINES[currentEngine]) {
                    currentEngine = 'site';
                }

                renderEngineMenu();
                applyEngine(currentEngine, false);

                if (typeof window.CustomEvent === 'function') {
                    window.dispatchEvent(new CustomEvent('xy:engines', { detail: data }));
                }
            })
            .catch(function () {
                // API 失败时清除缓存，避免后续复用这个失败态；同时回落到硬编码默认值
                window.__xyEnginesPromise = null;
                renderEngineMenu();
                applyEngine(currentEngine, false);
            });
    }

    function applyEngine(engine, persist) {
        if (!SEARCH_ENGINES[engine]) {
            engine = 'site';
        }

        currentEngine = engine;

        if (searchEngineLabel) {
            searchEngineLabel.textContent = SEARCH_ENGINES[engine].label;
        }

        if (searchInput) {
            searchInput.setAttribute('placeholder', SEARCH_ENGINES[engine].placeholder);
        }

        qsa('.search-engine-option', searchEngineMenu).forEach(function (option) {
            var active = option.getAttribute('data-engine') === engine;
            option.classList.toggle('is-active', active);
            option.setAttribute('aria-checked', active ? 'true' : 'false');
        });

        if (persist !== false) {
            store('xy-nav-engine', engine);
        }
    }

    function closeEngineMenu() {
        if (searchEngineMenu) {
            searchEngineMenu.hidden = true;
        }

        if (searchEngineToggle) {
            searchEngineToggle.setAttribute('aria-expanded', 'false');
        }
    }

    function openExternalSearch() {
        if (!searchInput) {
            return;
        }

        var keyword = searchInput.value.trim();

        if (keyword === '') {
            searchInput.focus();
            return;
        }

        var engine = SEARCH_ENGINES[currentEngine];

        if (!engine || !engine.url) {
            commitSearch();
            return;
        }

        // 支持 {q} 占位符，兼容旧版直接拼接 URL
        var url;
        if (engine.url.indexOf('{q}') !== -1) {
            url = engine.url.replace('{q}', encodeURIComponent(keyword));
        } else {
            url = engine.url + encodeURIComponent(keyword);
        }

        window.open(url, '_blank', 'noopener');
    }

    if (searchEngineToggle && searchEngineMenu) {
        searchEngineToggle.addEventListener('click', function (event) {
            event.stopPropagation();
            var open = searchEngineMenu.hidden;
            searchEngineMenu.hidden = !open;
            searchEngineToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });

        document.addEventListener('click', function (event) {
            if (!searchEngineMenu.hidden && searchEngine && !searchEngine.contains(event.target)) {
                closeEngineMenu();
            }
        });
    }

    // 先用默认值渲染（避免 API 加载延迟时菜单为空）
    renderEngineMenu();
    applyEngine(currentEngine, false);
    // 异步加载用户自定义 / 全局默认搜索引擎
    loadSearchEngines();

    /* ----------------------------------------------------------------------
       v2.9.2 · 「这串输入是网址而不是关键词」
       搜索框里粘贴网址时，交给 initUrlQuickSave 走收藏动线；
       此时不能再把它当关键词去过滤列表，否则筛选状态条会出现
       「关键词：https://xxx」，看着像是搜不到结果。
       ---------------------------------------------------------------------- */
    function looksLikeUrl(value) {
        var text = String(value || '').trim();

        if (!text || /\s/.test(text)) {
            return false;
        }

        return /^(?:https?:\/\/)?(?:[\w-]+\.)+[a-z]{2,}(?::\d{2,5})?(?:[/?#]\S*)?$/i.test(text);
    }

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            updateSearchClear();

            if (searchTimer) {
                clearTimeout(searchTimer);
                searchTimer = null;
            }

            // 网址态不参与站内筛选：清掉上一个关键词，把列表还原
            if (looksLikeUrl(searchInput.value)) {
                if (state.query !== '') {
                    state.query = '';
                    applyFilters();
                }

                return;
            }

            // v2.18.1：搜索改走服务端，防抖放宽到 300ms，避免每敲一个字就打一次接口
            searchTimer = setTimeout(commitSearch, 300);
        });

        searchInput.addEventListener('search', function () {
            if (!searchInput.value) {
                state.query = '';
                updateSearchClear();
                restoreGroups();
                applyFilters();
            }
        });

        searchInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                // 网址态由 initUrlQuickSave 在捕获阶段接管收藏，这里不再当关键词提交
                if (looksLikeUrl(searchInput.value)) {
                    return;
                }

                event.preventDefault();

                if (currentEngine !== 'site') {
                    openExternalSearch();
                } else {
                    commitSearch();
                }
            } else if (event.key === 'Escape') {
                // 分两段：第一次 Esc 只收起联想并保留筛选结果，再按一次才清空关键词。
                // 避免用户在联想面板里按 Esc 时，结果区被一起清空而"闪回全部网站"。
                var suggestPanel = document.querySelector('.search-bar .ss-panel');

                // 联想面板由 search.js 统一渲染，状态以其可见性为准
                if (suggestPanel && !suggestPanel.hidden) {
                    event.preventDefault();
                    event.stopPropagation();
                    suggestPanel.hidden = true;
                    return;
                }

                event.preventDefault();

                if (searchInput.value !== '') {
                    event.preventDefault();
                    searchInput.value = '';
                    state.query = '';
                    updateSearchClear();
                    restoreGroups();
                    applyFilters();
                    return;
                }

                // 已经清空：再按一次才退出输入框
                searchInput.blur();
            }
        });
    }

    if (searchClear) {
        searchClear.addEventListener('click', function () {
            if (searchInput) {
                searchInput.value = '';
                searchInput.focus();
            }

            state.query = '';
            updateSearchClear();
            restoreGroups();
            applyFilters();
        });
    }

    if (searchSubmit) {
        searchSubmit.addEventListener('click', function () {
            if (currentEngine !== 'site') {
                openExternalSearch();
                return;
            }

            commitSearch();

            var main = document.getElementById('siteMain');

            if (main && typeof main.scrollIntoView === 'function') {
                main.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    }

    /* ----------------------------------------------------------------------
       卡片排序：常用优先（服务端默认）/ 名称排序，仅影响展示顺序，不改动数据
       ---------------------------------------------------------------------- */

    var sortButtons = qsa('.section-tool[data-sort]');
    var sortMode = 'clicks';

    function naturalCompare(a, b) {
        // 名称排序按「自然序」：数字与中英文混排时更符合直觉（如 2 排在 10 前面）
        return a.localeCompare(b, 'zh-Hans-CN', { numeric: true, sensitivity: 'base' });
    }

    function applySort(mode) {
        sortMode = mode === 'name' ? 'name' : 'clicks';

        qsa('.site-grid').forEach(function (grid) {
            var cardsInGrid = toArray(grid.querySelectorAll('.site-card'));

            cardsInGrid.sort(function (a, b) {
                if (sortMode === 'name') {
                    var nameA = (a.getAttribute('data-name') || '').trim();
                    var nameB = (b.getAttribute('data-name') || '').trim();
                    var byName = naturalCompare(nameA, nameB);

                    if (byName !== 0) {
                        return byName;
                    }
                }

                var clicksA = parseInt(a.getAttribute('data-clicks') || '0', 10) || 0;
                var clicksB = parseInt(b.getAttribute('data-clicks') || '0', 10) || 0;

                return clicksB - clicksA;
            });

            cardsInGrid.forEach(function (card) {
                grid.appendChild(card);
            });
        });

        sortButtons.forEach(function (btn) {
            var active = btn.getAttribute('data-sort') === sortMode;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });

        try {
            localStorage.setItem('xy-nav-sort', sortMode);
        } catch (error) {
            // 隐私模式下 localStorage 可能不可写，忽略即可
        }
    }

    sortButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            applySort(btn.getAttribute('data-sort'));
        });
    });

    try {
        var savedSort = localStorage.getItem('xy-nav-sort');

        if (savedSort === 'name' || savedSort === 'clicks') {
            applySort(savedSort);
        }
    } catch (error) {
        // 忽略
    }

    if (emptyReset) {
        emptyReset.addEventListener('click', function () {
            if (searchInput) {
                searchInput.value = '';
            }

            state.query = '';
            updateSearchClear();
            restoreGroups();
            setCategory('all', true);
        });
    }

    // 空状态里的「创建我的导航 / 登录」入口，直接拉起同一个登录注册弹窗
    qsa('[data-empty-auth]').forEach(function (trigger) {
        trigger.addEventListener('click', function () {
            var triggerBtn = document.getElementById('authTrigger');

            if (!triggerBtn) {
                return;
            }

            var tab = trigger.getAttribute('data-empty-auth');
            var modal = document.getElementById('authModal');

            if (modal && (tab === 'register' || tab === 'login')) {
                modal.setAttribute('data-open-tab', tab);
            }

            triggerBtn.click();
        });
    });

    document.addEventListener('keydown', function (event) {
        if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.altKey) {
            return;
        }

        var target = event.target;
        var typing = target && (
            target.tagName === 'INPUT' ||
            target.tagName === 'TEXTAREA' ||
            target.isContentEditable
        );

        if (event.key === '/' && !typing && searchInput) {
            event.preventDefault();
            searchInput.focus();
            searchInput.select();
        }
    });

    updateSearchClear();
    setCategory('all', false);
    applyFilters();

    /* v2.16.0 · 拼音库是异步按需加载的：它到达时如果用户已经在搜，
       重算一次过滤，否则首屏结果会一直停在「只认汉字」的降级状态 */
    window.addEventListener('xy:pinyin-ready', function () {
        cards.forEach(function (card) {
            delete card.__pinyinCache;
        });

        applyFilters();
    });

    /* ----------------------------------------------------------------------
       公告滚动：按文本长度调整时长，避免长文本一闪而过
       ---------------------------------------------------------------------- */

    (function initAnnouncement() {
        var text = document.querySelector('.announce-text');

        if (!text || !text.classList.contains('is-scrolling')) {
            return;
        }

        var width = text.scrollWidth || 0;

        if (width > 0) {
            var seconds = Math.max(18, Math.round(width / 42));

            if (seconds !== 26) {
                text.style.animationDuration = seconds + 's';
            }
        }
    })();

    /* ----------------------------------------------------------------------
       favicon：本地缓存 → 原站 https → 原站 http → 第三方兜底 → 首字母块
       （v2.19.2 恢复三级回退，失败只隐身不删节点，见文件头硬规则）
       ---------------------------------------------------------------------- */

    /* v2.18.0 · favicon 懒加载：仅当图片接近视口时才挂 data-src 兜底链 */
    var faviconObserver = null;

    if ('IntersectionObserver' in window) {
        faviconObserver = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) {
                    return;
                }

                faviconObserver.unobserve(entry.target);
                loadFavicon(entry.target);
            });
        }, { root: null, rootMargin: '200px 0px', threshold: 0 });
    }

    function loadFavicon(img) {
        if (!img || img.getAttribute('data-fav-done') === '1') {
            return;
        }
        img.setAttribute('data-fav-done', '1');
        img.setAttribute('decoding', 'async');
        img.setAttribute('referrerpolicy', 'no-referrer');
        img.setAttribute('width', '44');
        img.setAttribute('height', '44');

        /* 兜底链直接读 DOM：site_card.php / sites.php 已经把链写在 data-src/data-fb1..fb4。
           http 源统一升到 https 再试，避免上 https 后被混合内容拦。 */
        var chain = ['data-src', 'data-fb1', 'data-fb2', 'data-fb3', 'data-fb4']
            .map(function (k) { return (img.getAttribute(k) || '').trim(); })
            .filter(function (u) { return u !== ''; })
            .map(function (u) { return u.indexOf('http://') === 0 ? 'https://' + u.slice(7) : u; });

        if (chain.length === 0) {
            img.style.opacity = '0';   /* 只隐藏，不删除，字母块自己会露出来 */
            return;
        }

        var i = 0;
        function tryNext() {
            if (i >= chain.length) {
                img.style.opacity = '0';   /* 全链失败：保留节点，露出字母块 */
                return;
            }
            img.src = chain[i];
        }

        img.addEventListener('load', function () {
            if (img.naturalWidth <= 1 || img.naturalHeight <= 1) {
                i++;
                tryNext();
                return;
            }
            img.classList.add('is-loaded');
            img.style.opacity = '';
        });
        img.addEventListener('error', function () {
            i++;
            tryNext();
        });

        tryNext();
    }

    function initFavicons() {
        qsa('.site-favicon').forEach(function (img) {
            if (img.getAttribute('data-fav-done') === '1') {
                return;
            }

            if (faviconObserver) {
                faviconObserver.observe(img);
            } else {
                loadFavicon(img);
            }
        });
    }

    /* ----------------------------------------------------------------------
       分组「加载更多」（v2.18.1）
       首屏每组只给 12 条，剩下的按需向 api/home_list.php 取，
       卡片 HTML 由服务端用同一个模板生成，直接插进现有网格即可复用懒加载。
       ---------------------------------------------------------------------- */

    function appendCards(grid, html) {
        var holder = document.createElement('div');
        holder.innerHTML = html;

        var added = toArray(holder.children);

        added.forEach(function (card, index) {
            card.style.setProperty('--enter-index', String(index % 12));
            grid.appendChild(card);
            cards.push(card);
            totalCards++;
        });

        return added;
    }

    function initGroupMore() {
        qsa('.group-more-btn').forEach(function (btn) {
            if (btn.getAttribute('data-bound') === '1') {
                return;
            }

            btn.setAttribute('data-bound', '1');

            btn.addEventListener('click', function (event) {
                // 按钮在分组标题区的操作条附近，冒泡上去会被分类/排序等委托监听当成一次空白点击
                event.preventDefault();
                event.stopPropagation();

                if (btn.getAttribute('data-busy') === '1') {
                    return;
                }

                var category = btn.getAttribute('data-more-category') || '0';
                var offset = parseInt(btn.getAttribute('data-more-offset') || '0', 10);
                var total = parseInt(btn.getAttribute('data-more-total') || '0', 10);
                var grid = qsa('.site-grid[data-grid-category="' + category + '"]')[0];
                var box = btn.parentNode;

                if (!grid) {
                    return;
                }

                btn.setAttribute('data-busy', '1');
                btn.disabled = true;
                btn.textContent = '加载中…';

                var done = function () {
                    btn.removeAttribute('data-busy');
                    btn.disabled = false;
                };

                fetch('api/home_list.php?group=' + encodeURIComponent(category) +
                    '&offset=' + offset + '&limit=12', {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' }
                }).then(function (resp) {
                    if (!resp.ok) { throw new Error('HTTP ' + resp.status); }
                    return resp.json();
                }).then(function (data) {
                    if (!data || !data.ok) { throw new Error('bad'); }

                    var added = appendCards(grid, data.html || '');

                    added.forEach(watchCard);

                    initFavicons();

                    var next = offset + added.length;
                    btn.setAttribute('data-more-offset', String(next));
                    btn.setAttribute('data-more-total', String(data.total || total));

                    if (grid.hasAttribute('hidden')) {
                        grid.hidden = false;
                    }

                    if (!data.has_more || added.length === 0) {
                        box.hidden = true;
                    }

                    btn.textContent = '加载更多（还有 ' + Math.max(0, (data.total || total) - next) + ' 个）';
                    done();

                    // 新卡片要按当前筛选/分类重新判定一次显隐
                    applyFilters();
                }).catch(function () {
                    btn.textContent = '加载失败，点击重试';
                    done();
                });
            });
        });
    }

    initGroupMore();

    /* ----------------------------------------------------------------------
       可用性 / 速度检测
       ---------------------------------------------------------------------- */

    var statusQueue = [];
    var statusRunning = 0;
    // v2.18.0：并发 4 → 2，两次探测之间留 150~250ms，避免同时抢连接拖慢首屏
    var STATUS_LIMIT = 2;
    var STATUS_GAP = 150 + Math.round(Math.random() * 100);
    var STATUS_TIMEOUT = 6000;

    function queueStatus(card) {
        if (!card || card.getAttribute('data-status-requested')) {
            return;
        }

        card.setAttribute('data-status-requested', '1');
        statusQueue.push(card);
        pumpStatus();
    }

    function pumpStatus() {
        if (document.hidden) {
            return;
        }

        while (statusRunning < STATUS_LIMIT && statusQueue.length > 0) {
            statusRunning++;
            probeStatus(statusQueue.shift()).then(function () {
                statusRunning--;
                setTimeout(pumpStatus, STATUS_GAP);
            }, function () {
                statusRunning--;
                setTimeout(pumpStatus, STATUS_GAP);
            });
        }
    }

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            pumpStatus();
        }
    });

    function probeWithImage(card) {
        return new Promise(function (resolve) {
            var host = card.getAttribute('data-host') || '';
            var started = Date.now();
            var done = false;
            var image = new Image();
            var timer = setTimeout(function () {
                if (done) {
                    return;
                }
                done = true;
                setStatus(card, 'offline');
                resolve();
            }, STATUS_TIMEOUT);

            image.onload = function () {
                if (done) {
                    return;
                }
                done = true;
                clearTimeout(timer);
                setStatus(card, 'online', Math.max(1, Date.now() - started));
                resolve();
            };

            image.onerror = function () {
                if (done) {
                    return;
                }
                done = true;
                clearTimeout(timer);
                setStatus(card, 'offline');
                resolve();
            };

            image.src = 'https://' + host + '/favicon.ico?nav_probe=' + Date.now();
        });
    }

    function probeStatus(card) {
        // 卡片本身就是 <a href="…">，data-url 在 v2.18.1 瘦身时已移除，这里以 href 为准
        var url = card.getAttribute('data-url') || card.getAttribute('href') || '';

        // v2.18.1 · 内网 / 后台勾选「跳过检测」的条目：不发请求，保持灰色「内网」
        var preset = card.getAttribute('data-check-status') || '';

        if (preset === 'skipped' || preset === 'internal') {
            return Promise.resolve();
        }

        // 服务端批量检测已经量过延迟：直接按毫秒展示，不再重复打请求。
        if (preset === 'ok' || preset === 'slow') {
            var known = parseInt(card.getAttribute('data-latency') || '0', 10);

            if (known > 0) {
                setStatus(card, 'online', known);
                return Promise.resolve();
            }
            // 服务端没留下延迟数字，交给浏览器实测一次
        }

        if (!url) {
            setStatus(card, 'offline');
            return Promise.resolve();
        }

        if (!window.fetch || typeof window.AbortController === 'undefined') {
            return probeWithImage(card);
        }

        return probeOnce(url).then(function (ms) {
            if (ms !== null) {
                setStatus(card, 'online', ms);
                return;
            }

            // 首次探测失败（超时或被中断）时再试一次，避免网络抖动导致误报「无法访问」
            return probeOnce(url).then(function (retryMs) {
                if (retryMs !== null) {
                    setStatus(card, 'online', retryMs);
                } else {
                    setStatus(card, 'offline');
                }
            });
        });
    }

    /** 单次探测：成功返回耗时毫秒，失败（超时 / 被中断）返回 null。 */
    function probeOnce(url) {
        var controller = new AbortController();
        var timer = setTimeout(function () {
            controller.abort();
        }, STATUS_TIMEOUT);
        var started = window.performance && performance.now ? performance.now() : Date.now();

        return fetch(url, {
            method: 'HEAD',
            mode: 'no-cors',
            cache: 'no-store',
            redirect: 'follow',
            credentials: 'omit',
            referrerPolicy: 'no-referrer',
            signal: controller.signal
        }).then(function () {
            var ended = window.performance && performance.now ? performance.now() : Date.now();
            return Math.max(1, Math.round(ended - started));
        }).catch(function () {
            return null;
        }).then(function (ms) {
            clearTimeout(timer);
            return ms;
        });
    }

    function setStatus(card, status, ms) {
        var statusEl = card.querySelector('.site-status');
        var speedEl = card.querySelector('.site-speed');

        card.setAttribute('data-status', status);

        if (status === 'offline') {
            card.classList.add('is-offline');
        } else {
            card.classList.remove('is-offline');
        }

        /* 内网 / 跳过检测的条目不做探测（服务端已标记 skipped） */
        if (card.getAttribute('data-status') === 'skipped') {
            return;
        }

        if (statusEl) {
            var isUp = status === 'online' || status === 'slower';
            var label = isUp ? (status === 'slower' ? '较慢' : '在线') : (status === 'offline' ? '离线' : '检测中');
            // .site-status 的颜色规则只认 online / offline / pending / skipped（见 nav.css）
            statusEl.setAttribute('data-state', isUp ? 'online' : status);
            statusEl.setAttribute('data-label', label);
            statusEl.setAttribute('aria-label', '网站状态：' + label);
        }

        /* v2.18.5 · 模板差异兜底：加载更多早期返回的卡片可能没有 .site-speed，
           此时在 .site-metrics 里补一个节点再写入，避免测速位永远空白。 */
        if (!speedEl) {
            var metricsEl = card.querySelector('.site-metrics');

            if (!metricsEl) {
                return;
            }

            speedEl = document.createElement('span');
            speedEl.className = 'site-speed';
            speedEl.setAttribute('data-state', 'pending');
            speedEl.textContent = '测速中';
            metricsEl.appendChild(speedEl);
        }

        if (status === 'online' && typeof ms === 'number' && isFinite(ms)) {
            var level = 'mid';
            var levelLabel = '一般';

            if (ms < 300) {
                level = 'fast';
                levelLabel = '快';
            } else if (ms > 1000) {
                level = 'slow';
                levelLabel = '慢';
            }

            speedEl.textContent = ms + ' 毫秒 · ' + levelLabel;
            speedEl.setAttribute('data-level', level);
            speedEl.setAttribute('data-state', 'ok');
            speedEl.setAttribute('title', '响应时间约 ' + ms + ' 毫秒');
        } else if (status === 'online' || status === 'slower') {
            // 采用服务端检测结论（没有实测毫秒可展示）
            speedEl.textContent = status === 'slower' ? '较慢' : '在线';
            if (status === 'slower') {
                speedEl.setAttribute('data-level', 'slow');
            } else {
                speedEl.removeAttribute('data-level');
            }
            speedEl.setAttribute('data-state', 'ok');
            speedEl.setAttribute('title', status === 'slower' ? '网站可访问，响应较慢' : '网站可访问');
        } else {
            speedEl.textContent = status === 'offline' ? '无法访问' : '检测中';
            speedEl.removeAttribute('data-level');
            speedEl.setAttribute('data-state', status === 'offline' ? 'error' : 'pending');
            speedEl.setAttribute('title', status === 'offline' ? '网站当前无法访问' : '正在检测网站状态');
        }
    }

    /* ----------------------------------------------------------------------
       官方网站标题：异步获取，失败时保留后台名称
       ---------------------------------------------------------------------- */

    var titleQueue = [];
    var titleRunning = 0;
    var TITLE_LIMIT = 3;
    var titleCache = new Map();
    var failedTitleCache = new Map();

    function queueTitle(card) {
        if (!card || card.getAttribute('data-title-requested')) {
            return;
        }

        card.setAttribute('data-title-requested', '1');
        titleQueue.push(card);
        pumpTitle();
    }

    function pumpTitle() {
        while (titleRunning < TITLE_LIMIT && titleQueue.length > 0) {
            titleRunning++;
            loadTitle(titleQueue.shift()).then(function () {
                titleRunning--;
                pumpTitle();
            }, function () {
                titleRunning--;
                pumpTitle();
            });
        }
    }

    function loadTitle(card) {
        var url = card.getAttribute('data-url');

        if (!url || !window.fetch) {
            return Promise.resolve();
        }

        if (failedTitleCache.has(url) && Date.now() - failedTitleCache.get(url) < 10 * 60 * 1000) {
            return Promise.resolve();
        }

        var promise = titleCache.get(url);

        if (!promise) {
            promise = fetch('api/site_meta.php?url=' + encodeURIComponent(url), {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store',
                credentials: 'same-origin'
            }).then(function (response) {
                return response.ok ? response.json() : null;
            }).then(function (data) {
                if (data && data.ok === false) {
                    // 服务端判定该地址被拦截或不可达时，短期记住失败结果，避免每次滚动都重复请求
                    failedTitleCache.set(url, Date.now());
                }

                return data && data.ok && typeof data.title === 'string' ? data.title.trim() : '';
            }).catch(function () {
                return '';
            });

            titleCache.set(url, promise);
        }

        return promise.then(function (title) {
            if (title) {
                applyOfficialTitle(card, title);
            }
        });
    }

    function applyOfficialTitle(card, title) {
        var clean = title.replace(/\s+/g, ' ').trim();

        if (clean.length < 2 || clean.length > 120) {
            return;
        }

        // 抓取到的标题常是「WEB 应用防火墙」「Just a moment...」这类拦截页或营销语，
        // 直接覆盖用户自己起的名字会造成困扰。这里只把它作为「别名」参与搜索与提示，
        // 卡片主标题始终以用户填写的名称为准。
        var nameEl = card.querySelector('.site-name');
        // v2.18.22：.site-name 文本可能被语义截断，别名比对必须用全文
        var currentName = nameEl ? (nameEl.getAttribute('data-name-full') || nameEl.textContent).trim() : '';

        card.setAttribute('data-title', clean);

        if (nameEl && currentName && currentName !== clean) {
            var existingAlias = card.getAttribute('data-alias') || '';
            var merged = existingAlias.toLowerCase().indexOf(clean.toLowerCase()) === -1
                ? (existingAlias ? existingAlias + ' ' + clean : clean)
                : existingAlias;

            card.setAttribute('data-alias', merged);
            nameEl.setAttribute('title', currentName + ' · ' + clean);
        } else if (nameEl && !currentName) {
            nameEl.textContent = clean;
            nameEl.setAttribute('title', clean);
        }

        var domain = card.getAttribute('data-domain') || '';

        if (domain) {
            card.setAttribute('aria-label', '访问 ' + (currentName || clean) + '（' + domain + '）');
        }

        if (state.query) {
            applyFilters();
        }
    }

    /* ----------------------------------------------------------------------
       懒检测：进入视口后再请求，避免阻塞首屏
       ---------------------------------------------------------------------- */

    function activateCard(card) {
        if (!card) {
            return;
        }

        if (body.getAttribute('data-monitor') !== '0') {
            queueStatus(card);
        }

        queueTitle(card);

        var img = card.querySelector('.site-favicon');

        if (img && img.getAttribute('data-fav-done') !== '1') {
            if (faviconObserver) {
                faviconObserver.observe(img);
            } else {
                loadFavicon(img);
            }
        }
    }

    function watchCard(card) {
        if (!card) {
            return;
        }

        if (cardObserver) {
            cardObserver.observe(card);
        } else {
            activateCard(card);
        }
    }

    function startMonitoring() {
        if (!cards.length) {
                initFavicons();
            return;
        }

        if ('IntersectionObserver' in window) {
            cards.forEach(watchCard);

            initFavicons();
            return;
        }

        cards.forEach(activateCard);
        initFavicons();
    }

    if (document.readyState === 'complete') {
        setTimeout(startMonitoring, 800);
    } else {
        window.addEventListener('load', function () {
            setTimeout(startMonitoring, 800);
        }, { once: true });
    }

    /* ----------------------------------------------------------------------
       点击量统计
       ---------------------------------------------------------------------- */

    function formatClicks(value) {
        var number = parseInt(value, 10);

        if (!isFinite(number) || number < 0) {
            number = 0;
        }

        return number.toLocaleString('zh-CN') + ' 次';
    }

    function trackClick(element) {
        var id = element.getAttribute('data-id');

        if (!id || typeof window.URLSearchParams === 'undefined') {
            return;
        }

        var current = parseInt(element.getAttribute('data-clicks') || '0', 10);

        if (!isFinite(current) || current < 0) {
            current = 0;
        }

        var next = current + 1;
        element.setAttribute('data-clicks', String(next));

        var clicksEl = element.querySelector('.site-clicks');

        if (clicksEl) {
            clicksEl.textContent = formatClicks(next);
            clicksEl.setAttribute('title', '累计点击 ' + next + ' 次');
        }

        var hotCountEl = element.querySelector('.hot-count');

        if (hotCountEl) {
            hotCountEl.textContent = String(next);
        }

        var payload = new URLSearchParams();
        payload.set('id', id);

        var sent = false;

        if (navigator.sendBeacon) {
            try {
                sent = navigator.sendBeacon('api/track_click.php', payload);
            } catch (error) {
                sent = false;
            }
        }

        if (!sent && window.fetch) {
            fetch('api/track_click.php', {
                method: 'POST',
                body: payload,
                keepalive: true,
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
                }
            }).catch(function () {
                /* 统计失败不影响跳转 */
            });
        }
    }

    cards.concat(hotItems).forEach(function (element) {
        element.addEventListener('click', function () {
            trackClick(element);
        });

        element.addEventListener('auxclick', function (event) {
            if (event.button === 1) {
                trackClick(element);
            }
        });
    });

    /* ----------------------------------------------------------------------
       卡片 3D 悬浮倾斜（仅在精细指针 + 允许动效时启用）
       ---------------------------------------------------------------------- */

    (function initTilt() {
        var finePointer = window.matchMedia
            && window.matchMedia('(hover: hover) and (pointer: fine)').matches;

        if (!finePointer || prefersReducedMotion || !cards.length) {
            return;
        }

        root.setAttribute('data-tilt', '1');

        var MAX_DEG = 6;

        cards.forEach(function (card) {
            var rect = null;
            var frame = 0;
            var rx = 0;
            var ry = 0;

            function paint() {
                frame = 0;
                card.style.setProperty('--rx', rx.toFixed(2) + 'deg');
                card.style.setProperty('--ry', ry.toFixed(2) + 'deg');
            }

            function schedule() {
                if (!frame) {
                    frame = window.requestAnimationFrame(paint);
                }
            }

            card.addEventListener('pointerenter', function () {
                rect = card.getBoundingClientRect();
            });

            card.addEventListener('pointermove', function (event) {
                if (!rect) {
                    rect = card.getBoundingClientRect();
                }

                if (!rect.width || !rect.height) {
                    return;
                }

                var x = (event.clientX - rect.left) / rect.width;
                var y = (event.clientY - rect.top) / rect.height;

                ry = (x - 0.5) * 2 * MAX_DEG;
                rx = -(y - 0.5) * 2 * MAX_DEG;
                schedule();
            });

            card.addEventListener('pointerleave', function () {
                rect = null;
                rx = 0;
                ry = 0;
                schedule();
            });
        });
    })();

    /* ----------------------------------------------------------------------
       回到顶部
       ---------------------------------------------------------------------- */

    if (toTop) {
        var scrollTicking = false;

        function updateToTop() {
            toTop.classList.toggle('is-visible', window.scrollY > 320);
        }

        toTop.addEventListener('click', function () {
            window.scrollTo({
                top: 0,
                behavior: prefersReducedMotion ? 'auto' : 'smooth'
            });
        });

        window.addEventListener('scroll', function () {
            if (scrollTicking) {
                return;
            }

            scrollTicking = true;
            window.requestAnimationFrame(function () {
                updateToTop();
                scrollTicking = false;
            });
        }, { passive: true });

        updateToTop();
    }

    /* v2.18.23 · 问题7：手机端浮层撤掉后，回顶 / 切换视图改由吸顶分类条承载。
       回顶按钮的显隐门槛是「滚动超过一屏」（innerHeight），与桌面 320px 的
       常驻浮层区分：分类条本身一直在视口顶部，按钮只在需要时露出来，
       避免手机首屏多两个图标抢注意力。 */
    var mobileToTop = document.getElementById('mobileToTop');
    var mobileModeCycle = document.getElementById('mobileModeCycle');

    if (mobileToTop) {
        var mobileTicking = false;

        var updateMobileToTop = function () {
            mobileToTop.classList.toggle('is-visible', window.scrollY > window.innerHeight);
        };

        mobileToTop.addEventListener('click', function () {
            window.scrollTo({
                top: 0,
                behavior: prefersReducedMotion ? 'auto' : 'smooth'
            });
        });

        window.addEventListener('scroll', function () {
            if (mobileTicking) {
                return;
            }

            mobileTicking = true;
            window.requestAnimationFrame(function () {
                updateMobileToTop();
                mobileTicking = false;
            });
        }, { passive: true });

        window.addEventListener('resize', updateMobileToTop, { passive: true });
        updateMobileToTop();
    }

    if (mobileModeCycle) {
        mobileModeCycle.addEventListener('click', function () {
            // 复用桌面浮层的同一套切换逻辑，避免两处状态机分叉
            if (modeCycle) {
                modeCycle.click();
            }
        });
    }

    /* v2.18.23 · 问题5：热门条只有在真的溢出时才给右端渐隐。
       1440 下 6 条热门刚好排满，静态渐隐会把末项尾部淡掉，
       让人误以为后面还有内容。
       v2.18.24 · 问题1/问题4：再补一个 at-end 状态 —— 滑到最右端时取消渐隐，
       否则末项本身会被自己容器的遮罩吃掉最后一截（看起来仍是"硬切"）。
       热门条、分类条两处共用同一套判定；热门条额外的「横滑」提示也由这里
       点亮/熄灭，保证提示与实际可滚动状态永远同步。 */
    var hotList = document.querySelector('.hot-list');
    var hotStrip = document.querySelector('.hot-strip');
    var catsTrack = document.querySelector('.mobile-cats-track');
    var hotHint = document.getElementById('hotSwipeHint');
    var hotPrev = document.getElementById('hotPrev');
    var hotNext = document.getElementById('hotNext');

    if (hotList || catsTrack) {
        var syncScrollable = function () {
            [hotList, catsTrack].forEach(function (el) {
                if (!el) {
                    return;
                }

                var scrollable = el.scrollWidth > el.clientWidth + 1;
                var atEnd = el.scrollLeft + el.clientWidth >= el.scrollWidth - 2;

                el.classList.toggle('is-scrollable', scrollable);
                el.classList.toggle('at-end', atEnd);
            });

            /* v2.18.24 · 问题4：提示胶囊的显示只由「这枚 button 自己的状态」决定。
               之前挂在 .hot-strip 的 at-end 上，若 strip 与 list 不同步
               （例如先滚到最右再切模式），提示会在滑到最右后仍然亮着。
               现在同时写入 hot-swipe-hint 自身的 at-end/is-scrollable，
               CSS 也优先读自身类，保证「滑到底 → 提示消失」在任何顺序下成立。 */
            if (hotList && hotStrip) {
                var hotScrollable = hotList.scrollWidth > hotList.clientWidth + 1;
                var hotAtEnd = hotList.scrollLeft + hotList.clientWidth >= hotList.scrollWidth - 2;

                hotStrip.classList.toggle('is-scrollable', hotScrollable);
                hotStrip.classList.toggle('at-end', hotAtEnd);

                if (hotHint) {
                    hotHint.classList.toggle('is-scrollable', hotScrollable);
                    hotHint.classList.toggle('at-end', hotAtEnd);
                }
            }

            syncHotNav();
        };

        function syncHotNav() {
            if (!hotList || !hotPrev || !hotNext) { return; }
            hotPrev.disabled = hotList.scrollLeft <= 1;
            hotNext.disabled = hotList.scrollLeft + hotList.clientWidth >= hotList.scrollWidth - 2;
        }

        syncScrollable();
        window.addEventListener('resize', syncScrollable, { passive: true });

        [hotList, catsTrack].forEach(function (el) {
            if (el) {
                el.addEventListener('scroll', syncScrollable, { passive: true });
            }
        });

        if (window.ResizeObserver) {
            var ro = new ResizeObserver(syncScrollable);
            if (hotList) { ro.observe(hotList); }
            if (catsTrack) { ro.observe(catsTrack); }
        }

        function hotStep(dir) {
            if (!hotList) { return; }
            hotList.scrollBy({
                left: dir * (hotList.clientWidth - 32),
                behavior: 'smooth'
            });
        }
        if (hotPrev) { hotPrev.addEventListener('click', function () { hotStep(-1); }); }
        if (hotNext) { hotNext.addEventListener('click', function () { hotStep(1); }); }
    }

    /* ----------------------------------------------------------------------
       v2.18.24 · 问题5：字标型站标在 24px 里只剩噪点。
       判定不改数据源，只做「呈现归一」：把图标画到一张 48×48 的离屏画布上，
       统计非透明像素的「横向笔画密度」——带文字的徽标在中段有大量短横笔画，
       边缘梯度密、孤立连通块多；纯图形标（圆/盾/字母单字）边缘干净。
       命中即加 .is-wordmark，由 CSS 收到 20px 并加细描边，字迹不再参与显示。
       判定结果按 URL 缓存，滚动/重绘不会重复计算。
       ---------------------------------------------------------------------- */

    var wordmarkCache = {};

    function detectWordmark(img) {
        var src = img.currentSrc || img.src || '';

        if (!src) {
            return;
        }

        if (wordmarkCache.hasOwnProperty(src)) {
            img.classList.toggle('is-wordmark', wordmarkCache[src]);
            return;
        }

        var probe = new Image();
        probe.crossOrigin = 'anonymous';

        probe.onload = function () {
            var cls = false;

            try {
                var size = 48;
                var canvas = document.createElement('canvas');
                canvas.width = size;
                canvas.height = size;

                var ctx = canvas.getContext('2d', { willReadFrequently: true });
                ctx.drawImage(probe, 0, 0, size, size);

                var data = ctx.getImageData(0, 0, size, size).data;
                var ink = 0;
                var edge = 0;
                var transitions = 0;
                var painted = [];

                for (var y = 0; y < size; y++) {
                    var rowOn = 0;
                    var prevOn = false;

                    for (var x = 0; x < size; x++) {
                        var i = (y * size + x) * 4;
                        var a = data[i + 3];
                        var lum = (data[i] * 0.299 + data[i + 1] * 0.587 + data[i + 2] * 0.114);
                        var on = a > 40 && (lum < 200 || lum > 235);

                        if (on) {
                            ink++;
                            rowOn++;
                            painted.push(x, y);

                            if (x === 0 || x === size - 1 || y === 0 || y === size - 1) {
                                edge++;
                            }
                        }

                        if (on !== prevOn) {
                            transitions++;
                        }

                        prevOn = on;
                    }
                }

                var total = size * size;
                var inkRatio = ink / total;

                /* 文字型徽标：墨水占比中等（0.08–0.55）+ 每一行内部频繁明暗交替
                   （平均每行切换 ≥ 6 次意味着有多个横向笔画）。纯几何图形
                   （圆环、盾牌、渐变方块）每行只有 2–4 次切换。 */
                var avgTransitions = transitions / size;

                if (inkRatio > 0.06 && inkRatio < 0.62 && avgTransitions >= 6) {
                    cls = true;
                }

                /* 贴边墨迹很少（>6% 边缘为空）说明图标本身留了内边距，
                   这种已经是"缩小后仍可辨"的图形标，不再二次收边。 */
                if (edge / Math.max(1, ink) > 0.02) {
                    cls = cls && true;
                }
            } catch (err) {
                cls = false;
            }

            wordmarkCache[src] = cls;
            img.classList.toggle('is-wordmark', cls);
        };

        probe.onerror = function () {
            wordmarkCache[src] = false;
        };

        try {
            probe.src = src;
        } catch (err) {
            /* 跨域图片挡掉了 canvas 读取，直接放弃判定 */
        }
    }

    /* 只处理「本站同源」的图标：跨域图片即使服务端给了 CORS，也常有
       canvas 污染 / 二次请求的开销，而字标噪声问题主要出在本站缓存的图标上。
      （线上 AstrBot 一类徽标由站内 uploads/icons 提供，同源可读。） */
    function scanWordmarks() {
        qsa('.site-favicon').forEach(function (img) {
            if (img.getAttribute('data-wordmark-done') === '1') {
                return;
            }

            var src = img.currentSrc || img.src || '';
            var sameOrigin = src.indexOf(location.origin) === 0 && src.indexOf('/uploads/') >= 0;

            if (!sameOrigin || !img.complete || img.naturalWidth < 2) {
                return;
            }

            img.setAttribute('data-wordmark-done', '1');

            /* 透明像素过多的图标本身是"图形标"，不收边 */
            detectWordmark(img);
        });
    }

    if (window.MutationObserver) {
        var wordmarkTimer = null;
        new MutationObserver(function () {
            if (wordmarkTimer) { return; }
            wordmarkTimer = setTimeout(function () {
                wordmarkTimer = null;
                scanWordmarks();
            }, 400);
        }).observe(document.body, { childList: true, subtree: true });
    }

    window.addEventListener('load', function () { setTimeout(scanWordmarks, 600); });

    /* ----------------------------------------------------------------------
       登录 / 注册 统一弹窗（v2.4.0）
       ---------------------------------------------------------------------- */

    var authTrigger = document.getElementById('authTrigger');
    var authModal = document.getElementById('authModal');
    var authClose = document.getElementById('authClose');
    var authError = document.getElementById('authError');
    var authTabs = qsa('.auth-tab');
    var authPanels = qsa('.auth-panel');

    function showAuthError(message) {
        if (!authError) return;
        if (!message) {
            authError.hidden = true;
            authError.textContent = '';
            return;
        }
        authError.textContent = message;
        authError.hidden = false;
    }

    function switchAuthTab(tab) {
        authTabs.forEach(function (btn) {
            btn.classList.toggle('is-active', btn.getAttribute('data-tab') === tab);
        });
        authPanels.forEach(function (panel) {
            var match = (panel.id === 'authLoginForm' && tab === 'login')
                     || (panel.id === 'authRegisterForm' && tab === 'register');
            panel.classList.toggle('is-active', match);
            panel.hidden = !match;
        });
        showAuthError('');
    }

    if (authTrigger && authModal && typeof authModal.showModal === 'function') {
        authTrigger.addEventListener('click', function () {
            // 切换登录/注册 tab 默认值：URL 参数 ?mode=register 可直开注册
            var hashMode = ((window.location.search || '').match(/[?&]mode=(login|register)/) || [])[1];
            var preferred = authModal.getAttribute('data-open-tab');
            authModal.removeAttribute('data-open-tab');

            if (preferred === 'register' || preferred === 'login') {
                hashMode = preferred;
            }

            switchAuthTab(hashMode === 'register' && authTabs.some(function (t) { return t.getAttribute('data-tab') === 'register'; }) ? 'register' : 'login');
            authModal.showModal();
        });
    }

    if (authClose && authModal) {
        authClose.addEventListener('click', function () {
            if (typeof authModal.close === 'function') authModal.close();
        });
    }

    authTabs.forEach(function (btn) {
        btn.addEventListener('click', function () {
            switchAuthTab(btn.getAttribute('data-tab'));
        });
    });

    // 登录
    var authLoginSubmit = document.getElementById('authLoginSubmit');
    var authLoginForm = document.getElementById('authLoginForm');

    if (authLoginSubmit && authLoginForm) {
        authLoginForm.addEventListener('submit', function (event) {
            event.preventDefault();

            var account = (document.getElementById('loginAccount').value || '').trim();
            var password = document.getElementById('loginPassword').value || '';

            if (!account || !password) {
                showAuthError('请填写账号与密码');
                return;
            }

            authLoginSubmit.disabled = true;
            showAuthError('');

            var body = new URLSearchParams();
            body.set('action', 'login');
            body.set('account', account);
            body.set('password', password);

            fetch('api/auth.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: body.toString(),
                credentials: 'same-origin',
            }).then(function (resp) { return resp.json().catch(function () { return { ok: false, error: '网络响应异常' }; }); })
              .then(function (data) {
                  if (!data || !data.ok) {
                      showAuthError((data && data.error) || '登录失败，请检查账号与密码');
                      return;
                  }
                  // 登录成功：跳转 my.php（后端已在 login action 启动 session）
                  window.location.href = data.redirect || 'my.php';
              })
              .catch(function (err) { showAuthError('网络错误，请稍后重试'); })
              .then(function () { authLoginSubmit.disabled = false; });
        });
    }

    // 注册
    var authRegisterSubmit = document.getElementById('authRegisterSubmit');
    var authRegisterForm = document.getElementById('authRegisterForm');

    if (authRegisterSubmit && authRegisterForm) {
        authRegisterForm.addEventListener('submit', function (event) {
            event.preventDefault();

            var username = (document.getElementById('regUsername').value || '').trim();
            var email = (document.getElementById('regEmail').value || '').trim();
            var password = document.getElementById('regPassword').value || '';
            var passwordConfirm = document.getElementById('regPasswordConfirm').value || '';

            if (username.length < 2 || username.length > 24) { showAuthError('用户名长度需在 2-24 字符之间'); return; }
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { showAuthError('邮箱格式不正确'); return; }
            if (password.length < 6) { showAuthError('密码至少 6 位'); return; }
            if (password !== passwordConfirm) { showAuthError('两次输入的密码不一致'); return; }

            authRegisterSubmit.disabled = true;
            showAuthError('');

            var body = new URLSearchParams();
            body.set('action', 'register');
            body.set('username', username);
            body.set('email', email);
            body.set('password', password);
            body.set('password_confirm', passwordConfirm);

            fetch('api/auth.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: body.toString(),
                credentials: 'same-origin',
            }).then(function (resp) { return resp.json().catch(function () { return { ok: false, error: '网络响应异常' }; }); })
              .then(function (data) {
                  if (!data || !data.ok) {
                      showAuthError((data && data.error) || '注册失败，请稍后再试');
                      return;
                  }
                  // 注册成功：后端已自动登录，直接跳转 my.php
                  window.location.href = data.redirect || 'my.php';
              })
              .catch(function (err) { showAuthError('网络错误，请稍后重试'); })
              .then(function () { authRegisterSubmit.disabled = false; });
        });
    }

    /* ----------------------------------------------------------------------
       全局搜索组件桥接（v2.5.0）
       - search.js（联想 / 历史 / 语义词典）通过此接口驱动页内过滤与分类切换
       - 支持 index.php?s=关键词 与 index.php?cat=分类ID 直达
       ---------------------------------------------------------------------- */

    window.XYNavSearch = {
        apply: function (query) {
            var q = String(query || '').trim();

            if (!searchInput) {
                return;
            }

            searchInput.value = q;

            if (searchClear) {
                searchClear.hidden = q.length === 0;
            }

            state.query = q.toLowerCase();
            applyFilters();
        },
        setCategory: function (id) {
            var target = null;

            qsa('.rail-item').forEach(function (item) {
                if (item.getAttribute('data-category') === String(id)) {
                    target = item;
                }
            });

            if (target) {
                target.click();
            }
        },
        query: function () {
            return searchInput ? searchInput.value.trim() : '';
        }
    };

    (function applyUrlParams() {
        if (typeof window.URLSearchParams === 'undefined') {
            return;
        }

        var params = new URLSearchParams(window.location.search);
        var cat = params.get('cat');
        var keyword = params.get('s');

        if (cat && /^[0-9]+$/.test(cat)) {
            var target = null;

            qsa('.rail-item').forEach(function (item) {
                if (item.getAttribute('data-category') === cat) {
                    target = item;
                }
            });

            if (target) {
                target.click();
            }
        }

        if (keyword) {
            if (searchInput) {
                searchInput.value = keyword;
            }

            if (searchClear) {
                searchClear.hidden = false;
            }

            state.query = keyword.trim().toLowerCase();
            applyFilters();
        }
    })();

    /* ----------------------------------------------------------------------
       v2.6.0 卡片交互：收藏星标 / 悬停操作 / 右键与长按菜单 / 快捷收藏
       ---------------------------------------------------------------------- */

    (function initCardV260() {
        var API = 'api/user_sites.php';
        var ctxMenu = document.getElementById('cardContextMenu');
        var quickAddDialog = document.getElementById('quickAddDialog');
        var qrDialog = document.getElementById('qrDialog');
        var moveDialog = document.getElementById('moveDialog');
        var editDialog = document.getElementById('editLinkDialog');
        var ctxCard = null;
        var moveId = 0;
        var toastTimer = null;
        var pressTimer = null;
        var suppressClick = false;

        function bind(id, ev, fn) {
            var el = document.getElementById(id);
            if (el) {
                el.addEventListener(ev, fn);
            }
        }

        function postForm(data) {
            return fetch(API, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin',
                body: new URLSearchParams(data).toString()
            }).then(function (res) {
                return res.json();
            });
        }

        function showToast(text) {
            var toast = document.querySelector('.nav-toast');

            if (!toast) {
                toast = document.createElement('div');
                toast.className = 'nav-toast';
                toast.setAttribute('role', 'status');
                document.body.appendChild(toast);
            }

            toast.textContent = text;
            toast.classList.add('is-visible');
            clearTimeout(toastTimer);
            toastTimer = setTimeout(function () {
                toast.classList.remove('is-visible');
            }, 2200);
        }

        function openDlg(dlg) {
            if (dlg && typeof dlg.showModal === 'function' && !dlg.open) {
                dlg.showModal();
            }
        }

        function closeDlg(dlg) {
            if (dlg && dlg.open) {
                dlg.close();
            }
        }

        function copyText(text, done) {
            function fallback() {
                var ta = document.createElement('textarea');
                ta.value = text;
                ta.style.cssText = 'position:fixed;top:0;left:0;opacity:0;';
                document.body.appendChild(ta);
                ta.select();

                try {
                    document.execCommand('copy');
                } catch (error) { /* 忽略 */ }

                document.body.removeChild(ta);

                if (done) {
                    done();
                }
            }

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(function () {
                    if (done) {
                        done();
                    }
                }, fallback);
            } else {
                fallback();
            }
        }

        /** 取卡片图标当前的可信地址（本地缓存图标优先） */
        function cardIconSource(card) {
            var img = card.querySelector('.site-favicon');
            var src = img ? (img.currentSrc || img.getAttribute('src') || img.getAttribute('data-src') || '') : '';
            // 只把站内绝对地址当成 logo 存库，外链兜底图不入库
            return src && src.indexOf('http') === 0 && src.indexOf('api.iowen.cn') === -1 ? src : ''; // v2.19.11：iowen 已下线，保留过滤防老数据回流
        }

        function cardData(card) {
            return {
                id: card.getAttribute('data-id') || '',
                url: card.getAttribute('data-url') || card.getAttribute('href') || '',
                name: card.getAttribute('data-name') || '',
                category: card.getAttribute('data-category') || '0',
                description: card.getAttribute('data-description') || '',
                tags: card.getAttribute('data-tags') || '',
                // v2.18.1 · data-logo 已从 DOM 移除（与图标 img 的 data-src 重复），改为读图标本身
                logo: card.getAttribute('data-logo') || cardIconSource(card),
                starred: card.getAttribute('data-starred') === '1',
                // v2.18.6 · 触屏/窄屏下 purgeCardActions() 会删掉 .card-actions，
                // 不能再用「有无操作区」推断归属；改用服务端写在卡片上的 data-owner，
                // 保留旧判断作为兜底（例如第三方注入的卡片）。
                owner: card.getAttribute('data-owner') === '1' || !!card.querySelector('.card-actions')
            };
        }

        function updateStarIcon(card, starred) {
            card.setAttribute('data-starred', starred ? '1' : '0');

            var star = card.querySelector('.card-star');

            if (!star) {
                return;
            }

            var svg = star.querySelector('svg');

            if (svg) {
                svg.setAttribute('fill', starred ? 'currentColor' : 'none');
            }

            var label = starred ? '取消收藏' : '收藏';
            star.setAttribute('aria-label', label);
            star.setAttribute('title', label);

            /* 欠阻尼微弹：先摘类再强制重排，保证连续点按也能重启动画 */
            star.classList.remove('is-pop');
            void star.offsetWidth;
            star.classList.add('is-pop');

            window.setTimeout(function () {
                star.classList.remove('is-pop');
            }, 420);
        }

        function isGuest() {
            return !!document.getElementById('authTrigger');
        }

        /* v2.19.8 · T2-#3：收藏角标就地刷新。
           以服务端返回的 favCount 为准，不做本地自增自减（快速连点/并发会漂）。
           逐个展示点精确写回：桌面 rail 与移动 chips 的 [data-cat-id]；
           找不到对应元素就安静放弃，只保留 toast，不盲改整片区块数字。 */
        function syncFavCount(favCount) {
            if (typeof favCount !== 'number' || !isFinite(favCount) || favCount < 0) {
                return;
            }

            var favCat = document.body ? document.body.getAttribute('data-fav-cat') : '';

            if (!favCat || favCat === '0') {
                return;
            }

            var nodes = document.querySelectorAll('[data-cat-id="' + favCat + '"]');
            var i;

            for (i = 0; i < nodes.length; i++) {
                nodes[i].textContent = String(favCount);
            }

            /* 当前视图正停在这一组时，「当前视图 N 个」与角标同源 */
            var activeSelectors = ['.rail-item.is-active', '.mcat.is-active'];

            for (i = 0; i < activeSelectors.length; i++) {
                var active = document.querySelector(activeSelectors[i]);

                if (active && active.getAttribute('data-category') === favCat && sectionCount) {
                    sectionCount.textContent = '当前视图 ' + favCount + ' 个';
                }
            }
        }

        /* 同一个站点可能在桌面与移动两处同时渲染，星标状态要一起刷新 */
        function syncStarForUrl(url, starred, exceptCard) {
            if (!url) {
                return;
            }

            var cards = document.querySelectorAll('.site-card');
            var i;

            for (i = 0; i < cards.length; i++) {
                if (cards[i] !== exceptCard && cards[i].getAttribute('data-url') === url) {
                    updateStarIcon(cards[i], starred);
                }
            }
        }

        function toggleStar(card) {
            var data = cardData(card);

            if (isGuest()) {
                showToast('登录后可收藏到「我的导航」，还能导入书签、生成分享');

                var trigger = document.getElementById('authTrigger');

                if (trigger) {
                    trigger.click();
                }

                return;
            }

            /* v2.18.5 · 不再按 owner 二分：本人视图与他人视图统一走 star_toggle，
               服务端在自己名下命中就取反 is_starred，没命中就新建一条收藏。
               旧的 quick_add 分支只会「置 1」，反复点永远取消不了。 */
            postForm({ action: 'star_toggle', url: data.url }).then(function (res) {
                if (res && res.ok) {
                    var starred = res.starred === 1;
                    updateStarIcon(card, starred);
                    syncStarForUrl(data.url, starred, card);
                    syncFavCount(res.favCount);
                    showToast(res.created ? '已收藏到你的导航' : (starred ? '已收藏' : '已取消收藏'));
                } else {
                    showToast((res && res.error) || '操作失败');
                }
            }).catch(function () {
                showToast('网络错误，请稍后重试');
            });
        }

        function showQr(url) {
            if (!qrDialog) {
                return;
            }

            var img = document.getElementById('qrImage');
            var text = document.getElementById('qrUrl');

            if (img) {
                img.src = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=' + encodeURIComponent(url);
            }

            if (text) {
                text.textContent = url;
            }

            openDlg(qrDialog);
        }

        function openMove(card) {
            if (!moveDialog) {
                return;
            }

            moveId = cardData(card).id;

            var msg = document.getElementById('moveMsg');

            if (msg) {
                msg.textContent = '';
            }

            openDlg(moveDialog);
        }

        var editSaving = false;

        function openEditDialog(card) {
            if (!editDialog) {
                return;
            }

            var data = cardData(card);
            var idInput = document.getElementById('editLinkId');
            var urlInput = document.getElementById('editLinkUrl');
            var nameInput = document.getElementById('editLinkName');
            var catSelect = document.getElementById('editLinkCategory');
            var descInput = document.getElementById('editLinkDescription');
            var msg = document.getElementById('editLinkMsg');

            if (idInput) { idInput.value = data.id; }
            if (urlInput) { urlInput.value = data.url || ''; }
            if (nameInput) { nameInput.value = data.name || ''; }
            if (catSelect) { catSelect.value = data.category || '0'; }
            if (descInput) { descInput.value = data.description || ''; }
            if (msg) { msg.textContent = ''; msg.className = 'my-msg'; }

            // v2.16.5：回填图标与标签。
            // 图标优先用 nav_links.logo 原值；没有原值时退回卡片上已经渲染出来的
            // favicon（可能是 CDN 兜底图），保证预览与列表看到的是一致的。
            var renderedIcon = '';

            if (card) {
                var favImg = card.querySelector('.site-favicon');

                if (favImg && favImg.getAttribute('src')) {
                    renderedIcon = favImg.getAttribute('src');
                }
            }

            if (editIcon) {
                editIcon.set(data.logo || '', data.url || '', renderedIcon);
            }

            if (editTags) {
                editTags.set(data.tags || '');
                editTags.setContext({
                    url: data.url || '',
                    name: data.name || '',
                    description: data.description || ''
                });
            }


            openDlg(editDialog);

            if (urlInput) {
                setTimeout(function () { urlInput.focus(); }, 60);
            }
        }

        function closeEditDialog() {
            if (editDialog && typeof editDialog.close === 'function') {
                editDialog.close();
            } else if (editDialog) {
                editDialog.removeAttribute('open');
            }
        }

        function fetchEditMeta() {
            var urlInput = document.getElementById('editLinkUrl');
            var nameInput = document.getElementById('editLinkName');
            var descInput = document.getElementById('editLinkDescription');
            var msg = document.getElementById('editLinkMsg');
            var btn = document.getElementById('editFetchBtn');
            var url = urlInput ? urlInput.value.trim() : '';

            if (!url) {
                if (msg) { msg.textContent = '请先填写网址'; msg.className = 'my-msg is-error'; }
                return;
            }

            if (btn) { btn.disabled = true; }
            if (msg) { msg.textContent = '正在抓取网站信息…'; msg.className = 'my-msg is-success'; }

            postForm({ action: 'fetch', url: url }).then(function (res) {
                if (btn) { btn.disabled = false; }

                if (!res || !res.ok) {
                    if (msg) { msg.textContent = (res && res.error) || '抓取失败，可手动填写'; msg.className = 'my-msg is-error'; }
                    return;
                }

                var meta = res.meta || {};

                if (meta.title && nameInput && nameInput.value.trim() === '') {
                    nameInput.value = meta.title;
                }

                if (meta.description && descInput && descInput.value.trim() === '') {
                    descInput.value = meta.description;
                }

                if (urlInput && !/^https?:\/\//i.test(urlInput.value.trim())) {
                    urlInput.value = res.url || url;
                }

                // 换了网址后，图标的占位首字母、标签生成用的上下文都要跟着走
                var finalUrl = urlInput ? urlInput.value.trim() : (res.url || url);

                if (editIcon) {
                    editIcon.setSiteUrl(finalUrl || url);

                    // 只在用户还没设过图标时，才用抓到的 favicon 补一个；
                    // 否则手动选好的图会被「抓取」按钮冲掉。
                    if (editIcon.isEmpty()) {
                        var icons = (meta.icons && meta.icons.length) ? meta.icons : [];
                        var icon = icons.length ? icons[0] : '';
                        editIcon.set(icon, finalUrl || url, icon);
                    }
                }

                if (editTags) {
                    editTags.setContext({
                        url: finalUrl || url,
                        name: nameInput ? nameInput.value.trim() : (meta.title || ''),
                        description: descInput ? descInput.value.trim() : (meta.description || '')
                    });
                }

                if (msg) { msg.textContent = meta.title ? '已获取：' + meta.title : '未获取到标题，可手动填写'; msg.className = 'my-msg is-success'; }
            }).catch(function () {
                if (btn) { btn.disabled = false; }
                if (msg) { msg.textContent = '网络错误，请稍后重试'; msg.className = 'my-msg is-error'; }
            });
        }

        function saveEditLink() {
            if (editSaving) { return; }

            var idInput = document.getElementById('editLinkId');
            var urlInput = document.getElementById('editLinkUrl');
            var nameInput = document.getElementById('editLinkName');
            var catSelect = document.getElementById('editLinkCategory');
            var descInput = document.getElementById('editLinkDescription');
            var msg = document.getElementById('editLinkMsg');
            var saveBtn = document.getElementById('editLinkSave');

            var url = urlInput ? urlInput.value.trim() : '';

            if (!url) {
                if (msg) { msg.textContent = '请填写网址'; msg.className = 'my-msg is-error'; }
                if (urlInput) { urlInput.focus(); }
                return;
            }

            editSaving = true;
            if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = '保存中…'; }

            var payload = {
                action: 'update',
                id: idInput ? idInput.value : '',
                url: url,
                name: nameInput ? nameInput.value.trim() : '',
                category_id: catSelect ? catSelect.value : '0',
                description: descInput ? descInput.value.trim() : '',
                // 只有用户真的动过图标才会带新值；没动时带的是打开时的原值，
                // 与 nav_links.logo 一致，不会把已有图标清空。
                logo: editIcon ? editIcon.value() : '',
                tags: editTags ? editTags.value() : ''
            };

            postForm(payload).then(function (res) {
                editSaving = false;
                if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = '保存'; }

                if (!res || !res.ok) {
                    if (msg) { msg.textContent = (res && res.error) || '保存失败'; msg.className = 'my-msg is-error'; }
                    return;
                }

                if (msg) { msg.textContent = '保存成功'; msg.className = 'my-msg is-success'; }

                setTimeout(function () {
                    window.location.reload();
                }, 600);
            }).catch(function () {
                editSaving = false;
                if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = '保存'; }
                if (msg) { msg.textContent = '网络错误，请稍后重试'; msg.className = 'my-msg is-error'; }
            });
        }

        /* ------------------------------------------------------------------
           v2.9.2 · 快捷收藏后的就地收尾
           旧版靠 window.location.reload() 让新卡片出现，代价是弹窗瞬间消失、
           筛选/滚动位置全丢。这里改为手动把卡片插进第一个可见列表。
           ------------------------------------------------------------------ */
        function clearSearchAfterSave() {
            if (!searchInput) {
                return;
            }

            if (searchInput.value !== '') {
                searchInput.value = '';
            }

            state.query = '';
            restoreGroups();

            if (typeof updateSearchClear === 'function') {
                updateSearchClear();
            }

            // 派发 input 事件，让 search.js 的联想面板、清空按钮等监听器一起复位
            try {
                searchInput.dispatchEvent(new Event('input', { bubbles: true }));
            } catch (error) { /* 忽略 */ }

            var hint = document.getElementById('searchUrlHint');
            var saveBtn = document.getElementById('searchSave');
            var submitBtn = document.getElementById('searchSubmit');

            if (hint) {
                hint.hidden = true;
                hint.setAttribute('data-open', '0');
            }

            if (saveBtn) { saveBtn.hidden = true; }
            if (submitBtn) { submitBtn.hidden = false; }
        }

        // 关掉弹窗后会经历「焦点回搜索框 → focus 监听弹出最近搜索」，
        // 所以收面板必须放到关窗之后的下一个任务里，否则会被重新打开。
        function dismissSearchChrome() {
            var panels = document.querySelectorAll('.search-bar .ss-panel');

            for (var i = 0; i < panels.length; i += 1) {
                panels[i].hidden = true;
            }

            if (searchInput && typeof searchInput.blur === 'function') {
                searchInput.blur();
            }
        }

        function buildNewCard(payload) {
            var url = String(payload.url || '').trim();

            if (!url) {
                return null;
            }

            var meta = payload.meta || {};
            var name = String(payload.name || '').trim();
            var host = '';
            var domain = '';

            try {
                var u = new URL(url);
                host = u.hostname;
                domain = host.replace(/^www\./i, '');
            } catch (error) {
                domain = url.replace(/^https?:\/\//i, '').split('/')[0];
                host = domain;
            }

            if (name === '') {
                name = domain;
            }

            var letter = (name || domain).charAt(0).toUpperCase();
            var icon = (meta.icons && meta.icons[0]) || '';
            var desc = String(meta.description || '').trim();

            // 结构与 index.php 渲染的 .site-card 保持一致：卡片级交互与筛选逻辑才认得出它
            var card = document.createElement('a');
            card.className = 'site-card is-new';
            card.href = url;
            card.target = '_blank';
            card.rel = 'noopener noreferrer';
            card.style.setProperty('--enter-index', '0');
            card.setAttribute('aria-label', '访问 ' + name + '（' + domain + '）');
            card.setAttribute('data-id', String(payload.id || ''));
            card.setAttribute('data-category', String(payload.category_id || 0));
            card.setAttribute('data-name', name);
            card.setAttribute('data-domain', domain);
            card.setAttribute('data-host', host);
            card.setAttribute('data-url', url);
            card.setAttribute('data-clicks', '0');
            card.setAttribute('data-description', desc);
            card.setAttribute('data-tags', '');
            card.setAttribute('data-alias', '');
            card.setAttribute('data-starred', '0');
            card.setAttribute('data-owner', '1');

            var frag = document.createElement('span');
            frag.className = 'site-card-main';

            var iconBox = document.createElement('span');
            iconBox.className = 'site-icon';
            iconBox.setAttribute('aria-hidden', 'true');
            iconBox.innerHTML = '<span class="site-icon-letter"></span>';
            iconBox.querySelector('.site-icon-letter').textContent = letter;

            if (icon !== '') {
                var img = document.createElement('img');
                img.className = 'site-favicon';
                img.alt = '';
                img.setAttribute('aria-hidden', 'true');
                img.width = 44;
                img.height = 44;
                img.loading = 'lazy';
                img.decoding = 'async';
                img.referrerPolicy = 'no-referrer';
                img.onerror = function () { img.remove(); };
                img.src = icon;
                iconBox.appendChild(img);
            }

            var info = document.createElement('span');
            info.className = 'site-info';
            info.innerHTML = '<span class="site-name"></span><span class="site-desc"></span>';
            info.querySelector('.site-name').textContent = name;
            info.querySelector('.site-desc').textContent = desc;

            frag.appendChild(iconBox);
            frag.appendChild(info);

            var metaBox = document.createElement('span');
            metaBox.className = 'site-meta';
            metaBox.innerHTML = '<span class="site-domain"></span><span class="site-metrics"><span class="site-clicks">新收录</span></span>';
            metaBox.querySelector('.site-domain').textContent = domain;

            card.appendChild(frag);
            card.appendChild(metaBox);

            return card;
        }

        function refreshAfterQuickAdd(payload) {
            var card = buildNewCard(payload);

            if (!card) {
                return;
            }

            // 优先插进「最近添加/未分组」这类第一个可见网格，退化为任意可见网格
            var grids = toArray(document.querySelectorAll('.site-grid'));
            var grid = null;

            for (var i = 0; i < grids.length; i += 1) {
                if (grids[i].offsetParent !== null) {
                    grid = grids[i];
                    break;
                }
            }

            if (!grid) {
                grid = grid || grids[0];
            }

            if (!grid) {
                return;
            }

            grid.insertBefore(card, grid.firstChild);

            // 让新卡片进到 cards 集合里，后续筛选/排序/右键菜单都能认出它
            cards = toArray(document.querySelectorAll('.site-card'));

            watchCard(card);

            var empty = document.getElementById('emptyState');
            if (empty) { empty.hidden = true; }

            window.setTimeout(function () {
                card.classList.remove('is-new');
            }, 1600);
        }

        /* ------------------------------------------------------------------
           收录流程（v2.10.2 重做）

           旧流程是「点收藏 → 抓取 → 直接入库」，用户没有确认机会，
           也选不了分组，抓错了只能事后去「我的导航」里改。

           新流程拆成两步：
             1. quick_preview  只抓取（标题/描述/图标/推荐分组），不入库
             2. quick_add      用户确认后，按确认过的字段落库

           对外出口 open(url, {autoStart:true}) 供搜索框「收录」按钮调用，
           绕开 <details> 里那颗触发按钮，避免菜单收起把弹窗一起带走。
           ------------------------------------------------------------------ */

        // 收录框的当前状态：preview 成功后才有 logo / categories
        var quickAddState = { logo: '', previewed: false, busy: false, newCategoryName: '' };

        /* ------------------------------------------------------------------
           v2.16.5 · 网站图标编辑

           首页的「添加 / 编辑」弹窗原先只能吃自动抓取的 favicon，抓错抓不到
           都没法纠正。这里补一套与「我的导航」一致的编辑器：上传 / 外链 URL /
           恢复默认。上传只落盘不写库，真正生效要等用户点保存。
           ------------------------------------------------------------------ */
        function createIconEditor(prefix, options) {
            var opts = options || {};
            var preview = document.getElementById(prefix + 'IconPreview');
            var img = document.getElementById(prefix + 'IconImg');
            var letter = document.getElementById(prefix + 'IconLetter');
            var fileInput = document.getElementById(prefix + 'IconFile');
            var uploadBtn = document.getElementById(prefix + 'IconUploadBtn');
            var urlBtn = document.getElementById(prefix + 'IconUrlBtn');
            var resetBtn = document.getElementById(prefix + 'IconResetBtn');
            var urlRow = document.getElementById(prefix + 'IconUrlRow');
            var urlInput = document.getElementById(prefix + 'IconUrlInput');
            var urlOk = document.getElementById(prefix + 'IconUrlOk');
            var note = document.getElementById(prefix + 'IconNote');
            var hidden = document.getElementById(prefix + 'Logo');

            if (!preview || !hidden) {
                return null;
            }

            var value = '';
            var siteUrl = '';
            var pending = '';
            var uploading = false;

            function setNote(text, state) {
                if (!note) {
                    return;
                }

                note.textContent = text || '';
                note.className = 'my-note icon-note' + (state ? ' is-' + state : '');
            }

            function initialOf(url) {
                var host = '';

                try {
                    host = new URL(url).hostname.replace(/^www\./i, '');
                } catch (error) {
                    host = String(url || '');
                }

                return (host || '?').charAt(0).toUpperCase();
            }

            function render(src) {
                if (src) {
                    if (img) {
                        img.hidden = false;
                        img.src = src;
                    }

                    if (letter) {
                        letter.hidden = true;
                    }

                    return;
                }

                if (img) {
                    img.hidden = true;
                    img.removeAttribute('src');
                }

                if (letter) {
                    letter.hidden = false;
                    letter.textContent = initialOf(siteUrl);
                }
            }

            function setBusy(busy) {
                uploading = !!busy;
                preview.classList.toggle('is-busy', uploading);

                if (uploadBtn) {
                    uploadBtn.disabled = uploading;
                }
            }

            function apply(logo, renderedSrc) {
                value = logo || '';
                render(value || renderedSrc || '');

                if (resetBtn) {
                    resetBtn.hidden = !value;
                }

                hidden.value = value;

                if (opts.onChange) {
                    opts.onChange(value);
                }
            }

            if (uploadBtn && fileInput) {
                uploadBtn.addEventListener('click', function () {
                    if (!uploading) {
                        fileInput.click();
                    }
                });

                fileInput.addEventListener('change', function () {
                    var file = fileInput.files && fileInput.files[0];

                    if (!file) {
                        return;
                    }

                    var body = new FormData();
                    body.append('action', 'upload_logo');
                    body.append('logo', file);

                    if (pending) {
                        body.append('discard', pending);
                    }

                    setBusy(true);
                    setNote('正在上传并压缩…', '');

                    fetch(API, {
                        method: 'POST',
                        body: body,
                        credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    }).then(function (res) {
                        return res.json();
                    }).then(function (res) {
                        setBusy(false);
                        fileInput.value = '';

                        if (!res || !res.ok) {
                            setNote((res && res.error) || '上传失败，请换一张图', 'error');
                            return;
                        }

                        pending = res.path || '';
                        apply(res.path, res.url);
                        setNote('图标已上传，点保存后生效', 'ok');
                    }).catch(function () {
                        setBusy(false);
                        fileInput.value = '';
                        setNote('网络错误，上传失败', 'error');
                    });
                });
            }

            if (urlBtn && urlRow) {
                urlBtn.addEventListener('click', function () {
                    urlRow.hidden = !urlRow.hidden;

                    if (!urlRow.hidden && urlInput) {
                        urlInput.focus();
                    }
                });
            }

            if (urlOk) {
                urlOk.addEventListener('click', function () {
                    var v = urlInput ? urlInput.value.trim() : '';

                    if (!/^https:\/\/[^\s]+$/i.test(v)) {
                        setNote('请输入 https:// 开头的图片地址', 'error');

                        if (urlInput) {
                            urlInput.focus();
                        }

                        return;
                    }

                    apply(v, v);
                    setNote('已使用外链图标，点保存后生效', 'ok');

                    if (urlRow) {
                        urlRow.hidden = true;
                    }
                });
            }

            if (urlInput) {
                urlInput.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter') {
                        event.preventDefault();

                        if (urlOk) {
                            urlOk.click();
                        }
                    }
                });
            }

            if (resetBtn) {
                resetBtn.addEventListener('click', function () {
                    // 恢复默认等于放弃这张刚传的图，临时文件顺手删掉，别留孤儿
                    if (pending) {
                        postForm({ action: 'upload_logo', discard: pending });
                        pending = '';
                    }

                    apply('', '');
                    setNote('已恢复为自动抓取网站图标', 'ok');

                    if (urlRow) {
                        urlRow.hidden = true;
                    }

                    if (urlInput) {
                        urlInput.value = '';
                    }
                });
            }

            return {
                set: function (logo, url, renderedSrc) {
                    siteUrl = url || '';
                    pending = '';
                    apply(logo || '', renderedSrc || '');
                    setNote('支持 PNG / JPG / SVG / ICO，超过 256px 会自动压缩。', '');
                },
                setSiteUrl: function (url) {
                    siteUrl = url || '';
                },
                value: function () {
                    return value;
                },
                /** 弹窗关闭时调用：丢掉已上传但没被采用的那张图 */
                discardPending: function () {
                    if (pending && pending !== value) {
                        postForm({ action: 'upload_logo', discard: pending });
                    }

                    pending = '';
                },
                isEmpty: function () {
                    return value === '';
                }
            };
        }

        /* ------------------------------------------------------------------
           v2.16.5 · 标签编辑

           收录时先给 AI 建议、再把结果作为「可改的预填值」交给用户，
           不做静默写库；用户清空就表示不要标签。
           ------------------------------------------------------------------ */
        function parseTags(text) {
            var raw = String(text || '').split(/[\s,，、;；]+/);
            var seen = {};
            var out = [];

            raw.forEach(function (item) {
                var tag = String(item || '')
                    .replace(/^#+/, '')
                    .replace(/["'「」《》]/g, '')
                    .trim();

                if (tag === '' || tag.length > 12) {
                    return;
                }

                var key = tag.toLowerCase();

                if (seen[key]) {
                    return;
                }

                seen[key] = 1;
                out.push(tag);
            });

            return out.slice(0, 8);
        }

        function createTagEditor(prefix) {
            var input = document.getElementById(prefix + 'Tags');
            var wrap = document.getElementById(prefix + 'TagPreview');
            var note = document.getElementById(prefix + 'TagNote');
            var aiBtn = document.getElementById(prefix + 'TagAiBtn');

            if (!input) {
                return null;
            }

            var ctx = { url: '', name: '', description: '' };
            var generating = false;

            function defaultNote() {
                return '多个标签用空格分隔；留空也可。';
            }

            function setNote(html) {
                if (note) {
                    note.innerHTML = html || defaultNote();
                }
            }

            function render() {
                var tags = parseTags(input.value);

                if (wrap) {
                    wrap.innerHTML = '';

                    tags.forEach(function (tag) {
                        var chip = document.createElement('span');
                        chip.className = 'tag-chip';
                        chip.appendChild(document.createTextNode(tag));

                        var del = document.createElement('button');
                        del.type = 'button';
                        del.setAttribute('aria-label', '移除标签 ' + tag);
                        del.textContent = '×';
                        del.addEventListener('click', function () {
                            var rest = parseTags(input.value).filter(function (item) {
                                return item !== tag;
                            });

                            input.value = rest.join(' ');
                            render();
                        });

                        chip.appendChild(del);
                        wrap.appendChild(chip);
                    });
                }

                if (aiBtn) {
                    aiBtn.disabled = generating || ctx.url === '';
                }

                return tags;
            }

            input.addEventListener('input', render);
            input.addEventListener('blur', function () {
                input.value = parseTags(input.value).join(' ');
                render();
            });

            if (aiBtn) {
                aiBtn.addEventListener('click', function () {
                    if (generating) {
                        return;
                    }

                    if (!ctx.url) {
                        setNote('先填写网址，AI 才知道该给什么标签。');
                        return;
                    }

                    generating = true;
                    aiBtn.textContent = '生成中…';
                    aiBtn.disabled = true;

                    postForm({
                        action: 'suggest_tags',
                        url: ctx.url,
                        name: ctx.name,
                        description: ctx.description
                    }).then(function (res) {
                        generating = false;
                        aiBtn.textContent = 'AI 生成';

                        if (res && res.ok && res.tags && res.tags.length) {
                            input.value = res.tags.join(' ');
                            render();
                            setNote('<span class="is-ai">' + (res.source === 'ai' ? 'AI' : '规则')
                                + ' 建议</span>：可直接改用，也可自己增删。');
                        } else {
                            setNote((res && res.error) || '暂时没想出合适的标签，可手动填写。');
                        }

                        render();
                    }).catch(function () {
                        generating = false;
                        aiBtn.textContent = 'AI 生成';
                        setNote('网络错误，标签生成失败。');
                        render();
                    });
                });
            }

            return {
                set: function (tags) {
                    input.value = parseTags(tags).join(' ');
                    setNote('');
                    render();
                },
                setContext: function (data) {
                    ctx.url = (data && data.url) || '';
                    ctx.name = (data && data.name) || '';
                    ctx.description = (data && data.description) || '';
                    render();
                },
                value: function () {
                    return parseTags(input.value).join(' ');
                },
                isEmpty: function () {
                    return parseTags(input.value).length === 0;
                }
            };
        }

        var editIcon = createIconEditor('edit');
        var editTags = createTagEditor('edit');
        var quickIcon = createIconEditor('qa');
        var quickTags = createTagEditor('qa');


        window.XYQuickAdd = {
            open: function (url, options) {
                var opts = options || {};
                openQuickAdd(url);

                if (opts.autoStart) {
                    // 等弹窗完成 showModal 的入场动画再开抓，按钮文案才不会闪
                    window.setTimeout(function () {
                        runQuickPreview();
                    }, 140);
                }
            }
        };

        function quickAddEl(id) {
            return document.getElementById(id);
        }

        function setQuickAddBusy(busy, label) {
            var btn = quickAddEl('quickAddSubmit');
            var input = quickAddEl('quickAddUrl');

            quickAddState.busy = !!busy;

            if (btn) {
                btn.disabled = !!busy;
                btn.textContent = label;
            }

            if (input) {
                input.readOnly = !!busy;
            }
        }

        function openQuickAdd(presetUrl) {
            if (!quickAddDialog) {
                return;
            }

            var input = quickAddEl('quickAddUrl');
            var msg = quickAddEl('quickAddMsg');
            var preview = quickAddEl('quickAddPreview');
            var submit = quickAddEl('quickAddSubmit');
            var nameInput = quickAddEl('quickAddName');
            var descInput = quickAddEl('quickAddDesc');
            var category = quickAddEl('quickAddCategory');
            var hint = quickAddEl('quickAddSuggestHint');
            var status = quickAddEl('quickAddStatus');

            quickAddState.logo = '';
            quickAddState.previewed = false;
            quickAddState.busy = false;

            if (quickIcon) {
                quickIcon.discardPending();
            }

            if (quickTags) {
                quickTags.set('');
            }

            if (msg) {
                msg.textContent = '';
            }

            if (preview) {
                preview.hidden = true;
            }

            if (hint) {
                hint.hidden = true;
                hint.textContent = '';
            }

            if (status) {
                status.textContent = '';
            }

            if (nameInput) {
                nameInput.value = '';
            }

            if (descInput) {
                descInput.value = '';
            }

            if (category) {
                category.innerHTML = '';
            }

            // 搜索框带过来的网址不能被清空：有预设值就沿用，没有才重置
            if (input) {
                input.value = typeof presetUrl === 'string' && presetUrl !== ''
                    ? presetUrl
                    : '';
            }

            if (quickIcon) {
                quickIcon.set('', input ? input.value.trim() : '');
            }

            if (quickTags) {
                quickTags.setContext({ url: input ? input.value.trim() : '' });
            }

            if (submit) {
                submit.disabled = false;
                submit.textContent = '识别网站信息';
            }

            openDlg(quickAddDialog);

            if (input) {
                input.focus();
                input.select();
            }
        }

        /**
         * 第一步：抓取站点信息 + 推荐分组，填入收录框。
         * 只读，不写库。
         */
        function runQuickPreview() {
            var input = quickAddEl('quickAddUrl');
            var msg = quickAddEl('quickAddMsg');
            var url = input ? input.value.trim() : '';

            if (!url) {
                if (msg) {
                    msg.textContent = '请输入网址';
                }

                if (input) {
                    input.focus();
                }

                return;
            }

            setQuickAddBusy(true, '识别中…');

            if (msg) {
                msg.textContent = '';
            }

            postForm({ action: 'quick_preview', url: url }).then(function (res) {
                if (!res || !res.ok) {
                    setQuickAddBusy(false, '重新识别');

                    if (msg) {
                        msg.textContent = (res && res.error) || '识别失败，可直接填写信息后收录';
                    }

                    if (input) {
                        input.focus();
                        input.select();
                    }

                    return;
                }

                // 已在导航里：不必再收录，直接标星并收尾
                if (res.duplicate) {
                    setQuickAddBusy(false, '已在导航中');
                    finishQuickAdd(res, true);

                    return;
                }

                fillQuickAddForm(res);
                setQuickAddBusy(false, '确认收录');
            }).catch(function () {
                setQuickAddBusy(false, '重新识别');

                if (msg) {
                    msg.textContent = '网络错误，请稍后重试';
                }
            });
        }

        /**
         * 把 preview 结果灌进表单：预览卡片 + 可编辑字段 + 分组下拉。
         */
        function fillQuickAddForm(data) {
            var preview = quickAddEl('quickAddPreview');
            var nameInput = quickAddEl('quickAddName');
            var descInput = quickAddEl('quickAddDesc');
            var category = quickAddEl('quickAddCategory');
            var hint = quickAddEl('quickAddSuggestHint');
            var status = quickAddEl('quickAddStatus');
            var msg = quickAddEl('quickAddMsg');

            var host = data.host || '';

            if (!host) {
                try {
                    host = new URL(data.url).hostname.replace(/^www\./i, '');
                } catch (error) { /* 忽略 */ }
            }

            var displayName = data.name || host || data.url || '';
            var displayDesc = data.description || '';

            quickAddState.logo = data.logo || '';
            quickAddState.previewed = true;

            if (msg) {
                msg.textContent = '';
            }

            if (preview) {
                var letter = preview.querySelector('.qa-icon-letter');
                var fav = preview.querySelector('.qa-favicon');
                var nameEl = preview.querySelector('.qa-name');
                var descEl = preview.querySelector('.qa-desc');

                if (letter) {
                    letter.textContent = (host || displayName || '?').charAt(0).toUpperCase();
                    letter.style.display = '';
                }

                if (fav) {
                    if (data.logo) {
                        fav.style.display = '';
                        // 加载完成前先不显示：否则跨域图标慢/被拦时会先露出一块白底，
                        // 下面那层首字母渐变块反而更好看
                        fav.classList.remove('is-loaded');

                        fav.onload = function () {
                            fav.classList.add('is-loaded');
                        };

                        fav.onerror = function () {
                            fav.classList.remove('is-loaded');
                            fav.style.display = 'none';
                        };

                        fav.src = data.logo;
                    } else {
                        fav.removeAttribute('src');
                        fav.classList.remove('is-loaded');
                        fav.style.display = 'none';
                    }
                }

                if (nameEl) {
                    nameEl.textContent = displayName;
                }

                if (descEl) {
                    descEl.textContent = displayDesc;
                }

                preview.hidden = false;
            }

            if (nameInput) {
                nameInput.value = displayName;
            }

            if (descInput) {
                descInput.value = displayDesc;
            }

            // v2.16.5：图标与标签也一起回填。
            // 图标用抓到的 favicon 作为「当前值」，用户可直接点上传覆盖；
            // 标签是 AI 建议值，填进可编辑输入框，不写库。
            if (quickIcon) {
                quickIcon.set(data.logo || '', data.url || '', data.logo || '');
            }

            if (quickTags) {
                quickTags.setContext({
                    url: data.url || '',
                    name: displayName,
                    description: displayDesc
                });

                var suggested = Array.isArray(data.suggested_tags) ? data.suggested_tags : [];
                quickTags.set(suggested.join(' '));
            }

            // 分组下拉：preview 带回当前用户可见的全部分组
            if (category) {
                category.innerHTML = '';

                var list = Array.isArray(data.categories) ? data.categories : [];

                list.forEach(function (item) {
                    // v2.16.0：AI 推荐但尚不存在的分组，先以「新建」态占位，确认收录时才真正创建
                    if (item.is_new || String(item.id) === '0') {
                        var newOption = document.createElement('option');
                        newOption.value = '__new__:' + item.name;
                        newOption.textContent = '＋ 新建分组「' + item.name + '」（AI 推荐）';
                        newOption.setAttribute('data-new-name', item.name);
                        category.appendChild(newOption);
                        return;
                    }

                    var option = document.createElement('option');
                    option.value = String(item.id);
                    option.textContent = (item.is_private ? '🔒 ' : '') + item.name;
                    category.appendChild(option);
                });

                // 末尾固定提供「新建分组」入口
                var createOption = document.createElement('option');
                createOption.value = '__create__';
                createOption.textContent = '＋ 新建分组…';
                category.appendChild(createOption);

                if (data.suggested_category_id) {
                    category.value = String(data.suggested_category_id);
                } else if (data.suggested_category_name) {
                    category.value = '__new__:' + data.suggested_category_name;
                }
            }

            // 记下推荐值，供分组变化时判断「还是推荐的那个吗」
            quickAddState.suggestedId = data.suggested_category_id ? String(data.suggested_category_id) : '';
            quickAddState.suggestedName = data.suggested_category_name || '';
            quickAddState.suggestReason = data.suggest_reason || 'none';
            quickAddState.fetchOk = data.fetch_ok !== false;

            if (status) {
                var matched = data.suggest_reason === 'keyword';
                status.textContent = matched ? '已自动匹配分组' : '';
                status.className = 'qa-status' + (matched ? ' is-ok' : '');
            }

            syncQuickAddHint();

            if (category) {
                category.focus();
            }
        }

        /**
         * 同步分组的说明小字。
         *
         * 用户手动改过分组后，原先那句「自动归入「XX」」就自相矛盾了
         * （下拉显示的是新分组，提示还写着旧分组名），所以这里按当前选中值重算。
         */
        function syncQuickAddHint() {
            var hint = quickAddEl('quickAddSuggestHint');
            var category = quickAddEl('quickAddCategory');
            var status = quickAddEl('quickAddStatus');

            if (!hint) {
                return;
            }

            var pickedName = '';

            if (category && category.selectedIndex >= 0) {
                // 去掉 🔒 与「＋ 新建分组…」/「＋ 新建分组「XX」（AI 推荐）」等前缀，只留纯分组名
                pickedName = category.options[category.selectedIndex].textContent
                    .replace(/^🔒\s*/, '')
                    .replace(/^＋\s*(新建分组[「]?)/, '')
                    .replace(/[」]$/, '')
                    .replace(/（AI 推荐）$/, '')
                    .trim();
            }

            var choosingNew = category && (
                category.value === '__create__'
                || String(category.value).indexOf('__new__:') === 0
            );

            // AI 推荐了一个本地还不存在的分组：明确告诉用户「确认后会新建」，
            // 并强调改选已有分组就不会新建，避免用户误以为会凭空多出分类。
            if (!choosingNew && quickAddState.suggestReason === 'ai_new' && pickedName) {
                hint.textContent = 'AI 推荐新建分组「' + pickedName + '」，确认收录后自动创建；改选其他分组则不新建';
                hint.hidden = false;

                if (status) {
                    status.textContent = 'AI 推荐分组';
                    status.className = 'qa-status is-ok';
                }

                return;
            }

            if (choosingNew) {
                hint.textContent = '将新建分组并把该网址放进去';
                hint.hidden = false;

                if (status) {
                    status.textContent = '';
                    status.className = 'qa-status';
                }

                return;
            }

            // 抓取失败时优先说清原因 —— 用户看到的名称是域名，
            // 需要知道这是兜底结果而不是网站真名
            if (quickAddState.fetchOk === false) {
                hint.textContent = pickedName
                    ? '未能读取网站信息，将按域名收录到「' + pickedName + '」'
                    : '未能读取网站信息，已按域名填写，可手动修改';
                hint.hidden = false;

                if (status) {
                    status.textContent = '';
                    status.className = 'qa-status';
                }

                return;
            }

            // 是否仍是自动推荐的那个分组（关键词匹配，或 AI 推荐——含待新建的同名分组）
            var expectValue = quickAddState.suggestedReason === 'ai_new'
                ? '__new__:' + (quickAddState.suggestedName || '')
                : String(quickAddState.suggestedId || '');

            var stillSuggested = !!expectValue
                && category
                && category.value === expectValue
                && (quickAddState.suggestReason === 'keyword'
                    || quickAddState.suggestReason === 'ai'
                    || quickAddState.suggestReason === 'ai_new');

            if (stillSuggested && pickedName) {
                var byAi = quickAddState.suggestReason === 'ai' || quickAddState.suggestReason === 'ai_new';
                hint.textContent = (byAi ? 'AI 推荐归入「' : '按网站信息自动归入「')
                    + pickedName + '」，可手动改';
                hint.hidden = false;

                if (status) {
                    status.textContent = byAi ? 'AI 推荐分组' : '已自动匹配分组';
                    status.className = 'qa-status is-ok';
                }

                return;
            }

            // 用户改过：只说明结果，不再提「自动」
            if (pickedName) {
                hint.textContent = '将收录到「' + pickedName + '」';
                hint.hidden = false;

                if (status) {
                    status.textContent = '';
                    status.className = 'qa-status';
                }

                return;
            }

            hint.hidden = true;
        }

        /**
         * 第二步：按用户确认后的字段入库。
         */
        function confirmQuickAdd() {
            var input = quickAddEl('quickAddUrl');
            var nameInput = quickAddEl('quickAddName');
            var descInput = quickAddEl('quickAddDesc');
            var category = quickAddEl('quickAddCategory');
            var msg = quickAddEl('quickAddMsg');

            var url = input ? input.value.trim() : '';
            var name = nameInput ? nameInput.value.trim() : '';

            if (!url) {
                if (msg) {
                    msg.textContent = '请输入网址';
                }

                return;
            }

            if (!name) {
                if (msg) {
                    msg.textContent = '请填写网站名称';
                }

                if (nameInput) {
                    nameInput.focus();
                }

                return;
            }

            setQuickAddBusy(true, '收录中…');

            if (msg) {
                msg.textContent = '';
            }

            // v2.16.0：解析分组选择
            //   __create__         用户点了「新建分组…」→ 询问名称
            //   __new__:名称       AI 推荐的新分组 → 直接按名称创建（仅在这种情况下才建）
            //   数字 id             已有分组，不创建任何分类
            var chosenValue = category ? category.value : '';
            var categoryPayload = { category_id: 0, category_name: '' };

            if (chosenValue.indexOf('__new__:') === 0) {
                categoryPayload.category_name = chosenValue.slice('__new__:'.length);
            } else if (chosenValue === '__create__') {
                // 内联输入框里填的名称（提交前已由 quickAddNewCatName 同步到这个变量）
                var inlineName = quickAddState.newCategoryName || '';

                if (inlineName === '') {
                    setQuickAddBusy(false, '确认收录');
                    if (msg) { msg.textContent = '请填写新分组名称，或改选已有分组'; }
                    var newCatInput = quickAddEl('quickAddNewCatName');
                    if (newCatInput) { newCatInput.focus(); }
                    return;
                }

                categoryPayload.category_name = inlineName;
            } else {
                categoryPayload.category_id = chosenValue || 0;
            }

            postForm({
                action: 'quick_add',
                url: url,
                name: name,
                description: descInput ? descInput.value.trim() : '',
                logo: quickIcon ? quickIcon.value() : quickAddState.logo,
                tags: quickTags ? quickTags.value() : '',
                category_id: categoryPayload.category_id,
                category_name: categoryPayload.category_name
            }).then(function (res) {
                if (!res || !res.ok) {
                    setQuickAddBusy(false, '确认收录');

                    if (msg) {
                        msg.textContent = (res && res.error) || '收录失败，可稍后重试';
                    }

                    return;
                }

                finishQuickAdd(res, !!res.duplicate);
            }).catch(function () {
                setQuickAddBusy(false, '确认收录');

                if (msg) {
                    msg.textContent = '网络错误，请稍后重试';
                }
            });
        }

        /**
         * 统一收尾：提示 → 关窗 → 清搜索框 → 新卡片置顶。
         * 不做整页刷新，否则「弹窗自动消失」会被误当成 bug。
         */
        function finishQuickAdd(res, duplicate) {
            showToast(duplicate
                ? '该网址已在你的导航中，已标记收藏'
                : '已收录到「' + (res.category_name || '未分类') + '」');

            setTimeout(function () {
                clearSearchAfterSave();
                closeDlg(quickAddDialog);

                if (!duplicate) {
                    refreshAfterQuickAdd(res);
                }

                // 关窗会把焦点还给搜索框，等焦点落定后再收面板
                window.setTimeout(dismissSearchChrome, 60);
            }, duplicate ? 700 : 900);
        }

        /**
         * 主按钮：未识别时先识别，识别完再确认收录。
         */
        function doQuickAdd() {
            if (quickAddState.busy) {
                return;
            }

            if (!quickAddState.previewed) {
                runQuickPreview();

                return;
            }

            confirmQuickAdd();
        }

        function handleAction(action, card) {
            var data = cardData(card);

            switch (action) {
                case 'star':
                    toggleStar(card);
                    break;
                case 'copy':
                    copyText(data.url, function () {
                        flashCopied(card.querySelector('[data-action="copy"]'));
                        showToast('链接已复制');
                    });
                    break;
                case 'qrcode':
                    showQr(data.url);
                    break;
                case 'edit':
                    openEditDialog(card);
                    break;
                case 'move':
                    openMove(card);
                    break;
                case 'delete':
                    if (!window.confirm('确定删除「' + (data.name || data.url) + '」吗？')) {
                        return;
                    }

                    postForm({ action: 'delete', id: data.id }).then(function (res) {
                        if (res && res.ok) {
                            card.style.transition = 'opacity .25s ease';
                            card.style.opacity = '0';
                            setTimeout(function () {
                                if (card.parentNode) {
                                    card.parentNode.removeChild(card);
                                }
                            }, 260);
                            showToast('已删除');
                        } else {
                            showToast((res && res.error) || '删除失败');
                        }
                    }).catch(function () {
                        showToast('网络错误，请稍后重试');
                    });
                    break;
                case 'open':
                    window.open(data.url, '_blank', 'noopener');
                    break;
            }
        }

        function openCtxMenu(card, x, y) {
            if (!ctxMenu) {
                return;
            }

            ctxCard = card;

            var data = cardData(card);

            qsa('.ccm-owner', ctxMenu).forEach(function (item) {
                item.hidden = !data.owner;
            });

            // v2.14.0：长按菜单里的收藏按钮按当前卡片状态切换文案，
            // 点击后走既有的 handleAction('star') → toggleStar(card)。
            // v2.18.6：文案、title、aria-label 三处同步，读屏与鼠标悬停不滞后。
            var starItem = ctxMenu.querySelector('#ctxMenuStar');
            if (starItem) {
                var starText = data.starred ? '取消收藏' : '收藏';
                var starLabel = starItem.querySelector('span');
                if (starLabel) {
                    starLabel.textContent = starText;
                }
                starItem.setAttribute('title', starText);
                starItem.setAttribute('aria-label', starText);
            }

            ctxMenu.hidden = false;

            var rect = ctxMenu.getBoundingClientRect();
            var maxX = window.innerWidth - rect.width - 8;
            var maxY = window.innerHeight - rect.height - 8;

            ctxMenu.style.left = Math.max(8, Math.min(x, maxX)) + 'px';
            ctxMenu.style.top = Math.max(8, Math.min(y, maxY)) + 'px';

            // v2.18.6：焦点进入第一个可见项，Tab 可依次聚焦菜单项；
            // 鼠标触发时 :focus-visible 不匹配，不会出现多余焦点环。
            var firstItem = ctxMenu.querySelector('.ccm-item:not([hidden])');
            if (firstItem) {
                firstItem.focus({ preventScroll: true });
            }
        }

        function closeCtxMenu(restoreFocus) {
            var card = ctxCard;

            if (ctxMenu) {
                ctxMenu.hidden = true;
            }

            ctxCard = null;

            // v2.18.6：按 Esc 后把焦点还给触发卡片。
            // scroll / resize 监听会直接把事件对象当首参传进来，故严格判 true。
            if (restoreFocus === true && card && typeof card.focus === 'function') {
                card.focus({ preventScroll: true });
            }
        }

        /* v2.10.5：紧凑模式下操作条改为「点击展开」 */
        function isCompactMode() {
            return document.documentElement.getAttribute('data-mode') === 'compact';
        }

        function closeCompactActions(except) {
            var opened = document.querySelectorAll('.site-card.is-actions-open');

            for (var i = 0; i < opened.length; i++) {
                if (opened[i] !== except) {
                    opened[i].classList.remove('is-actions-open');
                }
            }
        }

        /* 点空白处 / 切换显示模式 / 按 Esc 时收起 */
        document.addEventListener('click', function (event) {
            if (!event.target.closest || !event.target.closest('.site-card')) {
                closeCompactActions();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeCompactActions();
                // v2.18.6：Esc 关闭右键/长按菜单并把焦点还给触发卡片
                if (ctxMenu && !ctxMenu.hidden) {
                    closeCtxMenu(true);
                }
            }
        });

        document.addEventListener('nav:modechange', function () {
            closeCompactActions();
        });

        /* 单击委托：角标操作 + 打开方式 + Shift 后台打开 */
        document.addEventListener('click', function (event) {
            var closest = function (selector) {
                return event.target.closest ? event.target.closest(selector) : null;
            };

            var starEl = closest('.card-star');

            if (starEl) {
                var starCard = starEl.closest('.site-card');

                if (starCard) {
                    event.preventDefault();
                    event.stopPropagation();
                    toggleStar(starCard);
                    return;
                }
            }

            var actionEl = closest('.card-action');

            if (actionEl) {
                var actionCard = actionEl.closest('.site-card');

                if (actionCard) {
                    event.preventDefault();
                    event.stopPropagation();
                    handleAction(actionEl.getAttribute('data-action'), actionCard);
                    return;
                }
            }

            if (ctxMenu && !ctxMenu.hidden && !closest('#cardContextMenu')) {
                closeCtxMenu();
            }

            var card = closest('a.site-card');

            if (!card || closest('.card-corner')) {
                return;
            }

            /* 紧凑模式（v2.10.5）：卡片只有 42px 高，操作条比卡片还宽，
               悬停浮出会直接盖住标题。改为「第一次点击先展开操作条，
               第二次点击才跳转」，触屏与鼠标行为一致。 */
            if (isCompactMode() && !isTouchUI()) {
                if (card.classList.contains('is-actions-open')) {
                    card.classList.remove('is-actions-open');
                } else {
                    closeCompactActions();
                    card.classList.add('is-actions-open');
                    event.preventDefault();
                    return;
                }
            }

            if (suppressClick) {
                event.preventDefault();
                return;
            }

            var url = card.getAttribute('data-url') || card.href;

            if (event.shiftKey) {
                event.preventDefault();

                var win = window.open(url, '_blank', 'noopener');

                if (win) {
                    try {
                        win.blur();
                        window.focus();
                    } catch (error) { /* 忽略 */ }
                }

                return;
            }

            var mode = 'default';

            try {
                mode = localStorage.getItem('nav_open_mode') || 'default';
            } catch (error) { /* 忽略 */ }

            if (mode === 'self') {
                event.preventDefault();
                window.location.assign(url);
            } else if (mode === 'blank') {
                event.preventDefault();
                window.open(url, '_blank', 'noopener');
            }
        });

        /* 键盘可达性：Enter / Space 触发角标按钮 */
        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter' && event.key !== ' ') {
                return;
            }

            var el = event.target.closest ? event.target.closest('.card-star, .card-action') : null;

            if (!el) {
                return;
            }

            var card = el.closest('.site-card');

            if (!card) {
                return;
            }

            event.preventDefault();

            if (el.classList.contains('card-star')) {
                toggleStar(card);
            } else {
                handleAction(el.getAttribute('data-action'), card);
            }
        });

        /* 桌面端右键菜单 */
        document.addEventListener('contextmenu', function (event) {
            var card = event.target.closest ? event.target.closest('.site-card') : null;

            if (!card) {
                return;
            }

            event.preventDefault();
            openCtxMenu(card, event.clientX, event.clientY);
        });

        if (ctxMenu) {
            ctxMenu.addEventListener('click', function (event) {
                var item = event.target.closest ? event.target.closest('.ccm-item') : null;

                if (!item || !ctxCard) {
                    return;
                }

                var card = ctxCard;
                closeCtxMenu();
                handleAction(item.getAttribute('data-action'), card);
            });
        }

        window.addEventListener('scroll', closeCtxMenu, true);
        window.addEventListener('resize', closeCtxMenu);

        /* 移动端长按弹出操作菜单 */
        document.addEventListener('touchstart', function (event) {
            var card = event.target.closest ? event.target.closest('.site-card') : null;

            if (!card || (event.target.closest && event.target.closest('.card-corner'))) {
                return;
            }

            var touch = event.touches[0];
            var x = touch.clientX;
            var y = touch.clientY;

            clearTimeout(pressTimer);
            pressTimer = setTimeout(function () {
                suppressClick = true;
                openCtxMenu(card, x, y);
            }, 500);
        }, { passive: true });

        document.addEventListener('touchmove', function () {
            clearTimeout(pressTimer);
        }, { passive: true });

        document.addEventListener('touchend', function () {
            clearTimeout(pressTimer);

            if (suppressClick) {
                setTimeout(function () {
                    suppressClick = false;
                }, 350);
            }
        });

        /* 打开方式偏好（当前页 / 新标签 / 默认） */
        var openModeToggle = document.getElementById('openModeToggle');

        function refreshOpenMode() {
            if (!openModeToggle) {
                return;
            }

            var mode = 'default';

            try {
                mode = localStorage.getItem('nav_open_mode') || 'default';
            } catch (error) { /* 忽略 */ }

            // v2.18.6：文案固定为「打开方式」，只更新右对齐状态徽标，
            // 不再整行改文案导致长度随状态变化。
            var badge = document.getElementById('openModeBadge');
            var text = mode === 'self' ? '当前页' : (mode === 'blank' ? '新标签' : '默认');

            if (badge) {
                badge.textContent = text;
            }
        }

        if (openModeToggle) {
            refreshOpenMode();
            openModeToggle.addEventListener('click', function () {
                var mode = 'default';

                try {
                    mode = localStorage.getItem('nav_open_mode') || 'default';
                } catch (error) { /* 忽略 */ }

                var next = mode === 'default' ? 'self' : (mode === 'self' ? 'blank' : 'default');

                try {
                    localStorage.setItem('nav_open_mode', next);
                } catch (error) { /* 忽略 */ }

                refreshOpenMode();
                showToast(next === 'self'
                    ? '单击卡片将在当前页打开'
                    : (next === 'blank' ? '单击卡片将在新标签打开' : '已恢复默认打开方式'));
            });
        }

        /* 收录弹窗 */
        bind('quickAddTrigger', 'click', function () {
            var searchInput = document.getElementById('siteSearch');
            var raw = searchInput ? searchInput.value.trim() : '';
            var preset = /^(?:https?:\/\/)?(?:[\w-]+\.)+[a-z]{2,}/i.test(raw) && !/\s/.test(raw) ? raw : '';

            openQuickAdd(preset);

            // 带着网址打开就直接开始识别，省掉一次点击
            if (preset) {
                window.setTimeout(runQuickPreview, 140);
            }
        });
        bind('quickAddClose', 'click', function () { closeDlg(quickAddDialog); });
        bind('quickAddCancel', 'click', function () { closeDlg(quickAddDialog); });
        bind('quickAddSubmit', 'click', doQuickAdd);
        bind('quickAddCategory', 'change', function () {
            // v2.16.0：选「新建分组…」时展开内联输入框；选别的就收起并清空
            var category = quickAddEl('quickAddCategory');
            var box = quickAddEl('quickAddNewCat');
            var input = quickAddEl('quickAddNewCatName');
            var isCreate = category && category.value === '__create__';

            if (box) { box.hidden = !isCreate; }

            if (isCreate && input) {
                quickAddState.newCategoryName = input.value.trim();
                input.focus();
            } else {
                quickAddState.newCategoryName = '';
                if (input) { input.value = ''; }
            }

            syncQuickAddHint();
        });
        bind('quickAddNewCatName', 'input', function () {
            quickAddState.newCategoryName = this.value.trim();
        });
        bind('quickAddNewCatCancel', 'click', function () {
            var category = quickAddEl('quickAddCategory');
            var box = quickAddEl('quickAddNewCat');
            var input = quickAddEl('quickAddNewCatName');

            quickAddState.newCategoryName = '';
            if (input) { input.value = ''; }
            if (box) { box.hidden = true; }
            // 退回 AI 推荐的分组（若有），否则退回第一个已有分组
            if (category) {
                if (quickAddState.suggestedId) {
                    category.value = String(quickAddState.suggestedId);
                } else if (category.options.length > 1) {
                    category.selectedIndex = 0;
                }
                category.focus();
            }
            syncQuickAddHint();
        });
        bind('quickAddUrl', 'keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                // 网址改过就先重新识别，识别过再按确认
                doQuickAdd();
            }
        });

        // 用户改了网址，之前识别出的标题/图标/分组就不再对应了，
        // 必须退回「未识别」状态，否则会把旧站点的信息存到新网址上。
        bind('quickAddUrl', 'input', function () {
            if (!quickAddState.previewed) {
                return;
            }

            quickAddState.previewed = false;

            var preview = quickAddEl('quickAddPreview');

            if (preview) {
                preview.hidden = true;
            }

            setQuickAddBusy(false, '识别网站信息');
        });

        /* 二维码弹窗 */
        bind('qrClose', 'click', function () { closeDlg(qrDialog); });
        bind('qrClose2', 'click', function () { closeDlg(qrDialog); });
        bind('qrCopyBtn', 'click', function () {
            var text = document.getElementById('qrUrl');

            copyText(text ? text.textContent : '', function () {
                flashCopied(document.getElementById('qrCopyBtn'));
                showToast('链接已复制');
            });
        });

        /* 移动分组弹窗 */
        bind('moveClose', 'click', function () { closeDlg(moveDialog); });
        bind('moveCancel', 'click', function () { closeDlg(moveDialog); });
        bind('moveSubmit', 'click', function () {
            var sel = document.getElementById('moveCategory');
            var msg = document.getElementById('moveMsg');

            postForm({ action: 'move', id: moveId, category_id: sel ? sel.value : 0 }).then(function (res) {
                if (res && res.ok) {
                    showToast('已移动到目标分组');
                    closeDlg(moveDialog);
                    setTimeout(function () {
                        window.location.reload();
                    }, 800);
                } else if (msg) {
                    msg.textContent = (res && res.error) || '移动失败';
                }
            }).catch(function () {
                if (msg) {
                    msg.textContent = '网络错误，请稍后重试';
                }
            });
        });

        /* 编辑网址弹窗 */
        bind('editLinkClose', 'click', closeEditDialog);
        bind('editLinkCancel', 'click', closeEditDialog);
        bind('editFetchBtn', 'click', fetchEditMeta);
        bind('editLinkSave', 'click', function (event) {
            event.preventDefault();
            saveEditLink();
        });
        bind('editLinkForm', 'submit', function (event) {
            event.preventDefault();
            saveEditLink();
        });

        // 弹窗无论怎么关（按钮 / ESC / 点遮罩）都要清掉刚上传但没保存的图标，
        // 否则 uploads/logos/ 会慢慢堆孤儿文件。
        if (editDialog) {
            editDialog.addEventListener('close', function () {
                if (editIcon) {
                    editIcon.discardPending();
                }
            });
        }

        if (quickAddDialog) {
            quickAddDialog.addEventListener('close', function () {
                if (quickIcon) {
                    quickIcon.discardPending();
                }
            });
        }
    })();

    /* ----------------------------------------------------------------------
       v2.9.2 · 搜索框直接收藏网址
       ----------------------------------------------------------------------
       在搜索框里粘贴完整网址（协议可省略）时，把「搜索」按钮切换为「收藏」，
       并把输入框下方的联想区换成「收藏此网址」的提示条。
       这样「看到好站 → 复制链接 → 粘贴 → 回车」就是一条完整动线，
       不需要先打开菜单再点「快捷收藏」。
       ---------------------------------------------------------------------- */
    (function initUrlQuickSave() {
        var input = document.getElementById('siteSearch');
        var saveBtn = document.getElementById('searchSave');
        var submitBtn = document.getElementById('searchSubmit');
        var hint = document.getElementById('searchUrlHint');
        var hintText = document.getElementById('searchUrlHintText');
        var hintAction = document.getElementById('searchUrlHintAction');

        if (!input || !saveBtn || !hint) {
            return;
        }

        var body = document.body;
        var loggedIn = body.getAttribute('data-logged-in') === '1';
        var state = { url: '' };

        // 只认「看起来就是网址」的输入：带协议，或 主机名 + 常见域名后缀 + 可选路径
        var PATTERN = /^(?:https?:\/\/)?(?:[\w-]+\.)+[a-z]{2,}(?::\d{2,5})?(?:[/?#]\S*)?$/i;

        function normalize(raw) {
            var value = String(raw || '').trim();

            if (!value || /\s/.test(value)) {
                return '';
            }

            // 带协议的优先，避免 "a.b" 这类误判
            if (/^https?:\/\//i.test(value)) {
                return PATTERN.test(value) ? value : '';
            }

            if (PATTERN.test(value) && /\.(com|cn|net|org|io|dev|app|ai|me|co|top|xyz|info|tv|cc|gg|so|vip|site|wiki|gov|edu|la|to|fm|ly|sh|us|uk|jp|de)(?:[:/?#]|$)/i.test(value)) {
                return 'https://' + value;
            }

            return '';
        }

        function setMode(mode) {
            var isUrl = mode === 'url';
            saveBtn.hidden = !isUrl;
            submitBtn.hidden = isUrl;
            input.setAttribute('aria-label', isUrl ? '输入网址，回车收藏' : '搜索网站');

            if (!isUrl) {
                hint.hidden = true;
                hint.setAttribute('data-open', '0');
                state.url = '';
            }
        }

        function showHint(url) {
            if (!url) {
                hint.hidden = true;
                hint.setAttribute('data-open', '0');
                return;
            }

            state.url = url;
            hint.hidden = false;

            var host = url.replace(/^https?:\/\//i, '').replace(/\/$/, '');

            if (hintText) {
                hintText.innerHTML = loggedIn
                    ? '识别到网址 <strong></strong>，回车即可收藏到「我的导航」'
                    : '识别到网址 <strong></strong>，登录后即可收藏';
                var strong = hintText.querySelector('strong');
                if (strong) {
                    strong.textContent = host;
                }
            }

            if (hintAction) {
                hintAction.textContent = loggedIn ? '收藏' : '登录';
            }

            // 等一帧再展开，保证 grid 0fr → 1fr 的过渡能触发
            requestAnimationFrame(function () {
                hint.setAttribute('data-open', '1');
            });
        }

        function evaluate() {
            var url = normalize(input.value);
            setMode(url ? 'url' : 'search');

            if (url) {
                showHint(url);
            } else {
                hint.hidden = true;
                hint.setAttribute('data-open', '0');
            }

            return url;
        }

        function doSave(url) {
            if (!url) {
                url = evaluate();
            }

            if (!url) {
                return;
            }

            if (!loggedIn) {
                var modal = document.getElementById('authModal');
                var trigger = document.getElementById('authTrigger');

                if (modal) {
                    modal.setAttribute('data-open-tab', 'login');
                }

                if (trigger) {
                    trigger.click();
                }

                return;
            }

            // 交给快捷收藏弹窗完成抓取 + 收藏，保持单一逻辑出口。
            // 注意：不能走 quickAddTrigger.click()——那个按钮在 <details> 里，
            // 点击会先收起菜单，弹窗刚 showModal 就被折叠的容器带走了。
            var api = window.XYQuickAdd;

            if (api && typeof api.open === 'function') {
                api.open(url, { autoStart: true });
                return;
            }

            var dlg = document.getElementById('quickAddDialog');
            var trigger = document.getElementById('quickAddTrigger');

            if (trigger) {
                trigger.click();
            }

            var field = document.getElementById('quickAddUrl');
            var submit = document.getElementById('quickAddSubmit');

            if (field) {
                field.value = url;
            }

            if (dlg) {
                dlg.setAttribute('data-autostart', '1');
            }

            if (submit) {
                setTimeout(function () {
                    submit.click();
                }, 120);
            }
        }

        input.addEventListener('input', evaluate);
        input.addEventListener('paste', function () {
            setTimeout(evaluate, 0);
        });
        input.addEventListener('blur', function () {
            // 失焦后收起提示，但网址本身保留给按钮使用
            if (normalize(input.value)) {
                hint.setAttribute('data-open', '0');
            }
        });

        input.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter') {
                return;
            }

            var url = normalize(input.value);

            if (!url) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            doSave(url);
        }, true);

        saveBtn.addEventListener('click', function () {
            doSave(evaluate());
        });

        if (hintAction) {
            hintAction.addEventListener('click', function () {
                doSave(state.url || evaluate());
            });
        }

        setMode('search');
    })();

    /* ------------------------------------------------------------------
       搜索引擎管理模态框（移至 initCardV260 外部，使 openSeModal 可被 renderEngineMenu 访问）
       ------------------------------------------------------------------ */

    var seModal = document.getElementById('seModal');
    var seList = document.getElementById('seList');
    var seAddName = document.getElementById('seAddName');
    var seAddUrl = document.getElementById('seAddUrl');
    var seAddIcon = document.getElementById('seAddIcon');
    var seAddBtn = document.getElementById('seAddBtn');
    var userEnginesCache = [];

    function openSeModal() {
        if (!seModal) return;
        seModal.hidden = false;
        document.body.style.overflow = 'hidden';
        loadSeList();
    }

    function closeSeModal() {
        if (!seModal) return;
        seModal.hidden = true;
        document.body.style.overflow = '';
    }

    function postSeForm(action, data) {
        var fd = new FormData();
        fd.append('action', action);
        Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
        return fetch('api/user_search_engines.php', {
            method: 'POST',
            credentials: 'same-origin',
            body: fd,
            headers: { 'Accept': 'application/json' }
        }).then(function (r) { return r.json(); });
    }

    function loadSeList() {
        fetch('api/user_search_engines.php', {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.ok) return;
                // 保留所有引擎（全局默认 + 用户自定义），跳过站内搜索
                userEnginesCache = data.engines.filter(function (e) { return e.type !== 'site'; });
                renderSeList();
            })
            .catch(function () { renderSeList(); });
    }

    function renderSeList() {
        if (!seList) return;
        seList.innerHTML = '';

        if (!userEnginesCache.length) {
            var empty = document.createElement('li');
            empty.className = 'se-empty';
            empty.textContent = '暂无搜索引擎。';
            seList.appendChild(empty);
            return;
        }

        userEnginesCache.forEach(function (e, idx) {
            var li = document.createElement('li');
            li.className = 'se-item';
            li.dataset.id = e.id;
            li.dataset.type = e.type; // global 或 user

            var icon = document.createElement('span');
            icon.className = 'se-item-icon';
            icon.textContent = e.icon || '🔍';

            var info = document.createElement('div');
            info.className = 'se-item-info';
            var nameEl = document.createElement('strong');
            nameEl.textContent = e.name;
            if (e.type === 'global') {
                var tag = document.createElement('span');
                tag.className = 'se-item-global-tag';
                tag.textContent = '默认';
                nameEl.appendChild(tag);
            }
            var urlEl = document.createElement('small');
            urlEl.textContent = e.url_template;
            info.appendChild(nameEl);
            info.appendChild(document.createElement('br'));
            info.appendChild(urlEl);

            var actions = document.createElement('div');
            actions.className = 'se-item-actions';

            // 上移按钮
            var upBtn = document.createElement('button');
            upBtn.type = 'button';
            upBtn.className = 'se-btn se-btn-sm';
            upBtn.textContent = '↑';
            upBtn.title = '上移';
            upBtn.disabled = idx === 0;
            upBtn.addEventListener('click', function () { moveSeItem(idx, -1); });

            // 下移按钮
            var downBtn = document.createElement('button');
            downBtn.type = 'button';
            downBtn.className = 'se-btn se-btn-sm';
            downBtn.textContent = '↓';
            downBtn.title = '下移';
            downBtn.disabled = idx === userEnginesCache.length - 1;
            downBtn.addEventListener('click', function () { moveSeItem(idx, 1); });

            // 编辑按钮
            var editBtn = document.createElement('button');
            editBtn.type = 'button';
            editBtn.className = 'se-btn se-btn-sm';
            editBtn.textContent = '编辑';
            editBtn.addEventListener('click', function () { editSeItem(e); });

            // 删除按钮
            var delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'se-btn se-btn-sm se-btn-danger';
            delBtn.textContent = '删除';
            delBtn.addEventListener('click', function () { deleteSeItem(e); });

            actions.appendChild(upBtn);
            actions.appendChild(downBtn);
            actions.appendChild(editBtn);
            actions.appendChild(delBtn);

            li.appendChild(icon);
            li.appendChild(info);
            li.appendChild(actions);
            seList.appendChild(li);
        });
    }

    function editSeItem(e) {
        // 移除已有的编辑表单
        var existing = document.querySelector('.se-edit-form');
        if (existing) existing.remove();

        var li = seList.querySelector('[data-id="' + e.id + '"]');
        if (!li) return;

        var form = document.createElement('li');
        form.className = 'se-edit-form';

        var nameInput = document.createElement('input');
        nameInput.type = 'text';
        nameInput.placeholder = '名称';
        nameInput.value = e.name || '';
        nameInput.maxLength = 50;

        var urlInput = document.createElement('input');
        urlInput.type = 'text';
        urlInput.placeholder = 'URL模板，含 {q}';
        urlInput.value = e.url_template || '';

        var iconInput = document.createElement('input');
        iconInput.type = 'text';
        iconInput.placeholder = '图标 emoji 或 URL';
        iconInput.value = e.icon || '';

        var saveBtn = document.createElement('button');
        saveBtn.type = 'button';
        saveBtn.className = 'se-btn';
        saveBtn.textContent = '保存';

        var cancelBtn = document.createElement('button');
        cancelBtn.type = 'button';
        cancelBtn.className = 'se-btn';
        cancelBtn.textContent = '取消';

        form.appendChild(nameInput);
        form.appendChild(urlInput);
        form.appendChild(iconInput);
        form.appendChild(saveBtn);
        form.appendChild(cancelBtn);

        li.parentNode.insertBefore(form, li.nextSibling);
        nameInput.focus();

        function closeForm() { form.remove(); }

        cancelBtn.addEventListener('click', closeForm);

        saveBtn.addEventListener('click', function () {
            var name = nameInput.value.trim();
            var url = urlInput.value.trim();
            var icon = iconInput.value.trim();

            if (!name) { alert('请输入名称'); return; }
            if (!url || !/^https?:\/\//i.test(url) || (url.indexOf('{q}') === -1 && url.indexOf('{query}') === -1)) {
                alert('URL 必须以 http(s):// 开头且包含 {q} 占位符');
                return;
            }

            var params = { name: name, url_template: url, icon: icon };
            var action;

            if (e.type === 'global') {
                // 编辑全局默认 → 创建用户覆盖记录
                action = 'edit_global';
                params.global_id = e.global_id || e.ref_id;
            } else {
                // 编辑用户自定义
                action = 'update';
                params.id = e.ref_id || e.id.replace('user_', '');
            }

            postSeForm(action, params)
                .then(function (data) {
                    if (data.ok) {
                        closeForm();
                        loadSeList();
                        loadSearchEngines(true);
                    } else {
                        alert(data.error || '保存失败');
                    }
                });
        });
    }

    function moveSeItem(idx, dir) {
        var newIdx = idx + dir;
        if (newIdx < 0 || newIdx >= userEnginesCache.length) return;
        var tmp = userEnginesCache[idx];
        userEnginesCache[idx] = userEnginesCache[newIdx];
        userEnginesCache[newIdx] = tmp;
        saveSeSort();
    }

    function saveSeSort() {
        // 发送所有引擎的 type:id 格式
        var ids = userEnginesCache.map(function (e) {
            var type = e.type; // global 或 user
            var id = e.type === 'global' ? (e.global_id || e.ref_id) : (e.ref_id || e.id.replace('user_', ''));
            return type + ':' + id;
        });
        postSeForm('sort', { ids: ids.join(',') })
            .then(function (data) {
                if (data.ok) {
                    renderSeList();
                    loadSearchEngines(true);
                } else {
                    alert(data.error || '排序失败');
                    loadSeList(); // 重新加载恢复正确顺序
                }
            });
    }

    function deleteSeItem(e) {
        var msg = e.type === 'global'
            ? '确定从我的列表中移除该默认搜索引擎？（不影响其他用户，可在后台重新启用）'
            : '确定删除此搜索引擎？';
        if (!confirm(msg)) return;

        var params = {};
        if (e.type === 'global') {
            params.global_id = e.global_id || e.ref_id;
        } else {
            params.id = e.ref_id || e.id.replace('user_', '');
        }

        postSeForm('delete', params)
            .then(function (data) {
                if (data.ok) {
                    loadSeList();
                    loadSearchEngines(true);
                } else {
                    alert(data.error || '删除失败');
                }
            });
    }

    if (seAddBtn) {
        seAddBtn.addEventListener('click', function () {
            var name = seAddName.value.trim();
            var url = seAddUrl.value.trim();
            var icon = seAddIcon.value.trim();

            if (!name) { alert('请输入名称'); return; }
            if (!url || !/^https?:\/\//i.test(url) || (url.indexOf('{q}') === -1 && url.indexOf('{query}') === -1)) {
                alert('URL 必须以 http(s):// 开头且包含 {q} 占位符');
                return;
            }

            postSeForm('add', { name: name, url_template: url, icon: icon })
                .then(function (data) {
                    if (data.ok) {
                        seAddName.value = '';
                        seAddUrl.value = '';
                        seAddIcon.value = '';
                        loadSeList();
                        loadSearchEngines(true);
                    } else {
                        alert(data.error || '添加失败');
                    }
                });
        });
    }

    if (seModal) {
        seModal.querySelectorAll('[data-se-close]').forEach(function (el) {
            el.addEventListener('click', closeSeModal);
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !seModal.hidden) closeSeModal();
        });
    }

    /* ----------------------------------------------------------------------
       复制成功反馈（铁律 10）：图标即时换成对勾并微弹，2.5s 后淡出恢复原样
       具名函数声明会被提升，卡片操作与二维码弹窗两处都能直接调用
       ---------------------------------------------------------------------- */

    var COPY_CHECK_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" '
        + 'stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        + '<path d="M20 6 9 17l-5-5"></path></svg>';

    function flashCopied(trigger) {
        if (!trigger) {
            return;
        }

        var HOLD = 2500;
        var FADE = 300;

        // 首次点击时记住原图标与无障碍标签，供恢复使用
        if (typeof trigger.__copyOriginal !== 'string') {
            trigger.__copyOriginal = trigger.innerHTML;
            trigger.__copyLabel = trigger.getAttribute('aria-label') || '复制链接';
        }

        if (trigger.__copyTimer) {
            window.clearTimeout(trigger.__copyTimer);
            window.clearTimeout(trigger.__copyFadeTimer);
        }

        trigger.classList.remove('is-fading');
        trigger.classList.add('is-copied');
        trigger.setAttribute('aria-label', '已复制');
        trigger.innerHTML = COPY_CHECK_SVG;

        // 到点先淡出，再换回原图标，避免对勾「啪」地变回复制
        trigger.__copyTimer = window.setTimeout(function () {
            trigger.classList.add('is-fading');

            trigger.__copyFadeTimer = window.setTimeout(function () {
                trigger.classList.remove('is-copied', 'is-fading');
                trigger.innerHTML = trigger.__copyOriginal;
                trigger.setAttribute('aria-label', trigger.__copyLabel);
                trigger.__copyTimer = null;
            }, FADE);
        }, HOLD - FADE);
    }

    /* ----------------------------------------------------------------------
       流式打字（铁律 4）：品牌名首次进站时逐字从 blur(6px) 晕开
       单字 90ms 去模糊由 CSS 关键帧控制，相邻字错开 30ms
       ---------------------------------------------------------------------- */

    function streamText(el) {
        if (!el || el.getAttribute('data-streamed') === '1') {
            return;
        }

        var text = (el.textContent || '').trim();

        // 太短没效果，太长会拖慢首屏感知
        if (text.length < 2 || text.length > 16) {
            return;
        }

        if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        el.setAttribute('data-streamed', '1');

        var frag = document.createDocumentFragment();

        for (var i = 0; i < text.length; i++) {
            var span = document.createElement('span');
            span.className = 'stream-char';
            span.textContent = text.charAt(i);
            span.style.animationDelay = (i * 30) + 'ms';
            span.setAttribute('aria-hidden', 'true');
            frag.appendChild(span);
        }

        el.textContent = '';
        el.appendChild(frag);

        // 动画放完还原为纯文本，避免逐字节点影响朗读、复制与文本选中
        window.setTimeout(function () {
            el.textContent = text;
        }, text.length * 30 + 470);
    }

    var brandTitle = document.querySelector('.brand-title');
    var alreadyStreamed = false;

    try {
        alreadyStreamed = window.sessionStorage.getItem('xy-streamed') === '1';
    } catch (err) {
        alreadyStreamed = false;
    }

    if (brandTitle && !alreadyStreamed) {
        streamText(brandTitle);

        try {
            window.sessionStorage.setItem('xy-streamed', '1');
        } catch (err) {
            /* 隐私模式下无法写入，忽略即可，最多重复播放一次 */
        }
    }
})();

/* ==========================================================================
   v2.18.17 · 提交3 P2-6：描述语义截断
   在单行 -webkit-line-clamp:1 之前，把超出宽度的描述按空格 / 中英文标点
   回退最多 4 个字符再补省略号，避免「…个…」半词尾。
   只改 .site-desc 的可见文本，不动 data-description（编辑 / 搜索依赖原值）。
   v2.18.22 · 问题12：.site-name 纳入同一套语义截断（data-name-full 存全文），
   省略号前剥离尾部标点与多余空格，不再出现「NAS ，…」式孤立标点。
   搜索 / 别名等依赖全文处一律读 data-name-full（见取别名逻辑）。
   ========================================================================== */
(function initSmartEllipsis() {
    var d = document;
    var BREAK = /[\s,，.。;；:：!！?？、)）\]】}》]/;
    var probe = null, pctx = null;

    function widthOf(text, font) {
        if (!probe) { probe = d.createElement('canvas'); pctx = probe.getContext('2d'); }
        pctx.font = font;
        return pctx.measureText(text).width;
    }

    function applyOne(el, attr) {
        var full = el.getAttribute(attr);
        if (full === null) {
            full = el.textContent || '';
            el.setAttribute(attr, full);
        }
        // 每次从原文重算，避免 resize/重复执行导致逐级截断
        el.textContent = full;
        var cs = window.getComputedStyle(el);
        var font = cs.fontWeight + ' ' + cs.fontSize + ' ' + cs.fontFamily;
        var avail = el.clientWidth;
        if (!avail || widthOf(full, font) <= avail) return;

        var ell = '…';
        var limit = avail - widthOf(ell, font) - 1;
        var cut = full.length;
        for (var i = 1; i <= full.length; i++) {
            if (widthOf(full.slice(0, i), font) > limit) { cut = i - 1; break; }
        }
        if (cut < 1) cut = 1;
        // 回退最多 4 个字符找断点
        var floor = Math.max(0, cut - 4);
        var bp = -1;
        for (var j = cut - 1; j >= floor; j--) {
            if (BREAK.test(full.charAt(j))) { bp = j + 1; break; }
        }
        if (bp > 0) cut = bp;
        var out = full.slice(0, cut).replace(/[\s,，.。;；:：、]+$/, '');
        el.textContent = (out || full.slice(0, cut)) + ell;
    }

    function run() {
        var nodes = d.querySelectorAll('.site-desc');
        for (var i = 0; i < nodes.length; i++) applyOne(nodes[i], 'data-desc-full');
        var names = d.querySelectorAll('.site-name');
        for (var k = 0; k < names.length; k++) applyOne(names[k], 'data-name-full');
    }

    function onReady() { setTimeout(run, 60); }
    if (d.readyState === 'complete' || d.readyState === 'interactive') onReady();
    else d.addEventListener('DOMContentLoaded', onReady, { once: true });

    var t = null;
    window.addEventListener('resize', function () {
        clearTimeout(t);
        t = setTimeout(run, 150);
    }, { passive: true });
})();
