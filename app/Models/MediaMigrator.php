<?php
declare(strict_types=1);

final class MediaMigrator
{
    private const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    public static function countPending(PDO $pdo): int
    {
        $mediaSet = self::mediaPathSet($pdo);
        $pending = [];

        foreach ($pdo->query('SELECT featured_image, content, content_vi FROM posts') as $row) {
            $feat = trim((string)($row['featured_image'] ?? ''));
            if ($feat !== '' && !isset($mediaSet[$feat])) {
                $pending[$feat] = true;
            }
            foreach (['content', 'content_vi'] as $col) {
                foreach (self::extractHtmlImageSources((string)($row[$col] ?? '')) as $src) {
                    if (self::needsHtmlSrcMigration($src, $mediaSet)) {
                        $pending[$src] = true;
                    }
                }
            }
        }

        foreach ($pdo->query('SELECT content, content_vi FROM pages') as $row) {
            foreach (['content', 'content_vi'] as $col) {
                foreach (self::extractHtmlImageSources((string)($row[$col] ?? '')) as $src) {
                    if (self::needsHtmlSrcMigration($src, $mediaSet)) {
                        $pending[$src] = true;
                    }
                }
            }
        }

        foreach ($pdo->query('SELECT slug, image_path FROM categories') as $row) {
            $img = trim((string)($row['image_path'] ?? ''));
            if ($img === '') {
                $default = ContentRepository::defaultCategoryBanner((string)$row['slug']);
                if ($default !== null && !isset($mediaSet[$default])) {
                    $pending[$default] = true;
                }
            } elseif (!isset($mediaSet[$img])) {
                $pending[$img] = true;
            }
        }

        $settingsStmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('site_logo','site_favicon','hero_image','about_image')");
        $settingMap = [];
        foreach ($settingsStmt as $row) {
            $settingMap[$row['setting_key']] = trim((string)$row['setting_value']);
        }
        foreach (['site_logo', 'site_favicon', 'hero_image', 'about_image'] as $key) {
            $val = $settingMap[$key] ?? '';
            if ($val === '' && $key === 'about_image') {
                $val = 'img/dafd16468def0db154fe.jpg';
            }
            if ($val !== '' && !isset($mediaSet[$val])) {
                $pending[$val] = true;
            }
        }

        return count($pending);
    }

    public static function migrateAll(PDO $pdo, string $rootPath): array
    {
        $stats = ['imported' => 0, 'updated' => 0, 'failed' => 0, 'errors' => []];
        $cache = [];
        $mediaSet = self::mediaPathSet($pdo);

        $resolve = static function (string $source, string $altText = '') use ($pdo, $rootPath, &$cache, &$mediaSet, &$stats): ?string {
            $source = trim($source);
            if ($source === '') return null;
            if (isset($cache[$source])) return $cache[$source];

            $normalizedLocal = self::normalizeLocalPath($source);
            if ($normalizedLocal !== null && isset($mediaSet[$normalizedLocal])) {
                return $cache[$source] = $normalizedLocal;
            }

            try {
                $imported = self::importSource($pdo, $rootPath, $source, $altText, $mediaSet);
                if ($imported !== null) {
                    if ($imported['created']) $stats['imported']++;
                    $mediaSet[$imported['path']] = true;
                    return $cache[$source] = $imported['path'];
                }
            } catch (Throwable $e) {
                $stats['failed']++;
                $stats['errors'][] = $source . ': ' . $e->getMessage();
            }
            return null;
        };

        // 1. Migrate posts featured_image, content, content_vi
        $updatePost = $pdo->prepare('UPDATE posts SET featured_image=?, content=?, content_vi=? WHERE id=?');
        foreach ($pdo->query('SELECT id, title, featured_image, content, content_vi FROM posts')->fetchAll() as $post) {
            $changed = false;
            $feat = trim((string)($post['featured_image'] ?? ''));
            $newFeat = $feat;
            if ($feat !== '' && !isset($mediaSet[$feat])) {
                $migrated = $resolve($feat, (string)$post['title']);
                if ($migrated !== null && $migrated !== $feat) {
                    $newFeat = $migrated;
                    $changed = true;
                }
            }
            $newContent = self::rewriteHtmlImages((string)($post['content'] ?? ''), $mediaSet, $resolve, $contentChanged);
            $newContentVi = self::rewriteHtmlImages((string)($post['content_vi'] ?? ''), $mediaSet, $resolve, $contentViChanged);
            if ($changed || $contentChanged || $contentViChanged) {
                $updatePost->execute([$newFeat !== '' ? $newFeat : null, $newContent, $newContentVi, (int)$post['id']]);
                $stats['updated']++;
            }
        }

        // 2. Migrate pages content, content_vi
        $updatePage = $pdo->prepare('UPDATE pages SET content=?, content_vi=? WHERE id=?');
        foreach ($pdo->query('SELECT id, content, content_vi FROM pages')->fetchAll() as $page) {
            $newContent = self::rewriteHtmlImages((string)($page['content'] ?? ''), $mediaSet, $resolve, $c1);
            $newContentVi = self::rewriteHtmlImages((string)($page['content_vi'] ?? ''), $mediaSet, $resolve, $c2);
            if ($c1 || $c2) {
                $updatePage->execute([$newContent, $newContentVi, (int)$page['id']]);
                $stats['updated']++;
            }
        }

        // 3. Migrate categories image_path (including default category banners)
        $updateCat = $pdo->prepare('UPDATE categories SET image_path=? WHERE id=?');
        foreach ($pdo->query('SELECT id, name, slug, image_path FROM categories')->fetchAll() as $cat) {
            $img = trim((string)($cat['image_path'] ?? ''));
            $source = $img !== '' ? $img : (ContentRepository::defaultCategoryBanner((string)$cat['slug']) ?? '');
            if ($source !== '' && ($img === '' || !isset($mediaSet[$img]))) {
                $migrated = $resolve($source, (string)$cat['name'] . ' banner');
                if ($migrated !== null && $migrated !== $img) {
                    $updateCat->execute([$migrated, (int)$cat['id']]);
                    $stats['updated']++;
                }
            }
        }

        // 4. Migrate settings hero_image and about_image
        $upsertSetting = $pdo->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
        $settingMap = [];
        foreach ($pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('site_logo','site_favicon','hero_image','about_image')") as $row) {
            $settingMap[$row['setting_key']] = trim((string)$row['setting_value']);
        }
        foreach (['site_logo' => 'Site logo', 'site_favicon' => 'Site favicon', 'hero_image' => 'Hero banner', 'about_image' => 'Linh portrait'] as $key => $alt) {
            $val = $settingMap[$key] ?? '';
            $source = $val !== '' ? $val : ($key === 'about_image' ? 'img/dafd16468def0db154fe.jpg' : '');
            if ($source !== '' && ($val === '' || !isset($mediaSet[$val]))) {
                $migrated = $resolve($source, $alt);
                if ($migrated !== null && $migrated !== $val) {
                    $upsertSetting->execute([$key, $migrated]);
                    $stats['updated']++;
                }
            }
        }

        return $stats;
    }

    public static function importLocalFile(PDO $pdo, string $rootPath, string $relativeSource, string $altText = ''): ?string
    {
        $mediaSet = self::mediaPathSet($pdo);
        $imported = self::importSource($pdo, $rootPath, $relativeSource, $altText, $mediaSet);
        return $imported['path'] ?? null;
    }

    private static function mediaPathSet(PDO $pdo): array
    {
        $set = [];
        foreach ($pdo->query('SELECT file_path FROM media') as $row) {
            $set[(string)$row['file_path']] = true;
        }
        return $set;
    }

    private static function normalizeLocalPath(string $src): ?string
    {
        $path = trim((string)(parse_url($src, PHP_URL_PATH) ?: $src));
        if ($path === '' || preg_match('~^https?://~i', $src)) return null;
        if (preg_match('~(?:^|/)(storage/uploads/.+|img/[^/?#]+)$~', $path, $m)) {
            $candidate = $m[1];
            if (!str_contains($candidate, '..')) return $candidate;
        }
        return null;
    }

    private static function extractHtmlImageSources(string $html): array
    {
        if ($html === '' || stripos($html, '<img') === false) return [];
        $sources = [];
        if (preg_match_all('~<img\b[^>]*\bsrc=(["\'])([^"\']+)\1~i', $html, $matches)) {
            foreach ($matches[2] as $src) {
                $src = html_entity_decode(trim($src), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if ($src !== '') $sources[] = $src;
            }
        }
        return array_values(array_unique($sources));
    }

    private static function needsHtmlSrcMigration(string $src, array $mediaSet): bool
    {
        if (preg_match('~^https?://~i', $src)) return true;
        $local = self::normalizeLocalPath($src);
        if ($local !== null && !isset($mediaSet[$local])) return true;
        return false;
    }

    private static function rewriteHtmlImages(string $html, array $mediaSet, callable $resolve, ?bool &$changed = false): string
    {
        $changed = false;
        if ($html === '' || stripos($html, '<img') === false) return $html;

        return (string)preg_replace_callback(
            '~(<img\b[^>]*\bsrc=)(["\'])([^"\']+)\2~i',
            static function (array $m) use ($mediaSet, $resolve, &$changed): string {
                $rawSrc = html_entity_decode(trim($m[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (!self::needsHtmlSrcMigration($rawSrc, $mediaSet)) return $m[0];
                $newPath = $resolve($rawSrc, '');
                if ($newPath === null) return $m[0];
                $changed = true;
                return $m[1] . $m[2] . e(media_url($newPath)) . $m[2];
            },
            $html
        );
    }

    private static function importSource(PDO $pdo, string $rootPath, string $source, string $altText, array $mediaSet): ?array
    {
        $localRel = self::normalizeLocalPath($source);
        if ($localRel !== null) {
            $fullLocal = rtrim($rootPath, '/') . '/' . ltrim($localRel, '/');
            if (!is_file($fullLocal)) return null;
            if (str_starts_with($localRel, 'storage/uploads/')) {
                if (isset($mediaSet[$localRel])) {
                    return ['path' => $localRel, 'created' => false];
                }
                return self::registerExistingFile($pdo, $fullLocal, $localRel, basename($fullLocal), $altText);
            }
            return self::storeBytesAsMedia($pdo, $rootPath, (string)file_get_contents($fullLocal), basename($fullLocal), $altText);
        }

        if (!preg_match('~^https?://~i', $source) || !filter_var($source, FILTER_VALIDATE_URL)) {
            return null;
        }

        $maxBytes = max(1, (int)envv('UPLOAD_MAX_MB', '8')) * 1024 * 1024;
        $bytes = self::downloadRemoteBytes($source, $maxBytes);
        if ($bytes === null || $bytes === '') {
            throw new RuntimeException('Không tải được ảnh từ URL.');
        }

        $urlPath = (string)(parse_url($source, PHP_URL_PATH) ?: '');
        $origName = basename($urlPath);
        if ($origName === '' || $origName === '/') $origName = 'imported-image';
        return self::storeBytesAsMedia($pdo, $rootPath, $bytes, $origName, $altText);
    }

    private static function downloadRemoteBytes(string $url, int $maxBytes): ?string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            $data = '';
            $overflow = false;
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => 18,
                CURLOPT_USERAGENT => 'HealthyWithLinhCMS/1.0',
                CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$data, &$overflow, $maxBytes): int {
                    if (strlen($data) + strlen($chunk) > $maxBytes) {
                        $overflow = true;
                        return 0;
                    }
                    $data .= $chunk;
                    return strlen($chunk);
                },
            ]);
            $ok = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($overflow) throw new RuntimeException('Ảnh vượt quá dung lượng cho phép.');
            if (!$ok || $code < 200 || $code >= 300) return null;
            return $data;
        }

        $ctx = stream_context_create([
            'http' => [
                'timeout' => 15,
                'follow_location' => 1,
                'max_redirects' => 5,
                'header' => "User-Agent: HealthyWithLinhCMS/1.0\r\n",
            ],
        ]);
        $data = @file_get_contents($url, false, $ctx, 0, $maxBytes + 1);
        if ($data === false) return null;
        if (strlen($data) > $maxBytes) throw new RuntimeException('Ảnh vượt quá dung lượng cho phép.');
        return $data;
    }

    private static function storeBytesAsMedia(PDO $pdo, string $rootPath, string $bytes, string $originalName, string $altText): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'linh_media_');
        if ($tmp === false) throw new RuntimeException('Không tạo được tệp tạm.');
        try {
            file_put_contents($tmp, $bytes);
            $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
            if (!isset(self::MIME_EXTENSIONS[$mime]) || !@getimagesize($tmp)) {
                throw new RuntimeException('Tệp tải về không phải ảnh hợp lệ.');
            }
            $ext = self::MIME_EXTENSIONS[$mime];
            $hashName = substr(hash('sha256', $bytes), 0, 24) . '.' . $ext;
            $folder = 'storage/uploads/' . date('Y/m');
            $relative = $folder . '/' . $hashName;

            // Check if identical file already exists anywhere in media table
            $existing = $pdo->prepare('SELECT file_path FROM media WHERE file_name=? LIMIT 1');
            $existing->execute([$hashName]);
            $existingPath = $existing->fetchColumn();
            if ($existingPath !== false && is_file(rtrim($rootPath, '/') . '/' . $existingPath)) {
                return ['path' => (string)$existingPath, 'created' => false];
            }

            $dir = rtrim($rootPath, '/') . '/' . $folder;
            if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
                throw new RuntimeException('Không tạo được thư mục lưu ảnh.');
            }
            $dest = $dir . '/' . $hashName;
            if (!is_file($dest) && file_put_contents($dest, $bytes) === false) {
                throw new RuntimeException('Không lưu được ảnh vào thư viện media.');
            }
            if (!str_contains($originalName, '.')) {
                $originalName .= '.' . $ext;
            }
            return self::registerExistingFile($pdo, $dest, $relative, $originalName, $altText, $mime, strlen($bytes));
        } finally {
            if (is_file($tmp)) @unlink($tmp);
        }
    }

    private static function registerExistingFile(PDO $pdo, string $fullPath, string $relative, string $originalName, string $altText, ?string $mime = null, ?int $size = null): array
    {
        $mime = $mime ?: (string)(new finfo(FILEINFO_MIME_TYPE))->file($fullPath);
        if (!isset(self::MIME_EXTENSIONS[$mime])) {
            throw new RuntimeException('Định dạng ảnh không được hỗ trợ.');
        }
        $size = $size ?? (int)filesize($fullPath);
        $fileName = basename($relative);
        $check = $pdo->prepare('SELECT file_path FROM media WHERE file_path=? LIMIT 1');
        $check->execute([$relative]);
        if ($check->fetchColumn() !== false) {
            return ['path' => $relative, 'created' => false];
        }
        $pdo->prepare('INSERT INTO media (file_name, original_name, file_path, mime_type, file_size, alt_text) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$fileName, mb_substr($originalName, 0, 255), $relative, $mime, $size, mb_substr(trim($altText), 0, 255)]);
        return ['path' => $relative, 'created' => true];
    }
}
