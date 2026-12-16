<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/Models/DatabaseImporter.php';

$errors = [];
$success = '';
$info = DatabaseImporter::inspect();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $mode = (string)($_POST['_mode'] ?? 'seed');
    try {
        $pdo = DatabaseImporter::connectForSetup();
        $current = DatabaseImporter::inspect($pdo);

        if ($mode === 'repair-schema') {
            if (!$current['has_admin'] && !$current['is_empty']) {
                throw new RuntimeException('Hãy dùng chế độ khởi tạo dữ liệu hoặc import SQL.');
            }
            $count = DatabaseImporter::importSchema($pdo, __DIR__ . '/database/schema.sql');
            $success = "Đã bổ sung cấu trúc bảng còn thiếu thành công ({$count} câu lệnh SQL).";
        } elseif ($mode === 'sql-upload') {
            if ($current['has_admin']) {
                throw new RuntimeException('Database đã có tài khoản quản trị. Trình import đã khóa để bảo vệ dữ liệu.');
            }
            $file = $_FILES['sql_file'] ?? null;
            if (!$file || (int)$file['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Vui lòng chọn một file .sql hợp lệ để import.');
            }
            if ((int)$file['size'] > 16 * 1024 * 1024) {
                throw new RuntimeException('File SQL vượt quá giới hạn 16 MB.');
            }
            $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
            if ($ext !== 'sql') {
                throw new RuntimeException('Chỉ hỗ trợ định dạng file .sql.');
            }
            $sqlContent = (string)file_get_contents((string)$file['tmp_name']);
            $res = DatabaseImporter::importSqlDump($pdo, $sqlContent, __DIR__ . '/database/schema.sql');
            if ($res['has_admin']) {
                flash("Import dữ liệu SQL hoàn tất ({$res['statements']} câu lệnh, {$res['tables']} bảng). Hãy đăng nhập quản trị.", 'success');
                redirect('login');
            }
            $success = "Đã import {$res['statements']} câu lệnh SQL ({$res['tables']} bảng). Database chưa có tài khoản admin — hãy tạo tài khoản ở mục Khởi tạo bên dưới.";
        } else {
            if ($current['has_admin']) {
                throw new RuntimeException('Website đã có tài khoản quản trị. Trình import đã khóa để bảo vệ hệ thống.');
            }
            $username = trim((string)($_POST['username'] ?? ''));
            $password = (string)($_POST['password'] ?? '');
            $res = DatabaseImporter::importInitialData($pdo, __DIR__, $username, $password);
            flash("Khởi tạo database thành công ({$res['tables']} bảng, {$res['categories']} danh mục, {$res['posts']} bài viết mẫu). Hãy đăng nhập.", 'success');
            redirect('login');
        }
        $info = DatabaseImporter::inspect($pdo);
    } catch (Throwable $e) {
        $errors[] = $e->getMessage();
        $info = DatabaseImporter::inspect();
    }
}

$locked = $info['connected'] && $info['has_admin'] && empty($info['missing_tables']);
$canRepairOnly = $info['connected'] && $info['has_admin'] && !empty($info['missing_tables']);
?><!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Trình Import Database · CMS</title>
    <link rel="stylesheet" href="<?= e($basePath) ?>/assets/admin.css?v=20261216-wp-editor">
    <style>
        .import-card{width:min(100%,760px);padding:34px;background:#fff;border:1px solid var(--line);border-radius:16px;box-shadow:0 20px 70px #26382d12}
        .import-status{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin:18px 0 22px}
        .import-stat{padding:12px 14px;border:1px solid var(--line);border-radius:10px;background:#f9fbf8}
        .import-stat span{display:block;font-size:11px;color:var(--muted);text-transform:uppercase;letter-spacing:.06em}
        .import-stat strong{display:block;margin-top:4px;font-size:14px;color:var(--ink);overflow-wrap:anywhere}
        .table-badges{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 22px}
        .table-badge{font-size:11px;font-weight:600;padding:4px 9px;border-radius:999px;border:1px solid var(--line);background:#f5f7f3;color:var(--muted)}
        .table-badge.ok{background:#e8f4e9;border-color:#c6e0c9;color:#2f5e39}
        .table-badge.missing{background:#fff4e5;border-color:#efd2aa;color:#8a5514}
        .import-grid{display:grid;grid-template-columns:1fr 1fr;gap:18px;margin-top:16px}
        .import-box{padding:20px;border:1px solid var(--line);border-radius:12px;background:#fcfdfb;display:grid;gap:12px;align-content:start}
        .import-box h2{margin:0;font:600 18px 'Playfair Display',serif}
        .import-box p{margin:0;font-size:13px;line-height:1.55;color:var(--muted)}
        .import-box form{display:grid;gap:12px;margin-top:4px}
        .import-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:16px}
        @media(max-width:720px){.import-status,.import-grid{grid-template-columns:1fr}.import-card{padding:22px 18px}}
    </style>
</head>
<body class="setup-page">
<main class="import-card">
    <p class="eyebrow">HEALTHY WITH LINH · DATABASE IMPORTER</p>
    <h1>Import &amp; Khởi tạo Database</h1>
    <p class="muted">Tối ưu tự động cho cả MySQL cũ (5.5 / 5.6 / 5.7), MySQL mới (8.0 / 8.4) và MariaDB 10+.</p>

    <div class="import-status">
        <div class="import-stat">
            <span>Database</span>
            <strong><?= e($info['db_name']) ?></strong>
        </div>
        <div class="import-stat">
            <span>Phiên bản MySQL</span>
            <strong><?= $info['connected'] ? e($info['server_version']) : 'Chưa kết nối' ?></strong>
        </div>
        <div class="import-stat">
            <span>Bảng hiện có</span>
            <strong><?= (int)$info['total_tables'] ?> / <?= count(DatabaseImporter::REQUIRED_TABLES) ?> bảng</strong>
        </div>
    </div>

    <?php if ($info['connected']): ?>
        <div class="table-badges" aria-label="Trạng thái các bảng">
            <?php foreach (DatabaseImporter::REQUIRED_TABLES as $tbl):
                $exists = in_array($tbl, $info['existing_tables'], true);
            ?>
                <span class="table-badge <?= $exists ? 'ok' : 'missing' ?>"><?= $exists ? '✓ ' : '• ' ?><?= e($tbl) ?></span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($success !== ''): ?>
        <div class="notice"><?= e($success) ?></div>
    <?php endif; ?>
    <?php foreach ($errors as $error): ?>
        <div class="notice error"><?= e($error) ?></div>
    <?php endforeach; ?>

    <?php if (!$info['connected']): ?>
        <div class="notice error">
            Không kết nối được MySQL: <strong><?= e((string)$info['error']) ?></strong><br>
            Hãy kiểm tra thông tin <code>DB_HOST</code>, <code>DB_PORT</code>, <code>DB_NAME</code>, <code>DB_USER</code>, <code>DB_PASS</code> trong file <code>.env</code> trên host.
        </div>
    <?php elseif ($locked): ?>
        <div class="notice">Database đã có đủ toàn bộ bảng và tài khoản quản trị. Trình import đã tự động khóa để bảo vệ dữ liệu.</div>
        <div class="import-actions">
            <a class="button" href="<?= e(url('login')) ?>">Đến trang đăng nhập quản trị</a>
            <a class="button secondary" href="<?= e(url()) ?>">Xem website</a>
        </div>
    <?php elseif ($canRepairOnly): ?>
        <div class="notice">
            Database đã có tài khoản quản trị nhưng còn thiếu <?= count($info['missing_tables']) ?> bảng:
            <strong><?= e(implode(', ', $info['missing_tables'])) ?></strong>.
            Bấm nút bên dưới để tạo bổ sung các bảng còn thiếu mà không ảnh hưởng dữ liệu hiện tại.
        </div>
        <form method="post">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="_mode" value="repair-schema">
            <button class="button" type="submit">Tạo bổ sung bảng còn thiếu</button>
        </form>
    <?php else: ?>
        <div class="import-grid">
            <section class="import-box">
                <h2>1. Khởi tạo dữ liệu mới</h2>
                <p>Dùng khi database đang trống (chưa có bảng nào). Tự động tạo đủ 10 bảng, nạp danh mục, ảnh Media, 3 bài viết mẫu song ngữ, menu và tài khoản quản trị.</p>
                <form method="post">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="_mode" value="seed">
                    <label>Tên đăng nhập quản trị
                        <input name="username" required minlength="3" maxlength="80" autocomplete="username" value="<?= e((string)($_POST['username'] ?? 'admin')) ?>">
                    </label>
                    <label>Mật khẩu quản trị (tối thiểu 8 ký tự)
                        <input type="password" name="password" required minlength="8" autocomplete="new-password" placeholder="Khuyên dùng từ 12 ký tự trở lên">
                    </label>
                    <button class="button" type="submit">Tạo bảng &amp; Import dữ liệu mẫu</button>
                </form>
            </section>

            <section class="import-box">
                <h2>2. Import từ file .sql</h2>
                <p>Dùng khi bạn đã xuất file <code>.sql</code> từ XAMPP/localhost. Hệ thống tự chuyển đổi <code>utf8mb4_0900_ai_ci</code> → <code>utf8mb4_unicode_ci</code>, <code>utf8mb3</code> → <code>utf8</code> và tối ưu khóa index để chạy mượt trên mọi bản MySQL.</p>
                <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="_mode" value="sql-upload">
                    <label>Chọn file backup (.sql, tối đa 16 MB)
                        <input type="file" name="sql_file" accept=".sql,text/plain,application/sql" required>
                    </label>
                    <button class="button secondary" type="submit">Tối ưu &amp; Import file SQL</button>
                </form>
            </section>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
