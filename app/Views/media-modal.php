<?php
$mediaItems=$mediaItems??[];
$mediaMonths=[];
foreach($mediaItems as $mediaItem){$month=date('Y-m',strtotime($mediaItem['created_at']??'now'));$mediaMonths[$month]=date('F Y',strtotime($mediaItem['created_at']??'now'));}
?>
<dialog id="media-dialog" class="media-library-modal" aria-labelledby="media-library-title" data-upload-url="<?= e(url('admin/media-upload')) ?>">
    <header class="media-modal-header"><h2 id="media-library-title">Chèn tập tin</h2><button type="button" class="media-modal-close" data-media-close aria-label="Đóng">×</button></header>
    <div class="media-modal-tabs" role="tablist"><button type="button" role="tab" aria-selected="false" data-media-tab="upload">Tải lên tệp mới</button><button type="button" class="active" role="tab" aria-selected="true" data-media-tab="library">Tất cả tệp tin</button></div>
    <div class="media-modal-body">
        <main class="media-library-main">
            <section class="media-upload-pane" data-media-pane="upload" hidden>
                <div class="media-upload-dropzone" data-media-dropzone><i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i><h3>Kéo thả ảnh vào đây</h3><p>hoặc</p><button class="button" type="button" data-media-browse>Tải lên tệp mới</button><small>JPEG, PNG, WebP hoặc GIF · tối đa <?= (int)envv('UPLOAD_MAX_MB','8') ?> MB</small><input type="file" accept="image/jpeg,image/png,image/webp,image/gif" data-media-file hidden></div><p class="media-upload-status" data-media-upload-status aria-live="polite"></p>
            </section>
            <section class="media-library-pane" data-media-pane="library">
                <div class="media-library-toolbar"><label>Lọc theo loại<select data-media-type><option value="all">Tất cả tệp tin</option><option value="image">Hình ảnh</option></select></label><label>Lọc theo ngày<select data-media-date><option value="all">Tất cả các ngày</option><?php foreach($mediaMonths as $month=>$monthLabel): ?><option value="<?= e($month) ?>"><?= e($monthLabel) ?></option><?php endforeach; ?></select></label><label class="media-search">Tìm tệp<input type="search" data-media-search placeholder="Tên tệp hoặc mô tả..."></label></div>
                <div class="media-library-scroll"><div class="media-library-grid" data-media-grid>
                    <?php foreach($mediaItems as $item): $fileName=(string)($item['original_name']??$item['file_name']??basename($item['file_path'])); $mime=(string)($item['mime_type']??'image/jpeg'); $month=date('Y-m',strtotime($item['created_at']??'now')); ?>
                        <button type="button" class="media-attachment" data-media-item data-id="<?= (int)$item['id'] ?>" data-path="<?= e($item['file_path']) ?>" data-url="<?= e(media_url($item['file_path'])) ?>" data-name="<?= e($fileName) ?>" data-mime="<?= e($mime) ?>" data-size="<?= (int)($item['file_size']??0) ?>" data-date="<?= e($month) ?>" data-date-label="<?= e(date('Y-m-d H:i',strtotime($item['created_at']??'now'))) ?>" data-alt="<?= e($item['alt_text']??'') ?>" data-search="<?= e(strtolower($fileName.' '.($item['alt_text']??''))) ?>" aria-label="Chọn <?= e($fileName) ?>"><img src="<?= e(media_url($item['file_path'])) ?>" alt="<?= e($item['alt_text']??'') ?>" loading="lazy"><span><?= e($fileName) ?></span></button>
                    <?php endforeach; ?>
                </div><p class="media-no-results" data-media-empty <?= $mediaItems?'hidden':'' ?>>Chưa có tệp phù hợp. Hãy tải ảnh mới lên.</p></div>
            </section>
        </main>
        <aside class="media-details" data-media-details><div class="media-details-empty" data-media-details-empty><i class="fa-regular fa-image" aria-hidden="true"></i><p>Chọn một tệp để xem chi tiết</p></div><div class="media-details-content" data-media-details-content hidden><img class="media-details-preview" data-media-preview alt=""><strong class="media-details-name" data-media-name></strong><dl><div><dt>Loại tệp</dt><dd data-media-mime></dd></div><div><dt>Kích thước</dt><dd data-media-size></dd></div><div><dt>Ngày tải lên</dt><dd data-media-date-label></dd></div></dl><label class="media-alt-field">Văn bản thay thế<input type="text" maxlength="255" data-media-alt-input></label><label class="media-url-field">URL tập tin<input type="text" readonly data-media-url-input></label></div></aside>
    </div>
    <footer class="media-modal-footer"><span data-media-selection-status>Chưa chọn tệp</span><button type="button" class="button" data-media-insert disabled>Chèn vào bài viết</button></footer>
</dialog>
