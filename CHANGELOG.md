# Changelog

All notable changes to `refatbd/laravel-chatgpt-mirror` will be documented in this file.

## [2.3.2] - 2026-12-15

### Fixed

- **ChatGPT works again on shared hosting that refuses large request headers.** `openai-sentinel-*` can run to several kilobytes, and Apache, LiteSpeed and PHP-FPM reject a request header that long before any of this code runs, so those requests failed without reaching the upstream at all. A sentinel header over 3500 characters is now carried inside the JSON body as `_unigpt_headers` and put back as a real header by the proxy before the request leaves the server. Only `openai-sentinel-*` and `x-openai-*` names are restored, and the field is removed from the body first.
- **Telemetry that goes nowhere no longer costs a round trip.** `/ces/noop` and `/cdn-cgi/rum` are answered without being sent anywhere.

## [2.3.1] - 2026-12-11

### Fixed

- Dynamically aligned `sec-ch-ua`, `sec-ch-ua-mobile`, and `sec-ch-ua-platform` client-hint headers with the configured `User-Agent` (supporting Chrome, Edge, and non-Chromium browsers across Windows, macOS, Linux, Android, and iOS) and normalized `sec-fetch-site: cross-site` to `none` in `BrowserProxyController`.
- Omitted the `Origin` header on `GET` and `HEAD` browser proxy requests so direct navigation to `/c/{id}` does not trigger upstream Cloudflare `403` challenges.
- Added automatic `Set-Cookie` merge retry and clean-cookie fallback retry when an upstream non-asset `GET` request returns `HTTP 403`.

## [2.3.0] - 2026-12-10

### Added

- Added an Apache virtual-host include for ChatGPT's ticketed user WebSocket with TLS certificate verification. Live Voice on Apache runs without Caddy or Python.
- Documented cPanel Apache setup, including the virtual-host change that the hosting provider must apply.

### Fixed

- Returned an immediate response on unsupported dictation socket upgrades so the web client can fall back to the HTTP transcription upload.

### Verified

- Tested chat, virtual-microphone dictation, and WebRTC audio in both directions on local Apache.

## [2.2.10] - 2026-12-10

### Added

- Added an opt-in Caddy relay for ChatGPT's ticketed user WebSocket. The relay forwards matching upgrades to `ws.chatgpt.com` and strips local cookies and authorization headers.

### Fixed

- Preserved dictation uploads and Live Voice setup requests when PHP parses incoming multipart bodies before Laravel receives them.
- Restored the final CRLF on parsed WebRTC offers so upstream accepts the Live Voice handshake.
- Let Laravel's explicit routes, including `/up`, take precedence over the browser proxy catch-all.
- Fixed default `gptgif` decoding for native artifacts by mapping glyphs directly to their hexadecimal values. Explicit cluster maps still work.

### Verified

- Tested browser dictation and two-way Live Voice locally. A virtual microphone sent a test phrase, and ChatGPT returned audio with the expected transcript.

## [2.2.9] - 2026-12-06

### Fixed
- **MariaDB `mirror_tokens.meta` JSON Constraint Compatibility (`4025 CONSTRAINT failed` / `502`):**
  - Updated `MirrorToken::setMetaAttribute()` to wrap AES-256 encrypted `meta` payloads inside a valid JSON object (`{"enc":"..."}`) so existing MariaDB/MySQL `json` columns with `CHECK (json_valid(meta))` constraints accept encrypted metadata without throwing `SQLSTATE[23000]`.
  - Updated `MirrorToken::getMetaAttribute()` to remain backwards-compatible with both JSON-wrapped `{"enc":"..."}` values, legacy raw `Crypt::encryptString()` strings, and plain JSON arrays.
  - Updated `2026_11_10_000001_create_mirror_tokens_table.php` to use `longText('meta')->nullable()` for fresh installations.

## [2.2.7] - 2026-12-05

### Added
- **Expanded Interactive Help & Configuration Portal (`/mirror/help`):**
  - Added dedicated sections for request/proxy architecture (`#architecture`), Native Mirror API endpoints & binary codecs (`#native-api-codecs`), and `Mirror` SaaS integration hooks + `Mirror::chat()` examples (`#saas-hooks`).
  - Added beginner-friendly step-by-step setup walkthroughs (`#setup-steps`) covering both `chatgpt.com/api/auth/session` (`token.txt`) and `Cookie-Editor` JSON export -> `/mirror/admin` or Artisan CLI import.
  - Added complete documentation for missing `config/mirror.php` / `.env` options (`MIRROR_ENABLED`, `MIRROR_*_ENABLED`, `MIRROR_ALLOWED_HOSTS`, `MIRROR_BROWSER_PROXY_CDN_ASSETS`, `MIRROR_ASSET_SECRET`, `MIRROR_USER_AGENT`, timeout, pool, cache, Redis, prefix, and logging keys).
- **Test Coverage:** Added feature and unit tests for `/mirror/help` TOC anchor resolution and section coverage (`HelpPageTest`), browser telemetry interception (`BrowserPatchManagerTest`), 0-byte `public/favicon.ico` cleanup (`ArtisanCommandsTest`), and `/cdn/v2/*` + `/favicon.ico` pre-DB fast-path caching (`V22SaaSHooksTest`).

### Fixed
- **Help Sidebar Navigation (`/mirror/help`):** Fixed broken left sidebar TOC anchor links (`#where-is-what`, `#features`, `#setup-steps`, `#settings-reference`, `#runtime-vs-env`, `#deployment`, `#sdk-examples`, `#artisan-cli`, `#troubleshooting`) by adding matching `id` attributes on all sections, `scroll-margin-top: 78px` for the sticky navbar, responsive `.table-wrap` scroll wrappers, inline heading/badge alignment (`.section-card h2`, `.feature-box h3`), and JavaScript `IntersectionObserver` / `hashchange` active-link highlighting (including automatic search filter reset on hidden TOC clicks).
- **Pre-DB Asset Caching & Browser Telemetry Noise:**
  - Extended pre-DB static asset fast-path caching in `BrowserProxyController` across standalone `/cdn/*`, `/cdn/v2/*`, and `/favicon.ico` routes with shared helpers (`buildStaticAssetCacheKey()`, `serveCachedStaticAsset()`), `Vary: Host`, and guards against caching empty or HTML error responses.
  - Short-circuited client telemetry noise (`/ces/*` and `/v1/sdk_exception` -> `204`, `/v1/initialize` -> `200 {"has_updates": false}`) across `routes/api.php`, `BrowserProxyController`, and `BrowserPatchManager` (covering `bzr.openai.com`, `statsigapi.net`, `featuregates.org`, `prodregistryv2.org`, `browser-intake-datadoghq.com`, and `ab.chatgpt.com`), and returned `426` on unsupported HTTP `Upgrade: websocket` endpoints.
  - Updated `php artisan mirror:install` (`InstallCommand`) to clean up Laravel's 0-byte `public/favicon.ico` stub automatically while preserving non-empty custom icons.
- **Artisan Help Docs Command Fix:** Corrected `mirror:token:import-token` references to the real signature `php artisan mirror:import-token`.
- **Repeated Test Determinism:** Cleared `storage_path('framework/mirror-assets')` in `V22SaaSHooksTest` so repeated PHPUnit runs do not collide with cached `/favicon.ico` disk artifacts.

## [2.2.6] - 2026-11-25

### Fixed
- Preserve conversation message order when a follow-up arrives in the same database timestamp second as the previous reply.

## [2.2.5] - 2026-11-25

### Added
- Added a live-reply stream writer hook for host applications that run chat replies in background workers.
- Added a shared server-side cache for eligible fingerprinted CDN scripts and stylesheets. URL rewriting still runs for each proxy origin.
- Made the per-token concurrency ceiling optional through `mirror.pool.enforce_token_concurrency`, which defaults to enabled.

### Fixed
- Kept browser route modules on the proxy origin, handled module retry requests, and prevented CDN error responses from being cached.
- Returned a retry response for busy workspaces and exposed a request marker when the local token pool rejected a request before it reached upstream.
- Kept local session, remember-me, and CSRF cookies out of upstream browser requests and supplied a non-secret browser session placeholder.
- Distinguished explicit token rejection from other refresh failures and corrected the refresh command's success reporting.

## [2.2.1] - 2026-11-13

### Added
- **Complete ChatGPT Web UI Route & Endpoint Coverage:**
  - `BackendApiController::publicApiProxy()` — Proxies `/public-api/*` discovery endpoints for Explore GPTs / Gizmo catalog feeds.
  - `BackendApiController::apiProxy()` — Proxies upstream `/api/*` endpoints (including `/api/library/files/{id}/content` for library thumbnails and modal previews).
  - `BackendApiController::codexProxy()` — Explicit dedicated proxy handler for `/__codex-api/*`.
- **Automatic Reverse Proxy Redirect & Path Rewriting:**
  - Upstream 301/302/307/308 redirect `Location` header host rewriting from `https://chatgpt.com` to the current local proxy host origin.
  - Transparent rewrite of `/api/library/files/{id}/thumbnail` and `/libfile` directly to `/content` to eliminate intermediate 404s before client fallback.
  - Static route prefix preservation for `/images/*`, `/assets/*`, `/fonts/*`, and `/_next/*` in `BrowserProxyController`.
  - Added `/public-api/` to the early browser client `fetch` interception in `BrowserPatchManager`.

## [2.2.0] - 2026-11-12

### Added
- **Multi-Tenant SaaS Web UI & Backend Proxy Hooks on `Mirror`:**
  - `Mirror::shouldProxyRequestUsing()` — Dynamic host/path proxy guard compatible with compiled `route:cache`.
  - `Mirror::resolveWebContextUsing()` — Per-request token pool / remote mirror node relay resolution (`upstream_url`, `upstream_headers`, `http_proxy`, `base_path`, scoped `release`).
  - `Mirror::customizeBrowserSessionUsing()` — Identity masking for `/api/auth/session` on shared ChatGPT accounts.
  - `Mirror::interceptBackendRequestUsing()` — Pre-flight quota gate and sensitive ChatGPT settings/billing path blocker.
  - `Mirror::observeBackendStreamUsing()` — Real-time incremental SSE line inspector accurately detecting assistant/tool `image_gen`/`dalle` outputs (`image_asset_pointer`) while ignoring user upload echoes.
  - `Mirror::filterBackendResponseUsing()` — Non-streaming response filtering (e.g. strict vs shared conversation sidebar isolation).
  - `Mirror::injectBrowserHtmlUsing()` & `Mirror::filterBrowserResponseHeadersUsing()` — Clean HTML widget injection and header customization.
- **Browser & Relay Enhancements:**
  - `ResolvesWebProxyContext` shared controller trait across `BrowserProxyController` and `BackendApiController`.
  - Upstream remote-mirror origin rewriting in `UrlRewriter` and duplicate early-patch stripping + `history.pushState`/`replaceState` subpath handling in `BrowserPatchManager`.
  - Optional Guzzle `Client` dependency injection on `BrowserProxyController` and `BackendApiController`.

## [2.1.0] - 2026-11-11

### Added
- **SaaS Integration & Multi-Tenant Extensibility:**
  - Feature flags in `config/mirror.php` (`features.web_proxy`, `features.root_aliases`, `features.openai_api`, `features.mirror_api`, `features.backend_proxy`, `features.admin`, `features.playground`, `features.help`, `features.docs`) and master `MIRROR_ENABLED` switch so host SaaS apps keep `/`, `/admin`, `/about`, and `/help` collision-free.
  - Configurable route domain (`routes.domain`) and middleware stacks (`routes.api_middleware`, `routes.web_middleware`, `routes.admin_middleware`) plus middleware aliases `mirror.runtime`, `mirror.api_key`, `mirror.control`, and `mirror.admin`.
  - Programmatic SaaS hooks on `Mirror`: `Mirror::authenticateApiKeyUsing()`, `Mirror::authorizeAdminUsing()`, `Mirror::ignoreMigrations()`, and `Mirror::ignoreRoutes()`.
  - Metering & billing Laravel events: `MirrorCompletionCompleted` and `MirrorCompletionFailed`.
  - Publishable `mirror-migrations` tag and configurable table names under `config('mirror.storage.*')`.
- **Full Light-Mode Web Portal:**
  - Unified crisp Light Mode across Admin Dashboard (`/mirror/admin`), searchable Help & About portal (`/mirror/help`), and local Swagger UI API Docs (`/mirror/api-docs`).
- **Universal Web Server & Dynamic Runtime Control:**
  - Apache/Webuzo, Nginx, LiteSpeed/OpenLiteSpeed, Caddy, FrankenPHP, and Laravel Octane support via `php artisan mirror:server`.
  - Dynamic live Redis (`auto | enabled | disabled`, `phpredis` / `predis`) and database-backed runtime overrides without editing `.env`.

### Fixed
- Scoped catch-all `/{path}` proxy inside `browser_prefix` so non-root browser prefixes never hijack host application routes.
- Fixed MySQL 8 / MariaDB strict-mode migration compatibility on `mirror_messages.content` (`longText()->nullable()`).
- Fixed `Mirror` Facade container alias (`laravel-chatgpt-mirror`) and `Mirror::chat()` parameter ordering.
