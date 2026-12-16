<?php
declare(strict_types=1);

final class DatabaseImporter
{
    public const REQUIRED_TABLES = [
        'admins',
        'categories',
        'posts',
        'pages',
        'menu_items',
        'media',
        'settings',
        'subscribers',
        'login_attempts',
        'newsletter_attempts',
    ];

    public static function connectForSetup(): PDO
    {
        $host = preg_replace('/[^A-Za-z0-9_.:-]/', '', envv('DB_HOST', '127.0.0.1'));
        $port = preg_replace('/\D/', '', envv('DB_PORT', '3306')) ?: '3306';
        $name = envv('DB_NAME', 'linhweb_cms');
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $name)) {
            throw new RuntimeException('DB_NAME chỉ được chứa chữ, số, dấu gạch dưới hoặc gạch ngang.');
        }

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
        try {
            return new PDO($dsn, envv('DB_USER', 'root'), envv('DB_PASS'), $options);
        } catch (PDOException $e) {
            // Code 1049 = Unknown database (common on local XAMPP before DB exists).
            // Shared hosting usually pre-creates the DB and denies CREATE DATABASE.
            $driverCode = (int)($e->errorInfo[1] ?? 0);
            if ($driverCode !== 1049 && !str_contains($e->getMessage(), '1049')) {
                throw $e;
            }
            $server = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", envv('DB_USER', 'root'), envv('DB_PASS'), $options);
            $server->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            return new PDO($dsn, envv('DB_USER', 'root'), envv('DB_PASS'), $options);
        }
    }

    public static function inspect(?PDO $pdo = null): array
    {
        $info = [
            'connected' => false,
            'error' => null,
            'db_name' => envv('DB_NAME', 'linhweb_cms'),
            'server_version' => '',
            'existing_tables' => [],
            'missing_tables' => self::REQUIRED_TABLES,
            'total_tables' => 0,
            'is_empty' => true,
            'has_admin' => false,
            'needs_setup' => true,
        ];

        try {
            $pdo = $pdo ?? self::connectForSetup();
            $info['connected'] = true;
            $info['server_version'] = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
            $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
            $tables = array_map('strval', $tables ?: []);
            $info['existing_tables'] = $tables;
            $info['total_tables'] = count($tables);
            $info['is_empty'] = count($tables) === 0;
            $info['missing_tables'] = array_values(array_diff(self::REQUIRED_TABLES, $tables));
            if (in_array('admins', $tables, true)) {
                $info['has_admin'] = (int)$pdo->query('SELECT COUNT(*) FROM `admins`')->fetchColumn() > 0;
            }
            $info['needs_setup'] = !empty($info['missing_tables']) || !$info['has_admin'];
        } catch (Throwable $e) {
            $info['error'] = $e->getMessage();
        }

        return $info;
    }

    public static function normalizeSqlForCompatibility(string $sql): string
    {
        // Strip UTF-8 BOM
        if (str_starts_with($sql, "\xEF\xBB\xBF")) {
            $sql = substr($sql, 3);
        }
        $sql = str_replace(["\r\n", "\r"], "\n", $sql);

        // Replace MySQL 8.0+ / MariaDB 11+ collations with universally supported utf8mb4_unicode_ci
        $sql = preg_replace('/utf8mb4_0900_[a-z0-9_]+/i', 'utf8mb4_unicode_ci', $sql) ?? $sql;
        $sql = preg_replace('/utf8mb4_uca\d+_[a-z0-9_]+/i', 'utf8mb4_unicode_ci', $sql) ?? $sql;
        $sql = preg_replace('/utf8mb3_([a-z0-9_]+)/i', 'utf8_$1', $sql) ?? $sql;
        $sql = preg_replace('/\butf8mb3\b/i', 'utf8', $sql) ?? $sql;

        // Remove DEFINER clauses that fail on shared hosting without SUPER privilege
        $sql = preg_replace('/DEFINER\s*=\s*`[^`]+`@`[^`]+`\s*/i', '', $sql) ?? $sql;

        // Shrink over-long unique key columns from legacy dumps for 767-byte InnoDB limit (MySQL 5.5/5.6)
        $sql = preg_replace('/(`(?:slug|file_path)`\s+VARCHAR\()\s*(?:2[0-9]{2}|[3-9][0-9]{2})\s*(\))/i', '$1190$2', $sql) ?? $sql;

        return $sql;
    }

    public static function splitSqlStatements(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $len = strlen($sql);
        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $next = $i + 1 < $len ? $sql[$i + 1] : '';

            if (!$inSingle && !$inDouble && !$inBacktick) {
                // Line comment: -- ... or # ...
                if (($ch === '-' && $next === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2]))) || $ch === '#') {
                    while ($i < $len && $sql[$i] !== "\n") $i++;
                    continue;
                }
                // Block comment: /* ... */ (keep MySQL conditional /*! ... */ only if needed; skip plain comments)
                if ($ch === '/' && $next === '*') {
                    $isConditional = ($i + 2 < $len && $sql[$i + 2] === '!');
                    if (!$isConditional) {
                        $i += 2;
                        while ($i + 1 < $len && !($sql[$i] === '*' && $sql[$i + 1] === '/')) $i++;
                        $i++;
                        continue;
                    }
                }
                if ($ch === ';') {
                    $trimmed = trim($buffer);
                    if ($trimmed !== '') $statements[] = $trimmed;
                    $buffer = '';
                    continue;
                }
            }

            if ($ch === '\\' && ($inSingle || $inDouble) && $i + 1 < $len) {
                $buffer .= $ch . $next;
                $i++;
                continue;
            }
            if ($ch === "'" && !$inDouble && !$inBacktick) {
                $inSingle = !$inSingle;
            } elseif ($ch === '"' && !$inSingle && !$inBacktick) {
                $inDouble = !$inDouble;
            } elseif ($ch === '`' && !$inSingle && !$inDouble) {
                $inBacktick = !$inBacktick;
            }

            $buffer .= $ch;
        }

        $trimmed = trim($buffer);
        if ($trimmed !== '') $statements[] = $trimmed;
        return $statements;
    }

    public static function importSchema(PDO $pdo, string $schemaPath): int
    {
        if (!is_file($schemaPath)) {
            throw new RuntimeException('Không tìm thấy file cấu trúc database/schema.sql.');
        }
        $sql = self::normalizeSqlForCompatibility((string)file_get_contents($schemaPath));
        $statements = self::splitSqlStatements($sql);
        $executed = 0;
        $pdo->exec('SET NAMES utf8mb4');
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($statements as $stmt) {
                $pdo->exec($stmt);
                $executed++;
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
        return $executed;
    }

    public static function importInitialData(PDO $pdo, string $rootPath, string $username, string $password): array
    {
        $username = trim($username);
        if (!preg_match('/^[A-Za-z0-9_.-]{3,80}$/', $username)) {
            throw new RuntimeException('Tên đăng nhập cần từ 3–80 ký tự, chỉ gồm chữ, số, dấu chấm, gạch ngang hoặc gạch dưới.');
        }
        if (strlen($password) < 8) {
            throw new RuntimeException('Mật khẩu quản trị phải có ít nhất 8 ký tự (khuyên dùng từ 12 ký tự trở lên).');
        }

        self::importSchema($pdo, rtrim($rootPath, '/') . '/database/schema.sql');

        if ((int)$pdo->query('SELECT COUNT(*) FROM `admins`')->fetchColumn() > 0) {
            throw new RuntimeException('Database đã có tài khoản quản trị. Trình import đã khóa để bảo vệ dữ liệu hiện có.');
        }

        require_once rtrim($rootPath, '/') . '/app/Models/ContentRepository.php';
        require_once rtrim($rootPath, '/') . '/app/Models/MediaMigrator.php';

        $safeImportMedia = static function (string $relPath, string $alt) use ($pdo, $rootPath): string {
            try {
                $imported = MediaMigrator::importLocalFile($pdo, $rootPath, $relPath, $alt);
                if ($imported !== null) return $imported;
            } catch (Throwable $e) {
                // Fallback to static path if storage/uploads is not writable on host yet.
            }
            return $relPath;
        };

        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO `admins` (`username`, `password_hash`) VALUES (?, ?)')
                ->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);

            $categoryRows = [
                ['Buddhism in Me', 'Phật Pháp Trong Tôi', 'buddhism', 'img/59979e5305fa85a4dceb.jpg'],
                ['Business & Career', 'Sự Nghiệp & Kinh Doanh', 'business', 'img/11ebd42a4f83cfdd9692.jpg'],
                ['Health & Wellness', 'Sức Khỏe & Lối Sống', 'health', 'img/93a8bc6c27c5a79bfed4.jpg'],
                ['Love Life', 'Cuộc Sống & Tình Yêu', 'love-life', 'img/b47cfcb96710e74ebe01.jpg'],
                ['Personal Story', 'Câu Chuyện Cá Nhân', 'personal-story', 'img/b9f97042ebeb6bb532fa.jpg'],
            ];
            $catIds = [];
            $existingCats = (int)$pdo->query('SELECT COUNT(*) FROM `categories`')->fetchColumn();
            if ($existingCats === 0) {
                $catStmt = $pdo->prepare('INSERT INTO `categories` (`name`, `name_vi`, `slug`, `image_path`, `sort_order`, `created_at`) VALUES (?, ?, ?, ?, ?, NOW())');
                foreach ($categoryRows as $i => [$en, $vi, $slug, $bannerFile]) {
                    $bannerMedia = $safeImportMedia($bannerFile, $en . ' banner');
                    $catStmt->execute([$en, $vi, $slug, $bannerMedia, $i]);
                    $catIds[$slug] = (int)$pdo->lastInsertId();
                }
            } else {
                foreach ($pdo->query('SELECT id, slug FROM `categories`') as $row) {
                    $catIds[(string)$row['slug']] = (int)$row['id'];
                }
            }

            $aboutMedia = $safeImportMedia('img/dafd16468def0db154fe.jpg', 'Linh portrait');
            $settings = [
                'site_title' => 'Healthy with Linh',
                'site_tagline' => 'Mindful living · Wellness · Personal stories',
                'site_logo' => '',
                'site_favicon' => '',
                'hero_title' => 'Healthy with Linh',
                'hero_text_en' => 'A cozy corner dedicated to mindful living, wholesome wellness, career growth and stories from Vietnam to Europe.',
                'hero_text_vi' => 'Góc nhỏ bình yên chia sẻ lối sống tỉnh thức, sức khỏe, sự nghiệp và hành trình từ Việt Nam đến châu Âu.',
                'hero_image' => '',
                'about_image' => $aboutMedia,
                'home_intro_en' => 'Latest stories',
                'home_intro_vi' => 'Bài viết mới nhất',
                'primary_color' => '#4f9faa',
                'secondary_color' => '#BAE9EF',
                'secondary2_color' => '#FBFB9B',
                'secondary3_color' => '#f7f7f0',
                'button_color' => '#1c1c1c',
                'form_color' => '#ffffff',
                'font_heading' => 'Cormorant Garamond',
                'font_body' => 'Lora',
                'about_en' => 'Vietnamese woman living in Europe, exploring a healthier, more mindful and meaningful way of life.',
                'about_vi' => 'Cô gái Việt Nam đang sống tại châu Âu, trên hành trình khám phá một lối sống khỏe mạnh, tỉnh thức và ý nghĩa hơn.',
                'contact_email' => 'Linhhoang.mindfulness@gmail.com',
                'contact_whatsapp' => '+31641546468',
                'social_instagram' => '',
                'social_facebook' => '',
                'social_youtube' => 'https://www.youtube.com/@HealthywithLinh',
                'social_tiktok' => 'https://tiktok.com/@heathy.with.linh',
            ];
            $settingStmt = $pdo->prepare('INSERT INTO `settings` (`setting_key`, `setting_value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `setting_value` = `setting_value`');
            foreach ($settings as $key => $value) {
                $settingStmt->execute([$key, $value]);
            }

            $postsImported = 0;
            if ((int)$pdo->query('SELECT COUNT(*) FROM `posts`')->fetchColumn() === 0) {
                $legacyBody = static function (string $slug, string $language) use ($rootPath): ?string {
                    $file = rtrim($rootPath, '/') . '/blog/' . $slug . '.php';
                    if (!is_file($file)) return null;
                    $source = file_get_contents($file) ?: '';
                    $pattern = '~<article\s+class="prose"\s+data-lang="' . preg_quote($language, '~') . '">(.*?)</article>~is';
                    return preg_match($pattern, $source, $match) ? trim($match[1]) : null;
                };
                $posts = [
                    ['Finding Stillness in a Busy World: How Mindfulness Anchors My Everyday Life', 'Tìm Sự Bình Yên Giữa Nhịp Sống Hối Hả: Thiền Tập Trong Đời Thường', 'finding-stillness', 'buddhism', 'Whether kneeling quietly before the temple altar or taking three conscious breaths before a meeting, mindfulness brings us home to the present.', 'Dù là khoảnh khắc tĩnh tâm nơi cửa thiền hay ba hơi thở sâu trước một cuộc họp, chánh niệm giúp ta trở về với hiện tại.', 'img/3fa54f64d4cd54930ddc.jpg'],
                    ['From a Small Town in Vietnam to Studying & Working Across Europe and the US', 'Từ Cô Gái Việt Nam Đến Du Học Và Làm Việc Tại Châu Âu & Mỹ', 'from-vietnam-to-europe', 'business', 'Looking back at stepping out of my comfort zone, embracing Vietnamese heritage and building confidence across cultures.', 'Nhìn lại hành trình bước ra khỏi vùng an toàn, giữ gìn bản sắc Việt và tự tin trưởng thành giữa các nền văn hóa.', 'img/dee8db294080c0de9991.jpg'],
                    ['5 Gentle Morning Habits That Keep Me Energized Through European Winters', '5 Thói Quen Buổi Sáng Nhẹ Nhàng Giúp Mình Tràn Đầy Năng Lượng Mùa Đông Châu Âu', 'european-winter-wellness', 'health', 'From warm herbal infusions and nourishing whole foods to fresh walks along the canals, small rituals create lasting vitality.', 'Từ trà thảo mộc ấm và thực phẩm lành mạnh đến những bước dạo quanh kênh đào, thói quen nhỏ tạo nên sức khỏe bền vững.', 'img/fd2a33eea84728197156.jpg'],
                ];
                $postStmt = $pdo->prepare("INSERT INTO `posts` (`category_id`, `title`, `title_vi`, `slug`, `excerpt`, `excerpt_vi`, `content`, `content_vi`, `featured_image`, `status`, `featured`, `published_at`, `created_at`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'published', 1, NOW(), NOW())");
                foreach ($posts as [$en, $vi, $slug, $catSlug, $exEn, $exVi, $imageFile]) {
                    $postMedia = $safeImportMedia($imageFile, $en);
                    $catId = $catIds[$catSlug] ?? null;
                    $postStmt->execute([
                        $catId,
                        $en,
                        $vi,
                        $slug,
                        $exEn,
                        $exVi,
                        $legacyBody($slug, 'en') ?? '<p>' . $exEn . '</p>',
                        $legacyBody($slug, 'vi') ?? '<p>' . $exVi . '</p>',
                        $postMedia,
                    ]);
                    $postsImported++;
                }
            }

            if ((int)$pdo->query('SELECT COUNT(*) FROM `menu_items`')->fetchColumn() === 0) {
                $menus = [['Home', 'Trang chủ', 'home', ''], ['About', 'Giới thiệu', 'about', '']];
                foreach ($categoryRows as [$en, $vi, $slug]) {
                    $menus[] = [$en, $vi, 'category', $slug];
                }
                $menuStmt = $pdo->prepare('INSERT INTO `menu_items` (`label`, `label_vi`, `item_type`, `target`, `sort_order`) VALUES (?, ?, ?, ?, ?)');
                foreach ($menus as $i => [$en, $vi, $type, $target]) {
                    $menuStmt->execute([$en, $vi, $type, $target, $i]);
                }
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        return [
            'tables' => count(self::REQUIRED_TABLES),
            'categories' => count($catIds),
            'posts' => $postsImported,
        ];
    }

    public static function importSqlDump(PDO $pdo, string $sqlContent, string $schemaPath): array
    {
        $status = self::inspect($pdo);
        if ($status['has_admin']) {
            throw new RuntimeException('Database đã có tài khoản quản trị. Hãy xóa bảng trong phpMyAdmin trước nếu muốn import lại từ đầu.');
        }

        $normalized = self::normalizeSqlForCompatibility($sqlContent);
        $statements = self::splitSqlStatements($normalized);
        if (!$statements) {
            throw new RuntimeException('File SQL không có câu lệnh hợp lệ để import.');
        }

        $executed = 0;
        $pdo->exec('SET NAMES utf8mb4');
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($statements as $stmt) {
                $upper = ltrim(strtoupper($stmt));
                if (str_starts_with($upper, 'CREATE DATABASE') || str_starts_with($upper, 'USE ')) {
                    continue;
                }
                $pdo->exec($stmt);
                $executed++;
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }

        // Ensure any missing required tables are created after SQL import
        self::importSchema($pdo, $schemaPath);
        $after = self::inspect($pdo);

        return [
            'statements' => $executed,
            'tables' => $after['total_tables'],
            'has_admin' => $after['has_admin'],
        ];
    }
}
