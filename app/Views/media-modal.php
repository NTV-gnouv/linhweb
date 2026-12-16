<?php
$mediaItems = $mediaItems ?? [];
$mediaMonths = [];
foreach ($mediaItems as $mediaItem) {
    $ts = strtotime((string)($mediaItem['created_at'] ?? 'now')) ?: time();
    $month = date('Y-m', $ts);
    $mediaMonths[$month] = 'Tháng ' . date('m/Y', $ts);
}
?>
<dialog id="media-dialog" class="media-library-modal" aria-labelledby="media-library-title" data-upload-url="<?= e(url('admin/media-upload')) ?>" data-alt-url="<?= e(url('admin/media-alt')) ?>">
    <header class="media-modal-header">
        <div class="media-modal-title-wrap">
            <h2 id="media-library-title" data-media-modal-title>Chèn tập tin</h2>
            <span class="media-count-pill" data-media-count><?= count($mediaItems) ?> tệp</span>
        </div>
        <button type="button" class="media-modal-close" data-media-close aria-label="Đóng">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    </header>
    <div class="media-modal-tabs" role="tablist">
        <button type="button" class="active" role="tab" aria-selected="true" data-media-tab="library">
            <i class="fa-regular fa-images" aria-hidden="true"></i> Thư viện Media
        </button>
        <button type="button" role="tab" aria-selected="false" data-media-tab="upload">
            <i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i> Tải lên tệp mới
        </button>
    </div>
    <div class="media-modal-body">
        <main class="media-library-main">
            <section class="media-upload-pane" data-media-pane="upload" hidden>
                <div class="media-upload-dropzone" data-media-dropzone>
                    <div class="media-dropzone-icon"><i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i></div>
                    <h3>Kéo thả ảnh vào đây để tải lên</h3>
                    <p>hoặc chọn một hay nhiều ảnh từ máy tính của bạn</p>
                    <button class="button" type="button" data-media-browse>
                        <i class="fa-solid fa-folder-open" aria-hidden="true"></i> Chọn tệp từ máy
                    </button>
                    <small>Hỗ trợ JPEG, PNG, WebP, GIF · tối đa <?= (int)envv('UPLOAD_MAX_MB', '8') ?> MB mỗi ảnh</small>
                    <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" multiple data-media-file hidden>
                </div>
                <p class="media-upload-status" data-media-upload-status aria-live="polite"></p>
            </section>
            <section class="media-library-pane" data-media-pane="library">
                <div class="media-library-toolbar">
                    <label>
                        <span>Loại tệp</span>
                        <select data-media-type>
                            <option value="all">Tất cả tệp tin</option>
                            <option value="image">Hình ảnh</option>
                        </select>
                    </label>
                    <label>
                        <span>Thời gian</span>
                        <select data-media-date>
                            <option value="all">Tất cả các ngày</option>
                            <?php foreach ($mediaMonths as $month => $monthLabel): ?>
                                <option value="<?= e($month) ?>"><?= e($monthLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="media-search">
                        <span>Tìm kiếm</span>
                        <input type="search" data-media-search placeholder="Tìm theo tên tệp hoặc mô tả...">
                    </label>
                </div>
                <div class="media-library-scroll">
                    <div class="media-library-grid" data-media-grid>
                        <?php foreach ($mediaItems as $item):
                            $fileName = (string)($item['original_name'] ?? $item['file_name'] ?? basename($item['file_path']));
                            $mime = (string)($item['mime_type'] ?? 'image/jpeg');
                            $ts = strtotime((string)($item['created_at'] ?? 'now')) ?: time();
                            $month = date('Y-m', $ts);
                        ?>
                            <button type="button" class="media-attachment" data-media-item
                                data-id="<?= (int)$item['id'] ?>"
                                data-path="<?= e($item['file_path']) ?>"
                                data-url="<?= e(media_url($item['file_path'])) ?>"
                                data-name="<?= e($fileName) ?>"
                                data-mime="<?= e($mime) ?>"
                                data-size="<?= (int)($item['file_size'] ?? 0) ?>"
                                data-date="<?= e($month) ?>"
                                data-date-label="<?= e(date('d/m/Y H:i', $ts)) ?>"
                                data-alt="<?= e($item['alt_text'] ?? '') ?>"
                                data-search="<?= e(strtolower($fileName . ' ' . ($item['alt_text'] ?? ''))) ?>"
                                aria-label="Chọn <?= e($fileName) ?>" aria-pressed="false">
                                <span class="media-thumb-box">
                                    <img src="<?= e(media_url($item['file_path'])) ?>" alt="<?= e($item['alt_text'] ?? '') ?>" loading="lazy">
                                    <span class="media-check" aria-hidden="true"><i class="fa-solid fa-check"></i></span>
                                </span>
                                <span class="media-item-name"><?= e($fileName) ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <div class="media-no-results" data-media-empty <?= $mediaItems ? 'hidden' : '' ?>>
                        <i class="fa-regular fa-folder-open" aria-hidden="true"></i>
                        <p>Chưa có tệp phù hợp. Hãy tải ảnh mới lên.</p>
                    </div>
                </div>
            </section>
        </main>
        <aside class="media-details" data-media-details>
            <div class="media-details-empty" data-media-details-empty>
                <i class="fa-regular fa-image" aria-hidden="true"></i>
                <p>Chọn một ảnh bên trái để xem chi tiết và tùy chỉnh trước khi chèn.</p>
            </div>
            <div class="media-details-content" data-media-details-content hidden>
                <div class="media-details-preview-wrap">
                    <img class="media-details-preview" data-media-preview alt="">
                </div>
                <strong class="media-details-name" data-media-name></strong>
                <dl>
                    <div><dt>Loại tệp</dt><dd data-media-mime></dd></div>
                    <div><dt>Kích thước</dt><dd data-media-size></dd></div>
                    <div><dt>Độ phân giải</dt><dd data-media-dims>—</dd></div>
                    <div><dt>Ngày tải lên</dt><dd data-media-date-label></dd></div>
                </dl>
                <label class="media-alt-field">
                    <span>Văn bản thay thế (Alt)</span>
                    <input type="text" maxlength="255" data-media-alt-input placeholder="Mô tả ảnh cho SEO...">
                    <small class="media-alt-status" data-media-alt-status></small>
                </label>
                <div class="media-editor-options" data-media-editor-options hidden>
                    <h4>Tùy chọn hiển thị trong bài viết</h4>
                    <label>
                        <span>Căn lề ảnh</span>
                        <select data-media-align>
                            <option value="align-center">Căn giữa (khuyên dùng)</option>
                            <option value="align-wide">Toàn chiều rộng (100%)</option>
                            <option value="align-left">Căn trái (chữ bao quanh)</option>
                            <option value="align-right">Căn phải (chữ bao quanh)</option>
                        </select>
                    </label>
                    <label>
                        <span>Chiều rộng</span>
                        <select data-media-width>
                            <option value="100%">100% (Đầy khung)</option>
                            <option value="75%">75% (Lớn)</option>
                            <option value="50%">50% (Vừa)</option>
                            <option value="33%">33% (Nhỏ)</option>
                        </select>
                    </label>
                    <label>
                        <span>Chú thích ảnh (Caption)</span>
                        <input type="text" maxlength="255" data-media-caption placeholder="Tùy chọn: chú thích bên dưới ảnh">
                    </label>
                </div>
                <label class="media-url-field">
                    <span>URL tập tin</span>
                    <div class="media-url-row">
                        <input type="text" readonly data-media-url-input>
                        <button type="button" class="button secondary small" data-media-copy-url title="Sao chép URL">
                            <i class="fa-regular fa-copy" aria-hidden="true"></i>
                        </button>
                    </div>
                </label>
            </div>
        </aside>
    </div>
    <footer class="media-modal-footer">
        <span data-media-selection-status>Chưa chọn tệp</span>
        <div class="media-footer-actions">
            <button type="button" class="button secondary" data-media-close>Hủy</button>
            <button type="button" class="button" data-media-insert disabled>Chèn vào bài viết</button>
        </div>
    </footer>
</dialog>
