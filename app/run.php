<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Models/ContentRepository.php';
require_once __DIR__ . '/Models/MediaMigrator.php';
require_once __DIR__ . '/Controllers/AdminController.php';

$requestPath = rawurldecode((string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'));
if ($basePath !== '' && $requestPath === $basePath) {
    $requestPath = '/';
} elseif ($basePath !== '' && str_starts_with($requestPath, $basePath . '/')) {
    $requestPath = substr($requestPath, strlen($basePath));
}
$requested = trim($requestPath, '/');
$route = trim((string)($_GET['r'] ?? ''), '/');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && ($requested === 'index.php' || str_ends_with($requested, '/index.php'))) {
    $query = $_GET;
    unset($query['r']);
    $targetRoute = $route;
    if ($targetRoute === '' && $requested === 'blog/index.php') {
        $targetRoute = 'blog';
    }
    header('Location: ' . url($targetRoute, $query), true, 301);
    exit;
}

if ($route === '') {
    if ($requested !== '' && $requested !== 'index.php') {
        if (in_array($requested, ['about', 'blog', 'login', 'logout', 'subscribe', 'install', 'import', 'admin'], true)) {
            $route = $requested;
        } elseif (preg_match('~^admin/([a-z0-9-]+)$~', $requested, $matches)) {
            $route = 'admin/' . $matches[1];
        } elseif (preg_match('~^(post|category|page)/([^/]+)$~', $requested, $matches)) {
            $route = $matches[1];
            $_GET['slug'] = $matches[2];
        } else {
            $route = '__not_found';
        }
    }
}
if ($route === 'install' || $route === 'import') { require dirname(__DIR__) . '/import.php'; exit; }
if ($route === 'admin/media-upload') {
    require_admin();
    header('Content-Type: application/json; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok'=>false,'message'=>'Phương thức không hợp lệ.']); exit; }
    try { verify_csrf(); } catch (Throwable $e) { http_response_code(419); echo json_encode(['ok'=>false,'message'=>'Phiên đã hết hạn. Hãy tải lại trang.']); exit; }
    $file=$_FILES['image']??null;
    if (!$file || $file['error']!==UPLOAD_ERR_OK) { http_response_code(422); echo json_encode(['ok'=>false,'message'=>'Chọn ảnh hợp lệ để tải lên.']); exit; }
    $max=(int)envv('UPLOAD_MAX_MB','8')*1024*1024;
    if ((int)$file['size']>$max) { http_response_code(422); echo json_encode(['ok'=>false,'message'=>'Ảnh vượt quá giới hạn dung lượng.']); exit; }
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extensions=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
    if (!isset($extensions[$mime]) || !getimagesize($file['tmp_name'])) { http_response_code(422); echo json_encode(['ok'=>false,'message'=>'Chỉ hỗ trợ JPEG, PNG, WebP hoặc GIF.']); exit; }
    $folder='storage/uploads/'.date('Y/m'); $directory=dirname(__DIR__).'/'.$folder;
    if (!is_dir($directory) && !mkdir($directory,0755,true)) { http_response_code(500); echo json_encode(['ok'=>false,'message'=>'Không tạo được thư mục media.']); exit; }
    $fileName=bin2hex(random_bytes(18)).'.'.$extensions[$mime]; $relative=$folder.'/'.$fileName;
    if (!move_uploaded_file($file['tmp_name'],dirname(__DIR__).'/'.$relative)) { http_response_code(500); echo json_encode(['ok'=>false,'message'=>'Không lưu được ảnh.']); exit; }
    $alt=trim((string)($_POST['alt_text']??''));
    db()->prepare('INSERT INTO media (file_name,original_name,file_path,mime_type,file_size,alt_text) VALUES (?,?,?,?,?,?)')->execute([$fileName,mb_substr((string)$file['name'],0,255),$relative,$mime,(int)$file['size'],mb_substr($alt,0,255)]);
    echo json_encode(['ok'=>true,'id'=>(int)db()->lastInsertId(),'path'=>$relative,'url'=>media_url($relative),'name'=>(string)$file['name'],'mime'=>$mime,'size'=>(int)$file['size'],'date'=>date('Y-m'),'alt'=>$alt],JSON_UNESCAPED_UNICODE); exit;
}
if ($route === 'admin/media-alt') {
    require_admin();
    header('Content-Type: application/json; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); echo json_encode(['ok'=>false]); exit; }
    try { verify_csrf(); } catch(Throwable $e) { http_response_code(419); echo json_encode(['ok'=>false,'message'=>'Phiên đã hết hạn.']); exit; }
    $id=(int)($_POST['id']??0);$alt=mb_substr(trim((string)($_POST['alt_text']??'')),0,255);
    db()->prepare('UPDATE media SET alt_text=? WHERE id=?')->execute([$alt,$id]);
    echo json_encode(['ok'=>true,'alt'=>$alt],JSON_UNESCAPED_UNICODE);exit;
}
if (str_starts_with($route, 'admin')) { admin_handle($route); exit; }
if ($route === 'login') {
    $count = 0;
    try { $count=(int)db()->query('SELECT COUNT(*) FROM admins')->fetchColumn(); } catch(Throwable $e) { redirect('install'); }
    if (!$count) redirect('install');
    $error='';
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        verify_csrf();
        $ipHash=hash('sha256',(string)($_SERVER['REMOTE_ADDR']??'unknown'));
        $check=db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip_hash=? AND attempted_at>DATE_SUB(NOW(),INTERVAL 15 MINUTE)');$check->execute([$ipHash]);
        if ((int)$check->fetchColumn()>=8) { http_response_code(429); $error='Quá nhiều lần đăng nhập. Hãy thử lại sau 15 phút.'; }
        else {
            db()->prepare('INSERT INTO login_attempts (ip_hash) VALUES (?)')->execute([$ipHash]);
            $stmt=db()->prepare('SELECT id,username,password_hash FROM admins WHERE username=? LIMIT 1');$stmt->execute([trim((string)($_POST['username']??''))]);$admin=$stmt->fetch();
            if ($admin&&password_verify((string)($_POST['password']??''),$admin['password_hash'])) { session_regenerate_id(true);$_SESSION['admin_id']=(int)$admin['id'];$_SESSION['admin_name']=$admin['username'];db()->prepare('DELETE FROM login_attempts WHERE ip_hash=?')->execute([$ipHash]);redirect('admin'); }
            $error='Tên đăng nhập hoặc mật khẩu không chính xác.';
        }
    }
    $flash=take_flash();?><!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Đăng nhập CMS</title><link rel="stylesheet" href="<?= e($basePath) ?>/assets/admin.css"></head><body class="setup-page"><main class="setup-card"><p class="eyebrow">HEALTHY WITH LINH · CMS</p><h1>Đăng nhập</h1><?php if($flash):?><div class="notice"><?=e($flash[0])?></div><?php endif;?><?php if($error):?><div class="notice error"><?=e($error)?></div><?php endif;?><form method="post"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><label>Tên đăng nhập<input name="username" required autocomplete="username"></label><label>Mật khẩu<input type="password" name="password" required autocomplete="current-password"></label><button class="button">Đăng nhập</button></form><p><a href="<?=e(url())?>">← Về website</a></p></main></body></html><?php exit;
}
if ($route === 'logout') {
    if ($_SERVER['REQUEST_METHOD']!=='POST') redirect('admin');
    verify_csrf(); $_SESSION=[];session_regenerate_id(true);redirect('login');
}
if ($route === 'subscribe') {
    header('Content-Type: application/json; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD']!=='POST') {http_response_code(405);echo json_encode(['ok'=>false,'message'=>'Phương thức không hợp lệ.']);exit;}
    try { verify_csrf(); } catch(Throwable $e) {http_response_code(419);echo json_encode(['ok'=>false,'message'=>'Phiên đã hết hạn. Tải lại trang và thử lại.']);exit;}
    if (!empty($_POST['website'])) {echo json_encode(['ok'=>true,'message'=>'Cảm ơn bạn đã đăng ký!']);exit;}
    $name=trim((string)($_POST['name']??''));$phone=substr(trim((string)($_POST['phone']??'')),0,50);$email=filter_var(trim((string)($_POST['email']??'')),FILTER_VALIDATE_EMAIL);
    if ($name===''||strlen($name)>480||!$email||strlen($email)>190) {http_response_code(422);echo json_encode(['ok'=>false,'message'=>'Vui lòng kiểm tra tên và email.']);exit;}
    $ipHash=hash('sha256',(string)($_SERVER['REMOTE_ADDR']??'unknown'));
    $pdo=db();$pdo->prepare('INSERT INTO newsletter_attempts (ip_hash) VALUES (?)')->execute([$ipHash]);
    $attempts=$pdo->prepare('SELECT COUNT(*) FROM newsletter_attempts WHERE ip_hash=? AND attempted_at>DATE_SUB(NOW(),INTERVAL 1 HOUR)');$attempts->execute([$ipHash]);
    if ((int)$attempts->fetchColumn()>5) {http_response_code(429);echo json_encode(['ok'=>false,'message'=>'Bạn đã gửi nhiều lần. Vui lòng thử lại sau.']);exit;}
    try {$pdo->prepare('INSERT INTO subscribers (name,phone,email,ip_hash) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),phone=VALUES(phone)')->execute([$name,$phone,$email,$ipHash]);} catch(Throwable $e) {http_response_code(500);echo json_encode(['ok'=>false,'message'=>'Chưa thể đăng ký lúc này. Vui lòng thử lại sau.']);exit;}
    echo json_encode(['ok'=>true,'message'=>'Cảm ơn bạn đã đăng ký nhận bản tin!']);exit;
}

try {
    if ($route==='blog') {
        $posts=ContentRepository::archivePosts();$categories=ContentRepository::categories();$recentPosts=ContentRepository::recentPosts(5);
        ob_start();require __DIR__.'/Views/blog-archive.php';$content=ob_get_clean();render_front('Blog',$content,'All articles and stories from Healthy with Linh.');exit;
    }
    if ($route==='') {
        $posts=ContentRepository::featuredPosts(6);if(!$posts)$posts=ContentRepository::posts(false,6);$categories=ContentRepository::categories();ob_start();require __DIR__.'/Views/home.php';$content=ob_get_clean();render_front(setting('site_title','Healthy with Linh'),$content,setting('site_tagline'));exit;
    }
    if ($route==='about') {ob_start();require __DIR__.'/Views/about.php';$content=ob_get_clean();render_front('About', $content,setting('about_en'));exit;}
    if ($route==='post') {
        $post=ContentRepository::postBySlug((string)($_GET['slug']??''));if(!$post){http_response_code(404);$content='<section class="page-hero"><h1>Không tìm thấy bài viết</h1></section>';render_front('Not found',$content);exit;}
        ob_start();require __DIR__.'/Views/single-post.php';$content=ob_get_clean();render_front($post['title'],$content,$post['excerpt']);exit;
    }
    if ($route==='category') {
        $category=ContentRepository::category((string)($_GET['slug']??''));if(!$category){http_response_code(404);render_front('Not found','<section class="page-hero"><h1>Không tìm thấy danh mục</h1></section>');exit;}
        $posts=ContentRepository::categoryPosts((int)$category['id']);ob_start();require __DIR__.'/Views/listing.php';$content=ob_get_clean();render_front($category['name'],$content,$category['description']??'');exit;
    }
    if ($route==='page') {
        $page=ContentRepository::pageBySlug((string)($_GET['slug']??''));if(!$page){http_response_code(404);render_front('Not found','<section class="page-hero"><h1>Không tìm thấy trang</h1></section>');exit;}
        ob_start();require __DIR__.'/Views/page.php';$content=ob_get_clean();render_front($page['title'],$content);exit;
    }
} catch(Throwable $e) {
    if ($e instanceof PDOException && ((string)$e->getCode() === '42S02' || str_contains($e->getMessage(), '42S02'))) {
        redirect('import');
    }
    error_log('[linhweb] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    $message = envv('APP_DEBUG') === 'true' ? e($e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')') : 'Có lỗi xảy ra. Vui lòng thử lại sau.';
    try {
        render_front('Lỗi website', '<section class="page-hero"><h1>Đã xảy ra lỗi</h1><p>' . $message . '</p></section>');
    } catch (Throwable $layoutError) {
        echo '<!doctype html><meta charset="utf-8"><title>Lỗi website</title><body style="font-family:sans-serif;max-width:640px;margin:60px auto;padding:0 20px"><h1>Đã xảy ra lỗi</h1><p>' . $message . '</p></body>';
    }
    exit;
}
http_response_code(404);render_front('Không tìm thấy','<section class="page-hero"><h1>Không tìm thấy trang</h1><p>Địa chỉ bạn truy cập không tồn tại.</p><a href="'.e(url()).'">Về trang chủ</a></section>');
