<?php
declare(strict_types=1);

function admin_output(string $section, array $data = [], string $active = ''): void
{
    extract($data, EXTR_SKIP);
    ob_start(); require dirname(__DIR__) . '/Views/admin-page.php'; $content = ob_get_clean();
    if (array_key_exists('media',$data) && in_array($section, ['posts','pages','settings','categories'], true)) {
        $mediaItems=$data['media'];
        ob_start(); require dirname(__DIR__) . '/Views/media-modal.php'; $content .= ob_get_clean();
    }
    render_admin($data['title'] ?? ucfirst($section), $content, $active ?: $section);
}
function unique_slug(string $table, string $slug, int $except = 0): string
{
    if (!in_array($table, ['posts','categories','pages'], true)) throw new InvalidArgumentException('Invalid table');
    $base = slugify($slug); $candidate = $base; $n = 2;
    while (true) {
        $stmt = db()->prepare("SELECT id FROM {$table} WHERE slug=? AND id<>? LIMIT 1"); $stmt->execute([$candidate,$except]);
        if (!$stmt->fetch()) return $candidate;
        $candidate = $base . '-' . $n++;
    }
}
function admin_handle(string $route): void
{
    require_admin();
    $section = substr($route, strlen('admin'));
    $section = trim($section, '/');
    if ($section === '') $section = 'dashboard';
    $pdo = db();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $action = (string)($_POST['_action'] ?? '');
        try {
            if ($section === 'posts') {
                if ($action === 'delete') { $pdo->prepare('DELETE FROM posts WHERE id=?')->execute([(int)$_POST['id']]); flash('Đã xóa bài viết.'); }
                elseif ($action === 'save') {
                    $id=(int)($_POST['id']??0); $title=trim((string)($_POST['title']??'')); $titleVi=trim((string)($_POST['title_vi']??''));
                    if ($title==='') throw new RuntimeException('Vui lòng nhập tiêu đề.');
                    $slug=unique_slug('posts',trim((string)($_POST['slug']??'')) ?: $title,$id); $status=($_POST['status']??'draft')==='published'?'published':'draft';
                    $date=trim((string)($_POST['published_at']??'')); $publishedAt=$status==='published' ? ($date!=='' ? date('Y-m-d H:i:s',strtotime($date) ?: time()) : date('Y-m-d H:i:s')) : null;
                    $values=[(int)($_POST['category_id']??0) ?: null,$title,$titleVi,$slug,trim((string)($_POST['excerpt']??'')),trim((string)($_POST['excerpt_vi']??'')),clean_html((string)($_POST['content']??'')),clean_html((string)($_POST['content_vi']??'')),trim((string)($_POST['featured_image']??'')) ?: null,$status,!empty($_POST['featured'])?1:0,$publishedAt];
                    if ($id) { $values[]=$id; $pdo->prepare('UPDATE posts SET category_id=?,title=?,title_vi=?,slug=?,excerpt=?,excerpt_vi=?,content=?,content_vi=?,featured_image=?,status=?,featured=?,published_at=? WHERE id=?')->execute($values); }
                    else $pdo->prepare('INSERT INTO posts (category_id,title,title_vi,slug,excerpt,excerpt_vi,content,content_vi,featured_image,status,featured,published_at,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW())')->execute($values);
                    flash('Đã lưu bài viết ' . ($status==='published'?'và xuất bản.':'ở dạng bản nháp.'));
                }
            } elseif ($section === 'categories') {
                if ($action === 'delete') { $pdo->prepare('DELETE FROM categories WHERE id=?')->execute([(int)$_POST['id']]); flash('Đã xóa danh mục.'); }
                elseif ($action === 'save') {
                    $id=(int)($_POST['id']??0); $name=trim((string)($_POST['name']??'')); if ($name==='') throw new RuntimeException('Tên danh mục không được để trống.');
                    $imagePath=trim((string)($_POST['image_path']??''));
                    if ($imagePath!=='') {
                        $mediaStmt=$pdo->prepare('SELECT file_path FROM media WHERE file_path=? LIMIT 1');
                        $mediaStmt->execute([$imagePath]);
                        $foundMedia=$mediaStmt->fetchColumn();
                        if ($foundMedia===false) {
                            $existingPath=null;
                            if ($id>0) {
                                $curStmt=$pdo->prepare('SELECT image_path FROM categories WHERE id=? LIMIT 1');
                                $curStmt->execute([$id]);
                                $existingPath=(string)($curStmt->fetchColumn() ?: '');
                            }
                            if ($existingPath!==$imagePath) throw new RuntimeException('Vui lòng chọn ảnh banner từ thư viện media.');
                        } else {
                            $imagePath=(string)$foundMedia;
                        }
                    }
                    $vals=[$name,trim((string)($_POST['name_vi']??'')),unique_slug('categories',trim((string)($_POST['slug']??'')) ?: $name,$id),trim((string)($_POST['description']??'')),$imagePath!==''?$imagePath:null,(int)($_POST['sort_order']??0)];
                    if ($id) {$vals[]=$id;$pdo->prepare('UPDATE categories SET name=?,name_vi=?,slug=?,description=?,image_path=?,sort_order=? WHERE id=?')->execute($vals);} else $pdo->prepare('INSERT INTO categories (name,name_vi,slug,description,image_path,sort_order,created_at) VALUES (?,?,?,?,?,?,NOW())')->execute($vals);
                    flash('Đã lưu danh mục.');
                }
            } elseif ($section === 'pages') {
                if ($action === 'delete') {$pdo->prepare('DELETE FROM pages WHERE id=?')->execute([(int)$_POST['id']]);flash('Đã xóa trang.');}
                elseif ($action === 'save') {
                    $id=(int)($_POST['id']??0);$title=trim((string)($_POST['title']??''));if($title==='')throw new RuntimeException('Tiêu đề trang không được để trống.');
                    $status=($_POST['status']??'draft')==='published'?'published':'draft';$vals=[$title,trim((string)($_POST['title_vi']??'')),unique_slug('pages',trim((string)($_POST['slug']??''))?:$title,$id),clean_html((string)($_POST['content']??'')),clean_html((string)($_POST['content_vi']??'')),$status];
                    if($id){$vals[]=$id;$pdo->prepare('UPDATE pages SET title=?,title_vi=?,slug=?,content=?,content_vi=?,status=? WHERE id=?')->execute($vals);}else $pdo->prepare('INSERT INTO pages (title,title_vi,slug,content,content_vi,status,created_at) VALUES (?,?,?,?,?,?,NOW())')->execute($vals);
                    flash('Đã lưu trang.');
                }
            } elseif ($section === 'menus') {
                if($action==='delete'){$pdo->prepare('DELETE FROM menu_items WHERE id=?')->execute([(int)$_POST['id']]);flash('Đã xóa mục menu.');}
                elseif($action==='save'){
                    $id=(int)($_POST['id']??0);$label=trim((string)($_POST['label']??''));$type=(string)($_POST['item_type']??'custom');
                    if($label===''||!in_array($type,['home','about','category','page','custom'],true))throw new RuntimeException('Vui lòng nhập tên và loại menu hợp lệ.');
                    $target=trim((string)($_POST['target']??''));
                    if($type==='category'){$check=$pdo->prepare('SELECT id FROM categories WHERE slug=?');$check->execute([$target]);if(!$check->fetch())throw new RuntimeException('Danh mục không hợp lệ.');}
                    if($type==='page'){$check=$pdo->prepare("SELECT id FROM pages WHERE slug=? AND status='published'");$check->execute([$target]);if(!$check->fetch())throw new RuntimeException('Chỉ có thể thêm trang đã xuất bản vào menu.');}
                    if(in_array($type,['category','page'],true)){$check=$pdo->prepare('SELECT id FROM menu_items WHERE item_type=? AND target=? AND id<>? LIMIT 1');$check->execute([$type,$target,$id]);if($check->fetch())throw new RuntimeException('Trang hoặc danh mục này đã có trong menu.');}
                    if(in_array($type,['home','about'],true))$target='';
                    if($type==='custom'&&!(preg_match('~^https?://~i',$target)&&filter_var($target,FILTER_VALIDATE_URL))&&!(str_starts_with($target,'/')&&!str_starts_with($target,'//')))throw new RuntimeException('Liên kết tùy chỉnh cần là URL http(s) hoặc đường dẫn nội bộ bắt đầu bằng /.');
                    $parent=(int)($_POST['parent_id']??0)?:null;if($parent===$id)throw new RuntimeException('Menu không thể là cha của chính nó.');
                    if($parent){$check=$pdo->prepare('SELECT id FROM menu_items WHERE id=?');$check->execute([$parent]);if(!$check->fetch())throw new RuntimeException('Mục menu cha không hợp lệ.');}
                    $sort=(int)($_POST['sort_order']??0);$visible=!empty($_POST['is_visible'])?1:0;
                    if($id){$pdo->prepare('UPDATE menu_items SET label=?,label_vi=?,item_type=?,target=?,parent_id=?,sort_order=?,is_visible=? WHERE id=?')->execute([$label,trim((string)($_POST['label_vi']??'')),$type,$target,$parent,$sort,$visible,$id]);}else{$pdo->prepare('INSERT INTO menu_items (label,label_vi,item_type,target,parent_id,sort_order,is_visible) VALUES (?,?,?,?,?,?,?)')->execute([$label,trim((string)($_POST['label_vi']??'')),$type,$target,$parent,$sort,$visible]);}
                    flash('Đã lưu menu.');
                }
            } elseif ($section === 'media') {
                if($action==='delete'){
                    $stmt=$pdo->prepare('SELECT file_path FROM media WHERE id=?');$stmt->execute([(int)$_POST['id']]);$item=$stmt->fetch();
                    if($item){$path=$item['file_path'];$ref=$pdo->prepare('SELECT COUNT(*) FROM posts WHERE featured_image=? OR content LIKE ? OR content_vi LIKE ?');$ref->execute([$path,'%'.$path.'%','%'.$path.'%']);$settingRef=$pdo->prepare('SELECT COUNT(*) FROM settings WHERE setting_value=?');$settingRef->execute([$path]);$catRef=$pdo->prepare('SELECT COUNT(*) FROM categories WHERE image_path=?');$catRef->execute([$path]);if((int)$ref->fetchColumn()+(int)$settingRef->fetchColumn()+(int)$catRef->fetchColumn()>0)throw new RuntimeException('Không thể xóa ảnh đang được bài viết, danh mục hoặc giao diện sử dụng.');$pdo->prepare('DELETE FROM media WHERE id=?')->execute([(int)$_POST['id']]);$full=dirname(__DIR__,2).'/'.$path;if(is_file($full))unlink($full);}
                    flash('Đã xóa media.');
                } elseif($action==='upload') {
                    $file=$_FILES['image']??null;if(!$file||$file['error']!==UPLOAD_ERR_OK)throw new RuntimeException('Chọn một ảnh để tải lên.');
                    $max=(int)envv('UPLOAD_MAX_MB','8')*1024*1024;if($file['size']>$max)throw new RuntimeException('Ảnh vượt quá dung lượng cho phép (' . (int)envv('UPLOAD_MAX_MB','8') . ' MB).');
                    $finfo=new finfo(FILEINFO_MIME_TYPE);$mime=$finfo->file($file['tmp_name']);$extensions=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
                    if(!isset($extensions[$mime])||!getimagesize($file['tmp_name']))throw new RuntimeException('Định dạng không hợp lệ. Chỉ hỗ trợ JPEG, PNG, WebP và GIF.');
                    $dir=dirname(__DIR__,2).'/storage/uploads/'.date('Y/m');if(!is_dir($dir)&&!mkdir($dir,0755,true))throw new RuntimeException('Không thể tạo thư mục lưu ảnh.');
                    $name=bin2hex(random_bytes(18)).'.'.$extensions[$mime];$full=$dir.'/'.$name;if(!move_uploaded_file($file['tmp_name'],$full))throw new RuntimeException('Không thể lưu ảnh.');
                    $relative='storage/uploads/'.date('Y/m').'/'.$name;$alt=trim((string)($_POST['alt_text']??''));$pdo->prepare('INSERT INTO media (file_name,original_name,file_path,mime_type,file_size,alt_text) VALUES (?,?,?,?,?,?)')->execute([$name,mb_substr((string)$file['name'],0,255),$relative,$mime,(int)$file['size'],mb_substr($alt,0,255)]);flash('Đã tải ảnh lên thư viện media.');
                } elseif($action==='alt') {$pdo->prepare('UPDATE media SET alt_text=? WHERE id=?')->execute([mb_substr(trim((string)($_POST['alt_text']??'')),0,255),(int)$_POST['id']]);flash('Đã cập nhật mô tả ảnh.');}
                elseif($action==='migrate-links') {
                    $res=MediaMigrator::migrateAll($pdo,dirname(__DIR__,2));
                    if($res['imported']===0&&$res['updated']===0&&$res['failed']===0) {
                        flash('Tất cả ảnh hiện tại đã nằm trong Thư viện Media.');
                    } else {
                        $msg="Đã chuyển {$res['imported']} ảnh sang Thư viện Media và cập nhật {$res['updated']} mục nội dung.";
                        if($res['failed']>0) $msg.=" ({$res['failed']} liên kết không tải được.)";
                        flash($msg,$res['failed']>0&&$res['updated']===0?'error':'success');
                    }
                }
            } elseif ($section === 'settings' && $action==='save') {
                $keys=['site_title','site_tagline','site_logo','site_favicon','hero_title','hero_text_en','hero_text_vi','hero_image','home_intro_en','home_intro_vi','primary_color','secondary_color','secondary2_color','secondary3_color','button_color','form_color','font_heading','font_body','about_en','about_vi','about_image','contact_email','contact_whatsapp','social_instagram','social_facebook','social_youtube','social_tiktok'];
                $stmt=$pdo->prepare('INSERT INTO settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
                foreach($keys as $key){$value=trim((string)($_POST[$key]??''));if(in_array($key,['primary_color','secondary_color','secondary2_color','secondary3_color','button_color','form_color'],true)&&!preg_match('/^#[0-9a-fA-F]{6}$/',$value))throw new RuntimeException('Vui lòng chọn mã màu hợp lệ cho giao diện và form.');if(str_starts_with($key,'social_')&&$value!==''){$scheme=strtolower((string)parse_url($value,PHP_URL_SCHEME));if(!filter_var($value,FILTER_VALIDATE_URL)||!in_array($scheme,['http','https'],true))throw new RuntimeException('Liên kết mạng xã hội phải bắt đầu bằng http:// hoặc https://.');}if($key==='contact_email'&&$value!==''&&!filter_var($value,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Email liên hệ không hợp lệ.');$stmt->execute([$key,$value]);}
                flash('Đã cập nhật thông tin và giao diện website.');
            } elseif ($section === 'account' && $action==='update-account') {
                $adminId=(int)($_SESSION['admin_id']??0);
                $stmt=$pdo->prepare('SELECT id,username,password_hash FROM admins WHERE id=? LIMIT 1');
                $stmt->execute([$adminId]);
                $currentAdmin=$stmt->fetch();
                if(!$currentAdmin) throw new RuntimeException('Không tìm thấy tài khoản quản trị hiện tại.');
                $newUsername=trim((string)($_POST['username']??''));
                $currentPassword=(string)($_POST['current_password']??'');
                $newPassword=(string)($_POST['new_password']??'');
                $confirmPassword=(string)($_POST['confirm_password']??'');
                if(!preg_match('/^[A-Za-z0-9_.-]{3,80}$/',$newUsername)) throw new RuntimeException('Tên đăng nhập cần từ 3–80 ký tự, chỉ gồm chữ, số, dấu chấm, gạch ngang hoặc gạch dưới.');
                if($currentPassword===''||!password_verify($currentPassword,(string)$currentAdmin['password_hash'])) throw new RuntimeException('Mật khẩu hiện tại không chính xác.');
                $dup=$pdo->prepare('SELECT id FROM admins WHERE username=? AND id<>? LIMIT 1');
                $dup->execute([$newUsername,$adminId]);
                if($dup->fetch()) throw new RuntimeException('Tên đăng nhập này đã được sử dụng.');
                if($newPassword!=='') {
                    if(strlen($newPassword)<8) throw new RuntimeException('Mật khẩu mới phải có ít nhất 8 ký tự (khuyên dùng từ 12 ký tự trở lên).');
                    if(!hash_equals($newPassword,$confirmPassword)) throw new RuntimeException('Xác nhận mật khẩu mới không khớp.');
                    $pdo->prepare('UPDATE admins SET username=?,password_hash=? WHERE id=?')->execute([$newUsername,password_hash($newPassword,PASSWORD_DEFAULT),$adminId]);
                    session_regenerate_id(true);
                    $_SESSION['admin_name']=$newUsername;
                    flash('Đã cập nhật tên đăng nhập và mật khẩu quản trị.');
                } else {
                    $pdo->prepare('UPDATE admins SET username=? WHERE id=?')->execute([$newUsername,$adminId]);
                    $_SESSION['admin_name']=$newUsername;
                    flash('Đã cập nhật tên đăng nhập quản trị.');
                }
            } elseif ($section === 'subscribers' && $action==='delete') {$pdo->prepare('DELETE FROM subscribers WHERE id=?')->execute([(int)$_POST['id']]);flash('Đã xóa người đăng ký.');}
            redirect('admin/'.$section);
        } catch (Throwable $e) { flash(envv('APP_DEBUG')==='true'?$e->getMessage():'Không thể lưu thay đổi. Vui lòng kiểm tra dữ liệu.', 'error'); redirect('admin/'.$section,isset($_POST['id'])?['edit'=>(int)$_POST['id']]:[]); }
    }

    if ($section==='dashboard') {
        $data=['title'=>'Tổng quan','stats'=>['Bài viết'=>(int)$pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn(),'Đã xuất bản'=>(int)$pdo->query("SELECT COUNT(*) FROM posts WHERE status='published'")->fetchColumn(),'Bản nháp'=>(int)$pdo->query("SELECT COUNT(*) FROM posts WHERE status='draft'")->fetchColumn(),'Người đăng ký'=>(int)$pdo->query('SELECT COUNT(*) FROM subscribers')->fetchColumn()],'recent'=>$pdo->query('SELECT id,title,status,updated_at FROM posts ORDER BY updated_at DESC LIMIT 8')->fetchAll()];
        admin_output($section,$data,'dashboard');return;
    }
    if($section==='posts'){$edit=null;if(isset($_GET['edit'])){$st=$pdo->prepare('SELECT * FROM posts WHERE id=?');$st->execute([(int)$_GET['edit']]);$edit=$st->fetch()?:null;}admin_output($section,['title'=>$edit?'Sửa bài viết':'Bài viết','posts'=>$pdo->query('SELECT p.*,c.name AS category_name FROM posts p LEFT JOIN categories c ON c.id=p.category_id ORDER BY p.updated_at DESC')->fetchAll(),'categories'=>$pdo->query('SELECT * FROM categories ORDER BY sort_order,name')->fetchAll(),'media'=>$pdo->query('SELECT * FROM media ORDER BY created_at DESC')->fetchAll(),'edit'=>$edit]);return;}
    if($section==='categories'){$edit=null;if(isset($_GET['edit'])){$st=$pdo->prepare('SELECT * FROM categories WHERE id=?');$st->execute([(int)$_GET['edit']]);$edit=$st->fetch()?:null;}admin_output($section,['title'=>'Danh mục','categories'=>$pdo->query('SELECT c.*,(SELECT COUNT(*) FROM posts p WHERE p.category_id=c.id) post_count FROM categories c ORDER BY sort_order,name')->fetchAll(),'media'=>$pdo->query('SELECT * FROM media ORDER BY created_at DESC')->fetchAll(),'edit'=>$edit]);return;}
    if($section==='pages'){$edit=null;if(isset($_GET['edit'])){$st=$pdo->prepare('SELECT * FROM pages WHERE id=?');$st->execute([(int)$_GET['edit']]);$edit=$st->fetch()?:null;}admin_output($section,['title'=>'Trang','pages'=>$pdo->query('SELECT * FROM pages ORDER BY updated_at DESC')->fetchAll(),'media'=>$pdo->query('SELECT * FROM media ORDER BY created_at DESC')->fetchAll(),'edit'=>$edit]);return;}
    if($section==='menus'){$menus=$pdo->query('SELECT * FROM menu_items ORDER BY sort_order,id')->fetchAll();admin_output($section,['title'=>'Menu website','menus'=>$menus,'categories'=>$pdo->query('SELECT id,name,slug FROM categories ORDER BY name')->fetchAll(),'pages'=>$pdo->query("SELECT id,title,slug FROM pages WHERE status='published' ORDER BY title")->fetchAll()]);return;}
    if($section==='media'){$media=$pdo->query('SELECT * FROM media ORDER BY created_at DESC')->fetchAll();admin_output($section,['title'=>'Thư viện media','media'=>$media,'pendingMediaLinks'=>MediaMigrator::countPending($pdo)]);return;}
    if($section==='settings'){$keys=['site_title','site_tagline','site_logo','site_favicon','hero_title','hero_text_en','hero_text_vi','hero_image','home_intro_en','home_intro_vi','primary_color','secondary_color','secondary2_color','secondary3_color','button_color','form_color','font_heading','font_body','about_en','about_vi','about_image','contact_email','contact_whatsapp','social_instagram','social_facebook','social_youtube','social_tiktok'];$settings=[];foreach($pdo->query('SELECT setting_key,setting_value FROM settings') as $row)$settings[$row['setting_key']]=$row['setting_value'];$media=$pdo->query('SELECT * FROM media ORDER BY created_at DESC')->fetchAll();admin_output($section,['title'=>'Thông tin & giao diện','settings'=>$settings,'settingKeys'=>$keys,'media'=>$media]);return;}
    if($section==='account'){$st=$pdo->prepare('SELECT id,username,created_at FROM admins WHERE id=? LIMIT 1');$st->execute([(int)($_SESSION['admin_id']??0)]);$adminAccount=$st->fetch()?:['id'=>0,'username'=>(string)($_SESSION['admin_name']??'admin'),'created_at'=>''];admin_output($section,['title'=>'Tài khoản quản trị','adminAccount'=>$adminAccount]);return;}
    if($section==='subscribers'){$data=['title'=>'Người đăng ký','subscribers'=>$pdo->query('SELECT * FROM subscribers ORDER BY created_at DESC')->fetchAll()];admin_output($section,$data);return;}
    http_response_code(404);admin_output('not-found',['title'=>'Không tìm thấy']);
}
