/* 轩宇-导航 PWA Service Worker
 * 策略：页面导航网络优先（离线回退）；静态资源 stale-while-revalidate。
 *   - 静态资源命中缓存：先返回缓存副本（秒开），同时后台回源更新缓存，供下次使用；
 *     离线回源失败也不影响已返回的缓存副本，避免手机端被旧缓存卡住跑旧脚本。
 * 版本号更新时会清理旧缓存。
 * 发版时必须把 CACHE 里的版本串与 VERSION / config/version.php 同步（v2.18.4 修订）。
 */
var CACHE = 'xy-nav-pwa-v2.19.11';
var OFFLINE_URL = 'offline.html';

self.addEventListener('install', function (e) {
    e.waitUntil(
        caches.open(CACHE).then(function (cache) {
            return cache.addAll([OFFLINE_URL, 'assets/img/logo.svg']);
        }).then(function () { return self.skipWaiting(); })
    );
});

self.addEventListener('activate', function (e) {
    e.waitUntil(
        caches.keys().then(function (keys) {
            return Promise.all(keys.filter(function (k) { return k !== CACHE; })
                .map(function (k) { return caches.delete(k); }));
        }).then(function () { return self.clients.claim(); })
    );
});

self.addEventListener('fetch', function (e) {
    var req = e.request;
    if (req.method !== 'GET') return;

    var url = new URL(req.url);
    if (url.origin !== self.location.origin) return;
    // 后台与接口永不缓存
    if (/\/(admin\/|api\/|logout\.php|cron\/)/.test(url.pathname)) return;

    // 页面导航：网络优先，失败回退离线页
    if (req.mode === 'navigate' || (req.headers.get('accept') || '').includes('text/html')) {
        e.respondWith(
            fetch(req).then(function (res) {
                var copy = res.clone();
                caches.open(CACHE).then(function (c) { c.put(req, copy); });
                return res;
            }).catch(function () {
                return caches.match(req).then(function (hit) {
                    return hit || caches.match(OFFLINE_URL);
                });
            })
        );
        return;
    }

    // 静态资源：stale-while-revalidate
    // 命中缓存先返回副本（秒开），同时后台回源写入缓存供下次使用；
    // 回源失败（离线）时仍返回缓存副本，不阻塞首次展示。
    if (/\.(css|js|png|jpe?g|gif|webp|svg|ico|woff2?|ttf)$/i.test(url.pathname)) {
        e.respondWith(
            caches.match(req).then(function (hit) {
                // 后台回源：成功则克隆响应写缓存；失败静默忽略（离线保留缓存副本）
                function revalidate() {
                    return fetch(req).then(function (res) {
                        if (res.ok) {
                            var copy = res.clone();
                            return caches.open(CACHE).then(function (c) { return c.put(req, copy); });
                        }
                    }).catch(function () { /* 离线：忽略，继续用缓存副本 */ });
                }

                if (hit) {
                    // 命中缓存：先返回旧副本，回源在后台进行（waitUntil 保证不被提前终止）
                    e.waitUntil(revalidate());
                    return hit;
                }

                // 未命中缓存：单次回源，成功写缓存并返回；失败回退缓存副本
                return fetch(req).then(function (res) {
                    if (res.ok) {
                        var copy = res.clone();
                        e.waitUntil(caches.open(CACHE).then(function (c) { return c.put(req, copy); }));
                    }
                    return res;
                }).catch(function () {
                    return caches.match(req).then(function (fallback) {
                        return fallback || Response.error();
                    });
                });
            })
        );
    }
});
