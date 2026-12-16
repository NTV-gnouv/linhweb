<?php
$settings=$settings??[];
$media=$media??[];
$colorDefaults=[
    'primary_color'=>'#4f9faa',
    'secondary_color'=>'#BAE9EF',
    'secondary2_color'=>'#FBFB9B',
    'secondary3_color'=>'#f7f7f0',
    'button_color'=>'#1c1c1c',
    'form_color'=>'#ffffff',
];
$labels=[
    'site_title'=>'Tên website','site_tagline'=>'Mô tả ngắn','site_logo'=>'Logo website','site_favicon'=>'Favicon (biểu tượng tab)',
    'hero_title'=>'Tiêu đề trang chủ',
    'hero_text_en'=>'Mô tả trang chủ (English)','hero_text_vi'=>'Mô tả trang chủ (Tiếng Việt)',
    'home_intro_en'=>'Tiêu đề danh sách bài (English)','home_intro_vi'=>'Tiêu đề danh sách bài (Tiếng Việt)',
    'about_en'=>'Giới thiệu (English)','about_vi'=>'Giới thiệu (Tiếng Việt)',
    'hero_image'=>'Ảnh nền trang chủ','about_image'=>'Ảnh đại diện tác giả',
    'font_heading'=>'Font tiêu đề','font_body'=>'Font nội dung','contact_email'=>'Email liên hệ',
    'contact_whatsapp'=>'Số WhatsApp','social_instagram'=>'Instagram URL','social_facebook'=>'Facebook URL',
    'social_youtube'=>'YouTube URL','social_tiktok'=>'TikTok URL',
    'primary_color'=>'Màu chính','secondary_color'=>'Màu phụ','secondary2_color'=>'Màu phụ 2',
    'secondary3_color'=>'Màu phụ 3','button_color'=>'Màu button & trang trí',
    'form_color'=>'Màu nền form',
];
$groups=[
    ['title'=>'Thương hiệu','description'=>'Tên, logo, favicon và phần giới thiệu ngắn dùng chung trên toàn website.','fields'=>['site_title','site_tagline','site_logo','site_favicon']],
    ['title'=>'Trang chủ','description'=>'Tiêu đề, nội dung hero và phần mở đầu danh sách bài viết.','fields'=>['hero_title','hero_text_en','hero_text_vi','hero_image','home_intro_en','home_intro_vi']],
    ['title'=>'Bảng màu','description'=>'Chọn màu chủ đạo, màu trang trí, màu button và màu nền form riêng để nội dung form luôn dễ đọc.','fields'=>['primary_color','secondary_color','secondary2_color','secondary3_color','button_color','form_color']],
    ['title'=>'Kiểu chữ','description'=>'Chọn font tiêu đề và font nội dung cho giao diện công khai.','fields'=>['font_heading','font_body']],
    ['title'=>'Tác giả & liên hệ','description'=>'Ảnh đại diện và thông tin hiển thị trong thẻ giới thiệu.','fields'=>['about_image','about_en','about_vi','contact_email','contact_whatsapp']],
    ['title'=>'Mạng xã hội','description'=>'Chỉ các liên kết đã nhập mới hiển thị icon trên website.','fields'=>['social_instagram','social_facebook','social_youtube','social_tiktok']],
];
?>
<div class="page-heading"><div><p class="eyebrow">TÙY BIẾN WEBSITE</p><h1>Thông tin & giao diện</h1><p class="muted">Mỗi nhóm cài đặt được tách riêng để dễ tìm và chỉnh sửa.</p></div></div>
<form method="post" class="settings-form">
    <input type="hidden" name="_csrf" value="<?= $csrf ?>">
    <input type="hidden" name="_action" value="save">
    <?php foreach($groups as $group): ?>
        <section class="panel settings-panel">
            <div class="settings-section-heading"><div><span class="settings-section-mark"></span><h2><?= e($group['title']) ?></h2></div><p><?= e($group['description']) ?></p></div>
            <div class="settings-grid">
                <?php foreach($group['fields'] as $key): $value=(string)($settings[$key]??''); $isLong=in_array($key,['site_tagline','hero_text_en','hero_text_vi','home_intro_en','home_intro_vi','about_en','about_vi'],true); $isImage=in_array($key,['site_logo','site_favicon','hero_image','about_image'],true); $isColor=array_key_exists($key,$colorDefaults); ?>
                    <label class="settings-field <?= $isLong?'settings-field-wide':'' ?> <?= $isColor?'settings-field-color':'' ?>" for="setting-<?= e($key) ?>"><span class="settings-field-label"><?= e($labels[$key]??$key) ?></span>
                        <?php if($isColor): $safeColor=preg_match('/^#[0-9a-fA-F]{6}$/',$value)?$value:$colorDefaults[$key]; ?>
                            <div class="color-control" data-color-control>
                                <div class="color-picker-row"><input id="setting-<?= e($key) ?>" type="color" value="<?= e($safeColor) ?>" data-color-picker aria-label="Chọn <?= e($labels[$key]) ?>"><span class="color-preview" data-color-preview style="background-color:<?= e($safeColor) ?>"></span><output data-color-output><?= e($safeColor) ?></output></div>
                                <div class="color-shade-row"><span>Đậm</span><input type="range" min="-60" max="60" step="1" value="0" data-color-shade aria-label="Điều chỉnh độ đậm nhạt"><span>Nhạt</span></div>
                                <input type="hidden" name="<?= e($key) ?>" value="<?= e($safeColor) ?>" data-color-value>
                            </div>
                        <?php elseif($isImage): ?>
                            <div class="image-preview-field" data-image-field>
                                <div class="image-picker-row">
                                    <div class="image-mini-preview <?= $value===''?'is-empty':'' ?>" data-image-preview><img src="<?= $value!==''?e(media_url($value)):'' ?>" alt="" data-image-preview-img <?= $value===''?'hidden':'' ?>><i class="fa-regular fa-image" aria-hidden="true" data-image-preview-icon <?= $value!==''?'hidden':'' ?>></i></div>
                                    <div class="image-picker"><input id="setting-<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e($value) ?>" readonly placeholder="Chọn ảnh từ thư viện Media"><button class="button secondary" type="button" data-open-media data-target="setting-<?= e($key) ?>">Chọn ảnh</button><button class="button secondary" type="button" data-clear-image="setting-<?= e($key) ?>" <?= $value===''?'hidden':'' ?>>Xóa</button></div>
                                </div>
                            </div>
                        <?php elseif(in_array($key,['font_heading','font_body'],true)): ?>
                            <select id="setting-<?= e($key) ?>" name="<?= e($key) ?>"><?php foreach(['Cormorant Garamond','Lora','Inter'] as $font): ?><option value="<?= e($font) ?>" <?= $value===$font?'selected':'' ?>><?= e($font) ?></option><?php endforeach; ?></select>
                        <?php elseif($isLong): ?>
                            <textarea id="setting-<?= e($key) ?>" name="<?= e($key) ?>" rows="3"><?= e($value) ?></textarea>
                        <?php else: ?>
                            <input id="setting-<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e($value) ?>" <?= $key==='contact_email'?'type="email"':'' ?> <?= str_starts_with($key,'social_')?'type="url"':'' ?> >
                        <?php endif; ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
    <div class="settings-savebar"><span>Lưu các thay đổi cho toàn bộ website</span><button class="button" type="submit">Lưu cài đặt</button></div>
</form>
