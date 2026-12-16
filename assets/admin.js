(() => {
    const mediaDialog = document.getElementById('media-dialog');
    let targetInput = null;
    let activeEditor = null;
    let editorRange = null;
    let selectedMedia = null;
    let returnFocus = null;

    const syncEditor = (editor) => {
        if (!editor) return;
        const form = editor.closest('form');
        const hidden = form?.querySelector(`[data-editor-input="${CSS.escape(editor.dataset.editor)}"]`);
        if (hidden) hidden.value = editor.innerHTML;
    };

    const selectMedia = (item) => {
        if (!mediaDialog || !item) return;
        mediaDialog.querySelectorAll('[data-media-item]').forEach((button) => {
            button.classList.toggle('selected', button === item);
            button.setAttribute('aria-pressed', String(button === item));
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
        mediaDialog.querySelector('[data-media-preview]').src = selectedMedia.url;
        mediaDialog.querySelector('[data-media-preview]').alt = selectedMedia.alt || selectedMedia.name;
        mediaDialog.querySelector('[data-media-name]').textContent = selectedMedia.name;
        mediaDialog.querySelector('[data-media-mime]').textContent = selectedMedia.mime;
        mediaDialog.querySelector('[data-media-size]').textContent = formatBytes(selectedMedia.size);
        mediaDialog.querySelector('[data-media-date-label]').textContent = selectedMedia.dateLabel;
        mediaDialog.querySelector('[data-media-alt-input]').value = selectedMedia.alt;
        mediaDialog.querySelector('[data-media-url-input]').value = selectedMedia.url;
        mediaDialog.querySelector('[data-media-selection-status]').textContent = selectedMedia.name;
        const insertButton = mediaDialog.querySelector('[data-media-insert]');
        insertButton.disabled = false;
        insertButton.textContent = targetInput ? 'Dùng ảnh này' : 'Chèn vào bài viết';
    };

    const formatBytes = (bytes) => {
        if (!bytes) return '—';
        if (bytes < 1024) return `${bytes} B`;
        if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
        return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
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
        const insertButton = mediaDialog.querySelector('[data-media-insert]');
        insertButton.disabled = true;
        insertButton.textContent = targetInput ? 'Dùng ảnh này' : 'Chèn vào bài viết';
        mediaDialog.querySelector('[data-media-tab="library"]').click();
        if (targetInput && targetInput.value) {
            const currentItem = [...mediaDialog.querySelectorAll('[data-media-item]')].find((button) => button.dataset.path === targetInput.value);
            if (currentItem) selectMedia(currentItem);
        }
        mediaDialog.showModal();
    };

    const updateBannerFieldPreview = (input, mediaUrl = '') => {
        const field = input?.closest('[data-banner-field]');
        if (!field) return;
        const preview = field.querySelector('[data-banner-preview]');
        const img = field.querySelector('[data-banner-preview-img]');
        const badge = field.querySelector('[data-banner-badge]');
        const clearBtn = field.querySelector('[data-clear-image]');
        const hasCustom = Boolean(input.value.trim());
        const defaultUrl = field.dataset.defaultUrl || '';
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
    };

    document.querySelectorAll('[data-open-media]').forEach((button) => {
        button.addEventListener('click', () => {
            targetInput = document.getElementById(button.dataset.target);
            activeEditor = null;
            editorRange = null;
            openMediaDialog(button);
        });
    });

    document.querySelectorAll('[data-clear-image]').forEach((button) => {
        button.addEventListener('click', () => {
            const input = document.getElementById(button.dataset.clearImage);
            if (!input) return;
            input.value = '';
            updateBannerFieldPreview(input, '');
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

    document.querySelectorAll('[data-insert-image]').forEach((button) => {
        button.addEventListener('click', () => {
            activeEditor = button.closest('.full')?.querySelector('[data-editor]') || document.querySelector('[data-editor]');
            targetInput = null;
            const selection = window.getSelection();
            editorRange = selection && selection.rangeCount ? selection.getRangeAt(0).cloneRange() : null;
            openMediaDialog(button);
        });
    });

    if (mediaDialog) {
        mediaDialog.querySelectorAll('[data-media-close]').forEach((button) => {
            button.addEventListener('click', () => mediaDialog.close());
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
        mediaDialog.querySelectorAll('[data-media-item]').forEach((button) => {
            button.addEventListener('click', () => selectMedia(button));
            button.addEventListener('dblclick', () => {
                selectMedia(button);
                mediaDialog.querySelector('[data-media-insert]').click();
            });
        });
        mediaDialog.querySelector('[data-media-insert]').addEventListener('click', () => {
            if (!selectedMedia) return;
            const alt = mediaDialog.querySelector('[data-media-alt-input]').value.trim();
            if (targetInput) {
                targetInput.value = selectedMedia.path;
                updateBannerFieldPreview(targetInput, selectedMedia.url);
                targetInput.dispatchEvent(new Event('input', { bubbles: true }));
            } else if (activeEditor) {
                activeEditor.focus();
                if (editorRange) {
                    const selection = window.getSelection();
                    selection?.removeAllRanges();
                    selection?.addRange(editorRange);
                }
                document.execCommand('insertImage', false, selectedMedia.url);
                const images = activeEditor.querySelectorAll('img');
                const insertedImage = images[images.length - 1];
                if (insertedImage) {
                    insertedImage.alt = alt || selectedMedia.alt || selectedMedia.name;
                    insertedImage.loading = 'lazy';
                }
                syncEditor(activeEditor);
            }
            mediaDialog.close();
        });
        const mediaAltInput = mediaDialog.querySelector('[data-media-alt-input]');
        mediaAltInput.addEventListener('change', async () => {
            if (!selectedMedia) return;
            const alt = mediaAltInput.value.trim();
            const payload = new FormData();
            payload.append('id', selectedMedia.id);
            payload.append('alt_text', alt);
            payload.append('_csrf', document.querySelector('input[name="_csrf"]')?.value || '');
            try {
                const response = await fetch(mediaDialog.dataset.uploadUrl.replace('media-upload', 'media-alt'), {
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
            } catch (error) {
                alert(error.message || 'Không lưu được văn bản thay thế.');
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
            item.dataset.dateLabel = new Date().toLocaleDateString();
            item.dataset.alt = media.alt || '';
            item.dataset.search = `${media.name} ${media.alt || ''}`.toLowerCase();
            item.setAttribute('aria-label', `Chọn ${media.name}`);
            const image = document.createElement('img');
            image.src = media.url;
            image.alt = media.alt || '';
            const caption = document.createElement('span');
            caption.textContent = media.name;
            item.append(image, caption);
            item.addEventListener('click', () => selectMedia(item));
            item.addEventListener('dblclick', () => {
                selectMedia(item);
                mediaDialog.querySelector('[data-media-insert]').click();
            });
            grid.prepend(item);
            mediaDialog.querySelector('[data-media-empty]').hidden = true;
            return item;
        };

        const uploadFile = async (file) => {
            if (!file) return;
            const status = mediaDialog.querySelector('[data-media-upload-status]');
            const payload = new FormData();
            payload.append('image', file);
            payload.append('alt_text', file.name.replace(/\.[^.]+$/, '').slice(0, 255));
            payload.append('_csrf', document.querySelector('input[name="_csrf"]')?.value || '');
            status.textContent = 'Đang tải ảnh lên thư viện…';
            try {
                const response = await fetch(mediaDialog.dataset.uploadUrl, {
                    method: 'POST',
                    body: payload,
                    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                });
                const result = await response.json();
                if (!response.ok || !result.ok) throw new Error(result.message || 'Không thể tải ảnh lên.');
                status.textContent = 'Đã tải ảnh lên Media.';
                const item = addMediaToGrid(result);
                mediaDialog.querySelector('[data-media-tab="library"]').click();
                selectMedia(item);
                mediaDialog.querySelector('[data-media-search]').value = '';
                mediaDialog.querySelector('[data-media-date]').value = 'all';
                mediaDialog.querySelector('[data-media-type]').value = 'all';
                applyMediaFilters();
            } catch (error) {
                status.textContent = error.message || 'Không thể tải ảnh lên.';
            }
        };

        const fileInput = mediaDialog.querySelector('[data-media-file]');
        mediaDialog.querySelector('[data-media-browse]').addEventListener('click', () => fileInput.click());
        fileInput.addEventListener('change', () => {
            if (fileInput.files?.[0]) uploadFile(fileInput.files[0]);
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
        dropzone.addEventListener('drop', (event) => uploadFile(event.dataTransfer?.files?.[0]));
        mediaDialog.addEventListener('close', () => {
            if (returnFocus) returnFocus.focus();
            targetInput = null;
            activeEditor = null;
            editorRange = null;
        });
        mediaDialog.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                mediaDialog.close();
            }
        });
    }

    document.querySelectorAll('.editor-toolbar button[data-cmd]').forEach((button) => {
        button.addEventListener('click', () => {
            const editor = button.closest('.full')?.querySelector('[data-editor]');
            if (!editor) return;
            editor.focus();
            const command = button.dataset.cmd;
            const value = button.dataset.value;
            if (command === 'createLink') {
                const href = prompt('Nhập liên kết https:// hoặc mailto:');
                if (href && /^(https?:\/\/|mailto:)/i.test(href)) document.execCommand(command, false, href);
            } else {
                document.execCommand(command, false, value || null);
            }
            syncEditor(editor);
        });
    });

    document.querySelectorAll('[data-upload-editor-image]').forEach((button) => {
        const input = button.parentElement.querySelector('[data-editor-image-file]');
        let savedRange = null;
        button.addEventListener('click', () => {
            const selection = window.getSelection();
            if (selection && selection.rangeCount) savedRange = selection.getRangeAt(0).cloneRange();
            input?.click();
        });
        input?.addEventListener('change', async () => {
            const file = input.files?.[0];
            const editor = button.closest('.full')?.querySelector('[data-editor]');
            const form = button.closest('form');
            if (!file || !editor || !form) return;
            const payload = new FormData();
            payload.append('image', file);
            payload.append('alt_text', file.name.replace(/\.[^.]+$/, '').slice(0, 255));
            payload.append('_csrf', form.querySelector('input[name="_csrf"]')?.value || '');
            button.disabled = true;
            const originalLabel = button.textContent;
            button.textContent = 'Đang tải ảnh…';
            try {
                const response = await fetch(button.dataset.uploadUrl, { method: 'POST', body: payload, headers: { Accept: 'application/json' } });
                const result = await response.json();
                if (!response.ok || !result.ok) throw new Error(result.message || 'Không tải được ảnh.');
                editor.focus();
                if (savedRange) {
                    const selection = window.getSelection();
                    selection?.removeAllRanges();
                    selection?.addRange(savedRange);
                }
                document.execCommand('insertImage', false, result.url);
                const images = editor.querySelectorAll('img');
                if (images.length) {
                    images[images.length - 1].alt = result.alt || file.name;
                    images[images.length - 1].loading = 'lazy';
                }
                syncEditor(editor);
                button.textContent = 'Đã thêm vào Media';
            } catch (error) {
                alert(error.message || 'Không tải được ảnh.');
            } finally {
                button.disabled = false;
                window.setTimeout(() => { button.textContent = originalLabel; }, 1500);
                input.value = '';
                savedRange = null;
            }
        });
    });

    document.querySelectorAll('form').forEach((form) => {
        form.addEventListener('submit', () => form.querySelectorAll('[data-editor]').forEach(syncEditor));
    });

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
