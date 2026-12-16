<?php
$editorField = (string)$field;
$editorHtml = clean_html((string)$value);
?>
<div class="wp-editor" data-wp-editor="<?= e($editorField) ?>">
    <div class="wp-editor-topbar">
        <div class="wp-editor-media-actions">
            <button type="button" class="button secondary small wp-media-btn" data-insert-image>
                <i class="fa-regular fa-images" aria-hidden="true"></i> Thêm Media
            </button>
            <button type="button" class="button secondary small" data-upload-editor-image data-upload-url="<?= e(url('admin/media-upload')) ?>">
                <i class="fa-solid fa-upload" aria-hidden="true"></i> Tải ảnh nhanh
            </button>
            <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" data-editor-image-file hidden>
        </div>
        <div class="wp-editor-view-actions">
            <div class="wp-mode-tabs" role="tablist" aria-label="Chế độ soạn thảo">
                <button type="button" class="active" role="tab" aria-selected="true" data-editor-mode="visual">Trực quan</button>
                <button type="button" role="tab" aria-selected="false" data-editor-mode="code">HTML</button>
            </div>
            <button type="button" class="wp-expand-btn" data-editor-fullscreen aria-pressed="false" title="Mở rộng toàn màn hình (Esc để thoát)">
                <i class="fa-solid fa-expand" aria-hidden="true"></i>
                <span data-expand-label>Mở rộng</span>
            </button>
        </div>
    </div>
    <div class="editor-toolbar wp-editor-toolbar" role="toolbar" aria-label="Thanh công cụ soạn thảo" data-editor-toolbar>
        <div class="wp-toolbar-group">
            <select class="wp-format-select" data-format-block aria-label="Định dạng đoạn">
                <option value="p">Đoạn văn</option>
                <option value="h2">Tiêu đề 2 (H2)</option>
                <option value="h3">Tiêu đề 3 (H3)</option>
                <option value="h4">Tiêu đề 4 (H4)</option>
                <option value="blockquote">Trích dẫn</option>
            </select>
        </div>
        <div class="wp-toolbar-group">
            <button type="button" data-cmd="bold" title="In đậm (Ctrl+B)"><i class="fa-solid fa-bold" aria-hidden="true"></i></button>
            <button type="button" data-cmd="italic" title="In nghiêng (Ctrl+I)"><i class="fa-solid fa-italic" aria-hidden="true"></i></button>
            <button type="button" data-cmd="underline" title="Gạch chân (Ctrl+U)"><i class="fa-solid fa-underline" aria-hidden="true"></i></button>
            <button type="button" data-cmd="strikeThrough" title="Gạch ngang"><i class="fa-solid fa-strikethrough" aria-hidden="true"></i></button>
        </div>
        <div class="wp-toolbar-group">
            <button type="button" data-cmd="justifyLeft" title="Căn trái"><i class="fa-solid fa-align-left" aria-hidden="true"></i></button>
            <button type="button" data-cmd="justifyCenter" title="Căn giữa"><i class="fa-solid fa-align-center" aria-hidden="true"></i></button>
            <button type="button" data-cmd="justifyRight" title="Căn phải"><i class="fa-solid fa-align-right" aria-hidden="true"></i></button>
            <button type="button" data-cmd="justifyFull" title="Căn đều"><i class="fa-solid fa-align-justify" aria-hidden="true"></i></button>
        </div>
        <div class="wp-toolbar-group">
            <button type="button" data-cmd="insertUnorderedList" title="Danh sách chấm"><i class="fa-solid fa-list-ul" aria-hidden="true"></i></button>
            <button type="button" data-cmd="insertOrderedList" title="Danh sách số"><i class="fa-solid fa-list-ol" aria-hidden="true"></i></button>
            <button type="button" data-cmd="formatBlock" data-value="blockquote" title="Trích dẫn"><i class="fa-solid fa-quote-left" aria-hidden="true"></i></button>
            <button type="button" data-cmd="insertHorizontalRule" title="Đường kẻ ngang"><i class="fa-solid fa-minus" aria-hidden="true"></i></button>
        </div>
        <div class="wp-toolbar-group">
            <button type="button" data-cmd="createLink" title="Chèn liên kết"><i class="fa-solid fa-link" aria-hidden="true"></i></button>
            <button type="button" data-cmd="unlink" title="Bỏ liên kết"><i class="fa-solid fa-link-slash" aria-hidden="true"></i></button>
        </div>
        <div class="wp-toolbar-group">
            <label class="wp-color-btn" title="Màu chữ">
                <i class="fa-solid fa-font" aria-hidden="true"></i>
                <input type="color" value="#1c1c1c" data-cmd-color="foreColor" aria-label="Chọn màu chữ">
            </label>
            <label class="wp-color-btn" title="Màu nền chữ">
                <i class="fa-solid fa-highlighter" aria-hidden="true"></i>
                <input type="color" value="#fff3a8" data-cmd-color="hiliteColor" aria-label="Chọn màu nền chữ">
            </label>
            <button type="button" data-cmd="removeFormat" title="Xóa định dạng"><i class="fa-solid fa-eraser" aria-hidden="true"></i></button>
        </div>
        <div class="wp-toolbar-group">
            <button type="button" data-cmd="undo" title="Hoàn tác (Ctrl+Z)"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i></button>
            <button type="button" data-cmd="redo" title="Làm lại (Ctrl+Y)"><i class="fa-solid fa-rotate-right" aria-hidden="true"></i></button>
        </div>
    </div>
    <div class="wp-editor-stage" data-editor-stage>
        <div class="editor-box" contenteditable="true" data-editor="<?= e($editorField) ?>" aria-label="Trình soạn thảo bài viết" data-placeholder="Bắt đầu viết nội dung tại đây..."><?= $editorHtml ?></div>
        <textarea class="editor-code-box" data-editor-code="<?= e($editorField) ?>" aria-label="Mã HTML bài viết" hidden><?= e($editorHtml) ?></textarea>
    </div>
    <div class="wp-editor-footer">
        <span class="wp-word-count" data-editor-wordcount>0 từ</span>
        <span class="wp-editor-tip">Nhấp vào ảnh trong bài để kéo thay đổi kích thước, căn lề hoặc thêm chú thích</span>
    </div>
    <textarea hidden name="<?= e($editorField) ?>" data-editor-input="<?= e($editorField) ?>"><?= e($editorHtml) ?></textarea>
</div>
