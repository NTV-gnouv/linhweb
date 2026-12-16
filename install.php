<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    if (!preg_match('/^[A-Za-z0-9_.-]{3,80}$/', $username)) $errors[] = 'Tên đăng nhập cần từ 3 ký tự, chỉ gồm chữ, số, dấu chấm, gạch ngang hoặc gạch dưới.';
    if (strlen($password) < 12) $errors[] = 'Mật khẩu quản trị phải có ít nhất 12 ký tự.';
    if (!$errors) {
        try {
            $host = preg_replace('/[^A-Za-z0-9_.:-]/', '', envv('DB_HOST', '127.0.0.1'));
            $port = preg_replace('/\D/', '', envv('DB_PORT', '3306'));
            $name = envv('DB_NAME', 'linhweb_cms');
            if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) throw new RuntimeException('DB_NAME chỉ được chứa chữ, số và dấu gạch dưới.');
            $server = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", envv('DB_USER', 'root'), envv('DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $server->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo = new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", envv('DB_USER', 'root'), envv('DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
            $schema = file_get_contents(__DIR__ . '/database/schema.sql');
            foreach (array_filter(array_map('trim', explode(';', (string)$schema))) as $statement) $pdo->exec($statement);
            if ((int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn() > 0) throw new RuntimeException('Hệ thống đã có tài khoản quản trị. Trình cài đặt đã khóa.');
            require_once __DIR__ . '/app/Models/ContentRepository.php';
            require_once __DIR__ . '/app/Models/MediaMigrator.php';
            $pdo->beginTransaction();
            $insertAdmin = $pdo->prepare('INSERT INTO admins (username, password_hash) VALUES (?, ?)');
            $insertAdmin->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
            $categoryRows = [
                ['Buddhism in Me','Phật Pháp Trong Tôi','buddhism','img/59979e5305fa85a4dceb.jpg'],
                ['Business & Career','Sự Nghiệp & Kinh Doanh','business','img/11ebd42a4f83cfdd9692.jpg'],
                ['Health & Wellness','Sức Khỏe & Lối Sống','health','img/93a8bc6c27c5a79bfed4.jpg'],
                ['Love Life','Cuộc Sống & Tình Yêu','love-life','img/b47cfcb96710e74ebe01.jpg'],
                ['Personal Story','Câu Chuyện Cá Nhân','personal-story','img/b9f97042ebeb6bb532fa.jpg'],
            ];
            $cat = $pdo->prepare('INSERT INTO categories (name,name_vi,slug,image_path,sort_order) VALUES (?,?,?,?,?)');
            foreach ($categoryRows as $i => [$en,$vi,$slug,$bannerFile]) {
                $bannerMedia = MediaMigrator::importLocalFile($pdo, __DIR__, $bannerFile, $en . ' banner');
                $cat->execute([$en,$vi,$slug,$bannerMedia,$i]);
            }
            $aboutMedia = MediaMigrator::importLocalFile($pdo, __DIR__, 'img/dafd16468def0db154fe.jpg', 'Linh portrait') ?? '';
            $settings = [
                'site_title'=>'Healthy with Linh','site_tagline'=>'Mindful living · Wellness · Personal stories','site_logo'=>'','site_favicon'=>'',
                'hero_title'=>'Healthy with Linh','hero_text_en'=>'A cozy corner dedicated to mindful living, wholesome wellness, career growth and stories from Vietnam to Europe.',
                'hero_text_vi'=>'Góc nhỏ bình yên chia sẻ lối sống tỉnh thức, sức khỏe, sự nghiệp và hành trình từ Việt Nam đến châu Âu.',
                'hero_image'=>'','about_image'=>$aboutMedia,'home_intro_en'=>'Latest stories','home_intro_vi'=>'Bài viết mới nhất',
                'primary_color'=>'#4f9faa','secondary_color'=>'#BAE9EF','secondary2_color'=>'#FBFB9B','secondary3_color'=>'#f7f7f0','button_color'=>'#1c1c1c','form_color'=>'#ffffff','font_heading'=>'Cormorant Garamond','font_body'=>'Lora',
                'about_en'=>'Vietnamese woman living in Europe, exploring a healthier, more mindful and meaningful way of life.',
                'about_vi'=>'Cô gái Việt Nam đang sống tại châu Âu, trên hành trình khám phá một lối sống khỏe mạnh, tỉnh thức và ý nghĩa hơn.',
                'contact_email'=>'Linhhoang.mindfulness@gmail.com','contact_whatsapp'=>'+31641546468',
                'social_instagram'=>'','social_facebook'=>'','social_youtube'=>'https://www.youtube.com/@HealthywithLinh','social_tiktok'=>'https://tiktok.com/@heathy.with.linh',
            ];
            $s = $pdo->prepare('INSERT INTO settings (setting_key,setting_value) VALUES (?,?)');
            foreach ($settings as $key=>$value) $s->execute([$key,$value]);
            $legacyBody = static function (string $slug, string $language): ?string {
                $file = __DIR__ . '/blog/' . $slug . '.php';
                if (!is_file($file)) return null;
                $source = file_get_contents($file) ?: '';
                $pattern = '~<article\s+class="prose"\s+data-lang="' . preg_quote($language, '~') . '">(.*?)</article>~is';
                return preg_match($pattern, $source, $match) ? trim($match[1]) : null;
            };
            $posts = [
                ['Finding Stillness in a Busy World: How Mindfulness Anchors My Everyday Life','Tìm Sự Bình Yên Giữa Nhịp Sống Hối Hả: Thiền Tập Trong Đời Thường','finding-stillness',1,'Whether kneeling quietly before the temple altar or taking three conscious breaths before a meeting, mindfulness brings us home to the present.','Dù là khoảnh khắc tĩnh tâm nơi cửa thiền hay ba hơi thở sâu trước một cuộc họp, chánh niệm giúp ta trở về với hiện tại.','img/3fa54f64d4cd54930ddc.jpg'],
                ['From a Small Town in Vietnam to Studying & Working Across Europe and the US','Từ Cô Gái Việt Nam Đến Du Học Và Làm Việc Tại Châu Âu & Mỹ','from-vietnam-to-europe',2,'Looking back at stepping out of my comfort zone, embracing Vietnamese heritage and building confidence across cultures.','Nhìn lại hành trình bước ra khỏi vùng an toàn, giữ gìn bản sắc Việt và tự tin trưởng thành giữa các nền văn hóa.','img/dee8db294080c0de9991.jpg'],
                ['5 Gentle Morning Habits That Keep Me Energized Through European Winters','5 Thói Quen Buổi Sáng Nhẹ Nhàng Giúp Mình Tràn Đầy Năng Lượng Mùa Đông Châu Âu','european-winter-wellness',3,'From warm herbal infusions and nourishing whole foods to fresh walks along the canals, small rituals create lasting vitality.','Từ trà thảo mộc ấm và thực phẩm lành mạnh đến những bước dạo quanh kênh đào, thói quen nhỏ tạo nên sức khỏe bền vững.','img/fd2a33eea84728197156.jpg'],
            ];
            $p = $pdo->prepare('INSERT INTO posts (category_id,title,title_vi,slug,excerpt,excerpt_vi,content,content_vi,featured_image,status,featured,published_at) VALUES (?,?,?,?,?,?,?,?,?,\'published\',1,NOW())');
            foreach ($posts as [$en,$vi,$slug,$category,$exEn,$exVi,$imageFile]) {
                $postMedia = MediaMigrator::importLocalFile($pdo, __DIR__, $imageFile, $en);
                $p->execute([$category,$en,$vi,$slug,$exEn,$exVi,$legacyBody($slug,'en') ?? '<p>' . $exEn . '</p>',$legacyBody($slug,'vi') ?? '<p>' . $exVi . '</p>',$postMedia]);
            }
            $menus = [['Home','Trang chủ','home',''],['About','Giới thiệu','about','']];
            foreach ($categoryRows as [$en,$vi,$slug]) $menus[] = [$en,$vi,'category',$slug];
            $m = $pdo->prepare('INSERT INTO menu_items (label,label_vi,item_type,target,sort_order) VALUES (?,?,?,?,?)');
            foreach ($menus as $i => [$en,$vi,$type,$target]) $m->execute([$en,$vi,$type,$target,$i]);
            $pdo->commit();
            flash('Cài đặt hoàn tất. Hãy đăng nhập bằng tài khoản quản trị vừa tạo.', 'success');
            redirect('login');
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            $errors[] = envv('APP_DEBUG') === 'true' ? $e->getMessage() : 'Không thể cài đặt. Kiểm tra MySQL và thông tin trong .env.';
        }
    }
}
$locked = false;
try { $locked = (int)db()->query('SELECT COUNT(*) FROM admins')->fetchColumn() > 0; } catch (Throwable $e) {}
?><!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Cài đặt CMS</title><link rel="stylesheet" href="<?= e($basePath) ?>/assets/admin.css"></head><body class="setup-page"><main class="setup-card"><p class="eyebrow">HEALTHY WITH LINH · CMS</p><h1>Cài đặt website</h1><?php if ($locked): ?><p>Website đã được cài đặt. Trình cài đặt đã khóa để bảo vệ hệ thống.</p><a class="button" href="<?= e(url('login')) ?>">Đến trang đăng nhập</a><?php else: ?><p>Trình cài đặt sẽ tạo database MySQL <strong><?= e(envv('DB_NAME','linhweb_cms')) ?></strong>, các bảng nội dung và tài khoản quản trị đầu tiên.</p><?php foreach ($errors as $error): ?><div class="notice error"><?= e($error) ?></div><?php endforeach; ?><form method="post"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><label>Tên đăng nhập<input name="username" required minlength="3" autocomplete="username" value="<?= e((string)($_POST['username'] ?? 'admin')) ?>"></label><label>Mật khẩu quản trị (tối thiểu 12 ký tự)<input type="password" name="password" required minlength="12" autocomplete="new-password"></label><button class="button" type="submit">Tạo database và cài đặt</button></form><p class="muted">Mật khẩu chỉ lưu dưới dạng băm. Đừng dùng mật khẩu mặc định.</p><?php endif; ?></main></body></html>
