<?php
declare(strict_types=1);

$rootPath = dirname(__DIR__);
$envPath = $rootPath . '/.env';
if (is_file($envPath)) {
    foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $value = trim(trim($value), "\"'");
        $_ENV[trim($key)] = $value;
        putenv(trim($key) . '=' . $value);
    }
}

function envv(string $key, string $fallback = ''): string { return (string)($_ENV[$key] ?? getenv($key) ?: $fallback); }
function db(): PDO {
    static $pdo;
    if ($pdo instanceof PDO) return $pdo;
    $dsn = 'mysql:host=' . envv('DB_HOST', '127.0.0.1') . ';port=' . envv('DB_PORT', '3306') . ';dbname=' . envv('DB_NAME', 'linhweb_cms') . ';charset=utf8mb4';
    try {
        $pdo = new PDO($dsn, envv('DB_USER', 'root'), envv('DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
        return $pdo;
    } catch (PDOException $e) {
        http_response_code(503);
        $detail = envv('APP_DEBUG') === 'true' ? '<pre>' . e($e->getMessage()) . '</pre>' : '';
        exit('<!doctype html><meta charset="utf-8"><h1>Chưa kết nối được MySQL</h1><p>Hãy bật MySQL trong XAMPP, kiểm tra .env, rồi mở <a href="install">trình cài đặt</a>.</p>' . $detail);
    }
}

$docRoot = str_replace('\\', '/', rtrim((string)(realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? '')) ?: ''), '/'));
$appRoot = str_replace('\\', '/', rtrim((string)(realpath($rootPath) ?: $rootPath), '/'));
if ($docRoot !== '' && ($appRoot === $docRoot || str_starts_with($appRoot, $docRoot . '/'))) {
    $basePath = substr($appRoot, strlen($docRoot));
} else {
    $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $basePath = $scriptName !== ''
        ? (dirname($scriptName) === '/' ? '' : rtrim(dirname($scriptName), '/'))
        : (parse_url(envv('APP_URL', 'http://localhost'), PHP_URL_PATH) ?: '');
}
$basePath = rtrim($basePath, '/');
$sessionName = preg_replace('/[^A-Za-z0-9_-]/', '', envv('SESSION_NAME', 'linhweb_session')) ?: 'linhweb_session';
session_name($sessionName);
session_set_cookie_params(['httponly' => true, 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'samesite' => 'Lax', 'path' => $basePath ?: '/']);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: SAMEORIGIN');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

function e(?string $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function url(string $route = '', array $params = []): string {
    global $basePath;
    $route = trim($route, '/');
    if ($route === '') {
        $path = ($basePath !== '' ? $basePath : '') . '/';
        return $path . ($params ? '?' . http_build_query($params) : '');
    }
    if ($route === 'blog') {
        $path = $basePath . '/blog/';
        return $path . ($params ? '?' . http_build_query($params) : '');
    }
    if (in_array($route, ['post', 'category', 'page'], true) && isset($params['slug'])) {
        $slug = (string)$params['slug'];
        unset($params['slug']);
        $path = $basePath . '/' . $route . '/' . rawurlencode($slug) . '/';
        return $path . ($params ? '?' . http_build_query($params) : '');
    }
    $segments = array_map('rawurlencode', explode('/', $route));
    $path = $basePath . '/' . implode('/', $segments);
    return $path . ($params ? '?' . http_build_query($params) : '');
}
function media_url(?string $path): string {
    global $basePath;
    if (!$path) return $basePath . '/img/dafd16468def0db154fe.jpg';
    return str_starts_with($path, 'http://') || str_starts_with($path, 'https://') ? $path : $basePath . '/' . ltrim($path, '/');
}
function csrf_token(): string { return $_SESSION['_csrf'] ??= bin2hex(random_bytes(32)); }
function verify_csrf(): void {
    $token = (string)($_POST['_csrf'] ?? '');
    if (!hash_equals(csrf_token(), $token)) { http_response_code(419); exit('Phiên làm việc hết hạn. Vui lòng quay lại và thử lại.'); }
}
function flash(string $message, string $type = 'success'): void { $_SESSION['_flash'] = [$message, $type]; }
function take_flash(): ?array { $item = $_SESSION['_flash'] ?? null; unset($_SESSION['_flash']); return $item; }
function redirect(string $route = '', array $params = []): never { header('Location: ' . url($route, $params)); exit; }
function require_admin(): void { if (empty($_SESSION['admin_id'])) redirect('login'); }
function setting(string $key, string $default = ''): string {
    static $values;
    if ($values === null) {
        $values = [];
        try { foreach (db()->query('SELECT setting_key, setting_value FROM settings') as $row) $values[$row['setting_key']] = $row['setting_value']; } catch (Throwable $e) { /* Installer has not created tables yet. */ }
    }
    return (string)($values[$key] ?? $default);
}
function slugify(string $text): string {
    $text = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text;
    $text = strtolower(trim($text));
    return trim(preg_replace('/[^a-z0-9]+/', '-', $text) ?? '', '-') ?: 'bai-viet';
}
function clean_html(string $html): string {
    $allowed = ['p','br','strong','b','em','i','u','s','h2','h3','h4','ul','ol','li','blockquote','a','img','figure','figcaption','hr','span','div','pre','code','sub','sup','table','thead','tbody','tr','th','td'];
    $allowedClasses = ['align-left','align-center','align-right','align-wide','editor-figure'];
    if (!class_exists(DOMDocument::class)) return nl2br(e(strip_tags($html)));
    $dom = new DOMDocument('1.0', 'UTF-8');
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8" ?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    $cleanClass = static function (string $raw) use ($allowedClasses): string {
        $kept = [];
        foreach (preg_split('/\s+/', trim($raw)) ?: [] as $cls) {
            if ($cls !== '' && in_array($cls, $allowedClasses, true)) $kept[] = $cls;
        }
        return implode(' ', array_unique($kept));
    };
    $cleanStyle = static function (string $raw, string $tag): string {
        $kept = [];
        foreach (explode(';', $raw) as $decl) {
            if (!str_contains($decl, ':')) continue;
            [$prop, $val] = explode(':', $decl, 2);
            $prop = strtolower(trim($prop));
            $val = trim($val);
            if ($val === '' || preg_match('/expression|url\s*\(|javascript:/i', $val)) continue;
            if ($prop === 'text-align' && in_array(strtolower($val), ['left','center','right','justify'], true)) {
                $kept['text-align'] = strtolower($val);
            } elseif (($prop === 'width' || $prop === 'max-width') && in_array($tag, ['img','figure','table'], true) && preg_match('/^\d{1,4}(?:\.\d+)?(?:%|px)$/', $val)) {
                $kept[$prop] = $val;
            } elseif (($prop === 'color' || $prop === 'background-color') && (preg_match('/^#[0-9a-f]{3,6}$/i', $val) || preg_match('/^rgb\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*\)$/i', $val))) {
                $kept[$prop] = $val;
            }
        }
        $out = [];
        foreach ($kept as $k => $v) $out[] = $k . ':' . $v;
        return implode(';', $out);
    };
    $walk = function (DOMNode $node) use (&$walk, $allowed, $cleanClass, $cleanStyle): string {
        if ($node instanceof DOMText) return e($node->nodeValue);
        if (!$node instanceof DOMElement) { $s=''; foreach ($node->childNodes as $child) $s .= $walk($child); return $s; }
        $tag = strtolower($node->tagName);
        if (in_array($tag, ['script', 'style', 'iframe', 'object', 'svg', 'math'], true)) return '';
        $inside = ''; foreach ($node->childNodes as $child) $inside .= $walk($child);
        if (!in_array($tag, $allowed, true)) return $inside;
        $attrs = '';
        if ($tag === 'a') {
            $href = trim($node->getAttribute('href'));
            if (preg_match('~^(https?://|mailto:|/(?!/)|#)~i', $href)) {
                $attrs = ' href="' . e($href) . '"';
                if (strtolower(trim($node->getAttribute('target'))) === '_blank') {
                    $attrs .= ' target="_blank" rel="noopener noreferrer nofollow"';
                } else {
                    $attrs .= ' rel="nofollow noopener"';
                }
            }
        } elseif ($tag === 'img') {
            $src = trim($node->getAttribute('src'));
            if (!preg_match('~^(https?://|/(?!/)|storage/|img/)~i', $src)) return '';
            $attrs = ' src="' . e($src) . '" alt="' . e($node->getAttribute('alt')) . '" loading="lazy"';
            $widthAttr = trim($node->getAttribute('width'));
            if (preg_match('/^\d{1,4}$/', $widthAttr)) $attrs .= ' width="' . e($widthAttr) . '"';
        }
        $cls = $cleanClass($node->getAttribute('class'));
        if ($cls !== '') $attrs .= ' class="' . e($cls) . '"';
        $sty = $cleanStyle($node->getAttribute('style'), $tag);
        if ($sty !== '') $attrs .= ' style="' . e($sty) . '"';
        if ($tag === 'br' || $tag === 'hr' || $tag === 'img') return '<' . $tag . $attrs . '>';
        return '<' . $tag . $attrs . '>' . $inside . '</' . $tag . '>';
    };
    $result = ''; $wrapper = $dom->getElementsByTagName('div')->item(0);
    if ($wrapper) foreach ($wrapper->childNodes as $child) $result .= $walk($child);
    return $result;
}
function render_admin(string $title, string $content, string $active = ''): void { global $basePath; require dirname(__DIR__) . '/app/Views/admin-layout.php'; }
function render_front(string $title, string $content, string $description = ''): void { global $basePath; require dirname(__DIR__) . '/app/Views/front-layout.php'; }
function rate_limit(string $key, int $limit, int $seconds): bool {
    $now = time(); $bucket = $_SESSION['_rate'][$key] ?? ['start' => $now, 'count' => 0];
    if ($now - (int)$bucket['start'] > $seconds) $bucket = ['start' => $now, 'count' => 0];
    $bucket['count']++; $_SESSION['_rate'][$key] = $bucket;
    return $bucket['count'] <= $limit;
}
