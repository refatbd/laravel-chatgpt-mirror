<?php

declare(strict_types=1);

namespace Refatbd\LaravelChatGptMirror\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Refatbd\LaravelChatGptMirror\Services\DynamicConfigService;
use Refatbd\LaravelChatGptMirror\Services\MirrorCache;
use Refatbd\LaravelChatGptMirror\Services\SecurityService;
use Refatbd\LaravelChatGptMirror\Services\TokenPoolManager;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders the dynamic, searchable Help, About, Features, and Configuration Guide
 * at `/mirror/help` (or custom `MIRROR_HELP_PREFIX`) with live environment awareness
 * and zero secret disclosure.
 */
class HelpController extends Controller
{
    public function __construct(
        protected TokenPoolManager $pool,
        protected SecurityService $security,
        protected ?MirrorCache $cache = null,
        protected ?DynamicConfigService $dynamicConfig = null
    ) {
        $this->cache ??= app()->bound(MirrorCache::class) ? app(MirrorCache::class) : new MirrorCache();
        $this->dynamicConfig ??= app()->bound(DynamicConfigService::class) ? app(DynamicConfigService::class) : new DynamicConfigService();
    }

    protected function cache(): MirrorCache
    {
        return $this->cache ??= app()->bound(MirrorCache::class) ? app(MirrorCache::class) : new MirrorCache();
    }

    protected function dynamicConfig(): DynamicConfigService
    {
        return $this->dynamicConfig ??= app()->bound(DynamicConfigService::class)
            ? app(DynamicConfigService::class)
            : new DynamicConfigService();
    }

    public function index(Request $request): Response
    {
        $this->dynamicConfig()->ensureApplied();

        $originUrl = $this->security->resolveOrigin($request);
        $basePath = $this->security->resolveBasePath($request);
        $baseUrl = $this->security->resolveBaseUrl($request);
        $paths = $this->resolvePaths($basePath);

        $stats = $this->pool->getPoolStats();
        $cacheDiag = $this->cache()->diagnostics();
        $dynState = $this->dynamicConfig()->publicState();
        $authEnabled = $this->security->configuredApiKeys() !== [];

        $serverSoftware = (string) ($request->server('SERVER_SOFTWARE') ?: ($_SERVER['SERVER_SOFTWARE'] ?? PHP_SAPI));
        $httpsDetected = $this->security->isSecureRequest($request);
        $powReady = in_array('sha3-512', hash_algos(), true);
        $gdReady = extension_loaded('gd');

        $html = $this->renderHtml([
            'originUrl' => $originUrl,
            'basePath' => $basePath,
            'baseUrl' => $baseUrl,
            'paths' => $paths,
            'stats' => $stats,
            'cacheDiag' => $cacheDiag,
            'dynState' => $dynState,
            'authEnabled' => $authEnabled,
            'serverSoftware' => $serverSoftware,
            'httpsDetected' => $httpsDetected,
            'powReady' => $powReady,
            'gdReady' => $gdReady,
        ]);

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function resolvePaths(string $basePath = ''): array
    {
        $sub = $basePath !== '' ? '/' . trim($basePath, '/') : '';
        $clean = static fn (string $val, string $fallback): string => '/' . (trim($val, '/') !== '' ? trim($val, '/') : $fallback);

        $docsRaw = trim((string) config('mirror.routes.docs_prefix', 'mirror'), '/');
        $docsBase = $docsRaw !== '' ? '/' . $docsRaw : '';

        return [
            'openai' => $sub . $clean((string) config('mirror.routes.openai_prefix', 'v1'), 'v1'),
            'backend' => $sub . $clean((string) config('mirror.routes.backend_prefix', 'backend-api'), 'backend-api'),
            'admin' => $sub . $clean((string) config('mirror.routes.admin_prefix', 'mirror/admin'), 'mirror/admin'),
            'playground' => $sub . $clean((string) config('mirror.routes.playground_prefix', 'mirror/playground'), 'mirror/playground'),
            'help' => $sub . $clean((string) config('mirror.routes.help_prefix', 'mirror/help'), 'mirror/help'),
            'assets' => $sub . $clean((string) config('mirror.routes.assets_prefix', 'mirror/assets'), 'mirror/assets'),
            'api_docs' => $sub . $docsBase . '/api-docs',
            'openapi' => $sub . $docsBase . '/openapi',
            'health' => $sub . '/api/health',
            'diagnostics' => $sub . '/api/diagnostics',
            'runtime_settings' => $sub . '/api/settings/runtime',
        ];
    }

    /**
     * @param array<string, mixed> $ctx
     */
    protected function renderHtml(array $ctx): string
    {
        $originUrl = (string) $ctx['originUrl'];
        $baseUrl = (string) $ctx['baseUrl'];
        /** @var array<string, string> $paths */
        $paths = $ctx['paths'];
        /** @var array<string, mixed> $stats */
        $stats = $ctx['stats'];
        /** @var array<string, mixed> $cacheDiag */
        $cacheDiag = $ctx['cacheDiag'];
        /** @var array<string, mixed> $dynState */
        $dynState = $ctx['dynState'];

        $safeHomeUrl = e($baseUrl . '/');
        $safePlaygroundUrl = e($originUrl . $paths['playground']);
        $safeDocsUrl = e($originUrl . $paths['api_docs']);
        $safeOpenApiUrl = e($originUrl . $paths['openapi']);
        $safeAdminUrl = e($originUrl . $paths['admin']);
        $safeHelpUrl = e($originUrl . $paths['help']);
        $safeOpenAiBase = e($originUrl . $paths['openai']);
        $safeBaseUrl = e($baseUrl);

        $activeTokens = (int) ($stats['active_tokens'] ?? 0);
        $totalTokens = (int) ($stats['total_tokens'] ?? 0);
        $cooldownTokens = (int) ($stats['cooldown_tokens'] ?? 0);
        $redisActive = (bool) ($cacheDiag['redis_active'] ?? false);
        $redisMode = (string) ($dynState['redis']['enabled'] ?? 'auto');
        $cacheDriver = (string) ($cacheDiag['driver'] ?? 'fallback');
        $serverPlatform = (string) ($dynState['server']['platform'] ?? 'auto');
        $poolStrategy = (string) ($dynState['pool']['strategy'] ?? 'least_busy');
        $readTimeout = (int) ($dynState['http']['read_timeout'] ?? 120);
        $streamTimeout = (int) ($dynState['server']['stream_max_execution_time'] ?? 300);
        $corsEnabled = (bool) ($dynState['cors']['enabled'] ?? true);
        $corsOrigins = (string) ($dynState['cors']['allowed_origins'] ?? '*');
        $rlEnabled = (bool) ($dynState['rate_limit']['enabled'] ?? false);
        $rlMax = (int) ($dynState['rate_limit']['max_attempts'] ?? 180);
        $rlDecay = (int) ($dynState['rate_limit']['decay_seconds'] ?? 60);

        $safeOriginBadge = e($baseUrl);
        $safeServerInfo = e(PHP_VERSION . ' / ' . PHP_SAPI . ' (' . $serverPlatform . ')');
        $safeCacheBadge = $redisActive
            ? e('Redis Active (' . ($cacheDiag['redis_ping'] ?? 'PONG') . ')')
            : e('Fallback (' . $cacheDriver . ', mode: ' . $redisMode . ')');
        $safeAuthMode = $ctx['authEnabled'] ? 'Bearer Key / Control Cookie Required' : 'Open (Set MIRROR_API_KEY for Public Servers)';
        $safeHttpsBadge = $ctx['httpsDetected'] ? 'HTTPS Active' : 'HTTP / Behind TLS Proxy';
        $safePowBadge = $ctx['powReady'] ? 'SHA3-512 Ready' : 'Unavailable';
        $safeGdBadge = $ctx['gdReady'] ? 'GD Loaded (Codecs Ready)' : 'Missing GD Extension';

        $parsedHost = (string) (parse_url($originUrl, PHP_URL_HOST) ?: 'YOUR_DOMAIN.COM');
        $safeCliDomain = e($parsedHost);

        $safeOpenAiPath = e($paths['openai']);
        $safeAdminPath = e($paths['admin']);
        $safePlaygroundPath = e($paths['playground']);
        $safeHelpPath = e($paths['help']);
        $safeApiDocsPath = e($paths['api_docs']);
        $safeOpenApiPath = e($paths['openapi']);
        $safeHealthPath = e($paths['health']);
        $safeDiagnosticsPath = e($paths['diagnostics']);
        $safeRuntimePath = e($paths['runtime_settings']);
        $safeCorsOrigins = e($corsOrigins);
        $safeCorsBadge = e($corsEnabled ? "Enabled ({$corsOrigins})" : 'Disabled');
        $safeRlBadge = e($rlEnabled ? "Enabled ({$rlMax} req / {$rlDecay}s)" : "Disabled (Optional {$rlMax} / {$rlDecay}s)");

        $curlSample = e(<<<SH
curl -N "{$originUrl}{$paths['openai']}/chat/completions" \\
  -H "Authorization: Bearer YOUR_MIRROR_API_KEY" \\
  -H "Content-Type: application/json" \\
  -d '{
    "model": "gpt-4o",
    "stream": true,
    "messages": [
      {"role": "system", "content": "Reply concisely."},
      {"role": "user", "content": "Explain Laravel Mirror in 2 sentences."}
    ]
  }'
SH);

        $pythonSample = e(<<<PY
from openai import OpenAI

client = OpenAI(
    base_url="{$originUrl}{$paths['openai']}",
    api_key="YOUR_MIRROR_API_KEY",
)

resp = client.chat.completions.create(
    model="gpt-4o",  # or "g-..." Custom GPT / Project ID
    messages=[{"role": "user", "content": "Hello from Python SDK!"}],
    extra_body={"metadata": {"private": True}},
)
print(resp.choices[0].message.content)
print("Conversation ID:", resp.metadata["conversation_id"])
PY);

        $jsSample = e(<<<JS
import OpenAI from "openai";

const client = new OpenAI({
  baseURL: "{$originUrl}{$paths['openai']}",
  apiKey: "YOUR_MIRROR_API_KEY",
});

const stream = await client.chat.completions.create({
  model: "auto",
  stream: true,
  tools: [{
    type: "function",
    function: { name: "get_weather", parameters: { type: "object" } },
  }],
  messages: [{ role: "user", content: "What is the weather in Dhaka?" }],
});

for await (const chunk of stream) {
  process.stdout.write(chunk.choices?.[0]?.delta?.content ?? "");
}
JS);

        $envSample = e(<<<ENV
# Core Authentication, Upstream & Host Allowlist
MIRROR_ENABLED=true
MIRROR_API_KEY=replace-with-strong-secret-key
MIRROR_UPSTREAM=https://chatgpt.com
MIRROR_ALLOWED_HOSTS={$parsedHost}
MIRROR_ASSET_SECRET=replace-with-random-secret
MIRROR_VERIFY_SSL=true
MIRROR_HTTP_PROXY=

# Feature Switches (Disable web_proxy & root_aliases when embedding inside a SaaS)
MIRROR_OPENAI_API_ENABLED=true
MIRROR_NATIVE_API_ENABLED=true
MIRROR_BACKEND_PROXY_ENABLED=true
MIRROR_WEB_PROXY_ENABLED=true
MIRROR_ADMIN_ENABLED=true
MIRROR_PLAYGROUND_ENABLED=true
MIRROR_HELP_ENABLED=true
MIRROR_DOCS_ENABLED=true
MIRROR_ROOT_ALIASES=true
MIRROR_BROWSER_PROXY_CDN_ASSETS=false

# Dynamic Route Prefixes (Optional — Customize Anytime)
MIRROR_DOMAIN=
MIRROR_OPENAI_PREFIX=v1
MIRROR_BROWSER_PREFIX=
MIRROR_BACKEND_PREFIX=backend-api
MIRROR_ADMIN_PREFIX=mirror/admin
MIRROR_PLAYGROUND_PREFIX=mirror/playground
MIRROR_HELP_PREFIX=mirror/help
MIRROR_DOCS_PREFIX=mirror
MIRROR_ASSETS_PREFIX=mirror/assets

# Pool, Token Refresh & Timeouts
MIRROR_POOL_STRATEGY=least_busy
MIRROR_MAX_CONCURRENT_PER_TOKEN=5
MIRROR_COOLDOWN_SECONDS=60
MIRROR_REFRESH_BUFFER_SECONDS=300
MIRROR_REQUEST_TIMEOUT=120
MIRROR_READ_TIMEOUT=120
MIRROR_CONNECT_TIMEOUT=15
MIRROR_STREAM_MAX_EXECUTION_TIME=300
MIRROR_DISABLE_OUTPUT_COMPRESSION=true

# Universal Web Server & Proxy (Apache / Webuzo / Nginx / LiteSpeed / Caddy / FrankenPHP / Octane)
MIRROR_SERVER_PLATFORM=auto
MIRROR_TRUST_PROXIES=true
MIRROR_TRUSTED_PROXIES=*
MIRROR_FORCE_HTTPS=

# Optional Redis & Cache Overrides (auto uses Redis if active; falls back cleanly otherwise)
MIRROR_REDIS_ENABLED=auto
MIRROR_REDIS_CLIENT=auto
MIRROR_REDIS_HOST=127.0.0.1
MIRROR_REDIS_PORT=6379
MIRROR_REDIS_PASSWORD=
MIRROR_REDIS_DB=0
MIRROR_CACHE_PREFIX=mirror:
MIRROR_MODELS_CACHE_TTL=60
MIRROR_SETTINGS_CACHE_TTL=300
MIRROR_ASSETS_CACHE_TTL=3600
MIRROR_CACHE_ASSETS_IN_REDIS=true
MIRROR_ASSETS_REDIS_MAX_BYTES=1048576
MIRROR_LOCK_TTL=15
MIRROR_LOCK_WAIT=10

# CORS & Optional Rate Limiting
MIRROR_CORS_ENABLED=true
MIRROR_CORS_ALLOWED_ORIGINS=*
MIRROR_RATE_LIMIT_ENABLED=false
MIRROR_RATE_LIMIT_MAX_ATTEMPTS=180
MIRROR_RATE_LIMIT_DECAY_SECONDS=60
ENV);

        $phpSample = e(<<<'PHP'
use Refatbd\LaravelChatGptMirror\Mirror;

// Synchronous helper inside any Laravel Controller / Job:
$reply = app(Mirror::class)->chat([
    ['role' => 'system', 'content' => 'Reply briefly.'],
    ['role' => 'user', 'content' => 'Summarize Laravel queues in 2 sentences.'],
], model: 'gpt-4o');

// Streaming callback inside a Laravel Job / Artisan command:
app(Mirror::class)->chat(
    messages: [['role' => 'user', 'content' => 'Draft release notes.']],
    model: 'auto',
    stream: true,
    onDelta: static function (string $delta): void {
        echo $delta;
    }
);
PHP);

        $saasHookSample = e(<<<'PHP'
use Illuminate\Http\Request;
use Refatbd\LaravelChatGptMirror\Mirror;

// In App\Providers\AppServiceProvider::boot():
Mirror::authorizeAdminUsing(fn (Request $req) => $req->user()?->isAdmin() ?? false);

Mirror::authenticateApiKeyUsing(function (string $apiKey, Request $req) {
    return \App\Models\TenantApiKey::where('key_hash', hash('sha256', $apiKey))->first();
});

Mirror::shouldProxyRequestUsing(fn (Request $req) => str_ends_with($req->getHost(), 'chat.example.com'));

Mirror::resolveWebContextUsing(function (Request $req) {
    $tenant = $req->user()?->activeWorkspace;
    return [
        'token' => $tenant?->assignedMirrorToken,
        'base_path' => '',
        'meta' => ['tenant_id' => $tenant?->id],
    ];
});

Mirror::observeBackendStreamUsing(function (string $event, array $data, Request $req, string $path, array $ctx) {
    // Meter live SSE stream completion / usage per tenant
});
PHP);

        return <<<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width,initial-scale=1.0" />
<meta name="color-scheme" content="light" />
<title>Help, About &amp; Configuration Guide - Laravel ChatGPT Mirror</title>
<style>
  :root {
    color-scheme:light;
    --bg:#f8fafc; --card:#ffffff; --text:#0f172a; --muted:#475569; --soft:#64748b;
    --border:#e2e8f0; --accent:#2563eb; --brand:#059669; --brand-bg:#ecfdf5;
    --info:#2563eb; --info-bg:#eff6ff; --warn:#b45309; --warn-bg:#fef3c7;
    --code-bg:#f8fafc; --code-fg:#0f172a;
  }
  * { box-sizing:border-box; }
  html { scroll-behavior:smooth; color-scheme:light; }
  body { margin:0; font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Inter,sans-serif; background:var(--bg); color:var(--text); line-height:1.58; }
  .nav { position:sticky; top:0; z-index:40; background:rgba(255,255,255,0.96); backdrop-filter:blur(8px); border-bottom:1px solid var(--border); padding:0 24px; min-height:56px; display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap; }
  .nav-brand { font-weight:700; font-size:15px; color:var(--text); display:flex; align-items:center; gap:10px; }
  .nav-pill { font-size:11px; color:var(--brand); background:var(--brand-bg); padding:2px 9px; border-radius:99px; font-weight:600; }
  .nav-links { display:flex; gap:18px; font-size:13px; flex-wrap:wrap; align-items:center; }
  .nav-links a { color:#475569; text-decoration:none; font-weight:500; padding:6px 2px; border-bottom:2px solid transparent; }
  .nav-links a:hover { color:#0f172a; }
  .nav-links a.active { color:#1d4ed8; font-weight:700; border-bottom-color:#2563eb; }

  .layout { max-width:1280px; margin:24px auto 56px; padding:0 20px; display:grid; grid-template-columns:260px minmax(0,1fr); gap:24px; align-items:start; }
  .layout > main, .toc { min-width:0; max-width:100%; }
  .toc { position:sticky; top:76px; background:var(--card); border:1px solid var(--border); border-radius:14px; padding:16px; max-height:calc(100vh - 96px); overflow-y:auto; }
  .toc-title { font-size:11px; text-transform:uppercase; letter-spacing:.06em; color:var(--soft); font-weight:700; margin:0 0 10px 0; }
  .toc a { display:block; font-size:13px; color:var(--muted); text-decoration:none; padding:6px 9px; border-radius:8px; margin-bottom:2px; font-weight:500; transition:background .12s ease,color .12s ease; }
  .toc a:hover, .toc a.active-link { background:#eff6ff; color:#1d4ed8; font-weight:600; }
  .toc-search { width:100%; padding:8px 10px; border:1px solid #cbd5e1; border-radius:8px; font-size:12px; margin-bottom:12px; background:#ffffff; color:var(--text); color-scheme:light; }
  .toc-search:focus { outline:2px solid rgba(37,99,235,0.2); border-color:#2563eb; }

  section[id], .hero[id], .section-card[id] { scroll-margin-top:78px; }

  .hero { background:linear-gradient(135deg,#ffffff 0%,#eff6ff 55%,#ecfdf5 100%); color:var(--text); border:1px solid #dbeafe; border-radius:16px; padding:26px 28px; margin-bottom:20px; box-shadow:0 4px 18px rgba(37,99,235,.06); }
  .hero-badge { display:inline-block; font-size:11px; font-weight:700; letter-spacing:.05em; text-transform:uppercase; padding:3px 10px; border-radius:99px; background:#ecfdf5; color:#047857; border:1px solid #a7f3d0; margin-bottom:10px; }
  .hero h1 { margin:0 0 8px 0; font-size:24px; line-height:1.25; color:#0f172a; }
  .hero p { margin:0; color:#475569; font-size:14px; max-width:860px; }
  .hero-actions { margin-top:16px; display:flex; gap:10px; flex-wrap:wrap; }
  .hero-btn { display:inline-flex; align-items:center; gap:6px; padding:8px 14px; border-radius:8px; font-size:12px; font-weight:600; text-decoration:none; background:#2563eb; color:#ffffff; border:1px solid #2563eb; }
  .hero-btn:hover { background:#1d4ed8; border-color:#1d4ed8; }
  .hero-btn.secondary { background:#ffffff; color:#0f172a; border:1px solid #cbd5e1; }
  .hero-btn.secondary:hover { background:#f8fafc; border-color:#94a3b8; }

  .status-strip { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:12px; margin-bottom:20px; }
  .stat-card { background:var(--card); border:1px solid var(--border); border-radius:12px; padding:13px 15px; min-width:0; }
  .stat-lbl { font-size:11px; text-transform:uppercase; letter-spacing:.04em; color:var(--soft); font-weight:600; }
  .stat-val { font-size:14px; font-weight:700; color:var(--text); margin-top:4px; word-break:break-word; }

  .section-card { background:var(--card); border:1px solid var(--border); border-radius:14px; padding:22px; margin-bottom:20px; min-width:0; }
  .section-card h2 { margin:0 0 6px 0; font-size:18px; color:var(--text); display:flex; align-items:center; justify-content:flex-start; flex-wrap:wrap; gap:6px; }
  .section-card h2 > .tag, .feature-box h3 > .tag { margin-left:auto; }
  .section-sub { margin:0 0 16px 0; font-size:13px; color:var(--muted); }
  .grid-2 { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; }
  .grid-3 { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:14px; }

  .feature-box { border:1px solid var(--border); border-radius:11px; padding:14px 15px; background:#f8fafc; min-width:0; }
  .feature-box h3 { margin:0 0 6px 0; font-size:14px; color:var(--text); display:flex; align-items:center; justify-content:flex-start; gap:6px; flex-wrap:wrap; }
  .feature-box p, .feature-box li { font-size:13px; color:var(--muted); margin:0 0 6px 0; }
  .feature-box ul, .feature-box ol { margin:6px 0 0 0; padding-left:18px; }

  .step-card { border:1px solid var(--border); border-left:4px solid #2563eb; border-radius:11px; padding:15px 17px; background:#ffffff; margin-bottom:12px; min-width:0; max-width:100%; }
  .step-title { font-size:14px; font-weight:700; color:var(--text); margin:0 0 6px 0; display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
  .step-num { display:inline-flex; align-items:center; justify-content:center; width:22px; height:22px; border-radius:999px; background:#2563eb; color:#ffffff; font-size:11px; font-weight:700; flex:0 0 auto; }
  .step-card ol, .step-card ul { margin:6px 0 0 0; padding-left:20px; font-size:13px; color:var(--muted); }
  .step-card li { margin-bottom:5px; }

  .tag { display:inline-block; padding:2px 8px; border-radius:99px; font-size:11px; font-weight:600; }
  .tag-green { background:var(--brand-bg); color:var(--brand); }
  .tag-blue { background:var(--info-bg); color:var(--info); }
  .tag-amber { background:var(--warn-bg); color:var(--warn); }
  .tag-slate { background:#f1f5f9; color:#334155; }

  .table-wrap { width:100%; overflow-x:auto; margin-top:8px; }
  table { width:100%; border-collapse:collapse; font-size:13px; background:#ffffff; }
  th, td { text-align:left; padding:10px 12px; border-bottom:1px solid var(--border); vertical-align:top; }
  th { font-size:11px; text-transform:uppercase; letter-spacing:.04em; color:var(--soft); background:#f8fafc; }
  code { font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace; font-size:12px; background:#f1f5f9; color:#0f172a; padding:2px 5px; border-radius:5px; }
  .code-wrap { position:relative; margin-top:8px; min-width:0; max-width:100%; }
  pre { background:var(--code-bg); color:var(--code-fg); border:1px solid var(--border); padding:14px; border-radius:10px; font-size:12px; overflow:auto; margin:0; line-height:1.5; max-width:100%; }
  .copy-btn { position:absolute; top:8px; right:8px; background:#ffffff; color:#334155; border:1px solid #cbd5e1; border-radius:6px; padding:4px 9px; font-size:11px; font-weight:600; cursor:pointer; }
  .copy-btn:hover { background:#f1f5f9; color:#0f172a; border-color:#94a3b8; }
  .inline-copy { margin-left:6px; border:1px solid var(--border); background:#fff; color:#334155; border-radius:6px; padding:2px 7px; font-size:11px; cursor:pointer; font-weight:600; }
  .inline-copy:hover { background:#f1f5f9; }
  .callout { padding:12px 14px; border-radius:10px; font-size:13px; margin:12px 0; border:1px solid var(--border); background:#f8fafc; }
  .callout.info { background:var(--info-bg); border-color:#bfdbfe; color:#1e40af; }
  .callout.warn { background:var(--warn-bg); border-color:#fde68a; color:#92400e; }
  .callout.ok { background:var(--brand-bg); border-color:#a7f3d0; color:#065f46; }

  .hidden-by-search { display:none !important; }
  #search-empty { display:none; padding:24px; text-align:center; background:#fff; border:1px dashed var(--border); border-radius:12px; color:var(--muted); margin-bottom:20px; }

  @media(max-width:980px) {
    .layout { grid-template-columns:minmax(0,1fr); }
    .toc { position:static; max-height:none; }
    .status-strip { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .grid-3 { grid-template-columns:minmax(0,1fr); }
  }
  @media(max-width:680px) {
    .layout { padding:0 14px; }
    .status-strip, .grid-2 { grid-template-columns:minmax(0,1fr); }
  }
</style>
</head>
<body>
<nav class="nav">
  <div class="nav-brand">Laravel ChatGPT Mirror <span class="nav-pill">v2.2+ Complete Guide</span></div>
  <div class="nav-links">
    <a href="{$safeHomeUrl}">ChatGPT Web</a>
    <a href="{$safePlaygroundUrl}">Playground</a>
    <a href="{$safeDocsUrl}">API Docs</a>
    <a href="{$safeAdminUrl}">Settings &amp; Admin Dashboard</a>
    <a href="{$safeHelpUrl}" class="active">Help &amp; About</a>
  </div>
</nav>

<div class="layout">
  <aside class="toc" aria-label="Documentation Table of Contents">
    <input id="help-search" class="toc-search" type="search" placeholder="Search guide, cookies, env keys, errors..." aria-label="Search documentation" />
    <div class="toc-title">Documentation Index</div>
    <a href="#about">Overview &amp; Live Status</a>
    <a href="#architecture">1. Architecture &amp; How It Works</a>
    <a href="#where-is-what">2. Where Is Everything?</a>
    <a href="#features">3. All Features Matrix</a>
    <a href="#setup-steps">4. Beginner Setup &amp; Token Guide</a>
    <a href="#settings-reference">5. Settings &amp; .env Reference</a>
    <a href="#runtime-vs-env">6. Live Runtime vs .env</a>
    <a href="#deployment">7. Server &amp; Redis Deployment</a>
    <a href="#sdk-examples">8. SDK, Tools &amp; History API</a>
    <a href="#artisan-cli">9. Artisan CLI Commands</a>
    <a href="#troubleshooting">10. Troubleshooting Guide</a>
    <a href="#native-api-codecs">11. Native API, Codecs &amp; Challenges</a>
    <a href="#saas-hooks">12. SaaS Hooks &amp; Mirror::chat()</a>
  </aside>

  <main>
    <section class="hero" id="about">
      <span class="hero-badge">Pure PHP Laravel Package · Dynamic &amp; Server-Agnostic · Direct PHP Upstream</span>
      <h1>Laravel ChatGPT Mirror — Complete Reference, Setup &amp; Operations Guide</h1>
      <p>A self-hosted, drop-in <strong>OpenAI-compatible API gateway</strong>, transparent <strong>ChatGPT Web UI reverse proxy</strong>, <strong>multi-account token pool</strong>, <strong>interactive Playground</strong>, <strong>Swagger OpenAPI 3.1 docs</strong>, and <strong>binary conversion / decoder challenge suite</strong> running directly inside Laravel on any web server (Apache/Webuzo, Nginx, LiteSpeed, Caddy, FrankenPHP, or Octane).</p>
      <div class="hero-actions">
        <a class="hero-btn" href="{$safeAdminUrl}">Open Admin &amp; Token Pool</a>
        <a class="hero-btn secondary" href="{$safePlaygroundUrl}">Launch Playground</a>
        <a class="hero-btn secondary" href="{$safeDocsUrl}">Open Swagger API Docs</a>
        <a class="hero-btn secondary" href="{$safeHomeUrl}">Open ChatGPT Web Proxy</a>
      </div>
    </section>

    <div class="status-strip">
      <div class="stat-card"><div class="stat-lbl">Active Origin</div><div class="stat-val">{$safeOriginBadge}</div></div>
      <div class="stat-card"><div class="stat-lbl">Runtime / Server</div><div class="stat-val">{$safeServerInfo}</div></div>
      <div class="stat-card"><div class="stat-lbl">Pool Accounts</div><div class="stat-val">{$activeTokens} / {$totalTokens} Active ({$cooldownTokens} Cooldown)</div></div>
      <div class="stat-card"><div class="stat-lbl">Cache &amp; Redis</div><div class="stat-val">{$safeCacheBadge}</div></div>
      <div class="stat-card"><div class="stat-lbl">API Security</div><div class="stat-val">{$safeAuthMode}</div></div>
      <div class="stat-card"><div class="stat-lbl">CORS &amp; Rate Limit</div><div class="stat-val">{$safeCorsBadge} · {$safeRlBadge}</div></div>
      <div class="stat-card"><div class="stat-lbl">PoW &amp; Codecs</div><div class="stat-val">{$safePowBadge} · {$safeGdBadge}</div></div>
      <div class="stat-card"><div class="stat-lbl">Transport &amp; HTTPS</div><div class="stat-val">{$safeHttpsBadge} · Strategy: {$poolStrategy}</div></div>
    </div>

    <div id="search-empty">No matching sections, settings, or endpoints found for your query. Clear the search box to show everything.</div>

    <!-- 1. Architecture Flow -->
    <section class="section-card searchable" id="architecture" data-keywords="about architecture flow sentinel pow conduit sse streamtransformer tokenpool dynamic">
      <h2>1. How Laravel ChatGPT Mirror Works <span class="tag tag-green">Architecture</span></h2>
      <p class="section-sub">Understand how client requests, ChatGPT Web UI traffic, token rotation, pre-DB CDN caching, and state continuity operate inside any PHP/Laravel deployment.</p>
      <div class="grid-3">
        <div class="feature-box">
          <h3>Request Preparation Layer</h3>
          <p><code>PrepareMirrorRuntime</code> runs dynamically on every Mirror route: applies DB runtime overrides, restores Apache <code>REDIRECT_HTTP_AUTHORIZATION</code> Bearer headers, scopes trusted reverse-proxy headers per request without static leakage, applies dynamic CORS + preflight <code>204</code>, enforces optional rate limits, and disables <code>zlib.output_compression</code> for live SSE.</p>
        </div>
        <div class="feature-box">
          <h3>Upstream Protocol Engine</h3>
          <p><code>TokenPoolManager</code> picks healthy ChatGPT accounts using distributed atomic slots. <code>ChatGptClient</code> runs Sentinel PoW (<code>SHA3-512</code>) and Conduit follow-ups, while <code>StreamTransformer</code> / <code>ModernStreamTransformer</code> convert ChatGPT v1 JSON patches into clean OpenAI SSE deltas without exposing hidden reasoning tokens.</p>
        </div>
        <div class="feature-box">
          <h3>Web UI Speed, State &amp; Continuity</h3>
          <p><code>BrowserProxyController</code> serves cached <code>/cdn/*</code>, <code>/cdn/v2/assets/*</code>, and <code>/favicon.ico</code> assets on a pre-DB disk fast-path (immutable headers for hashed chunks), suppresses noisy Statsig/Datadog/Bazaar telemetry with <code>204</code>, and tracks <code>openai_transcript_hash</code> via <code>ConversationService</code> for automatic rebase &amp; rollback.</p>
        </div>
      </div>
    </section>

    <!-- 2. Where Is Everything? -->
    <section class="section-card searchable" id="where-is-what" data-keywords="where find routes urls files admin playground swagger openapi health config deploy migrations codecs conversations">
      <h2>2. Where Is Everything? (Pages, Endpoints &amp; Project Files) <span class="tag tag-blue">Quick Locator</span></h2>
      <p class="section-sub">All URLs below adapt automatically to your live domain, subpath (<code>X-Forwarded-Prefix</code>), and custom route prefix settings.</p>

      <h3 style="font-size:14px;margin:14px 0 6px 0">Live Web Pages &amp; API Entrypoints</h3>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Feature / Portal</th><th>Active Route / URL (Live Server)</th><th>Purpose &amp; Notes</th></tr></thead>
          <tbody>
            <tr class="searchable-row"><td><strong>ChatGPT Web UI Proxy</strong></td><td><a href="{$safeHomeUrl}"><code>{$safeBaseUrl}/</code></a> <button class="inline-copy" data-copy="{$safeHomeUrl}">Copy</button></td><td>Full proxied ChatGPT interface with URL rewriting, pre-DB CDN fast-path, telemetry silencing &amp; early-injected browser patch (no floating settings overlay). Aliases: <code>/c/{id}</code>.</td></tr>
            <tr class="searchable-row"><td><strong>Admin &amp; Pool Dashboard</strong></td><td><a href="{$safeAdminUrl}"><code>{$safeAdminPath}</code></a> <button class="inline-copy" data-copy="{$safeAdminUrl}">Copy</button></td><td>Upload/paste <code>token.txt</code> / cookies, inspect pool load &amp; protocol failures, test Redis, and toggle server/proxy/CORS/rate-limit settings live. Aliases: <code>/admin</code>, <code>/settings/mirror</code>.</td></tr>
            <tr class="searchable-row"><td><strong>Playground SPA</strong></td><td><a href="{$safePlaygroundUrl}"><code>{$safePlaygroundPath}</code></a> <button class="inline-copy" data-copy="{$safePlaygroundUrl}">Copy</button></td><td>Interactive UI for Chat Completions, Responses API, conversation history, custom instructions, hotkeys, Binary Codecs lab, and Decoder Challenges. Alias: <code>/playground</code>.</td></tr>
            <tr class="searchable-row"><td><strong>Swagger UI API Docs</strong></td><td><a href="{$safeDocsUrl}"><code>{$safeApiDocsPath}</code></a> <button class="inline-copy" data-copy="{$safeDocsUrl}">Copy</button></td><td>Local offline-ready Swagger UI rendering the live OpenAPI 3.1.0 schema. Schema: <a href="{$safeOpenApiUrl}"><code>{$safeOpenApiPath}</code></a> (append <code>?format=yaml</code> for YAML).</td></tr>
            <tr class="searchable-row"><td><strong>Help &amp; About Portal</strong></td><td><a href="{$safeHelpUrl}"><code>{$safeHelpPath}</code></a> <button class="inline-copy" data-copy="{$safeHelpUrl}">Copy</button></td><td>This complete searchable documentation portal. Friendly aliases: <code>/help</code>, <code>/about</code>, <code>/mirror/about</code>.</td></tr>
            <tr class="searchable-row"><td><strong>OpenAI Gateway Base URL</strong></td><td><code>{$safeOpenAiBase}</code> <button class="inline-copy" data-copy="{$safeOpenAiBase}">Copy</button></td><td>Point OpenAI SDKs here: <code>{$safeOpenAiPath}/models</code>, <code>{$safeOpenAiPath}/chat/completions</code>, <code>{$safeOpenAiPath}/responses</code>, <code>{$safeOpenAiPath}/capabilities</code>.</td></tr>
            <tr class="searchable-row"><td><strong>Native Conversations, Files &amp; Codecs API</strong></td><td><code>{$safeBaseUrl}/api/conversations</code> &middot; <code>/api/convert/*</code></td><td>Conversation CRUD/search/branch/export, <code>/api/chat</code>, <code>/api/files</code>, HMAC-signed <code>/api/asset-content</code>, <code>/api/convert/*</code> binary codecs, and <code>/api/decoder-challenges/*</code>.</td></tr>
            <tr class="searchable-row"><td><strong>Health, Diagnostics &amp; Runtime API</strong></td><td><code>{$safeHealthPath}</code> &middot; <code>{$safeDiagnosticsPath}</code> &middot; <code>{$safeRuntimePath}</code></td><td>Public readiness JSON (<code>/api/health</code>), protected diagnostics (<code>/api/diagnostics</code>), and <code>GET/PUT/DELETE {$safeRuntimePath}</code> + <code>/test-redis</code> + <code>/api/session</code>.</td></tr>
          </tbody>
        </table>
      </div>

      <h3 style="font-size:14px;margin:18px 0 6px 0">Where Source &amp; Configuration Files Live in the Package / App</h3>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Path in Project / Package</th><th>What It Controls</th></tr></thead>
          <tbody>
            <tr class="searchable-row"><td><code>config/mirror.php</code> &amp; <code>.env</code></td><td>Default package configuration (publish with <code>php artisan vendor:publish --tag=mirror-config</code>). Holds feature switches, upstream URL, API keys, pool, routes, storage tables, HTTP timeouts, Redis, server, CORS, and rate-limit baselines.</td></tr>
            <tr class="searchable-row"><td><code>src/Mirror.php</code></td><td>Static SaaS hook registry (<code>authorizeAdminUsing</code>, <code>authenticateApiKeyUsing</code>, <code>shouldProxyRequestUsing</code>, <code>resolveWebContextUsing</code>, <code>observeBackendStreamUsing</code>, etc.) plus <code>Mirror::chat()</code> programmatic helper.</td></tr>
            <tr class="searchable-row"><td><code>routes/api.php</code> &amp; <code>routes/web.php</code></td><td>Dynamic prefix resolution for OpenAI, Backend proxy, Mirror APIs, Swagger Docs, Admin, Playground, Help &amp; About, Statsig telemetry silencing, and safe catch-all ChatGPT web proxy exclusions.</td></tr>
            <tr class="searchable-row"><td><code>src/Controllers/BrowserProxyController.php</code> &amp; <code>BackendApiController.php</code></td><td>Proxies ChatGPT Web frontend &amp; backend APIs with pre-DB <code>/cdn/v2/</code> + <code>/favicon.ico</code> disk cache fast-path, telemetry <code>204</code> no-op, safe NextAuth session synthesis, and SaaS context hooks.</td></tr>
            <tr class="searchable-row"><td><code>src/Services/BrowserPatchManager.php</code> &amp; <code>UrlRewriter.php</code></td><td>Strips blocking CSP/Datadog tags, injects early <code>fetch</code>/<code>XHR</code>/<code>Worker</code>/<code>WebSocket</code>/<code>sendBeacon</code> transport shim, intercepts Statsig/Bazaar telemetry, and scrubs SSR JWTs cleanly.</td></tr>
            <tr class="searchable-row"><td><code>src/Services/DynamicConfigService.php</code></td><td>Reads/writes <code>runtime.overrides</code> from <code>mirror_settings</code> table and applies live config overrides per request without editing <code>.env</code>.</td></tr>
            <tr class="searchable-row"><td><code>src/Services/TokenInputParser.php</code></td><td>Universal credential extractor supporting full <code>token.txt</code> (<code>/api/auth/session</code> JSON), raw cookies, Netscape cookies, cURL commands, and bulk JSON arrays.</td></tr>
            <tr class="searchable-row"><td><code>src/Controllers/OpenAiApiController.php</code> &amp; <code>ConversionController.php</code></td><td>OpenAI <code>/chat/completions</code> &amp; <code>/responses</code>, tool streaming, transcript auto-inference, backup branches, rollback, plus all binary codecs (LoaF, PngSpeak, GptGif, Gif89a, Onion).</td></tr>
            <tr class="searchable-row"><td><code>resources/deploy/apache|nginx|caddy/</code></td><td>Production server snippets (<code>.htaccess.mirror</code>, <code>webuzo-vhost.conf</code>, <code>mirror.conf</code>, <code>Caddyfile.mirror</code>); publish via <code>--tag=mirror-deploy</code>.</td></tr>
            <tr class="searchable-row"><td><code>resources/web/dist/</code> &amp; <code>swagger-ui/</code></td><td>Prebuilt Vite React Playground bundle and local static Swagger UI assets (zero external CDN required).</td></tr>
            <tr class="searchable-row"><td><code>database/migrations/</code></td><td>Creates <code>mirror_tokens</code>, <code>mirror_conversations</code>, <code>mirror_messages</code>, <code>mirror_files</code>, <code>mirror_assets</code>, and <code>mirror_settings</code> tables cleanly.</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- 3. All Features Matrix -->
    <section class="section-card searchable" id="features" data-keywords="features openai streaming tools responses models gpt project gizmo proxy codecs loaf pngspeak gptgif gif89a onion challenge conversations search branch export assets">
      <h2>3. Complete Features Inventory <span class="tag tag-green">Full Parity</span></h2>
      <p class="section-sub">Every major capability built into Laravel ChatGPT Mirror across APIs, Proxy UI, Codecs, Concurrency, and Server Portability.</p>
      <div class="grid-2">
        <div class="feature-box searchable-row">
          <h3>OpenAI Chat Completions Gateway <span class="tag tag-blue">{$safeOpenAiPath}/chat/completions</span></h3>
          <ul>
            <li>Sync JSON responses &amp; low-latency unbuffered SSE streaming (<code>stream: true</code>).</li>
            <li>Suppresses hidden internal analysis channels cleanly so end-users see final assistant answers.</li>
            <li>Supports <code>gpt-4o</code>, <code>gpt-5-*</code>, <code>auto</code>, <code>o1/o3/o4</code> reasoning slugs, plus Custom GPT / Project routing via <code>g-...</code> / <code>g-p-...</code> models or <code>metadata.mirror_model</code>.</li>
            <li>Supports <code>metadata.private</code> (temporary chat), <code>metadata.conversation_id</code>, <code>cm</code> continuation, and rejects <code>-wm</code> Work Mode slugs cleanly (<code>400 unsupported_parameter</code>).</li>
          </ul>
        </div>
        <div class="feature-box searchable-row">
          <h3>Function / Tool Calling (Sync &amp; Streaming) <span class="tag tag-blue">tools &amp; role=tool</span></h3>
          <ul>
            <li>Accepts up to 128 function tool definitions validated against OpenAI identifier rules (<code>/^[a-zA-Z0-9_-]{1,64}$/</code>).</li>
            <li>Supports <code>tool_choice</code> (<code>auto</code>, <code>none</code>, <code>required</code>, or forced function object).</li>
            <li>Works in BOTH sync responses (<code>message.tool_calls</code>) and SSE streams (<code>delta.tool_calls</code> + <code>finish_reason: "tool_calls"</code>).</li>
            <li>Processes multi-turn follow-ups carrying assistant <code>tool_calls</code> and <code>role: "tool"</code> (<code>tool_call_id</code>) messages seamlessly.</li>
          </ul>
        </div>
        <div class="feature-box searchable-row">
          <h3>Smart History Inference, Rebase &amp; Rollback <span class="tag tag-blue">Transcript Hash</span></h3>
          <ul>
            <li>Full-history requests without <code>conversation_id</code> automatically match stored conversations using canonical <code>openai_transcript_hash</code>.</li>
            <li>Protects assistant integrity: editing or deleting prior assistant responses returns HTTP <code>400</code>.</li>
            <li>Editing earlier user turns or system instructions creates a <code>Before edit: ...</code> backup branch, rewinds upstream <code>current_node_id</code> cleanly, and automatically rolls back local history if upstream fails mid-turn.</li>
          </ul>
        </div>
        <div class="feature-box searchable-row">
          <h3>OpenAI Responses API &amp; Discovery <span class="tag tag-blue">{$safeOpenAiPath}/responses</span></h3>
          <ul>
            <li>Full sync &amp; SSE streaming lifecycle events (<code>response.created</code>, <code>response.in_progress</code>, <code>response.output_text.delta</code>, <code>response.completed</code>).</li>
            <li>Supports string or structured array <code>input</code>, <code>instructions</code>, attachments, and metadata.</li>
            <li>Normalized OpenAI model listing on <code>{$safeOpenAiPath}/models</code> plus rich UI metadata on <code>/api/models</code> and <code>/api/gpts</code>.</li>
          </ul>
        </div>
        <div class="feature-box searchable-row">
          <h3>Transparent ChatGPT Web Proxy <span class="tag tag-green">Browser Proxy</span></h3>
          <ul>
            <li>Proxies full ChatGPT frontend on <code>{$safeBaseUrl}/</code> cleanly with zero intrusive floating settings panel overlay.</li>
            <li>Pre-DB disk fast-path for <code>/cdn/*</code>, <code>/cdn/v2/assets/*</code>, and <code>/favicon.ico</code> plus immutable browser caching for content-hashed chunks.</li>
            <li>Synthesizes safe NextAuth session JSON on <code>/api/auth/session</code> without ever leaking raw upstream session cookies/JWTs.</li>
            <li>Silences noisy browser Statsig, Datadog, and Bazaar telemetry (<code>/ces/*</code>, <code>/v1/sdk_exception</code>, <code>/v1/initialize</code>) and strips SSR tokens.</li>
          </ul>
        </div>
        <div class="feature-box searchable-row">
          <h3>Multi-Account Pool &amp; Smart <code>token.txt</code> Parser <span class="tag tag-green">Session Pool</span></h3>
          <ul>
            <li>Paste whole <code>token.txt</code> (<code>chatgpt.com/api/auth/session</code> JSON), browser cookies JSON, Netscape export, <code>Cookie:</code> headers, cURL snippets, or raw session tokens—auto-extracts everything automatically.</li>
            <li>Fallback preservation: if upstream Cloudflare/WAF transiently blocks refresh while a valid embedded JWT <code>accessToken</code> exists in <code>token.txt</code>, saves safely without losing access.</li>
            <li><code>least_busy</code>, <code>round_robin</code>, and <code>random</code> rotation with atomic concurrency caps, <code>429</code> cooldowns, and distributed refresh locks.</li>
          </ul>
        </div>
        <div class="feature-box searchable-row">
          <h3>Conversations, Files &amp; Signed Asset Links <span class="tag tag-slate">Native Mirror API</span></h3>
          <ul>
            <li>Full <code>/api/conversations</code> CRUD, local + upstream search (<code>/search?q=</code>), branch creation/listing, JSON &amp; Markdown export, and generation stop.</li>
            <li><code>/api/files</code> upload bridge (images, audio, documents) for ChatGPT multimodal prompts and API requests.</li>
            <li>HMAC-signed 7-day <code>/api/asset-content</code> links with automatic token-rotation link invalidation and SSRF host protection.</li>
          </ul>
        </div>
        <div class="feature-box searchable-row">
          <h3>Binary Codecs &amp; Decoder Challenges <span class="tag tag-slate">/api/convert/*</span></h3>
          <ul>
            <li>Includes <strong>LoaF</strong> (<code>SHA-256</code> + tar.gz), <strong>PngSpeak</strong> (RGBA PNG + iTXt metadata), <strong>Gif89a</strong>, <strong>GptGif</strong>, and <strong>GptGif v4</strong> (self-calibrating palette &amp; font seeds).</li>
            <li>Supports <strong>Onion</strong> multi-layer chaining (1–6 codecs), <code>roundtrip</code>, <code>gauntlet</code>, <code>gpt-prompt</code> transport wrapper, and Mystery / Fortune generators.</li>
            <li>Built-in <code>/api/decoder-challenges</code> generator, exact hex verifier, and downloadable <code>.tar.gz</code> challenge kits.</li>
          </ul>
        </div>
      </div>
    </section>

    <!-- 4. Step-by-Step Setup & Token Guide -->
    <section class="section-card searchable" id="setup-steps" data-keywords="setup install token.txt free.txt cookie-editor chrome export json turnstile session add account import auth api key mirror_control">
      <h2>4. Step-by-Step Setup &amp; Token Configuration Guide <span class="tag tag-green">Beginner Walkthrough</span></h2>
      <p class="section-sub">Complete beginner-to-production instructions: bootstrap Laravel Mirror, grab your ChatGPT session (via <code>/api/auth/session</code> JSON or <code>Cookie-Editor</code>), and verify pool connectivity.</p>

      <div class="step-card searchable-row">
        <div class="step-title"><span class="step-num">1</span> Install Package, Set API Key &amp; Verify Allowed Hosts</div>
        <ol>
          <li>Install via Composer and bootstrap migrations + config: run <code>php artisan mirror:install</code> (append <code>--server=webuzo</code>, <code>apache</code>, or <code>nginx</code> to configure web server rules simultaneously). This automatically removes Laravel's empty <code>0-byte</code> <code>public/favicon.ico</code> placeholder so proxied icon caching works properly.</li>
          <li>Check <code>.env</code>: <code>MIRROR_API_KEY</code> is auto-generated if missing. You can set comma-separated keys for multiple clients. Leave empty only on private localhost.</li>
          <li>On custom domains/VPS servers, verify <code>APP_URL</code> matches your domain or add hostnames to <code>MIRROR_ALLOWED_HOSTS</code> to avoid <code>421 Misdirected Request</code>.</li>
        </ol>
      </div>

      <div class="step-card searchable-row">
        <div class="step-title"><span class="step-num">2A</span> Option A (Recommended): Copy Full <code>/api/auth/session</code> JSON (<code>token.txt</code>)</div>
        <ol>
          <li>Open Chrome/Edge/Brave, visit <strong><code>https://chatgpt.com</code></strong>, and log in normally until you reach the chat screen.</li>
          <li>In that same logged-in tab, navigate to <strong><code>https://chatgpt.com/api/auth/session</code></strong>.</li>
          <li>Press <code>Ctrl+A</code> then <code>Ctrl+C</code> to copy the entire JSON response (it contains <code>user</code>, <code>account</code>, <code>accessToken</code>, and session metadata; saving it into a private local file such as <code>token.txt</code> or <code>free.txt</code> is also supported).</li>
          <li><em>Why full session JSON is best:</em> Even if Cloudflare temporarily blocks background token refresh on a strict VPS IP, Mirror preserves the embedded JWT <code>accessToken</code> cleanly so your account works right away.</li>
        </ol>
      </div>

      <div class="step-card searchable-row">
        <div class="step-title"><span class="step-num">2B</span> Option B (Alternative): Install <code>Cookie-Editor</code> &amp; Export Browser Cookies</div>
        <ol>
          <li>Open Chrome Web Store (<a href="https://chromewebstore.google.com" target="_blank" rel="noopener">chromewebstore.google.com</a>), search for <strong><code>Cookie-Editor</code></strong>, click <strong>Add to Chrome</strong>, and pin the cookie icon to your browser toolbar.</li>
          <li>Log in to <strong><code>https://chatgpt.com</code></strong> cleanly in your browser tab.</li>
          <li>Click the pinned <strong>Cookie-Editor</strong> icon &rarr; click <strong>Export</strong> &rarr; select <strong>Export as JSON</strong> (captures <code>__Secure-next-auth.session-token</code>, <code>oai-did</code>, and all ChatGPT session cookies).</li>
          <li>Alternatively, you can also paste Chrome DevTools <code>Cookie:</code> headers, Netscape cookies, or a full DevTools <code>Copy as cURL</code> snippet—<code>TokenInputParser</code> extracts credentials automatically.</li>
        </ol>
      </div>

      <div class="step-card searchable-row">
        <div class="step-title"><span class="step-num">3</span> Import Account via Admin Dashboard, Artisan CLI, or REST API</div>
        <ol>
          <li><strong>Admin UI (Fastest):</strong> Open <a href="{$safeAdminUrl}"><strong>Admin Dashboard</strong></a> &rarr; paste your copied JSON/cookie string (or click <strong>Choose file</strong> to upload <code>token.txt</code> / <code>free.txt</code>) &rarr; optionally paste a Sentinel Turnstile token if challenged &rarr; click <strong>Extract, Verify &amp; Save Account</strong>.</li>
          <li><strong>Artisan CLI (Single or Bulk):</strong> Run <code>php artisan mirror:import-token token.txt</code> (or <code>php artisan mirror:token:add --file=token.txt</code>). Supports single objects or bulk JSON arrays <code>[{"sessionToken":"..."}, ...]</code>.</li>
          <li><strong>REST API:</strong> Send <code>POST {$safeBaseUrl}/api/session</code> with <code>{"sessionToken":"..."}</code> or full session JSON payload, authorized with Bearer API key or control cookie.</li>
          <li>Never commit <code>token.txt</code>, <code>free.txt</code>, <code>.env</code>, or SQLite databases to Git.</li>
        </ol>
      </div>

      <div class="callout info">
        <strong>How Authentication Works Across Routes:</strong> OpenAI endpoints (<code>{$safeOpenAiPath}/*</code>) require <code>Authorization: Bearer &lt;MIRROR_API_KEY&gt;</code> when keys are configured. Admin/Playground/Mirror control routes (<code>{$safeAdminPath}</code>, <code>/api/diagnostics</code>, <code>/api/conversations/*</code>, <code>{$safeRuntimePath}</code>) accept either Bearer auth <em>or</em> the signed <code>HttpOnly</code> <code>mirror_control</code> cookie issued automatically when opening Admin or Playground in a trusted same-origin browser. For SaaS Admin role gating, register <code>Mirror::authorizeAdminUsing(...)</code> in <code>AppServiceProvider</code>.
      </div>
    </section>

    <!-- 5. Exhaustive Settings & .env Reference -->
    <section class="section-card searchable" id="settings-reference" data-keywords="settings config env MIRROR_ENABLED MIRROR_API_KEY MIRROR_REDIS MIRROR_CORS MIRROR_RATE_LIMIT MIRROR_READ_TIMEOUT MIRROR_POOL MIRROR_PREFIX MIRROR_ALLOWED_HOSTS MIRROR_ASSET_SECRET MIRROR_STORAGE MIRROR_LOGGING">
      <h2>5. Every Setting &amp; <code>.env</code> Key Explained <span class="tag tag-amber">Complete Config Map</span></h2>
      <p class="section-sub">Settings marked <span class="tag tag-green">Live UI/API</span> can be changed instantaneously in <a href="{$safeAdminUrl}">Admin Dashboard</a> or via <code>PUT {$safeRuntimePath}</code> without restarting PHP or editing <code>.env</code>.</p>

      <div class="table-wrap">
        <table>
          <thead><tr><th><code>.env</code> Key (<code>config/mirror.php</code> path)</th><th>Default &amp; Mode</th><th>What It Configures &amp; Recommended Value</th></tr></thead>
          <tbody>
            <tr class="searchable-row"><td><code>MIRROR_ENABLED</code> &amp; <code>MIRROR_*_ENABLED</code><br><small>(<code>mirror.enabled</code>, <code>mirror.features.*</code>)</small></td><td><code>true</code><br><span class="tag tag-slate">.env / Config</span></td><td>Master switch plus granular toggles for <code>OPENAI_API</code>, <code>NATIVE_API</code>, <code>BACKEND_PROXY</code>, <code>WEB_PROXY</code>, <code>ADMIN</code>, <code>PLAYGROUND</code>, <code>HELP</code>, <code>DOCS</code>, and <code>ROOT_ALIASES</code>. Disable <code>WEB_PROXY</code> &amp; <code>ROOT_ALIASES</code> when embedding inside a SaaS host app.</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_API_KEY</code><br><small>(<code>mirror.api_key</code>)</small></td><td><code>null</code><br><span class="tag tag-slate">.env / Config</span></td><td>Comma-separated Bearer key(s) protecting <code>{$safeOpenAiPath}/*</code> and control endpoints. Leave empty only on private localhost; always set in production.</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_ALLOWED_HOSTS</code><br><small>(<code>mirror.allowed_hosts</code>)</small></td><td><code>""</code><br><span class="tag tag-slate">.env / Config</span></td><td>Comma-separated additional hostnames allowed beyond <code>APP_URL</code> and localhost (essential behind custom CNAMEs, reverse proxies, or multi-domain SaaS tenants).</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_ASSET_SECRET</code><br><small>(<code>mirror.asset_ticket_secret</code>)</small></td><td><code>""</code> (uses <code>APP_KEY</code>)<br><span class="tag tag-slate">.env / Config</span></td><td>Optional dedicated HMAC secret for <code>/api/asset-content</code> signed download links and <code>mirror_control</code> browser cookies.</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_UPSTREAM</code> &amp; <code>MIRROR_BROWSER_PROXY_CDN_ASSETS</code><br><small>(<code>mirror.upstream</code>, <code>browser.*</code>)</small></td><td><code>https://chatgpt.com</code> / <code>false</code><br><span class="tag tag-slate">.env / Config</span></td><td>Upstream ChatGPT origin and whether non-JS public images/fonts are also proxied through Laravel instead of direct CDN.</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_VERIFY_SSL</code> / <code>MIRROR_HTTP_PROXY</code> / <code>MIRROR_USER_AGENT</code><br><small>(<code>mirror.http.*</code>)</small></td><td><code>true</code> / <code>null</code> / Chrome UA<br><span class="tag tag-slate">.env / Config</span></td><td>Enforces TLS verification, optional outbound HTTP(S) proxy URL, and default browser User-Agent. Never disable SSL in production.</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_REQUEST_TIMEOUT</code> / <code>MIRROR_READ_TIMEOUT</code> / <code>MIRROR_CONNECT_TIMEOUT</code><br><small>(<code>mirror.http.*</code>)</small></td><td><code>120</code>s / <code>{$readTimeout}</code>s / <code>15</code>s<br><span class="tag tag-green">Live UI/API</span></td><td>Standard HTTP timeout, upstream SSE idle-stall read timeout (<code>5–3600</code>s), and TCP/TLS connect timeout. Increase read timeout to <code>180–300</code>s for deep reasoning models.</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_STREAM_MAX_EXECUTION_TIME</code><br><small>(<code>mirror.server.stream_max_execution_time</code>)</small></td><td><code>{$streamTimeout}</code>s<br><span class="tag tag-green">Live UI/API</span></td><td>PHP <code>set_time_limit()</code> applied to SSE streams (<code>0</code> = unlimited). Also match Apache <code>Timeout</code> / Nginx <code>fastcgi_read_timeout</code>.</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_DISABLE_OUTPUT_COMPRESSION</code><br><small>(<code>mirror.server.disable_output_compression</code>)</small></td><td><code>true</code><br><span class="tag tag-green">Live UI/API</span></td><td>Disables PHP <code>zlib.output_compression</code> during SSE so tokens flush token-by-token instead of buffering until completion.</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_POOL_STRATEGY</code><br><small>(<code>mirror.pool.strategy</code>)</small></td><td><code>{$poolStrategy}</code><br><span class="tag tag-green">Live UI/API</span></td><td>Account selection across multiple ChatGPT tokens: <code>least_busy</code> (recommended), <code>round_robin</code>, or <code>random</code>.</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_MAX_CONCURRENT_PER_TOKEN</code><br><small>(<code>mirror.pool.max_concurrent_per_token</code>)</small></td><td><code>5</code><br><span class="tag tag-green">Live UI/API</span></td><td>Atomic active-slot ceiling per account (<code>1–100</code>). Prevents triggering ChatGPT per-account rate bans under load.</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_COOLDOWN_SECONDS</code> &amp; <code>REFRESH_BUFFER_SECONDS</code><br><small>(<code>mirror.pool.*</code>)</small></td><td><code>60</code>s / <code>300</code>s<br><span class="tag tag-green">Live UI/API</span></td><td>Rest window (<code>1–3600</code>s) after upstream HTTP <code>429</code>, plus proactive JWT <code>accessToken</code> refresh window inside distributed locks to avoid stampedes.</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_SESSION_TOKENS</code><br><small>(<code>mirror.pool.static_tokens</code>)</small></td><td><code>""</code><br><span class="tag tag-slate">.env / Config</span></td><td>Optional comma-separated bootstrap session tokens synced automatically if DB pool is empty. Prefer Admin/CLI import for clean rotation.</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_REDIS_ENABLED</code> / <code>MIRROR_REDIS_CLIENT</code><br><small>(<code>mirror.redis.enabled</code>, <code>redis.client</code>)</small></td><td><code>auto</code> / <code>auto</code><br><span class="tag tag-green">Live UI/API</span></td><td><code>auto</code> enables Redis when host/URL &amp; driver (<code>phpredis</code> or <code>predis</code>) respond, or runs seamlessly on DB/file fallback. Toggle <code>enabled</code> or <code>disabled</code> live anytime.</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_REDIS_HOST</code> / <code>PORT</code> / <code>PASSWORD</code> / <code>DB</code> / <code>URL</code> / <code>PERSISTENT</code><br><small>(<code>mirror.redis.*</code>)</small></td><td><code>127.0.0.1:6379</code><br><span class="tag tag-green">Live UI/API</span></td><td>Supports TCP hosts, Unix sockets (<code>/var/run/redis/redis.sock</code>), DSN URLs (<code>redis://...</code>), AUTH passwords, DB index (<code>0–15</code>), and persistent connections.</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_CACHE_STORE</code> / <code>CACHE_PREFIX</code> / <code>MODELS_CACHE_TTL</code> / <code>SETTINGS_CACHE_TTL</code> / <code>ASSETS_*</code> / <code>LOCK_*</code><br><small>(<code>mirror.cache.*</code>)</small></td><td>Auto / <code>mirror:</code> / <code>60</code>s / <code>300</code>s / <code>3600</code>s<br><span class="tag tag-green">Live UI/API</span></td><td>Configure cache store, key prefix, models TTL, runtime settings TTL, generated asset TTL &amp; max Redis size (1MB default), plus atomic lock TTL (<code>15</code>s) &amp; wait (<code>10</code>s).</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_SERVER_PLATFORM</code><br><small>(<code>mirror.server.platform</code>)</small></td><td><code>auto</code><br><span class="tag tag-green">Live UI/API</span></td><td><code>auto</code>, <code>apache</code>, <code>webuzo</code>, <code>nginx</code>, <code>litespeed</code>, <code>openlitespeed</code>, <code>caddy</code>, <code>frankenphp</code>, or <code>octane</code>. Adapts server tips &amp; diagnostics dynamically.</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_TRUST_PROXIES</code> / <code>TRUSTED_PROXIES</code> / <code>FORCE_HTTPS</code><br><small>(<code>mirror.server.*</code>)</small></td><td><code>true</code> / <code>*</code> / <code>auto</code><br><span class="tag tag-green">Live UI/API</span></td><td>Honors <code>X-Forwarded-*</code>, <code>Forwarded</code>, and Cloudflare <code>CF-Visitor</code> headers cleanly per request.</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_CORS_ENABLED</code> / <code>ALLOWED_ORIGINS</code> / <code>ALLOW_METHODS</code> / <code>ALLOW_HEADERS</code> / <code>EXPOSE_HEADERS</code><br><small>(<code>mirror.cors.*</code>)</small></td><td><code>true</code> / <code>{$safeCorsOrigins}</code><br><span class="tag tag-green">Live UI/API</span></td><td>Handles <code>OPTIONS</code> <code>204</code> preflights and exposes <code>X-Request-Id</code>, <code>X-Mirror-Conversation-Id</code> &amp; rate-limit headers.</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_RATE_LIMIT_ENABLED</code> / <code>MAX_ATTEMPTS</code> / <code>DECAY_SECONDS</code><br><small>(<code>mirror.rate_limit.*</code>)</small></td><td><code>false</code> / <code>{$rlMax}</code> / <code>{$rlDecay}</code>s<br><span class="tag tag-green">Live UI/API</span></td><td>Optional fixed-window limiter using <code>MirrorCache</code>. When enabled, emits OpenAI-standard <code>429 rate_limit_exceeded</code> + <code>Retry-After</code>.</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_DOMAIN</code> &amp; <code>MIRROR_*_PREFIX</code> Routes<br><small>(<code>domain</code>, <code>openai</code>, <code>browser</code>, <code>backend</code>, <code>admin</code>, <code>playground</code>, <code>help</code>, <code>docs</code>, <code>assets</code>)</small></td><td><code>v1</code>, <code>mirror/*</code><br><span class="tag tag-slate">.env / Config</span></td><td>Bind a dedicated subdomain or move any route group (e.g. <code>MIRROR_OPENAI_PREFIX=llm/v2</code>, <code>MIRROR_HELP_PREFIX=docs/guide</code>). Run <code>php artisan route:clear</code> if routes are cached.</td></tr>
            <tr class="searchable-row"><td><code>MIRROR_*_TABLE</code> &amp; <code>MIRROR_LOGGING</code> / <code>LOG_CHANNEL</code><br><small>(<code>mirror.storage.*</code>, <code>mirror.logging.*</code>)</small></td><td><code>mirror_*</code> / <code>true</code><br><span class="tag tag-slate">.env / Config</span></td><td>Customize DB table names (<code>tokens</code>, <code>conversations</code>, <code>messages</code>, <code>files</code>, <code>settings</code>) and Laravel logging channel.</td></tr>
          </tbody>
        </table>
      </div>

      <div class="code-wrap" style="margin-top:14px">
        <button class="copy-btn" data-copy-target="env-template-pre">Copy .env Template</button>
        <pre id="env-template-pre">{$envSample}</pre>
      </div>
    </section>

    <!-- 6. Live Runtime Overrides vs .env -->
    <section class="section-card searchable" id="runtime-vs-env" data-keywords="runtime overrides priority reset database settings api">
      <h2>6. Live Database Overrides vs <code>.env</code> Priority <span class="tag tag-blue">Zero Hardcoding</span></h2>
      <p class="section-sub">How Laravel ChatGPT Mirror stays completely dynamic without forcing SSH/file edits for routine changes.</p>
      <div class="grid-3">
        <div class="feature-box">
          <h3>Layer 1: <code>.env</code> &amp; <code>config/mirror.php</code></h3>
          <p>Acts as your baseline deployment configuration whenever Laravel boots. Feature toggles, route prefixes, allowed hosts, and <code>MIRROR_API_KEY</code> live here.</p>
        </div>
        <div class="feature-box">
          <h3>Layer 2: Live DB Overrides</h3>
          <p>Saving changes in <a href="{$safeAdminUrl}">Admin</a> or <code>PUT {$safeRuntimePath}</code> persists JSON under <code>runtime.overrides</code> in <code>mirror_settings</code> and updates live Redis, Proxy, Pool, Timeout, CORS, and Rate Limit behavior immediately.</p>
        </div>
        <div class="feature-box">
          <h3>Instant Rollback</h3>
          <p>Click <em>Reset Overrides to .env Defaults</em> in Admin (or call <code>DELETE {$safeRuntimePath}</code>) anytime to clear DB overrides and revert cleanly to <code>.env</code>.</p>
        </div>
      </div>
    </section>

    <!-- 7. Universal Server & Redis Deployment -->
    <section class="section-card searchable" id="deployment" data-keywords="deploy webuzo apache nginx litespeed caddy frankenphp octane redis phpredis predis websocket htaccess vhost">
      <h2>7. Production Server Deployment (Webuzo, Nginx, Caddy, Octane &amp; Redis) <span class="tag tag-green">Server Agnostic</span></h2>
      <p class="section-sub">Generate ready-to-paste server configs dynamically tailored for your domain and PHP version using one command.</p>
      <div class="grid-2">
        <div class="feature-box">
          <h3>Generate Server Config Snippets</h3>
          <p>Run inside your Laravel project root (works on Apache, Webuzo, Nginx, LiteSpeed, Caddy, FrankenPHP, Octane):</p>
          <div class="code-wrap">
            <button class="copy-btn" data-copy-target="cli-server-pre">Copy</button>
            <pre id="cli-server-pre"># Write universal Apache/LiteSpeed public/.htaccess safely:
php artisan mirror:server apache --write

# Print Webuzo Apache Extra VirtualHost Include (includes CGIPassAuth On &amp; SSE Timeout):
php artisan mirror:server webuzo --vhost --domain={$safeCliDomain} --root=/home/USER/public_html/public

# Print Nginx, Caddy, or Octane configs:
php artisan mirror:server nginx --vhost --domain={$safeCliDomain} --php-version=8.3
php artisan mirror:server caddy --vhost --domain={$safeCliDomain}
php artisan mirror:server octane --vhost</pre>
          </div>
        </div>
        <div class="feature-box">
          <h3>Webuzo / VPS Redis Enablement Checklist</h3>
          <ul>
            <li><strong>No Redis installed?</strong> Leave <code>MIRROR_REDIS_ENABLED=auto</code> or set <code>disabled</code> &mdash; every feature (cache, locks, rate limits, decoder challenges) automatically runs on your DB/file fallback cache without error.</li>
            <li><strong>Redis installed?</strong> Enable <code>phpredis</code> in Webuzo PHP extensions OR install <code>composer require predis/predis</code> (works without root PHP extension compile!).</li>
            <li>Open <a href="{$safeAdminUrl}">Admin Dashboard</a> &rarr; set Redis Mode to <code>Enabled</code> (or <code>auto</code>), verify with <strong>Test Redis Connection</strong>, and click <strong>Save &amp; Apply Live Settings</strong>.</li>
            <li>Note: Local <code>php artisan serve</code> on Windows is single-threaded; production Apache/Webuzo PHP-FPM, Nginx, LiteSpeed, or FrankenPHP handles parallel assets &amp; SSE streams concurrently. For optional WebSocket relaying, uncomment the WebSocket block inside <code>resources/deploy/*</code>.</li>
          </ul>
        </div>
      </div>
    </section>

    <!-- 8. SDK, Tools & History API Examples -->
    <section class="section-card searchable" id="sdk-examples" data-keywords="sdk curl python javascript php laravel openai tools streaming history continuation custom gpt g- metadata">
      <h2>8. Client SDK, Tools &amp; Continuation Examples <span class="tag tag-blue">Copy &amp; Run</span></h2>
      <p class="section-sub">Point any OpenAI-compatible client directly to <code>{$safeOpenAiBase}</code> or invoke <code>Mirror::chat()</code> directly inside Laravel.</p>
      <div class="grid-2">
        <div class="feature-box">
          <h3>cURL Streaming Chat Completions</h3>
          <div class="code-wrap">
            <button class="copy-btn" data-copy-target="sdk-curl">Copy</button>
            <pre id="sdk-curl">{$curlSample}</pre>
          </div>
        </div>
        <div class="feature-box">
          <h3>Python OpenAI SDK + Custom GPT &amp; Private Mode</h3>
          <div class="code-wrap">
            <button class="copy-btn" data-copy-target="sdk-python">Copy</button>
            <pre id="sdk-python">{$pythonSample}</pre>
          </div>
        </div>
      </div>
      <div class="grid-2" style="margin-top:14px">
        <div class="feature-box">
          <h3>Node.js / TypeScript SDK Streaming + Client Function Tools</h3>
          <div class="code-wrap">
            <button class="copy-btn" data-copy-target="sdk-js">Copy</button>
            <pre id="sdk-js">{$jsSample}</pre>
          </div>
        </div>
        <div class="feature-box">
          <h3>PHP / Laravel Direct In-App Usage (<code>Mirror::chat()</code>)</h3>
          <div class="code-wrap">
            <button class="copy-btn" data-copy-target="sdk-php">Copy</button>
            <pre id="sdk-php">{$phpSample}</pre>
          </div>
        </div>
      </div>
      <div class="callout">
        <strong>Multi-turn Conversation Continuity Tips:</strong>
        (1) Pass <code>"metadata": {"conversation_id": "&lt;public_id&gt;"}</code> with just the next prompt for single-turn <code>cm</code> continuation; OR
        (2) Send the full OpenAI <code>messages</code> array&mdash;Mirror hashes the prior transcript automatically to continue the exact ChatGPT node. If you edit an earlier <code>user</code> turn, Mirror snapshots a branch and rewinds cleanly; editing an earlier <code>assistant</code> turn is safely rejected with HTTP <code>400</code>.
      </div>
    </section>

    <!-- 9. Artisan CLI Commands -->
    <section class="section-card searchable" id="artisan-cli" data-keywords="artisan cli commands mirror:install mirror:health mirror:import-token mirror:token:add mirror:token:list mirror:token:refresh mirror:server">
      <h2>9. Artisan CLI Quick Reference <span class="tag tag-slate">Terminal Tools</span></h2>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Command</th><th>Description &amp; Useful Options</th></tr></thead>
          <tbody>
            <tr class="searchable-row"><td><code>php artisan mirror:install [--force] [--server=webuzo]</code></td><td>Publishes configuration, runs database migrations, auto-generates <code>MIRROR_API_KEY</code> in <code>.env</code>, removes any empty <code>0-byte</code> <code>public/favicon.ico</code> stub, and optionally writes server configs.</td></tr>
            <tr class="searchable-row"><td><code>php artisan mirror:health</code></td><td>Audits live reachability to <code>chatgpt.com</code>, egress IP, PHP <code>sha3-512</code> PoW, GD extension, Redis / fallback store, distributed locks, DB tables, and active pool accounts.</td></tr>
            <tr class="searchable-row"><td><code>php artisan mirror:import-token [file] [--name=] [--turnstile=]</code></td><td>Imports one or bulk accounts from a saved <code>token.txt</code> / <code>free.txt</code> (<code>/api/auth/session</code> JSON), cookies JSON, Netscape file, or multiline cookie dump.</td></tr>
            <tr class="searchable-row"><td><code>php artisan mirror:token:add [token] [--file=] [--name=]</code></td><td>Extracts, verifies upstream session validity, and saves a single ChatGPT token into the database pool.</td></tr>
            <tr class="searchable-row"><td><code>php artisan mirror:token:list</code></td><td>Displays table of all accounts, emails, plans, statuses, in-flight counts, lifetime served counts, and cooldowns.</td></tr>
            <tr class="searchable-row"><td><code>php artisan mirror:token:refresh [--force]</code></td><td>Acquires per-token distributed refresh locks and refreshes JWT <code>accessToken</code> values (ideal for a scheduled cron job).</td></tr>
            <tr class="searchable-row"><td><code>php artisan mirror:server {target} [--write] [--vhost] [--domain=] [--root=]</code></td><td>Writes <code>.htaccess</code> (<code>--write</code>) and VirtualHost templates (<code>--vhost</code>) for <code>apache</code>, <code>webuzo</code>, <code>nginx</code>, <code>litespeed</code>, <code>openlitespeed</code>, <code>caddy</code>, <code>frankenphp</code>, or <code>octane</code>.</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- 10. Troubleshooting Matrix -->
    <section class="section-card searchable" id="troubleshooting" data-keywords="troubleshooting errors 401 403 421 426 429 400 buffering sse timeout swagger redis turnstile work mode -wm favicon websocket">
      <h2>10. Troubleshooting &amp; Error Diagnostics <span class="tag tag-amber">FAQ</span></h2>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Symptom / Error</th><th>Cause</th><th>Exact Resolution</th></tr></thead>
          <tbody>
            <tr class="searchable-row"><td><strong><code>401 Unauthorized</code> even with valid Bearer key</strong></td><td>Apache / CGI / FastCGI stripped the <code>Authorization</code> header before PHP received it.</td><td>Run <code>php artisan mirror:server apache --write</code> to keep <code>RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]</code>, and in Webuzo/Apache VirtualHost include <code>CGIPassAuth On</code>. <code>PrepareMirrorRuntime</code> reads both <code>HTTP_AUTHORIZATION</code> &amp; <code>REDIRECT_HTTP_AUTHORIZATION</code> automatically.</td></tr>
            <tr class="searchable-row"><td><strong><code>421 Misdirected Request</code> on custom domain</strong></td><td>Incoming HTTP <code>Host</code> header does not match <code>APP_URL</code>, localhost, or <code>MIRROR_ALLOWED_HOSTS</code>.</td><td>Set <code>APP_URL=https://yourdomain.com</code> or add comma-separated domains to <code>MIRROR_ALLOWED_HOSTS</code> in <code>.env</code>.</td></tr>
            <tr class="searchable-row"><td><strong>Streaming chunks arrive all at once or time out at 60s</strong></td><td>Reverse proxy buffering, gzip/brotli compression, or low FastCGI/Apache/idle timeout.</td><td>Ensure <code>MIRROR_DISABLE_OUTPUT_COMPRESSION=true</code>, increase <code>Upstream SSE Idle Read Timeout</code> &amp; <code>Stream Max Execution</code> in Admin, set Apache <code>Timeout 300</code> / <code>no-gzip</code> or Nginx <code>fastcgi_buffering off</code> via <code>mirror:server</code>.</td></tr>
            <tr class="searchable-row"><td><strong><code>token.txt</code> rejected or upstream returns 401/403</strong></td><td>ChatGPT session expired, Cloudflare WAF blocked refresh, or Turnstile challenge token is required.</td><td>Grab a fresh <code>/api/auth/session</code> JSON in your browser and paste into Admin (or run <code>php artisan mirror:import-token</code>). If WAF transiently blocks refresh while a valid <code>accessToken</code> exists inside <code>token.txt</code>, Mirror saves via session bundle fallback cleanly.</td></tr>
            <tr class="searchable-row"><td><strong>Browser console shows <code>WebSocket 426</code> on <code>/p16/ws/user/*</code></strong></td><td>HTTP-only PHP workers (such as <code>php artisan serve</code> or standard PHP-FPM) cannot terminate WebSockets; PHP returns immediate <code>426</code> so workers do not block upstream.</td><td>Chat streaming works via SSE (<code>/backend-api/f/conversation</code>) automatically without WebSockets. If you need live WS relaying in production, enable the optional WebSocket proxy block in <code>resources/deploy/*</code>.</td></tr>
            <tr class="searchable-row"><td><strong>Repeated <code>/favicon.ico</code> hits queuing on local server</strong></td><td>Laravel ships an empty <code>0-byte</code> <code>public/favicon.ico</code> with no <code>Cache-Control</code> header, causing SPA route changes to re-fetch it.</td><td>Run <code>php artisan mirror:install</code> or remove the empty <code>0-byte</code> <code>public/favicon.ico</code> so Mirror caches the proxied icon cleanly on its pre-DB fast-path.</td></tr>
            <tr class="searchable-row"><td><strong><code>Test Redis Connection</code> says neither phpredis nor predis installed</strong></td><td>PHP lacks the <code>redis</code> extension and Composer does not yet include <code>predis/predis</code>.</td><td>Enable <code>phpredis</code> in Webuzo/panel PHP extensions or run <code>composer require predis/predis</code>, OR leave Redis in <code>auto</code>/<code>disabled</code> mode to use fallback cache safely.</td></tr>
            <tr class="searchable-row"><td><strong><code>400</code>: &ldquo;Assistant messages are read-only...&rdquo;</strong></td><td>Client modified or deleted an earlier assistant reply inside an existing conversation thread.</td><td>Only edit earlier <code>user</code> prompts (which triggers clean auto-rebase) or start a fresh conversation without reusing the previous <code>conversation_id</code>.</td></tr>
            <tr class="searchable-row"><td><strong><code>400 unsupported_parameter</code> on <code>-wm</code> model</strong></td><td>Chat Completions Work Mode (<code>*-wm</code>) is intentionally unsupported on OpenAI gateway routes.</td><td>Use standard ChatGPT slugs (<code>auto</code>, <code>gpt-4o</code>, <code>gpt-5-2</code>, etc.) or Custom GPT / Project IDs (<code>g-...</code>).</td></tr>
            <tr class="searchable-row"><td><strong><code>429 rate_limit_exceeded</code> with <code>Retry-After</code></strong></td><td>Either an upstream ChatGPT account entered pool cooldown OR optional Mirror gateway rate limiting is turned on.</td><td>Add more accounts to the pool for rotation, or adjust/disable Gateway Rate Limiting in <a href="{$safeAdminUrl}">Admin Dashboard</a> &rarr; <code>rate_limit_enabled</code>.</td></tr>
            <tr class="searchable-row"><td><strong><code>OPTIONS</code> preflight or Browser SDK fails CORS</strong></td><td><code>cors_allowed_origins</code> is restricted or disabled.</td><td>In Admin or <code>PUT {$safeRuntimePath}</code>, enable <code>cors_enabled</code> and include your frontend origin in <code>cors_allowed_origins</code> (or <code>*</code>).</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- 11. Native Mirror API, Binary Codecs & Challenges -->
    <section class="section-card searchable" id="native-api-codecs" data-keywords="native mirror api conversations files assets asset-content codecs loaf pngspeak gptgif gif89a onion challenge">
      <h2>11. Native Mirror API, Codecs &amp; Decoder Challenges <span class="tag tag-blue">/api/* Reference</span></h2>
      <p class="section-sub">Beyond OpenAI <code>/v1/*</code>, Mirror exposes stateful conversation management, signed asset links, binary text-in-media codecs, and interactive decoder challenges.</p>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Endpoint Group</th><th>Routes &amp; Methods</th><th>Capabilities</th></tr></thead>
          <tbody>
            <tr class="searchable-row"><td><strong>Conversations &amp; Branches</strong></td><td><code>GET/POST {$safeBaseUrl}/api/conversations</code><br><code>GET .../search?q=</code> &middot; <code>GET/PATCH/DELETE .../{id}</code><br><code>POST .../{id}/stop</code> &middot; <code>POST/GET .../{id}/branch|branches</code><br><code>GET .../{id}/export</code></td><td>Manage synced ChatGPT threads, create/switch branches, stream-stop active generations, search history, and export Markdown or JSON.</td></tr>
            <tr class="searchable-row"><td><strong>Multimodal Files &amp; Signed Assets</strong></td><td><code>POST {$safeBaseUrl}/api/files</code><br><code>GET {$safeBaseUrl}/api/assets</code><br><code>GET {$safeBaseUrl}/api/asset-content?ticket=...&amp;sig=...</code></td><td>Upload images/audio/files to ChatGPT upstream, browse cached assets, and serve HMAC-signed 7-day links revoked automatically on token rotation.</td></tr>
            <tr class="searchable-row"><td><strong>Playground Preferences &amp; Direct Chat</strong></td><td><code>GET/PUT {$safeBaseUrl}/api/settings/default-system-instructions</code><br><code>GET/PUT {$safeBaseUrl}/api/settings/hotkeys</code><br><code>POST {$safeBaseUrl}/api/chat</code> &middot; <code>GET /api/models</code> &middot; <code>GET /api/gpts</code></td><td>Persist Playground defaults/hotkeys cleanly and fetch enriched model/Custom GPT catalogs.</td></tr>
            <tr class="searchable-row"><td><strong>Binary Codecs Suite</strong></td><td><code>POST {$safeBaseUrl}/api/convert/{loaf|pngspeak|gptgif|gptgif-v4|gif89a|onion}/{encode|decode}</code><br><code>POST .../roundtrip</code> &middot; <code>.../gauntlet</code> &middot; <code>.../gpt-prompt</code></td><td>Encode/decode arbitrary payloads cleanly inside RGBA PNG, animated GIF89a, calibrated font tiles (GD required), LoaF SHA-256 archives, or 1–6 layer Onion chains.</td></tr>
            <tr class="searchable-row"><td><strong>Decoder Challenges</strong></td><td><code>POST {$safeBaseUrl}/api/decoder-challenges</code> &middot; <code>/kit</code><br><code>GET .../{id}/artifact</code> &middot; <code>POST .../{id}/verify</code></td><td>Generate randomized steganography/binary decoder challenges, download <code>.tar.gz</code> kits, and verify solutions against exact SHA/hex digests.</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- 12. SaaS Integration Hooks -->
    <section class="section-card searchable" id="saas-hooks" data-keywords="saas multi-tenant hooks Mirror authorizeAdminUsing authenticateApiKeyUsing resolveWebContextUsing observeBackendStreamUsing injectBrowserHtmlUsing">
      <h2>12. SaaS Multi-Tenant Integration Hooks (<code>Mirror</code>) <span class="tag tag-green">Host App Integration</span></h2>
      <p class="section-sub">Embed Laravel ChatGPT Mirror into any subscription SaaS without forking package files—register clean callbacks inside <code>AppServiceProvider::boot()</code>.</p>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Hook Method</th><th>Purpose</th></tr></thead>
          <tbody>
            <tr class="searchable-row"><td><code>Mirror::ignoreMigrations()</code> / <code>ignoreRoutes()</code></td><td>Disable automatic migration or route registration inside <code>AppServiceProvider::register()</code> when customizing tables or route mounts manually.</td></tr>
            <tr class="searchable-row"><td><code>Mirror::authorizeAdminUsing(\$cb)</code></td><td>Restrict <code>{$safeAdminPath}</code>, runtime settings, and diagnostics to specific SaaS admin roles (like Laravel Horizon).</td></tr>
            <tr class="searchable-row"><td><code>Mirror::authenticateApiKeyUsing(\$cb)</code></td><td>Validate per-customer/tenant Bearer tokens on <code>{$safeOpenAiPath}/*</code> against your SaaS database and attach billing/quota metadata.</td></tr>
            <tr class="searchable-row"><td><code>Mirror::shouldProxyRequestUsing(\$cb)</code></td><td>Gate web proxy routes dynamically by hostname or path while staying compatible with Laravel <code>php artisan route:cache</code>.</td></tr>
            <tr class="searchable-row"><td><code>Mirror::resolveWebContextUsing(\$cb)</code></td><td>Route each tenant/member to an assigned <code>MirrorToken</code>, remote node <code>upstream_url</code>, proxy, custom <code>base_path</code>, or workspace-busy gate.</td></tr>
            <tr class="searchable-row"><td><code>Mirror::customizeBrowserSessionUsing(\$cb)</code></td><td>Mask or customize the synthetic <code>/api/auth/session</code> profile/email/account returned to the ChatGPT browser frontend per user.</td></tr>
            <tr class="searchable-row"><td><code>Mirror::interceptBackendRequestUsing(\$cb)</code> / <code>observeBackendStreamUsing(\$cb)</code> / <code>filterBackendResponseUsing(\$cb)</code></td><td>Enforce pre-request quotas, meter live SSE response events on <code>/backend-api/*</code>, and isolate/filter conversation history lists per tenant.</td></tr>
            <tr class="searchable-row"><td><code>Mirror::injectBrowserHtmlUsing(\$cb)</code> / <code>filterBrowserResponseHeadersUsing(\$cb)</code></td><td>Inject isolated Shadow-DOM quota/navigation widgets into proxied HTML pages and customize response headers safely.</td></tr>
          </tbody>
        </table>
      </div>
      <div class="code-wrap" style="margin-top:14px">
        <button class="copy-btn" data-copy-target="saas-hooks-pre">Copy AppServiceProvider Example</button>
        <pre id="saas-hooks-pre">{$saasHookSample}</pre>
      </div>
    </section>
  </main>
</div>

<script>
(function () {
  var search = document.getElementById('help-search');
  var emptyNotice = document.getElementById('search-empty');
  var sections = Array.prototype.slice.call(document.querySelectorAll('main .searchable'));
  var tocLinks = Array.prototype.slice.call(document.querySelectorAll('.toc a[href^="#"]'));

  function setActiveToc(hash) {
    if (!hash) return;
    tocLinks.forEach(function (link) {
      link.classList.toggle('active-link', link.getAttribute('href') === hash);
    });
  }

  function scrollToTarget(hash, smooth) {
    if (!hash || hash.charAt(0) !== '#') return false;
    var target = document.getElementById(hash.slice(1));
    if (!target) return false;

    if (search && search.value.trim() !== '' && target.classList.contains('hidden-by-search')) {
      search.value = '';
      runFilter();
    }

    setActiveToc(hash);
    try {
      target.scrollIntoView({ behavior: smooth ? 'smooth' : 'auto', block: 'start' });
    } catch (_e) {
      target.scrollIntoView(true);
    }
    return true;
  }

  function runFilter() {
    var q = (search && search.value || '').trim().toLowerCase();
    var anyVisible = false;

    sections.forEach(function (sec) {
      if (!q) {
        sec.classList.remove('hidden-by-search');
        var rows = sec.querySelectorAll('.searchable-row');
        rows.forEach(function (r) { r.classList.remove('hidden-by-search'); });
        anyVisible = true;
        return;
      }

      var secMeta = (sec.getAttribute('data-keywords') || '') + ' ' + (sec.querySelector('h2') ? sec.querySelector('h2').textContent : '');
      var rows = Array.prototype.slice.call(sec.querySelectorAll('.searchable-row'));

      if (rows.length === 0) {
        var matchedSec = (secMeta + ' ' + sec.textContent).toLowerCase().indexOf(q) !== -1;
        sec.classList.toggle('hidden-by-search', !matchedSec);
        if (matchedSec) anyVisible = true;
        return;
      }

      var headerHit = secMeta.toLowerCase().indexOf(q) !== -1;
      var matchedAnyRow = false;
      rows.forEach(function (r) {
        var hit = headerHit || r.textContent.toLowerCase().indexOf(q) !== -1;
        r.classList.toggle('hidden-by-search', !hit);
        if (hit) matchedAnyRow = true;
      });
      sec.classList.toggle('hidden-by-search', !matchedAnyRow);
      if (matchedAnyRow) anyVisible = true;
    });

    if (emptyNotice) {
      emptyNotice.style.display = anyVisible ? 'none' : 'block';
    }
  }

  if (search) {
    search.addEventListener('input', runFilter);
  }

  tocLinks.forEach(function (link) {
    link.addEventListener('click', function (ev) {
      var href = link.getAttribute('href') || '';
      if (scrollToTarget(href, true)) {
        ev.preventDefault();
        if (window.history && typeof window.history.pushState === 'function') {
          window.history.pushState(null, '', href);
        } else {
          window.location.hash = href;
        }
      }
    });
  });

  window.addEventListener('hashchange', function () {
    scrollToTarget(window.location.hash, true);
  });

  var anchoredSections = Array.prototype.slice.call(document.querySelectorAll('main section[id]'));
  if ('IntersectionObserver' in window && anchoredSections.length > 0) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting && entry.target && entry.target.id) {
          setActiveToc('#' + entry.target.id);
        }
      });
    }, { rootMargin: '-90px 0px -65% 0px', threshold: 0.01 });
    anchoredSections.forEach(function (sec) { io.observe(sec); });
  }

  if (window.location.hash) {
    setTimeout(function () { scrollToTarget(window.location.hash, false); }, 30);
  } else {
    setActiveToc('#about');
  }

  function copyText(text, btn) {
    if (!text) return;
    var done = function () {
      var prev = btn.textContent;
      btn.textContent = 'Copied!';
      setTimeout(function () { btn.textContent = prev; }, 1400);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(function () {
        fallbackCopy(text, done);
      });
    } else {
      fallbackCopy(text, done);
    }
  }

  function fallbackCopy(text, cb) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); } catch (e) {}
    document.body.removeChild(ta);
    cb();
  }

  document.querySelectorAll('[data-copy-target]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var target = document.getElementById(btn.getAttribute('data-copy-target'));
      if (target) copyText(target.textContent || '', btn);
    });
  });

  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      copyText(btn.getAttribute('data-copy') || '', btn);
    });
  });
})();
</script>
</body>
</html>
HTML;
    }
}
