(() => {
    const searchForm = document.getElementById('photo-search-form');
    const searchInput = document.getElementById('photo-search');
    const onlyMineInput = document.getElementById('photo-only-mine');
    const onlyDocumentsInput = document.getElementById('photo-only-documents');
    const onlyVideosInput = document.getElementById('photo-only-videos');
    const uploadInput = document.getElementById('photo-upload-input');
    const uploadButton = document.getElementById('photo-upload-button');
    const uploadProgressWrap = document.getElementById('photo-upload-progress-wrap');
    const uploadProgress = document.getElementById('photo-upload-progress');
    const uploadProgressLabel = document.getElementById('photo-upload-progress-label');
    const listElement = document.getElementById('photo-list');
    const listMessage = document.getElementById('photo-list-message');
    const paginationElement = document.getElementById('photo-pagination');
    const actionMessage = document.getElementById('photo-action-message');
    const emptyState = document.getElementById('photo-empty-state');
    const selectedElement = document.getElementById('photo-selected');
    const photoViewer = document.getElementById('photo-viewer');
    const fullscreenButton = document.getElementById('photo-fullscreen-button');
    const lightbox = document.getElementById('photo-lightbox');
    const stage = document.getElementById('photo-stage');
    const image = document.getElementById('selected-photo');
    const video = document.getElementById('selected-video');
    const overlays = document.getElementById('caption-overlays');
    const mediaStatus = document.getElementById('photo-media-status');
    const positionHelp = document.getElementById('photo-position-help');
    const publicInput = document.getElementById('photo-public');
    const documentInput = document.getElementById('photo-is-document');
    const documentToggle = document.getElementById('photo-document-toggle');
    const captionsVisibleInput = document.getElementById('photo-captions-visible');
    const ownerLabel = document.getElementById('photo-owner');
    const deletePhotoButton = document.getElementById('photo-delete');
    const addCaptionButton = document.getElementById('caption-add');
    const captionEditor = document.getElementById('caption-editor');
    const captionList = document.getElementById('caption-list');
    const captionsTitle = document.getElementById('captions-title');
    const captionOrderToggle = document.getElementById('caption-order-toggle');
    const captionNewestFirstInput = document.getElementById('caption-newest-first');
    const albumsList = document.getElementById('photo-albums');
    const albumSearchInput = document.getElementById('photo-album-search');
    const albumResults = document.getElementById('photo-album-results');

    const fontOptions = ['Arial', 'Georgia', 'Tahoma', 'Times New Roman', 'Courier New'];
    const state = {
        page: 1,
        totalPages: 1,
        captionsVisible: true,
        selectedId: null,
        selected: null,
        lightboxOpen: false,
        lightboxPlaceholder: null,
        imageZoomed: false,
        zoomTransitionHandler: null,
        pickingCaptionId: null,
        captionDrag: null,
        detailRequest: 0,
        listRequest: 0,
        searchTimer: null,
        albumSearchTimer: null,
        albumSearchPage: 1,
        albumSearchHasMore: false
    };

    async function request(url, options = {}) {
        const response = await fetch(url, options);
        let payload;
        try {
            payload = await response.json();
        } catch {
            throw new Error(`Сервер вернул некорректный ответ (HTTP ${response.status}).`);
        }

        if (!response.ok) {
            throw new Error(payload.error || 'Не удалось выполнить запрос.');
        }

        return payload;
    }

    function postAction(data) {
        return request('/api/photos.php?api=action', { method: 'POST', body: data });
    }

    function uploadFile(data, onProgress, onComplete) {
        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            xhr.open('POST', '/api/photos.php?api=action');
            xhr.upload.addEventListener('progress', onProgress);
            xhr.upload.addEventListener('load', onComplete);
            xhr.addEventListener('load', () => {
                let payload;
                try {
                    payload = JSON.parse(xhr.responseText);
                } catch {
                    reject(new Error(`Сервер вернул некорректный ответ (HTTP ${xhr.status}).`));
                    return;
                }

                if (xhr.status < 200 || xhr.status >= 300) {
                    reject(new Error(payload.error || 'Не удалось выполнить запрос.'));
                    return;
                }
                resolve(payload);
            });
            xhr.addEventListener('error', () => reject(new Error('Ошибка сети при загрузке файла.')));
            xhr.addEventListener('abort', () => reject(new Error('Загрузка файла отменена.')));
            xhr.send(data);
        });
    }

    function setCurrentPhotoId(photoId) {
        const url = new URL(window.location.href);
        if (photoId === null) {
            url.searchParams.delete('id');
        } else {
            url.searchParams.set('id', String(photoId));
        }
        window.history.replaceState(window.history.state, '', url);
    }

    function showActionMessage(message, isError = false) {
        actionMessage.textContent = message;
        actionMessage.classList.toggle('is-error', isError);
        if (message !== '') {
            window.setTimeout(() => {
                if (actionMessage.textContent === message) {
                    actionMessage.textContent = '';
                    actionMessage.classList.remove('is-error');
                }
            }, 5000);
        }
    }

    function photoListUrl(page) {
        const params = new URLSearchParams({
            api: 'list',
            q: searchInput.value.trim(),
            mine: onlyMineInput.checked ? '1' : '0',
            documents: onlyDocumentsInput.checked ? '1' : '0',
            videos: onlyVideosInput.checked ? '1' : '0',
            page: String(page)
        });
        return `/api/photos.php?${params}`;
    }

    function makePhotoButton(photo) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'photo-thumb';
        button.dataset.photoId = String(photo.id);
        button.setAttribute('aria-label', `${photo.is_video ? 'Видео' : 'Фотография'} ${photo.id}, загрузил ${photo.uploader}`);

        const preview = document.createElement('div');
        preview.className = 'photo-thumb__preview';
        if (photo.is_video) {
            const thumbnail = document.createElement('video');
            thumbnail.src = photo.preview_url;
            thumbnail.muted = true;
            thumbnail.playsInline = true;
            thumbnail.preload = 'metadata';
            preview.append(thumbnail);
            const badge = document.createElement('span');
            badge.className = 'media-type-badge';
            badge.textContent = 'Видео';
            preview.append(badge);
        } else {
            const thumbnail = document.createElement('img');
            thumbnail.src = photo.preview_url;
            thumbnail.alt = '';
            thumbnail.loading = 'lazy';
            preview.append(thumbnail);
        }

        const label = document.createElement('span');
        label.className = 'photo-thumb__label';
        label.textContent = `${photo.is_video ? 'Видео' : 'Фото'} #${photo.id}`;

        const owner = document.createElement('span');
        owner.className = 'photo-thumb__owner';
        owner.textContent = photo.uploader;

        button.append(preview, label, owner);
        button.addEventListener('click', () => showPhoto(photo.id));
        return button;
    }

    function renderPhotoButtons(photos, append) {
        if (!append) {
            listElement.replaceChildren();
        }

        for (const photo of photos) {
            listElement.append(makePhotoButton(photo));
        }

        updateSelectedThumb();
    }

    function updateSelectedThumb() {
        for (const button of listElement.querySelectorAll('.photo-thumb')) {
            button.classList.toggle('is-selected', Number(button.dataset.photoId) === state.selectedId);
        }
    }

    function clearZoomTransitionHandler() {
        if (!state.zoomTransitionHandler) {
            return;
        }

        stage.removeEventListener('transitionend', state.zoomTransitionHandler);
        stage.removeEventListener('transitioncancel', state.zoomTransitionHandler);
        state.zoomTransitionHandler = null;
    }

    function resetPhotoZoom(animate = false) {
        if (animate && state.imageZoomed) {
            clearZoomTransitionHandler();
            state.imageZoomed = false;
            photoViewer.classList.remove('is-zoomed');

            const finishTransition = (event) => {
                if (event.target !== stage || event.propertyName !== 'transform') {
                    return;
                }

                clearZoomTransitionHandler();
                if (!state.imageZoomed) {
                    stage.style.transform = '';
                    stage.style.transformOrigin = '';
                }
            };
            state.zoomTransitionHandler = finishTransition;
            stage.addEventListener('transitionend', finishTransition);
            stage.addEventListener('transitioncancel', finishTransition);
            stage.style.transform = 'scale(1)';
            return;
        }

        clearZoomTransitionHandler();
        state.imageZoomed = false;
        stage.style.transform = '';
        stage.style.transformOrigin = '';
        photoViewer.classList.remove('is-zoomed');
    }

    function openPhotoLightbox() {
        if (!state.selected || state.selected.is_video || state.lightboxOpen) {
            return;
        }

        const placeholder = document.createElement('div');
        placeholder.className = 'photo-viewer-placeholder';
        placeholder.style.height = `${photoViewer.getBoundingClientRect().height}px`;
        photoViewer.parentNode.insertBefore(placeholder, photoViewer);
        state.lightboxPlaceholder = placeholder;
        state.pickingCaptionId = null;
        stage.classList.remove('is-picking');
        positionHelp.hidden = true;
        renderCaptions(state.selected.captions);
        lightbox.append(photoViewer);
        lightbox.hidden = false;
        state.lightboxOpen = true;
        document.body.classList.add('photo-lightbox-open');
        setIconButton(fullscreenButton, 'Выйти из полноэкранного режима', 'fullscreen-exit');
        fullscreenButton.setAttribute('aria-expanded', 'true');
    }

    function closePhotoLightbox() {
        if (!state.lightboxOpen) {
            return;
        }

        resetPhotoZoom();
        state.lightboxPlaceholder.replaceWith(photoViewer);
        state.lightboxPlaceholder = null;
        lightbox.hidden = true;
        state.lightboxOpen = false;
        document.body.classList.remove('photo-lightbox-open');
        setIconButton(fullscreenButton, 'Открыть полноэкранный просмотр', 'fullscreen');
        fullscreenButton.setAttribute('aria-expanded', 'false');
    }

    function clearPhoto() {
        closePhotoLightbox();
        state.selectedId = null;
        state.selected = null;
        setCurrentPhotoId(null);
        state.pickingCaptionId = null;
        state.captionDrag = null;
        state.detailRequest += 1;
        selectedElement.classList.remove('is-loading');
        photoViewer.classList.remove('is-loading', 'is-load-error');
        mediaStatus.hidden = true;
        mediaStatus.textContent = '';
        image.onload = null;
        image.onerror = null;
        image.hidden = true;
        image.removeAttribute('src');
        video.onloadeddata = null;
        video.onerror = null;
        video.pause();
        video.hidden = true;
        video.removeAttribute('src');
        video.load();
        overlays.replaceChildren();
        captionEditor.replaceChildren();
        captionList.replaceChildren();
        albumsList.replaceChildren();
        selectedElement.hidden = true;
        emptyState.hidden = false;
        positionHelp.hidden = true;
        stage.classList.remove('is-picking');
        updateSelectedThumb();
    }

    function renderPagination(page, totalPages) {
        paginationElement.replaceChildren();
        paginationElement.hidden = totalPages <= 1;

        if (totalPages <= 1) {
            return;
        }

        const makePageButton = (text, targetPage, disabled = false, current = false) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = text;
            button.disabled = disabled;
            if (current) {
                button.className = 'is-current';
                button.setAttribute('aria-current', 'page');
            }
            button.addEventListener('click', () => loadPhotos({ page: targetPage }));
            return button;
        };

        paginationElement.append(makePageButton('Назад', page - 1, page <= 1));
        const firstPage = Math.max(1, page - 2);
        const lastPage = Math.min(totalPages, page + 2);
        for (let number = firstPage; number <= lastPage; number += 1) {
            paginationElement.append(makePageButton(String(number), number, false, number === page));
        }
        paginationElement.append(makePageButton('Вперёд', page + 1, page >= totalPages));
    }

    async function loadPhotos({ page = null, preferredId = null } = {}) {
        const requestId = ++state.listRequest;
        const targetPage = page ?? 1;
        listMessage.textContent = '';
        paginationElement.hidden = true;
        listElement.replaceChildren();
        listMessage.textContent = 'Загрузка фотографий...';

        try {
            const result = await request(photoListUrl(targetPage));
            if (requestId !== state.listRequest) {
                return;
            }
            renderPhotoButtons(result.photos, false);
            state.page = result.page;
            state.totalPages = result.total_pages;
            renderPagination(state.page, state.totalPages);
            listMessage.textContent = '';

            if (result.photos.length === 0) {
                listMessage.textContent = 'Материалы не найдены.';
                clearPhoto();
                return;
            }

            const nextId = preferredId ?? result.photos[0].id;
            await showPhoto(nextId);
        } catch (error) {
            if (requestId !== state.listRequest) {
                return;
            }
            listMessage.textContent = error.message;
            clearPhoto();
        }
    }

    function positionOverlay(overlay, caption) {
        if (!image.naturalWidth || !image.naturalHeight
            || caption.position_x === null || caption.position_y === null) {
            return;
        }

        overlay.style.left = `${(caption.position_x / image.naturalWidth) * 100}%`;
        overlay.style.top = `${(caption.position_y / image.naturalHeight) * 100}%`;
    }

    function renderOverlays() {
        overlays.replaceChildren();
        if (!state.selected || selectedElement.classList.contains('is-loading')
            || !state.captionsVisible || !image.naturalWidth || !image.naturalHeight) {
            return;
        }

        for (const caption of state.selected.captions) {
            if (caption.position_x === null || caption.position_y === null) {
                continue;
            }

            const overlay = document.createElement('span');
            overlay.className = 'photo-caption-overlay';
            overlay.dataset.captionId = String(caption.id);
            overlay.textContent = caption.text;
            overlay.style.fontFamily = caption.font;
            overlay.style.fontSize = `${caption.size}px`;
            positionOverlay(overlay, caption);
            overlays.append(overlay);
        }
    }

    function setCaptionHighlight(captionId, highlighted) {
        const captionItem = captionList.querySelector(`[data-caption-id="${captionId}"]`);
        const overlay = overlays.querySelector(`[data-caption-id="${captionId}"]`);
        if (captionItem) {
            captionItem.classList.toggle('is-highlighted', highlighted);
        }
        if (overlay) {
            overlay.classList.toggle('is-highlighted', highlighted);
        }
    }

    function makeButton(text, className, onClick) {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = text;
        if (className) {
            button.className = className;
        }
        button.addEventListener('click', onClick);
        return button;
    }

    function makeIcon(name) {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        if (name === 'trash') {
            const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            path.setAttribute('d', 'M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6m5 5v5m4-5v5');
            svg.append(path);
        } else if (name === 'edit') {
            const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            path.setAttribute('d', 'M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z');
            svg.append(path);
        } else if (name === 'close') {
            const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            path.setAttribute('d', 'M6 6l12 12M18 6 6 18');
            svg.append(path);
        } else if (name === 'fullscreen' || name === 'fullscreen-exit') {
            const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            path.setAttribute(
                'd',
                name === 'fullscreen'
                    ? 'M3 9V3h6M21 9V3h-6M3 15v6h6M21 15v6h-6'
                    : 'M9 3v6H3M15 3v6h6M9 21v-6H3M15 21v-6h6'
            );
            svg.append(path);
        } else {
            const circle = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
            circle.setAttribute('cx', '12');
            circle.setAttribute('cy', '12');
            circle.setAttribute('r', '7');
            const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            path.setAttribute('d', 'M12 2v3m0 14v3M2 12h3m14 0h3');
            svg.append(circle, path);
        }
        return svg;
    }

    function setIconButton(button, label, iconName) {
        button.title = label;
        button.setAttribute('aria-label', label);
        button.replaceChildren(makeIcon(iconName));
    }

    function makeIconButton(label, iconName, className, onClick) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = `icon-button ${className}`.trim();
        setIconButton(button, label, iconName);
        button.addEventListener('click', onClick);
        return button;
    }

    function makeCaptionForm(caption = null) {
        const form = document.createElement('form');
        form.className = 'caption-form';

        const text = document.createElement('textarea');
        text.name = 'text';
        text.rows = 3;
        text.maxLength = 4000;
        text.required = true;
        text.setAttribute('aria-label', 'Текст подписи');
        text.value = caption ? caption.text : '';

        const options = document.createElement('div');
        options.className = 'caption-form__options';

        const font = document.createElement('select');
        font.name = 'font';
        font.setAttribute('aria-label', 'Шрифт подписи');
        for (const fontName of fontOptions) {
            const option = document.createElement('option');
            option.value = fontName;
            option.textContent = fontName;
            font.append(option);
        }
        font.value = caption ? caption.font : 'Arial';

        const size = document.createElement('input');
        size.name = 'size';
        size.type = 'number';
        size.min = '8';
        size.max = '96';
        size.value = caption ? String(caption.size) : '18';
        size.setAttribute('aria-label', 'Размер шрифта');
        options.append(font, size);

        const actions = document.createElement('div');
        actions.className = 'caption-form__actions';
        const saveButton = document.createElement('button');
        saveButton.type = 'submit';
        saveButton.textContent = caption ? 'Сохранить' : 'Добавить';
        if (!caption) {
            saveButton.className = 'add-badge';
        }
        const cancelButton = makeButton('Отмена', '', () => captionEditor.replaceChildren());
        actions.append(saveButton, cancelButton);

        form.append(text, options, actions);
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const data = new FormData(form);
            data.set('action', caption ? 'update_caption' : 'add_caption');
            if (caption) {
                data.set('caption_id', String(caption.id));
            } else {
                data.set('photo_id', String(state.selectedId));
            }
            saveButton.disabled = true;
            try {
                await postAction(data);
                captionEditor.replaceChildren();
                await showPhoto(state.selectedId);
                showActionMessage(caption ? 'Подпись сохранена.' : 'Подпись добавлена.');
            } catch (error) {
                showActionMessage(error.message, true);
                saveButton.disabled = false;
            }
        });

        return form;
    }

    function makeMediaContentForm(photo) {
        const form = document.createElement('form');
        form.className = 'caption-form media-content-form';

        const content = document.createElement('textarea');
        content.name = 'content';
        content.rows = 6;
        content.maxLength = 4000;
        const descriptionLabel = photo.is_video ? 'Описание видео' : 'Описание документа';
        content.setAttribute('aria-label', descriptionLabel);
        content.value = photo.content;

        const actions = document.createElement('div');
        actions.className = 'caption-form__actions';
        const saveButton = document.createElement('button');
        saveButton.type = 'submit';
        saveButton.textContent = 'Сохранить';
        actions.append(saveButton);
        form.append(content, actions);

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const data = new FormData();
            data.set('action', 'update_content');
            data.set('photo_id', String(photo.id));
            data.set('content', content.value);
            saveButton.disabled = true;
            try {
                await postAction(data);
                state.selected.content = content.value;
                showActionMessage(`${descriptionLabel} сохранено.`);
            } catch (error) {
                showActionMessage(error.message, true);
                saveButton.disabled = false;
            }
        });

        return form;
    }

    function renderCaptions(captions) {
        captionList.replaceChildren();
        if (captions.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'caption-position-state';
            empty.textContent = 'Подписей пока нет.';
            captionList.append(empty);
            return;
        }

        const orderedCaptions = [...captions].sort((left, right) => {
            if (captionNewestFirstInput.checked) {
                return right.id - left.id;
            }
            const leftOrder = left.sort ?? left.id;
            const rightOrder = right.sort ?? right.id;
            return (leftOrder - rightOrder) || (left.id - right.id);
        });
        const canReorder = Boolean(state.selected?.can_manage) && !captionNewestFirstInput.checked;

        for (const caption of orderedCaptions) {
            const item = document.createElement('article');
            item.className = 'caption-item';
            item.dataset.captionId = String(caption.id);
            item.draggable = canReorder;
            if (canReorder) {
                item.classList.add('is-draggable');
                item.title = 'Перетащите подпись, чтобы изменить порядок';
            }

            const text = document.createElement('p');
            text.className = 'caption-item__text';
            text.textContent = caption.text;
            text.style.fontFamily = caption.font;
            text.style.fontSize = `${Math.min(caption.size, 32)}px`;

            const author = document.createElement('span');
            author.className = 'caption-item__author';
            author.textContent = caption.writer;
            item.append(text, author);

            const actions = document.createElement('div');
            actions.className = 'caption-item__actions';
            const hasPosition = caption.position_x !== null && caption.position_y !== null;

            if (caption.can_edit) {
                const positionActions = document.createElement('div');
                positionActions.className = 'caption-item__position-actions';
                positionActions.append(makeIconButton(
                    state.pickingCaptionId === caption.id
                        ? 'Отменить выбор положения'
                        : (hasPosition ? 'Изменить положение' : 'Задать положение'),
                    'position',
                    'caption-position-button',
                    () => togglePositionPicker(caption)
                ));
                if (hasPosition) {
                    positionActions.append(makeIconButton('Убрать положение', 'close', 'caption-clear-position-button', async () => {
                        const data = new FormData();
                        data.set('action', 'clear_position');
                        data.set('caption_id', String(caption.id));
                        try {
                            await postAction(data);
                            await showPhoto(state.selectedId);
                            showActionMessage('Положение подписи убрано.');
                        } catch (error) {
                            showActionMessage(error.message, true);
                        }
                    }));
                }
                actions.append(positionActions);

                const managementActions = document.createElement('div');
                managementActions.className = 'caption-item__management-actions';
                managementActions.append(makeIconButton('Изменить подпись', 'edit', 'caption-edit-button', () => {
                    state.pickingCaptionId = null;
                    stage.classList.remove('is-picking');
                    positionHelp.hidden = true;
                    captionEditor.replaceChildren(makeCaptionForm(caption));
                }));
                managementActions.append(makeIconButton('Удалить подпись', 'trash', 'caption-delete-button', async () => {
                    if (!window.confirm('Удалить эту подпись?')) {
                        return;
                    }

                    try {
                        const data = new FormData();
                        data.set('action', 'delete_caption');
                        data.set('caption_id', String(caption.id));
                        await postAction(data);
                        await showPhoto(state.selectedId);
                        showActionMessage('Подпись удалена.');
                    } catch (error) {
                        showActionMessage(error.message, true);
                    }
                }));
                actions.append(managementActions);
            }

            if (actions.childElementCount > 0) {
                item.append(actions);
            }
            item.addEventListener('mouseenter', () => setCaptionHighlight(caption.id, true));
            item.addEventListener('mouseleave', () => setCaptionHighlight(caption.id, false));
            captionList.append(item);
        }
    }

    async function saveCaptionOrder(captionIds) {
        if (!state.selected || !state.selected.can_manage) {
            return;
        }

        const photoId = state.selectedId;
        const data = new FormData();
        data.set('action', 'reorder_captions');
        data.set('photo_id', String(photoId));
        data.set('caption_ids', JSON.stringify(captionIds));
        try {
            await postAction(data);
            if (state.selectedId === photoId) {
                await showPhoto(photoId);
            }
            showActionMessage('Порядок подписей сохранён.');
        } catch (error) {
            if (state.selected && state.selectedId === photoId) {
                await showPhoto(photoId);
            }
            showActionMessage(error.message, true);
        }
    }

    function renderAlbums(albums) {
        albumsList.replaceChildren();
        if (albums.length === 0) {
            const empty = document.createElement('li');
            empty.className = 'photo-albums__empty';
            empty.textContent = 'Файл пока не входит в альбомы.';
            albumsList.append(empty);
        } else {
            for (const album of albums) {
                const item = document.createElement('li');
                item.className = 'photo-album-item';
                const link = document.createElement('a');
                link.href = `/albums.php?id=${encodeURIComponent(album.id)}`;
                link.textContent = album.topic;
                item.append(link);
                if (album.can_detach) {
                    const removeButton = makeIconButton('Отвязать от альбома', 'trash', 'caption-delete-button', async () => {
                        const data = new FormData();
                        data.set('action', 'detach_album');
                        data.set('photo_id', String(state.selectedId));
                        data.set('album_id', String(album.id));
                        try {
                            await postAction(data);
                            await showPhoto(state.selectedId);
                            await searchAlbums();
                            showActionMessage('Фотография удалена из альбома.');
                        } catch (error) {
                            showActionMessage(error.message, true);
                        }
                    });
                    item.append(removeButton);
                }
                albumsList.append(item);
            }
        }
        albumSearchInput.value = '';
        searchAlbums();
    }

    async function searchAlbums({ append = false } = {}) {
        if (!state.selectedId) {
            albumResults.replaceChildren();
            return;
        }
        const page = append ? state.albumSearchPage + 1 : 1;
        const params = new URLSearchParams({
            api: 'albums',
            photo_id: String(state.selectedId),
            q: albumSearchInput.value.trim(),
            page: String(page)
        });
        try {
            const result = await request(`/api/photos.php?${params}`);
            if (!append) {
                albumResults.replaceChildren();
            } else {
                albumResults.querySelector('.photo-album-load-more')?.remove();
            }
            state.albumSearchPage = result.page;
            state.albumSearchHasMore = result.has_more;
            const available = result.albums.filter((album) => !album.is_attached);
            if (available.length === 0) {
                if (!append) {
                    const empty = document.createElement('p');
                    empty.className = 'photo-album-results__empty';
                    empty.textContent = 'Подходящих альбомов нет.';
                    albumResults.append(empty);
                }
                return;
            }
            for (const album of available) {
                const item = document.createElement('button');
                item.type = 'button';
                item.className = 'photo-album-result';
                item.textContent = album.topic;
                item.title = `Добавить в альбом «${album.topic}»`;
                item.addEventListener('click', async () => {
                    const data = new FormData();
                    data.set('action', 'attach_album');
                    data.set('photo_id', String(state.selectedId));
                    data.set('album_id', String(album.id));
                    try {
                        await postAction(data);
                        await showPhoto(state.selectedId);
                        showActionMessage('Фотография добавлена в альбом.');
                    } catch (error) {
                        showActionMessage(error.message, true);
                    }
                });
                albumResults.append(item);
            }
            if (state.albumSearchHasMore) {
                const loadMore = document.createElement('button');
                loadMore.type = 'button';
                loadMore.className = 'photo-album-load-more';
                loadMore.textContent = 'Показать ещё';
                loadMore.addEventListener('click', () => searchAlbums({ append: true }));
                albumResults.append(loadMore);
            }
        } catch (error) {
            albumResults.replaceChildren();
            showActionMessage(error.message, true);
        }
    }

    function beginPhotoLoad(id) {
        closePhotoLightbox();
        resetPhotoZoom();
        state.selected = null;
        state.selectedId = Number(id);
        state.pickingCaptionId = null;
        state.captionDrag = null;
        selectedElement.hidden = false;
        selectedElement.classList.add('is-loading');
        emptyState.hidden = true;
        photoViewer.classList.add('is-loading');
        photoViewer.classList.remove('is-load-error');
        mediaStatus.hidden = false;
        mediaStatus.textContent = 'Загрузка файла...';
        fullscreenButton.hidden = true;
        positionHelp.hidden = true;
        stage.classList.remove('is-picking');
        image.onload = null;
        image.onerror = null;
        image.hidden = true;
        image.removeAttribute('src');
        video.onloadeddata = null;
        video.onerror = null;
        video.pause();
        video.hidden = true;
        video.removeAttribute('src');
        video.load();
        overlays.replaceChildren();
        captionEditor.replaceChildren();
        captionList.replaceChildren();
        albumsList.replaceChildren();
        setCurrentPhotoId(state.selectedId);
        updateSelectedThumb();
    }

    function isCurrentMedia(photo, requestId, media) {
        const expectedSource = new URL(photo.file_url, document.baseURI).href;
        return state.detailRequest === requestId
            && state.selected?.id === photo.id
            && media.getAttribute('src') === photo.file_url
            && (media.currentSrc === '' || media.currentSrc === expectedSource);
    }

    function finishPhotoMediaLoad(photo, requestId, media) {
        if (!isCurrentMedia(photo, requestId, media)) {
            return;
        }

        image.hidden = photo.is_video;
        video.hidden = !photo.is_video;
        fullscreenButton.hidden = photo.is_video;
        selectedElement.classList.remove('is-loading');
        photoViewer.classList.remove('is-loading', 'is-load-error');
        mediaStatus.hidden = true;
        mediaStatus.textContent = '';
        renderOverlays();
    }

    function failPhotoMediaLoad(photo, requestId, media, message) {
        const expectedSource = new URL(photo.file_url, document.baseURI).href;
        if (state.detailRequest !== requestId
            || state.selected?.id !== photo.id
            || media.getAttribute('src') !== photo.file_url
            || (media.currentSrc !== '' && media.currentSrc !== expectedSource)) {
            return;
        }

        photoViewer.classList.add('is-load-error');
        mediaStatus.textContent = message;
        showActionMessage(message, true);
    }

    function renderPhoto(photo, requestId) {
        closePhotoLightbox();
        resetPhotoZoom();
        state.selected = photo;
        state.selectedId = photo.id;
        setCurrentPhotoId(photo.id);
        state.pickingCaptionId = null;
        emptyState.hidden = true;
        selectedElement.hidden = false;
        selectedElement.classList.add('is-loading');
        photoViewer.classList.add('is-loading');
        photoViewer.classList.remove('is-load-error');
        mediaStatus.hidden = false;
        mediaStatus.textContent = 'Загрузка файла...';
        positionHelp.hidden = true;
        stage.classList.remove('is-picking');
        captionEditor.replaceChildren();
        updateSelectedThumb();

        image.onload = null;
        image.onerror = null;
        image.hidden = true;
        video.onloadeddata = null;
        video.onerror = null;
        video.hidden = true;
        fullscreenButton.hidden = true;
        image.alt = `Файл #${photo.id}`;
        if (photo.is_video) {
            image.removeAttribute('src');
            video.pause();
        } else {
            video.pause();
            video.removeAttribute('src');
            video.load();
        }

        ownerLabel.textContent = `От: ${photo.uploader}`;
        publicInput.checked = photo.is_public;
        publicInput.disabled = !photo.can_manage;
        documentInput.checked = photo.is_document;
        documentInput.disabled = !photo.can_manage;
        documentToggle.hidden = photo.is_video;
        const usesContent = photo.is_document || photo.is_video;
        captionsTitle.textContent = photo.is_video
            ? 'Описание видео'
            : (photo.is_document ? 'Описание документа' : 'Подписи');
        addCaptionButton.hidden = usesContent;
        captionsVisibleInput.closest('label').hidden = usesContent;
        captionList.hidden = usesContent;
        captionsVisibleInput.checked = state.captionsVisible;
        deletePhotoButton.hidden = !photo.can_manage;
        captionOrderToggle.hidden = usesContent;
        overlays.replaceChildren();

        if (usesContent) {
            captionList.replaceChildren();
            if (photo.can_manage) {
                captionEditor.append(makeMediaContentForm(photo));
            } else {
                const content = document.createElement('p');
                content.className = 'document-content';
                const descriptionLabel = photo.is_video ? 'Описание видео' : 'Описание документа';
                content.textContent = photo.content || `${descriptionLabel} не добавлено.`;
                captionEditor.append(content);
            }
        } else {
            renderCaptions(photo.captions);
        }
        renderAlbums(photo.albums);

        if (photo.is_video) {
            video.onloadeddata = () => finishPhotoMediaLoad(photo, requestId, video);
            video.onerror = () => failPhotoMediaLoad(
                photo,
                requestId,
                video,
                'Не удалось загрузить видео.'
            );
            video.src = photo.file_url;
            video.load();
        } else {
            image.onload = () => finishPhotoMediaLoad(photo, requestId, image);
            image.onerror = () => failPhotoMediaLoad(
                photo,
                requestId,
                image,
                'Не удалось загрузить изображение.'
            );
            image.src = photo.file_url;
            if (image.complete) {
                if (image.naturalWidth > 0) {
                    finishPhotoMediaLoad(photo, requestId, image);
                } else {
                    failPhotoMediaLoad(
                        photo,
                        requestId,
                        image,
                        'Не удалось загрузить изображение.'
                    );
                }
            }
        }
    }

    async function showPhoto(id) {
        const photoId = Number(id);
        if (!state.selected || state.selectedId !== photoId) {
            beginPhotoLoad(photoId);
        }
        const requestId = ++state.detailRequest;
        try {
            const params = new URLSearchParams({ api: 'details', id: String(photoId) });
            const photo = await request(`/api/photos.php?${params}`);
            if (requestId === state.detailRequest) {
                renderPhoto(photo, requestId);
            }
        } catch (error) {
            if (requestId === state.detailRequest) {
                if (!state.selected && selectedElement.classList.contains('is-loading')) {
                    photoViewer.classList.add('is-load-error');
                    mediaStatus.textContent = 'Не удалось загрузить файл.';
                }
                showActionMessage(error.message, true);
            }
        }
    }

    function togglePositionPicker(caption) {
        if (state.pickingCaptionId === caption.id) {
            state.pickingCaptionId = null;
            stage.classList.remove('is-picking');
            positionHelp.hidden = true;
        } else {
            state.pickingCaptionId = caption.id;
            stage.classList.add('is-picking');
            positionHelp.textContent = 'Нажмите на фотографию, чтобы изменить положение подписи.';
            positionHelp.hidden = false;
        }
        renderCaptions(state.selected.captions);
    }

    async function chooseCaptionPosition(event) {
        if (state.pickingCaptionId === null || !image.naturalWidth || !image.naturalHeight) {
            return;
        }

        const rectangle = image.getBoundingClientRect();
        const x = Math.round(((event.clientX - rectangle.left) / rectangle.width) * image.naturalWidth);
        const y = Math.round(((event.clientY - rectangle.top) / rectangle.height) * image.naturalHeight);
        const data = new FormData();
        data.set('action', 'set_position');
        data.set('caption_id', String(state.pickingCaptionId));
        data.set('x', String(Math.max(0, Math.min(image.naturalWidth, x))));
        data.set('y', String(Math.max(0, Math.min(image.naturalHeight, y))));

        try {
            await postAction(data);
            state.pickingCaptionId = null;
            stage.classList.remove('is-picking');
            positionHelp.hidden = true;
            await showPhoto(state.selectedId);
            showActionMessage('Положение подписи сохранено.');
        } catch (error) {
            showActionMessage(error.message, true);
        }
    }

    searchForm.addEventListener('submit', (event) => {
        event.preventDefault();
        window.clearTimeout(state.searchTimer);
        loadPhotos();
    });

    searchInput.addEventListener('input', () => {
        window.clearTimeout(state.searchTimer);
        state.searchTimer = window.setTimeout(() => loadPhotos(), 250);
    });

    onlyMineInput.addEventListener('change', () => loadPhotos());
    onlyDocumentsInput.addEventListener('change', () => loadPhotos());
    onlyVideosInput.addEventListener('change', () => loadPhotos());
    albumSearchInput.addEventListener('input', () => {
        window.clearTimeout(state.albumSearchTimer);
        state.albumSearchTimer = window.setTimeout(searchAlbums, 200);
    });
    captionsVisibleInput.addEventListener('change', () => {
        state.captionsVisible = captionsVisibleInput.checked;
        renderOverlays();
    });
    captionNewestFirstInput.addEventListener('change', () => {
        if (state.selected) {
            renderCaptions(state.selected.captions);
        }
    });
    captionList.addEventListener('dragstart', (event) => {
        const item = event.target instanceof Element
            ? event.target.closest('.caption-item')
            : null;
        if (!item || !item.draggable || captionNewestFirstInput.checked) {
            event.preventDefault();
            return;
        }

        item.classList.add('is-dragging');
        state.captionDrag = {
            photoId: state.selectedId,
            captionIds: Array.from(captionList.querySelectorAll('.caption-item'))
                .map((captionItem) => Number(captionItem.dataset.captionId)),
            dropped: false
        };
        if (event.dataTransfer) {
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', item.dataset.captionId);
        }
    });
    captionList.addEventListener('dragover', (event) => {
        const draggedItem = captionList.querySelector('.caption-item.is-dragging');
        const targetItem = event.target instanceof Element
            ? event.target.closest('.caption-item')
            : null;
        if (!draggedItem || !state.captionDrag) {
            return;
        }

        event.preventDefault();
        if (!targetItem || draggedItem === targetItem) {
            return;
        }

        const bounds = targetItem.getBoundingClientRect();
        const insertBefore = event.clientY < bounds.top + bounds.height / 2;
        captionList.insertBefore(draggedItem, insertBefore ? targetItem : targetItem.nextSibling);
    });
    captionList.addEventListener('drop', async (event) => {
        const draggedItem = captionList.querySelector('.caption-item.is-dragging');
        const drag = state.captionDrag;
        if (!draggedItem || !drag || !state.selected?.can_manage || captionNewestFirstInput.checked) {
            return;
        }

        event.preventDefault();
        drag.dropped = true;
        const captionIds = Array.from(captionList.querySelectorAll('.caption-item'))
            .map((item) => Number(item.dataset.captionId));
        if (captionIds.length === drag.captionIds.length
            && captionIds.every((id, index) => id === drag.captionIds[index])) {
            return;
        }
        await saveCaptionOrder(captionIds);
    });
    captionList.addEventListener('dragend', () => {
        for (const item of captionList.querySelectorAll('.caption-item.is-dragging')) {
            item.classList.remove('is-dragging');
        }
        const drag = state.captionDrag;
        state.captionDrag = null;
        if (drag && !drag.dropped && state.selected && state.selectedId === drag.photoId) {
            renderCaptions(state.selected.captions);
        }
    });
    fullscreenButton.addEventListener('click', () => {
        if (state.lightboxOpen) {
            closePhotoLightbox();
        } else {
            openPhotoLightbox();
        }
    });
    image.addEventListener('click', (event) => {
        if (!state.lightboxOpen || state.zoomTransitionHandler) {
            return;
        }
        if (state.imageZoomed) {
            resetPhotoZoom(true);
            return;
        }

        const bounds = stage.getBoundingClientRect();
        if (bounds.width === 0 || bounds.height === 0) {
            return;
        }
        const x = Math.max(0, Math.min(100, ((event.clientX - bounds.left) / bounds.width) * 100));
        const y = Math.max(0, Math.min(100, ((event.clientY - bounds.top) / bounds.height) * 100));
        stage.style.transformOrigin = `${x}% ${y}%`;
        stage.style.transform = 'scale(2)';
        state.imageZoomed = true;
        photoViewer.classList.add('is-zoomed');
    });
    lightbox.addEventListener('click', (event) => {
        if (event.target === lightbox || event.target === photoViewer) {
            closePhotoLightbox();
        }
    });
    document.addEventListener('keydown', (event) => {
        if (!state.lightboxOpen) {
            return;
        }
        if (event.key === 'Escape') {
            closePhotoLightbox();
        } else if (event.key === 'Tab') {
            event.preventDefault();
            fullscreenButton.focus();
        }
    });
    uploadButton.addEventListener('click', () => uploadInput.click());
    uploadInput.addEventListener('change', async () => {
        const file = uploadInput.files[0];
        if (!file) {
            return;
        }

        const data = new FormData();
        data.set('action', 'upload');
        data.set('photo', file);
        uploadButton.disabled = true;
        uploadProgressWrap.hidden = false;
        uploadProgress.value = 0;
        uploadProgressLabel.textContent = 'Подготовка загрузки...';
        showActionMessage(file.type.startsWith('video/') ? 'Загрузка видео...' : 'Загрузка фотографии...');
        try {
            const result = await uploadFile(data, (event) => {
                if (event.lengthComputable && event.total > 0) {
                    const percentage = Math.round((event.loaded / event.total) * 100);
                    uploadProgress.value = percentage;
                    uploadProgressLabel.textContent = `Загрузка файла: ${percentage}%`;
                } else {
                    uploadProgress.removeAttribute('value');
                    uploadProgressLabel.textContent = 'Загрузка файла...';
                }
            }, () => {
                uploadProgress.value = 100;
                uploadProgressLabel.textContent = 'Обработка файла...';
            });
            searchInput.value = '';
            onlyDocumentsInput.checked = false;
            onlyVideosInput.checked = false;
            await loadPhotos({ preferredId: result.id });
            showActionMessage(result.shared_file
                ? 'Файл уже хранится на сервере; создана новая запись с привязкой к нему.'
                : (result.is_video ? 'Видео добавлено.' : 'Фотография добавлена.'));
        } catch (error) {
            showActionMessage(error.message, true);
        } finally {
            uploadButton.disabled = false;
            uploadInput.value = '';
            uploadProgressWrap.hidden = true;
            uploadProgress.value = 0;
            uploadProgressLabel.textContent = '';
        }
    });

    publicInput.addEventListener('change', async () => {
        if (!state.selected || !state.selected.can_manage) {
            return;
        }

        const value = publicInput.checked ? '1' : '0';
        const data = new FormData();
        data.set('action', 'update_photo');
        data.set('photo_id', String(state.selectedId));
        data.set('is_public', value);
        publicInput.disabled = true;
        try {
            await postAction(data);
            state.selected.is_public = value === '1';
            showActionMessage('Видимость файла изменена.');
        } catch (error) {
            publicInput.checked = state.selected.is_public;
            showActionMessage(error.message, true);
        } finally {
            if (state.selected) {
                publicInput.disabled = !state.selected.can_manage;
            }
        }
    });

    documentInput.addEventListener('change', async () => {
        if (!state.selected || !state.selected.can_manage) {
            return;
        }

        const previousValue = state.selected.is_document;
        const nextValue = documentInput.checked;
        const data = new FormData();
        data.set('action', 'update_photo');
        data.set('photo_id', String(state.selectedId));
        data.set('is_public', state.selected.is_public ? '1' : '0');
        data.set('is_document', nextValue ? '1' : '0');
        documentInput.disabled = true;
        try {
            await postAction(data);
            await showPhoto(state.selectedId);
            showActionMessage(nextValue
                ? 'Фотография отмечена как документ.'
                : 'Тип фотографии изменён.');
        } catch (error) {
            documentInput.checked = previousValue;
            showActionMessage(error.message, true);
        } finally {
            documentInput.disabled = !state.selected || !state.selected.can_manage;
        }
    });

    deletePhotoButton.addEventListener('click', async () => {
        if (!state.selected || !state.selected.can_manage
            || !window.confirm('Удалить файл и все связанные с ним данные?')) {
            return;
        }

        const data = new FormData();
        data.set('action', 'delete_photo');
        data.set('photo_id', String(state.selectedId));
        deletePhotoButton.disabled = true;
        try {
            await postAction(data);
            clearPhoto();
            await loadPhotos();
            showActionMessage('Файл удалён.');
        } catch (error) {
            showActionMessage(error.message, true);
        } finally {
            deletePhotoButton.disabled = false;
        }
    });

    addCaptionButton.addEventListener('click', () => {
        state.pickingCaptionId = null;
        stage.classList.remove('is-picking');
        positionHelp.hidden = true;
        captionEditor.replaceChildren(makeCaptionForm());
        captionEditor.querySelector('textarea').focus();
    });

    image.addEventListener('click', chooseCaptionPosition);
    window.addEventListener('resize', renderOverlays);

    const requestedPhotoId = Number(new URLSearchParams(window.location.search).get('id'));
    loadPhotos({
        preferredId: Number.isInteger(requestedPhotoId) && requestedPhotoId > 0
            ? requestedPhotoId
            : null
    });
})();
