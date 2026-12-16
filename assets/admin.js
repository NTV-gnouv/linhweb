(() => {
    const mediaDialog = document.getElementById('media-dialog');
    let targetInput = null;
    let activeEditor = null;
    let replaceImageTarget = null;
    let editorRange = null;
    let selectedMedia = null;
    let returnFocus = null;

    const getCsrf = () => document.querySelector('input[name="_csrf"]')?.value || '';

    const formatBytes = (bytes) => {
        if (!bytes) return '—';
        if (bytes < 1024) return `${bytes} B`;
        if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
        return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
    };

    const escapeHtmlAttr = (str) => String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');

    const countWords = (html) => {
        const div = document.createElement('div');
        div.innerHTML = html || '';
        const text = (div.textContent || '').replace(/\s+/g, ' ').trim();
        return text ? text.split(' ').length : 0;
    };

    const syncEditor = (editor) => {
        if (!editor) return;
        const wrap = editor.closest('[data-wp-editor]');
        const form = editor.closest('form');
        const hidden = form?.querySelector(`[data-editor-input="${CSS.escape(editor.dataset.editor)}"]`);
        const codeBox = wrap?.querySelector('[data-editor-code]');
        const isCodeMode = codeBox && !codeBox.hidden;
        const html = isCodeMode ? codeBox.value : editor.innerHTML;
        if (hidden) hidden.value = html;
        if (codeBox && !isCodeMode) codeBox.value = html;
        const wc = wrap?.querySelector('[data-editor-wordcount]');
        if (wc) wc.textContent = `${countWords(html)} từ`;
    };

    const updateImageFieldPreview = (input, mediaUrl = '') => {
        if (!input) return;
        const bannerField = input.closest('[data-banner-field]');
        if (bannerField) {
            const preview = bannerField.querySelector('[data-banner-preview]');
            const img = bannerField.querySelector('[data-banner-preview-img]');
            const badge = bannerField.querySelector('[data-banner-badge]');
            const clearBtn = bannerField.querySelector('[data-clear-image]');
            const hasCustom = Boolean(input.value.trim());
            const defaultUrl = bannerField.dataset.defaultUrl || '';
            const resolvedUrl = hasCustom ? mediaUrl : defaultUrl;
            if (img) {
                if (resolvedUrl) {
                    img.src = resolvedUrl;
                    img.hidden = false;
                } else {
                    img.removeAttribute('src');
                    img.hidden = true;
                }
            }
            if (preview) preview.classList.toggle('is-empty', !resolvedUrl);
            if (badge) badge.hidden = hasCustom || !defaultUrl;
            if (clearBtn) clearBtn.hidden = !hasCustom;
            return;
        }
        const imageField = input.closest('[data-image-field]');
        if (imageField) {
            const preview = imageField.querySelector('[data-image-preview]');
            const img = imageField.querySelector('[data-image-preview-img]');
            const icon = imageField.querySelector('[data-image-preview-icon]');
            const clearBtn = imageField.querySelector('[data-clear-image]');
            const val = input.value.trim();
            const resolvedUrl = mediaUrl || (val ? (/^https?:\/\//i.test(val) || val.startsWith('/') ? val : `/${val}`) : '');
            if (img) {
                if (val && resolvedUrl) {
                    img.src = resolvedUrl;
                    img.hidden = false;
                } else {
                    img.removeAttribute('src');
                    img.hidden = true;
                }
            }
            if (icon) icon.hidden = Boolean(val);
            if (preview) preview.classList.toggle('is-empty', !val);
            if (clearBtn) clearBtn.hidden = !val;
        }
    };

    // =========================================================================
    // 1. Media Library Modal
    // =========================================================================
    const updateMediaCount = () => {
        if (!mediaDialog) return;
        const countEl = mediaDialog.querySelector('[data-media-count]');
        if (!countEl) return;
        const total = mediaDialog.querySelectorAll('[data-media-item]').length;
        countEl.textContent = `${total} tệp`;
    };

    const selectMedia = (item) => {
        if (!mediaDialog || !item) return;
        mediaDialog.querySelectorAll('[data-media-item]').forEach((button) => {
            const isSelected = button === item;
            button.classList.toggle('selected', isSelected);
            button.setAttribute('aria-pressed', String(isSelected));
        });
        selectedMedia = {
            id: item.dataset.id,
            path: item.dataset.path,
            url: item.dataset.url,
            name: item.dataset.name,
            mime: item.dataset.mime,
            size: Number(item.dataset.size || 0),
            date: item.dataset.date,
            alt: item.dataset.alt || '',
            dateLabel: item.dataset.dateLabel || item.dataset.date || '',
        };

        mediaDialog.querySelector('[data-media-details-empty]').hidden = true;
        mediaDialog.querySelector('[data-media-details-content]').hidden = false;
        const previewImg = mediaDialog.querySelector('[data-media-preview]');
        const dimsEl = mediaDialog.querySelector('[data-media-dims]');
        if (dimsEl) dimsEl.textContent = 'Đang tải…';
        previewImg.onload = () => {
            if (dimsEl && previewImg.naturalWidth) {
                dimsEl.textContent = `${previewImg.naturalWidth} × ${previewImg.naturalHeight} px`;
            }
        };
        previewImg.src = selectedMedia.url;
        previewImg.alt = selectedMedia.alt || selectedMedia.name;
        mediaDialog.querySelector('[data-media-name]').textContent = selectedMedia.name;
        mediaDialog.querySelector('[data-media-mime]').textContent = selectedMedia.mime;
        mediaDialog.querySelector('[data-media-size]').textContent = formatBytes(selectedMedia.size);
        mediaDialog.querySelector('[data-media-date-label]').textContent = selectedMedia.dateLabel;
        mediaDialog.querySelector('[data-media-alt-input]').value = selectedMedia.alt;
        const altStatus = mediaDialog.querySelector('[data-media-alt-status]');
        if (altStatus) altStatus.textContent = '';
        mediaDialog.querySelector('[data-media-url-input]').value = selectedMedia.url;
        mediaDialog.querySelector('[data-media-selection-status]').textContent = `Đã chọn: ${selectedMedia.name}`;
        const insertButton = mediaDialog.querySelector('[data-media-insert]');
        insertButton.disabled = false;
        insertButton.textContent = replaceImageTarget
            ? 'Thay bằng ảnh này'
            : (targetInput ? 'Dùng ảnh này' : 'Chèn vào bài viết');
    };

    const insertImageIntoEditor = (editor, { url, alt, align, width, caption }) => {
        if (!editor) return null;
        const safeAlign = ['align-left', 'align-center', 'align-right', 'align-wide'].includes(align) ? align : 'align-center';
        const safeWidth = safeAlign === 'align-wide' ? '100%' : (width || '100%');
        let wrapperNode;

        if (caption && caption.trim()) {
            const fig = document.createElement('figure');
            fig.className = `editor-figure ${safeAlign}`;
            fig.style.width = safeWidth;
            const img = document.createElement('img');
            img.src = url;
            img.alt = alt || '';
            img.loading = 'lazy';
            const cap = document.createElement('figcaption');
            cap.textContent = caption.trim();
            fig.append(img, cap);
            wrapperNode = fig;
        } else {
            const img = document.createElement('img');
            img.src = url;
            img.alt = alt || '';
            img.loading = 'lazy';
            img.className = safeAlign;
            img.style.width = safeWidth;
            wrapperNode = img;
        }

        editor.focus();
        const selection = window.getSelection();
        let inserted = false;
        if (editorRange && editor.contains(editorRange.commonAncestorContainer)) {
            selection?.removeAllRanges();
            selection?.addRange(editorRange);
            const range = selection?.rangeCount ? selection.getRangeAt(0) : null;
            if (range) {
                range.deleteContents();
                range.insertNode(wrapperNode);
                const spacer = document.createElement('p');
                spacer.innerHTML = '<br>';
                wrapperNode.after(spacer);
                const nextRange = document.createRange();
                nextRange.setStart(spacer, 0);
                nextRange.collapse(true);
                selection.removeAllRanges();
                selection.addRange(nextRange);
                inserted = true;
            }
        }
        if (!inserted) {
            editor.append(wrapperNode);
            const spacer = document.createElement('p');
            spacer.innerHTML = '<br>';
            editor.append(spacer);
        }
        syncEditor(editor);
        return wrapperNode.tagName === 'FIGURE' ? wrapperNode.querySelector('img') : wrapperNode;
    };

    const openMediaDialog = (trigger) => {
        if (!mediaDialog) {
            alert('Không tìm thấy thư viện media. Tải lại trang và thử lại.');
            return;
        }
        returnFocus = trigger;
        selectedMedia = null;
        mediaDialog.querySelectorAll('[data-media-item]').forEach((button) => {
            button.classList.remove('selected');
            button.setAttribute('aria-pressed', 'false');
        });
        mediaDialog.querySelector('[data-media-details-empty]').hidden = false;
        mediaDialog.querySelector('[data-media-details-content]').hidden = true;
        mediaDialog.querySelector('[data-media-selection-status]').textContent = 'Chưa chọn tệp';

        const modalTitle = mediaDialog.querySelector('[data-media-modal-title]');
        const editorOptions = mediaDialog.querySelector('[data-media-editor-options]');
        const insertButton = mediaDialog.querySelector('[data-media-insert]');
        const isEditorInsert = Boolean(activeEditor && !replaceImageTarget);

        if (modalTitle) {
            modalTitle.textContent = replaceImageTarget
                ? 'Thay đổi ảnh trong bài viết'
                : (targetInput ? 'Chọn ảnh từ thư viện Media' : 'Chèn ảnh vào bài viết');
        }
        if (editorOptions) {
            editorOptions.hidden = !isEditorInsert;
            if (isEditorInsert) {
                const captionInput = editorOptions.querySelector('[data-media-caption]');
                if (captionInput) captionInput.value = '';
            }
        }
        insertButton.disabled = true;
        insertButton.textContent = replaceImageTarget
            ? 'Thay bằng ảnh này'
            : (targetInput ? 'Dùng ảnh này' : 'Chèn vào bài viết');

        const statusEl = mediaDialog.querySelector('[data-media-upload-status]');
        if (statusEl) statusEl.textContent = '';

        mediaDialog.querySelector('[data-media-tab="library"]').click();
        if (targetInput && targetInput.value) {
            const currentItem = [...mediaDialog.querySelectorAll('[data-media-item]')].find(
                (button) => button.dataset.path === targetInput.value
            );
            if (currentItem) selectMedia(currentItem);
        }
        mediaDialog.showModal();
    };

    document.querySelectorAll('[data-open-media]').forEach((button) => {
        button.addEventListener('click', () => {
            targetInput = document.getElementById(button.dataset.target);
            activeEditor = null;
            replaceImageTarget = null;
            editorRange = null;
            openMediaDialog(button);
        });
    });

    document.querySelectorAll('[data-clear-image]').forEach((button) => {
        button.addEventListener('click', () => {
            const input = document.getElementById(button.dataset.clearImage);
            if (!input) return;
            input.value = '';
            updateImageFieldPreview(input, '');
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
    });

    document.querySelectorAll('[data-banner-title-input]').forEach((input) => {
        const previewTitle = input.closest('form')?.querySelector('[data-banner-title-preview]');
        if (!previewTitle) return;
        input.addEventListener('input', () => {
            previewTitle.textContent = input.value.trim() || 'Tên danh mục';
        });
    });

    if (mediaDialog) {
        mediaDialog.querySelectorAll('[data-media-close]').forEach((button) => {
            button.addEventListener('click', () => mediaDialog.close());
        });
        mediaDialog.addEventListener('click', (event) => {
            if (event.target === mediaDialog) mediaDialog.close();
        });
        mediaDialog.querySelectorAll('[data-media-tab]').forEach((button) => {
            button.addEventListener('click', () => {
                const tab = button.dataset.mediaTab;
                mediaDialog.querySelectorAll('[data-media-tab]').forEach((tabButton) => {
                    const active = tabButton === button;
                    tabButton.classList.toggle('active', active);
                    tabButton.setAttribute('aria-selected', String(active));
                });
                mediaDialog.querySelectorAll('[data-media-pane]').forEach((pane) => {
                    pane.hidden = pane.dataset.mediaPane !== tab;
                });
            });
        });

        const bindMediaTile = (button) => {
            button.addEventListener('click', () => selectMedia(button));
            button.addEventListener('dblclick', () => {
                selectMedia(button);
                mediaDialog.querySelector('[data-media-insert]').click();
            });
        };
        mediaDialog.querySelectorAll('[data-media-item]').forEach(bindMediaTile);

        const copyUrlBtn = mediaDialog.querySelector('[data-media-copy-url]');
        if (copyUrlBtn) {
            copyUrlBtn.addEventListener('click', async () => {
                const urlVal = mediaDialog.querySelector('[data-media-url-input]')?.value || '';
                if (!urlVal) return;
                try {
                    await navigator.clipboard.writeText(urlVal);
                    copyUrlBtn.innerHTML = '<i class="fa-solid fa-check" aria-hidden="true"></i>';
                    window.setTimeout(() => {
                        copyUrlBtn.innerHTML = '<i class="fa-regular fa-copy" aria-hidden="true"></i>';
                    }, 1500);
                } catch (e) {
                    prompt('Sao chép URL:', urlVal);
                }
            });
        }

        const mediaAltInput = mediaDialog.querySelector('[data-media-alt-input]');
        const mediaAltStatus = mediaDialog.querySelector('[data-media-alt-status]');
        mediaAltInput.addEventListener('change', async () => {
            if (!selectedMedia) return;
            const alt = mediaAltInput.value.trim();
            const payload = new FormData();
            payload.append('id', selectedMedia.id);
            payload.append('alt_text', alt);
            payload.append('_csrf', getCsrf());
            if (mediaAltStatus) mediaAltStatus.textContent = 'Đang lưu…';
            try {
                const altUrl = mediaDialog.dataset.altUrl || mediaDialog.dataset.uploadUrl.replace('media-upload', 'media-alt');
                const response = await fetch(altUrl, {
                    method: 'POST',
                    body: payload,
                    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                });
                const result = await response.json();
                if (!response.ok || !result.ok) throw new Error(result.message || 'Không lưu được văn bản thay thế.');
                selectedMedia.alt = result.alt;
                const selected = mediaDialog.querySelector(`[data-media-item][data-id="${CSS.escape(selectedMedia.id)}"]`);
                if (selected) {
                    selected.dataset.alt = result.alt;
                    selected.dataset.search = `${selected.dataset.name} ${result.alt}`.toLowerCase();
                    selected.querySelector('img').alt = result.alt;
                }
                if (mediaAltStatus) {
                    mediaAltStatus.textContent = 'Đã lưu alt text';
                    window.setTimeout(() => { if (mediaAltStatus.textContent === 'Đã lưu alt text') mediaAltStatus.textContent = ''; }, 2000);
                }
            } catch (error) {
                if (mediaAltStatus) mediaAltStatus.textContent = error.message || 'Lỗi lưu alt text';
            }
        });

        const applyMediaFilters = () => {
            const type = mediaDialog.querySelector('[data-media-type]').value;
            const date = mediaDialog.querySelector('[data-media-date]').value;
            const search = mediaDialog.querySelector('[data-media-search]').value.trim().toLowerCase();
            let visible = 0;
            mediaDialog.querySelectorAll('[data-media-item]').forEach((item) => {
                const matchesType = type === 'all' || item.dataset.mime.startsWith(`${type}/`);
                const matchesDate = date === 'all' || item.dataset.date === date;
                const matchesSearch = !search || item.dataset.search.includes(search);
                const show = matchesType && matchesDate && matchesSearch;
                item.hidden = !show;
                if (show) visible++;
            });
            mediaDialog.querySelector('[data-media-empty]').hidden = visible > 0;
        };
        ['[data-media-type]', '[data-media-date]'].forEach((selector) => {
            mediaDialog.querySelector(selector).addEventListener('change', applyMediaFilters);
        });
        mediaDialog.querySelector('[data-media-search]').addEventListener('input', applyMediaFilters);

        const addMediaToGrid = (media) => {
            const grid = mediaDialog.querySelector('[data-media-grid]');
            const dateSelect = mediaDialog.querySelector('[data-media-date]');
            if (dateSelect && media.date && ![...dateSelect.options].some((o) => o.value === media.date)) {
                const opt = document.createElement('option');
                opt.value = media.date;
                const [y, m] = media.date.split('-');
                opt.textContent = m && y ? `Tháng ${m}/${y}` : media.date;
                dateSelect.append(opt);
            }
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'media-attachment';
            item.dataset.mediaItem = '';
            item.dataset.id = media.id;
            item.dataset.path = media.path;
            item.dataset.url = media.url;
            item.dataset.name = media.name;
            item.dataset.mime = media.mime;
            item.dataset.size = media.size;
            item.dataset.date = media.date;
            item.dataset.dateLabel = new Date().toLocaleDateString('vi-VN');
            item.dataset.alt = media.alt || '';
            item.dataset.search = `${media.name} ${media.alt || ''}`.toLowerCase();
            item.setAttribute('aria-label', `Chọn ${media.name}`);
            item.setAttribute('aria-pressed', 'false');
            item.innerHTML = `<span class="media-thumb-box"><img src="${escapeHtmlAttr(media.url)}" alt="${escapeHtmlAttr(media.alt || '')}"><span class="media-check" aria-hidden="true"><i class="fa-solid fa-check"></i></span></span><span class="media-item-name"></span>`;
            item.querySelector('.media-item-name').textContent = media.name;
            bindMediaTile(item);
            grid.prepend(item);
            mediaDialog.querySelector('[data-media-empty]').hidden = true;
            updateMediaCount();
            return item;
        };

        const uploadFiles = async (fileList) => {
            const files = [...(fileList || [])].filter(Boolean);
            if (!files.length) return;
            const status = mediaDialog.querySelector('[data-media-upload-status]');
            let lastItem = null;
            for (let i = 0; i < files.length; i++) {
                const file = files[i];
                const payload = new FormData();
                payload.append('image', file);
                payload.append('alt_text', file.name.replace(/\.[^.]+$/, '').slice(0, 255));
                payload.append('_csrf', getCsrf());
                status.textContent = files.length > 1
                    ? `Đang tải lên (${i + 1}/${files.length}): ${file.name}…`
                    : `Đang tải lên ${file.name}…`;
                try {
                    const response = await fetch(mediaDialog.dataset.uploadUrl, {
                        method: 'POST',
                        body: payload,
                        headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                    });
                    const result = await response.json();
                    if (!response.ok || !result.ok) throw new Error(result.message || 'Không thể tải ảnh lên.');
                    lastItem = addMediaToGrid(result);
                } catch (error) {
                    status.textContent = error.message || 'Không thể tải ảnh lên.';
                    return;
                }
            }
            status.textContent = `Đã tải lên ${files.length} ảnh vào thư viện Media.`;
            mediaDialog.querySelector('[data-media-search]').value = '';
            mediaDialog.querySelector('[data-media-date]').value = 'all';
            mediaDialog.querySelector('[data-media-type]').value = 'all';
            applyMediaFilters();
            mediaDialog.querySelector('[data-media-tab="library"]').click();
            if (lastItem) selectMedia(lastItem);
        };

        const fileInput = mediaDialog.querySelector('[data-media-file]');
        mediaDialog.querySelector('[data-media-browse]').addEventListener('click', () => fileInput.click());
        fileInput.addEventListener('change', () => {
            if (fileInput.files?.length) uploadFiles(fileInput.files);
            fileInput.value = '';
        });
        const dropzone = mediaDialog.querySelector('[data-media-dropzone]');
        ['dragenter', 'dragover'].forEach((eventName) => dropzone.addEventListener(eventName, (event) => {
            event.preventDefault();
            dropzone.classList.add('dragover');
        }));
        ['dragleave', 'drop'].forEach((eventName) => dropzone.addEventListener(eventName, (event) => {
            event.preventDefault();
            dropzone.classList.remove('dragover');
        }));
        dropzone.addEventListener('drop', (event) => uploadFiles(event.dataTransfer?.files));

        mediaDialog.addEventListener('close', () => {
            if (returnFocus && typeof returnFocus.focus === 'function') returnFocus.focus();
            targetInput = null;
            activeEditor = null;
            replaceImageTarget = null;
            editorRange = null;
        });
        mediaDialog.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                mediaDialog.close();
            }
        });
    }

    // =========================================================================
    // 2. WordPress-Style Rich Editor + Interactive Image Resize & Toolbar
    // =========================================================================
    const initWpEditor = (wrap) => {
        const editor = wrap.querySelector('[data-editor]');
        const stage = wrap.querySelector('[data-editor-stage]');
        const codeBox = wrap.querySelector('[data-editor-code]');
        const toolbar = wrap.querySelector('[data-editor-toolbar]');
        const formatSelect = wrap.querySelector('[data-format-block]');
        const fullscreenBtn = wrap.querySelector('[data-editor-fullscreen]');
        const modeButtons = [...wrap.querySelectorAll('[data-editor-mode]')];
        if (!editor || !stage) return;

        // Floating Image Overlay & Toolbar (outside contenteditable so never saved)
        const imgOverlay = document.createElement('div');
        imgOverlay.className = 'wp-img-overlay';
        imgOverlay.hidden = true;
        imgOverlay.innerHTML = `
            <span class="wp-img-size-badge" data-img-badge>100%</span>
            <span class="wp-resize-handle handle-e" data-resize="e" title="Kéo để chỉnh chiều rộng"></span>
            <span class="wp-resize-handle handle-w" data-resize="w" title="Kéo để chỉnh chiều rộng"></span>
            <span class="wp-resize-handle handle-se" data-resize="se" title="Kéo góc để thay đổi kích thước"></span>
            <span class="wp-resize-handle handle-sw" data-resize="sw" title="Kéo góc để thay đổi kích thước"></span>
            <div class="wp-img-toolbar" role="toolbar" aria-label="Tùy chỉnh hình ảnh">
                <button type="button" data-img-align="align-left" title="Căn trái"><i class="fa-solid fa-align-left"></i></button>
                <button type="button" data-img-align="align-center" title="Căn giữa"><i class="fa-solid fa-align-center"></i></button>
                <button type="button" data-img-align="align-right" title="Căn phải"><i class="fa-solid fa-align-right"></i></button>
                <button type="button" data-img-align="align-wide" title="Toàn chiều rộng"><i class="fa-solid fa-arrows-left-right"></i></button>
                <span class="wp-img-sep"></span>
                <button type="button" data-img-width="25%" title="Chiều rộng 25%">25%</button>
                <button type="button" data-img-width="50%" title="Chiều rộng 50%">50%</button>
                <button type="button" data-img-width="75%" title="Chiều rộng 75%">75%</button>
                <button type="button" data-img-width="100%" title="Chiều rộng 100%">100%</button>
                <span class="wp-img-sep"></span>
                <button type="button" data-img-caption title="Thêm / sửa chú thích"><i class="fa-regular fa-closed-captioning"></i></button>
                <button type="button" data-img-alt title="Sửa văn bản thay thế (Alt)">Alt</button>
                <button type="button" data-img-replace title="Thay ảnh từ Media"><i class="fa-regular fa-images"></i></button>
                <button type="button" class="danger" data-img-delete title="Xóa ảnh"><i class="fa-regular fa-trash-can"></i></button>
            </div>
        `;
        stage.append(imgOverlay);

        let selectedImg = null;
        let savedColorRange = null;

        const getTargetContainer = (img) => img?.closest('figure.editor-figure') || img;

        const positionImgOverlay = () => {
            if (!selectedImg || !editor.contains(selectedImg) || !codeBox.hidden) {
                imgOverlay.hidden = true;
                selectedImg = null;
                return;
            }
            const target = getTargetContainer(selectedImg);
            const stageRect = stage.getBoundingClientRect();
            const imgRect = selectedImg.getBoundingClientRect();
            imgOverlay.hidden = false;
            imgOverlay.style.left = `${imgRect.left - stageRect.left + stage.scrollLeft}px`;
            imgOverlay.style.top = `${imgRect.top - stageRect.top + stage.scrollTop}px`;
            imgOverlay.style.width = `${imgRect.width}px`;
            imgOverlay.style.height = `${imgRect.height}px`;

            const editorWidth = editor.clientWidth || 1;
            const pct = Math.min(100, Math.max(10, Math.round((imgRect.width / editorWidth) * 100)));
            imgOverlay.querySelector('[data-img-badge]').textContent = `${pct}% · ${Math.round(imgRect.width)}px`;

            const alignClasses = ['align-left', 'align-center', 'align-right', 'align-wide'];
            const currentAlign = alignClasses.find((c) => target.classList.contains(c)) || 'align-center';
            imgOverlay.querySelectorAll('[data-img-align]').forEach((btn) => {
                btn.classList.toggle('active', btn.dataset.imgAlign === currentAlign);
            });
            const currentW = target.style.width || '';
            imgOverlay.querySelectorAll('[data-img-width]').forEach((btn) => {
                btn.classList.toggle('active', btn.dataset.imgWidth === currentW);
            });
            const toolbarEl = imgOverlay.querySelector('.wp-img-toolbar');
            if (toolbarEl) {
                toolbarEl.classList.toggle('place-bottom', imgRect.top - stageRect.top < 54);
            }
        };

        const selectEditorImage = (img) => {
            selectedImg = img;
            positionImgOverlay();
        };

        const clearSelectedImage = () => {
            selectedImg = null;
            imgOverlay.hidden = true;
        };

        editor.addEventListener('click', (event) => {
            const img = event.target.closest('img');
            if (img && editor.contains(img)) {
                event.preventDefault();
                selectEditorImage(img);
            } else {
                clearSelectedImage();
            }
        });

        // Drag-to-resize on image handles
        imgOverlay.querySelectorAll('[data-resize]').forEach((handle) => {
            handle.addEventListener('mousedown', (event) => {
                if (!selectedImg) return;
                event.preventDefault();
                event.stopPropagation();
                const dir = handle.dataset.resize;
                const target = getTargetContainer(selectedImg);
                const startX = event.clientX;
                const startWidth = selectedImg.getBoundingClientRect().width;
                const editorStyle = window.getComputedStyle(editor);
                const maxWidth = editor.clientWidth - parseFloat(editorStyle.paddingLeft || '0') - parseFloat(editorStyle.paddingRight || '0');

                const onMove = (moveEvent) => {
                    const deltaX = dir === 'w' || dir === 'sw' ? (startX - moveEvent.clientX) : (moveEvent.clientX - startX);
                    const nextPx = Math.max(80, Math.min(maxWidth, startWidth + deltaX));
                    const nextPct = Math.min(100, Math.max(15, Math.round((nextPx / maxWidth) * 100)));
                    target.classList.remove('align-wide');
                    target.style.width = `${nextPct}%`;
                    if (target.tagName === 'FIGURE') {
                        selectedImg.style.width = '100%';
                    }
                    positionImgOverlay();
                };
                const onUp = () => {
                    window.removeEventListener('mousemove', onMove);
                    window.removeEventListener('mouseup', onUp);
                    syncEditor(editor);
                    positionImgOverlay();
                };
                window.addEventListener('mousemove', onMove);
                window.addEventListener('mouseup', onUp);
            });
        });

        // Floating image toolbar actions
        imgOverlay.querySelectorAll('[data-img-align]').forEach((btn) => {
            btn.addEventListener('click', (event) => {
                event.preventDefault();
                if (!selectedImg) return;
                const target = getTargetContainer(selectedImg);
                target.classList.remove('align-left', 'align-center', 'align-right', 'align-wide');
                target.classList.add(btn.dataset.imgAlign);
                if (btn.dataset.imgAlign === 'align-wide') {
                    target.style.width = '100%';
                } else if ((btn.dataset.imgAlign === 'align-left' || btn.dataset.imgAlign === 'align-right') && (!target.style.width || target.style.width === '100%')) {
                    target.style.width = '50%';
                }
                syncEditor(editor);
                positionImgOverlay();
            });
        });

        imgOverlay.querySelectorAll('[data-img-width]').forEach((btn) => {
            btn.addEventListener('click', (event) => {
                event.preventDefault();
                if (!selectedImg) return;
                const target = getTargetContainer(selectedImg);
                target.classList.remove('align-wide');
                target.style.width = btn.dataset.imgWidth;
                if (target.tagName === 'FIGURE') selectedImg.style.width = '100%';
                syncEditor(editor);
                positionImgOverlay();
            });
        });

        imgOverlay.querySelector('[data-img-caption]').addEventListener('click', (event) => {
            event.preventDefault();
            if (!selectedImg) return;
            const existingFig = selectedImg.closest('figure.editor-figure');
            const currentCaption = existingFig?.querySelector('figcaption')?.textContent || '';
            const nextCaption = prompt('Nhập chú thích cho ảnh (để trống để bỏ chú thích):', currentCaption);
            if (nextCaption === null) return;
            if (nextCaption.trim() === '') {
                if (existingFig) {
                    const align = ['align-left', 'align-center', 'align-right', 'align-wide'].find((c) => existingFig.classList.contains(c)) || 'align-center';
                    selectedImg.className = align;
                    if (existingFig.style.width) selectedImg.style.width = existingFig.style.width;
                    existingFig.replaceWith(selectedImg);
                }
            } else if (existingFig) {
                let cap = existingFig.querySelector('figcaption');
                if (!cap) {
                    cap = document.createElement('figcaption');
                    existingFig.append(cap);
                }
                cap.textContent = nextCaption.trim();
            } else {
                const fig = document.createElement('figure');
                const align = ['align-left', 'align-center', 'align-right', 'align-wide'].find((c) => selectedImg.classList.contains(c)) || 'align-center';
                fig.className = `editor-figure ${align}`;
                if (selectedImg.style.width) fig.style.width = selectedImg.style.width;
                selectedImg.className = '';
                selectedImg.style.width = '100%';
                selectedImg.replaceWith(fig);
                const cap = document.createElement('figcaption');
                cap.textContent = nextCaption.trim();
                fig.append(selectedImg, cap);
            }
            syncEditor(editor);
            positionImgOverlay();
        });

        imgOverlay.querySelector('[data-img-alt]').addEventListener('click', (event) => {
            event.preventDefault();
            if (!selectedImg) return;
            const nextAlt = prompt('Nhập văn bản thay thế (Alt text cho SEO):', selectedImg.alt || '');
            if (nextAlt === null) return;
            selectedImg.alt = nextAlt.trim();
            syncEditor(editor);
        });

        imgOverlay.querySelector('[data-img-replace]').addEventListener('click', (event) => {
            event.preventDefault();
            if (!selectedImg) return;
            activeEditor = editor;
            targetInput = null;
            replaceImageTarget = selectedImg;
            openMediaDialog(event.currentTarget);
        });

        imgOverlay.querySelector('[data-img-delete]').addEventListener('click', (event) => {
            event.preventDefault();
            if (!selectedImg) return;
            const target = getTargetContainer(selectedImg);
            target.remove();
            clearSelectedImage();
            syncEditor(editor);
        });

        // Keep overlay aligned on scroll/resize/input
        editor.addEventListener('scroll', positionImgOverlay);
        window.addEventListener('resize', positionImgOverlay);
        document.addEventListener('click', (event) => {
            if (!wrap.contains(event.target)) clearSelectedImage();
        });

        // Visual / HTML Mode Switcher
        modeButtons.forEach((btn) => {
            btn.addEventListener('click', () => {
                const mode = btn.dataset.editorMode;
                modeButtons.forEach((tab) => {
                    const active = tab === btn;
                    tab.classList.toggle('active', active);
                    tab.setAttribute('aria-selected', String(active));
                });
                if (mode === 'code') {
                    clearSelectedImage();
                    codeBox.value = editor.innerHTML;
                    editor.hidden = true;
                    codeBox.hidden = false;
                    if (toolbar) toolbar.hidden = true;
                } else {
                    editor.innerHTML = codeBox.value;
                    codeBox.hidden = true;
                    editor.hidden = false;
                    if (toolbar) toolbar.hidden = false;
                }
                syncEditor(editor);
            });
        });

        // Fullscreen / Expand Toggle
        const setFullscreen = (open) => {
            wrap.classList.toggle('is-fullscreen', open);
            document.body.classList.toggle('wp-editor-fullscreen-open', open);
            if (fullscreenBtn) {
                fullscreenBtn.setAttribute('aria-pressed', String(open));
                const icon = fullscreenBtn.querySelector('i');
                const label = fullscreenBtn.querySelector('[data-expand-label]');
                if (icon) icon.className = open ? 'fa-solid fa-compress' : 'fa-solid fa-expand';
                if (label) label.textContent = open ? 'Thu gọn' : 'Mở rộng';
            }
            window.setTimeout(positionImgOverlay, 30);
        };
        if (fullscreenBtn) {
            fullscreenBtn.addEventListener('click', () => setFullscreen(!wrap.classList.contains('is-fullscreen')));
        }
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && wrap.classList.contains('is-fullscreen') && (!mediaDialog || !mediaDialog.open)) {
                setFullscreen(false);
            }
        });

        // Toolbar commands
        wrap.querySelectorAll('[data-cmd]').forEach((button) => {
            button.addEventListener('mousedown', (event) => event.preventDefault());
            button.addEventListener('click', () => {
                editor.focus();
                const command = button.dataset.cmd;
                const value = button.dataset.value;
                if (command === 'createLink') {
                    const sel = window.getSelection();
                    const existingLink = sel?.anchorNode?.parentElement?.closest('a');
                    const href = prompt('Nhập liên kết (https://, mailto: hoặc /duong-dan):', existingLink?.getAttribute('href') || 'https://');
                    if (href && /^(https?:\/\/|mailto:|\/(?!\/)|#)/i.test(href.trim())) {
                        document.execCommand('createLink', false, href.trim());
                    }
                } else if (command === 'formatBlock') {
                    document.execCommand(command, false, value ? `<${value}>` : '<p>');
                } else {
                    document.execCommand(command, false, value || null);
                }
                syncEditor(editor);
                updateToolbarStates();
            });
        });

        if (formatSelect) {
            formatSelect.addEventListener('change', () => {
                editor.focus();
                document.execCommand('formatBlock', false, `<${formatSelect.value}>`);
                syncEditor(editor);
                updateToolbarStates();
            });
        }

        wrap.querySelectorAll('[data-cmd-color]').forEach((colorInput) => {
            colorInput.addEventListener('mousedown', () => {
                const sel = window.getSelection();
                savedColorRange = sel && sel.rangeCount && editor.contains(sel.getRangeAt(0).commonAncestorContainer)
                    ? sel.getRangeAt(0).cloneRange()
                    : null;
            });
            colorInput.addEventListener('input', () => {
                editor.focus();
                if (savedColorRange) {
                    const sel = window.getSelection();
                    sel?.removeAllRanges();
                    sel?.addRange(savedColorRange);
                }
                document.execCommand(colorInput.dataset.cmdColor, false, colorInput.value);
                syncEditor(editor);
            });
        });

        // Insert from Media button
        wrap.querySelector('[data-insert-image]')?.addEventListener('click', (event) => {
            activeEditor = editor;
            targetInput = null;
            replaceImageTarget = null;
            const sel = window.getSelection();
            editorRange = sel && sel.rangeCount && editor.contains(sel.getRangeAt(0).commonAncestorContainer)
                ? sel.getRangeAt(0).cloneRange()
                : null;
            openMediaDialog(event.currentTarget);
        });

        // Quick upload into editor
        const quickUploadBtn = wrap.querySelector('[data-upload-editor-image]');
        const quickUploadInput = wrap.querySelector('[data-editor-image-file]');
        if (quickUploadBtn && quickUploadInput) {
            let savedRange = null;
            quickUploadBtn.addEventListener('click', () => {
                const sel = window.getSelection();
                savedRange = sel && sel.rangeCount && editor.contains(sel.getRangeAt(0).commonAncestorContainer)
                    ? sel.getRangeAt(0).cloneRange()
                    : null;
                quickUploadInput.click();
            });
            quickUploadInput.addEventListener('change', async () => {
                const file = quickUploadInput.files?.[0];
                if (!file) return;
                const payload = new FormData();
                payload.append('image', file);
                payload.append('alt_text', file.name.replace(/\.[^.]+$/, '').slice(0, 255));
                payload.append('_csrf', getCsrf());
                quickUploadBtn.disabled = true;
                const origHtml = quickUploadBtn.innerHTML;
                quickUploadBtn.textContent = 'Đang tải…';
                try {
                    const response = await fetch(quickUploadBtn.dataset.uploadUrl, {
                        method: 'POST',
                        body: payload,
                        headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                    });
                    const result = await response.json();
                    if (!response.ok || !result.ok) throw new Error(result.message || 'Không tải được ảnh.');
                    editorRange = savedRange;
                    const insertedImg = insertImageIntoEditor(editor, {
                        url: result.url,
                        alt: result.alt || file.name,
                        align: 'align-center',
                        width: '100%',
                        caption: '',
                    });
                    if (insertedImg) window.setTimeout(() => selectEditorImage(insertedImg), 60);
                } catch (error) {
                    alert(error.message || 'Không tải được ảnh.');
                } finally {
                    quickUploadBtn.disabled = false;
                    quickUploadBtn.innerHTML = origHtml;
                    quickUploadInput.value = '';
                    savedRange = null;
                }
            });
        }

        const updateToolbarStates = () => {
            if (!editor.contains(window.getSelection()?.anchorNode)) return;
            ['bold', 'italic', 'underline', 'strikeThrough', 'justifyLeft', 'justifyCenter', 'justifyRight', 'justifyFull', 'insertUnorderedList', 'insertOrderedList'].forEach((cmd) => {
                const btn = wrap.querySelector(`[data-cmd="${cmd}"]`);
                if (btn) {
                    try { btn.classList.toggle('active', document.queryCommandState(cmd)); } catch (e) {}
                }
            });
            if (formatSelect) {
                let node = window.getSelection()?.anchorNode;
                if (node && node.nodeType === 3) node = node.parentElement;
                const block = node?.closest('h2,h3,h4,blockquote,p');
                const tag = block ? block.tagName.toLowerCase() : 'p';
                if ([...formatSelect.options].some((o) => o.value === tag)) formatSelect.value = tag;
            }
        };

        editor.addEventListener('input', () => {
            syncEditor(editor);
            positionImgOverlay();
        });
        editor.addEventListener('keyup', updateToolbarStates);
        editor.addEventListener('mouseup', updateToolbarStates);
        codeBox?.addEventListener('input', () => syncEditor(editor));
        syncEditor(editor);
    };

    document.querySelectorAll('[data-wp-editor]').forEach(initWpEditor);

    // Wire media modal insert button after editor helpers are defined
    if (mediaDialog) {
        mediaDialog.querySelector('[data-media-insert]').addEventListener('click', () => {
            if (!selectedMedia) return;
            const alt = mediaDialog.querySelector('[data-media-alt-input]').value.trim();
            if (replaceImageTarget) {
                replaceImageTarget.src = selectedMedia.url;
                replaceImageTarget.alt = alt || selectedMedia.alt || selectedMedia.name;
                if (activeEditor) syncEditor(activeEditor);
            } else if (targetInput) {
                targetInput.value = selectedMedia.path;
                updateImageFieldPreview(targetInput, selectedMedia.url);
                targetInput.dispatchEvent(new Event('input', { bubbles: true }));
            } else if (activeEditor) {
                const align = mediaDialog.querySelector('[data-media-align]')?.value || 'align-center';
                const width = mediaDialog.querySelector('[data-media-width]')?.value || '100%';
                const caption = mediaDialog.querySelector('[data-media-caption]')?.value || '';
                insertImageIntoEditor(activeEditor, {
                    url: selectedMedia.url,
                    alt: alt || selectedMedia.alt || selectedMedia.name,
                    align,
                    width,
                    caption,
                });
            }
            mediaDialog.close();
        });
    }

    // =========================================================================
    // 3. EN / VI Language Tabs in Post & Page Forms
    // =========================================================================
    document.querySelectorAll('[data-lang-tabs]').forEach((block) => {
        const tabs = [...block.querySelectorAll('[data-lang-tab]')];
        const panels = [...block.querySelectorAll('[data-lang-panel]')];

        const activateLang = (lang) => {
            tabs.forEach((tab) => {
                const active = tab.dataset.langTab === lang;
                tab.classList.toggle('active', active);
                tab.setAttribute('aria-selected', String(active));
            });
            block.classList.toggle('is-both', lang === 'both');
            panels.forEach((panel) => {
                panel.hidden = lang !== 'both' && panel.dataset.langPanel !== lang;
            });
        };

        tabs.forEach((tab) => {
            tab.addEventListener('click', () => activateLang(tab.dataset.langTab));
        });

        const updateFilledDots = () => {
            ['en', 'vi'].forEach((lang) => {
                const panel = block.querySelector(`[data-lang-panel="${lang}"]`);
                const dot = block.querySelector(`[data-lang-tab="${lang}"] .lang-dot`);
                if (!panel || !dot) return;
                const hasText = [...panel.querySelectorAll('input, textarea')].some((el) => el.value.trim() !== '')
                    || [...panel.querySelectorAll('[data-editor]')].some((ed) => ed.textContent.trim() !== '');
                dot.classList.toggle('filled', hasText);
            });
        };
        block.addEventListener('input', updateFilledDots);

        // If user submits while on VI tab and required EN title is empty, switch back to EN automatically
        const form = block.closest('form');
        if (form) {
            form.addEventListener('invalid', (event) => {
                const panel = event.target.closest('[data-lang-panel]');
                if (panel && panel.hidden) {
                    activateLang(panel.dataset.langPanel);
                }
            }, true);
        }
    });

    // Sync all editors before form submission
    document.querySelectorAll('form').forEach((form) => {
        form.addEventListener('submit', () => form.querySelectorAll('[data-editor]').forEach(syncEditor));
    });

    // =========================================================================
    // 4. General Admin Controls (Copy, Menu Targets, Color Controls)
    // =========================================================================
    document.querySelectorAll('[data-copy]').forEach((button) => {
        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(button.dataset.copy);
                button.textContent = 'Đã sao chép';
            } catch (error) {
                prompt('Sao chép URL:', button.dataset.copy);
            }
        });
    });

    document.querySelectorAll('.menu-row').forEach((form) => {
        const typeSelect = form.querySelector('[name="item_type"]');
        const targets = [...form.querySelectorAll('[data-menu-target]')];
        const hint = form.querySelector('[data-menu-target-hint]');
        const updateTarget = () => {
            const active = targets.find((input) => input.dataset.menuTarget === typeSelect.value);
            targets.forEach((input) => {
                const enabled = input === active;
                input.disabled = !enabled;
                input.hidden = !enabled;
                input.required = enabled;
            });
            if (hint) hint.hidden = !!active;
        };
        typeSelect.addEventListener('change', updateTarget);
        updateTarget();
    });

    document.querySelectorAll('[data-color-control]').forEach((control) => {
        const picker = control.querySelector('[data-color-picker]');
        const shade = control.querySelector('[data-color-shade]');
        const value = control.querySelector('[data-color-value]');
        const output = control.querySelector('[data-color-output]');
        const preview = control.querySelector('[data-color-preview]');
        const update = () => {
            const rgb = picker.value.match(/[a-f\d]{2}/gi).map((part) => parseInt(part, 16));
            const amount = Number(shade.value) / 100;
            const mixed = rgb.map((channel) => Math.max(0, Math.min(255, Math.round(amount < 0 ? channel * (1 + amount) : channel + (255 - channel) * amount))));
            const result = `#${mixed.map((channel) => channel.toString(16).padStart(2, '0')).join('')}`;
            value.value = result;
            if (output) output.value = result;
            if (preview) preview.style.backgroundColor = result;
        };
        picker.addEventListener('input', update);
        shade.addEventListener('input', update);
        update();
    });
})();
