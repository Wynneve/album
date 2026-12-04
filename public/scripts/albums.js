(() => {
    const searchForm = document.getElementById('album-search-form');
    const searchInput = document.getElementById('album-search');
    const onlyMineInput = document.getElementById('album-only-mine');
    const addButton = document.getElementById('album-add-button');
    const topicEditor = document.getElementById('album-topic-editor');
    const publicInput = document.getElementById('album-is-public');
    const publicEditor = document.getElementById('album-public-editor');
    const listElement = document.getElementById('album-list');
    const listMessage = document.getElementById('album-list-message');
    const paginationElement = document.getElementById('album-pagination');
    const actionMessage = document.getElementById('album-action-message');
    const emptyState = document.getElementById('album-empty-state');
    const selectedElement = document.getElementById('album-selected');
    const detailHeading = document.querySelector('.album-detail-heading');
    const selectedTopic = document.getElementById('album-selected-topic');
    const publicState = document.getElementById('album-public-state');
    const photoGrid = document.getElementById('album-photo-grid');
    const editButton = document.getElementById('album-edit-button');
    const deleteButton = document.getElementById('album-delete-button');

    const state = {
        page: 1,
        totalPages: 1,
        selectedId: null,
        selected: null,
        searchTimer: null,
        editing: false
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
        return request('/api/albums.php?api=action', { method: 'POST', body: data });
    }

    function makeEditIcon() {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        path.setAttribute('d', 'M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z');
        svg.append(path);
        return svg;
    }

    function setEditIcon(button) {
        button.classList.add('icon-button');
        button.replaceChildren(makeEditIcon());
        button.title = 'Изменить альбом';
        button.setAttribute('aria-label', 'Изменить альбом');
    }

    function showActionMessage(message, isError = false) {
        actionMessage.textContent = message;
        actionMessage.classList.toggle('is-error', isError);
        window.setTimeout(() => {
            if (actionMessage.textContent === message) {
                actionMessage.textContent = '';
                actionMessage.classList.remove('is-error');
            }
        }, 5000);
    }

    function listUrl(page) {
        const params = new URLSearchParams({
            api: 'list',
            q: searchInput.value.trim(),
            mine: onlyMineInput.checked ? '1' : '0',
            page: String(page)
        });
        return `/api/albums.php?${params}`;
    }

    function setCurrentAlbumId(albumId) {
        const url = new URL(window.location.href);
        if (albumId === null) {
            url.searchParams.delete('id');
        } else {
            url.searchParams.set('id', String(albumId));
        }
        window.history.replaceState(window.history.state, '', url);
    }

    function makeAlbumButton(album) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'album-thumb';
        button.dataset.albumId = String(album.id);

        const cover = document.createElement('div');
        cover.className = 'album-thumb__cover';
        if (album.cover_url) {
            if (album.cover_is_video) {
                const video = document.createElement('video');
                video.src = album.cover_url;
                video.muted = true;
                video.playsInline = true;
                video.preload = 'metadata';
                cover.append(video);
                const badge = document.createElement('span');
                badge.className = 'media-type-badge';
                badge.textContent = 'Видео';
                cover.append(badge);
            } else {
                const image = document.createElement('img');
                image.src = album.cover_url;
                image.alt = '';
                image.loading = 'lazy';
                cover.append(image);
            }
        } else {
            cover.textContent = 'Нет обложки';
        }

        const topic = document.createElement('span');
        topic.className = 'album-thumb__topic';
        topic.textContent = album.topic;
        const author = document.createElement('span');
        author.className = 'album-thumb__author';
        author.textContent = album.author;
        button.append(cover, topic, author);
        button.addEventListener('click', () => showAlbum(album.id));
        return button;
    }

    function updateSelectedThumb() {
        for (const button of listElement.querySelectorAll('.album-thumb')) {
            button.classList.toggle('is-selected', Number(button.dataset.albumId) === state.selectedId);
        }
    }

    function renderPagination(page, totalPages) {
        paginationElement.replaceChildren();
        paginationElement.hidden = totalPages <= 1;
        if (totalPages <= 1) {
            return;
        }
        const makeButton = (text, targetPage, disabled = false, current = false) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = text;
            button.disabled = disabled;
            if (current) {
                button.className = 'is-current';
                button.setAttribute('aria-current', 'page');
            }
            button.addEventListener('click', () => loadAlbums(targetPage));
            return button;
        };
        paginationElement.append(makeButton('Назад', page - 1, page <= 1));
        for (let number = Math.max(1, page - 2); number <= Math.min(totalPages, page + 2); number += 1) {
            paginationElement.append(makeButton(String(number), number, false, number === page));
        }
        paginationElement.append(makeButton('Вперёд', page + 1, page >= totalPages));
    }

    async function loadAlbums(page = 1, preferredId = null) {
        listElement.replaceChildren();
        paginationElement.hidden = true;
        listMessage.textContent = 'Загрузка альбомов...';
        try {
            const result = await request(listUrl(page));
            state.page = result.page;
            state.totalPages = result.total_pages;
            for (const album of result.albums) {
                listElement.append(makeAlbumButton(album));
            }
            renderPagination(state.page, state.totalPages);
            listMessage.textContent = result.albums.length === 0 ? 'Альбомы не найдены.' : '';
            if (result.albums.length === 0) {
                clearAlbum();
                return;
            }
            await showAlbum(preferredId ?? result.albums[0].id);
        } catch (error) {
            listMessage.textContent = error.message;
            clearAlbum();
        }
    }

    function clearAlbum() {
        state.selectedId = null;
        state.selected = null;
        setCurrentAlbumId(null);
        selectedElement.hidden = true;
        emptyState.hidden = false;
        updateSelectedThumb();
    }

    async function showAlbum(id) {
        try {
            const album = await request(`/api/albums.php?api=details&id=${encodeURIComponent(id)}`);
            state.selected = album;
            state.selectedId = album.id;
            setCurrentAlbumId(album.id);
            state.editing = false;
            detailHeading.classList.remove('is-editing');
            emptyState.hidden = true;
            selectedElement.hidden = false;
            selectedTopic.textContent = album.topic;
            selectedTopic.hidden = false;
            publicState.textContent = album.is_public ? 'Публичный' : 'Приватный';
            publicState.className = `album-public-state ${album.is_public ? 'is-public' : 'is-private'}`;
            publicState.hidden = false;
            topicEditor.hidden = true;
            publicEditor.hidden = true;
            editButton.hidden = !album.can_manage;
            deleteButton.hidden = !album.can_manage;
            setEditIcon(editButton);
            updateSelectedThumb();
            renderPhotos(album);
        } catch (error) {
            showActionMessage(error.message, true);
        }
    }

    function renderPhotos(album) {
        photoGrid.replaceChildren();
        if (album.photos.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'album-photo-grid__empty';
            empty.textContent = 'В альбом пока не добавлены файлы.';
            photoGrid.append(empty);
            return;
        }

        for (const photo of album.photos) {
            const card = document.createElement('article');
            card.className = 'album-photo-card';
            const link = document.createElement('a');
            link.href = `/photos.php?id=${photo.id}`;
            link.className = 'album-photo-card__link';
            const media = document.createElement('div');
            media.className = 'album-photo-card__media';
            if (photo.is_video) {
                const video = document.createElement('video');
                video.src = photo.preview_url;
                video.muted = true;
                video.playsInline = true;
                video.preload = 'metadata';
                media.append(video);
                const badge = document.createElement('span');
                badge.className = 'media-type-badge';
                badge.textContent = 'Видео';
                media.append(badge);
            } else {
                const image = document.createElement('img');
                image.src = photo.preview_url;
                image.alt = `Файл #${photo.id}`;
                image.loading = 'lazy';
                media.append(image);
            }
            link.append(media);

            if (album.can_manage) {
                const coverButton = document.createElement('button');
                coverButton.type = 'button';
                coverButton.className = 'album-cover-button';
                coverButton.textContent = '★';
                coverButton.title = Number(album.cover_id) === photo.id ? 'Обложка альбома' : 'Сделать обложкой';
                coverButton.classList.toggle('is-cover', Number(album.cover_id) === photo.id);
                coverButton.addEventListener('click', async () => {
                    const data = new FormData();
                    data.set('action', 'set_cover');
                    data.set('album_id', String(album.id));
                    if (Number(album.cover_id) !== photo.id) {
                        data.set('photo_id', String(photo.id));
                    }
                    try {
                        const result = await postAction(data);
                        album.cover_id = result.cover_id;
                        await showAlbum(album.id);
                        await loadAlbums(state.page, album.id);
                        showActionMessage(result.cover_id === null
                            ? 'Обложка альбома снята.'
                            : 'Обложка альбома изменена.');
                    } catch (error) {
                        showActionMessage(error.message, true);
                    }
                });
                card.append(coverButton);
            }
            card.append(link);
            photoGrid.append(card);
        }
    }

    addButton.addEventListener('click', async () => {
        const data = new FormData();
        data.set('action', 'create');
        data.set('topic', 'Новый альбом');
        data.set('is_public', '1');
        try {
            const result = await postAction(data);
            searchInput.value = '';
            await loadAlbums(1, result.id);
            showActionMessage('Альбом создан.');
        } catch (error) {
            showActionMessage(error.message, true);
        }
    });

    editButton.addEventListener('click', async () => {
        if (!state.selected) {
            return;
        }
        if (!state.editing) {
            state.editing = true;
            detailHeading.classList.add('is-editing');
            topicEditor.value = state.selected.topic;
            publicInput.checked = state.selected.is_public;
            selectedTopic.hidden = true;
            publicState.hidden = true;
            topicEditor.hidden = false;
            publicEditor.hidden = false;
            editButton.classList.remove('icon-button');
            editButton.removeAttribute('title');
            editButton.removeAttribute('aria-label');
            editButton.textContent = 'Сохранить';
            topicEditor.focus();
            topicEditor.select();
            return;
        }

        const topic = topicEditor.value.trim();
        if (topic === '' || topic.length > 200) {
            showActionMessage('Название альбома должно содержать от 1 до 200 символов.', true);
            topicEditor.focus();
            return;
        }
        const data = new FormData();
        data.set('action', 'update');
        data.set('album_id', String(state.selectedId));
        data.set('topic', topic);
        data.set('is_public', publicInput.checked ? '1' : '0');
        try {
            await postAction(data);
            state.selected.topic = topic;
            state.selected.is_public = publicInput.checked;
            state.editing = false;
            detailHeading.classList.remove('is-editing');
            selectedTopic.textContent = topic;
            publicState.textContent = publicInput.checked ? 'Публичный' : 'Приватный';
            publicState.className = `album-public-state ${publicInput.checked ? 'is-public' : 'is-private'}`;
            publicState.hidden = false;
            selectedTopic.hidden = false;
            topicEditor.hidden = true;
            publicEditor.hidden = true;
            setEditIcon(editButton);
            await loadAlbums(state.page, state.selectedId);
            showActionMessage('Альбом сохранён.');
        } catch (error) {
            showActionMessage(error.message, true);
        }
    });

    topicEditor.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            editButton.click();
        }
    });
    deleteButton.addEventListener('click', async () => {
        if (!state.selected || !window.confirm('Удалить альбом? Фотографии не будут удалены.')) {
            return;
        }
        const data = new FormData();
        data.set('action', 'delete');
        data.set('album_id', String(state.selectedId));
        try {
            await postAction(data);
            clearAlbum();
            await loadAlbums(state.page);
            showActionMessage('Альбом удалён.');
        } catch (error) {
            showActionMessage(error.message, true);
        }
    });

    searchForm.addEventListener('submit', (event) => {
        event.preventDefault();
        window.clearTimeout(state.searchTimer);
        loadAlbums();
    });
    searchInput.addEventListener('input', () => {
        window.clearTimeout(state.searchTimer);
        state.searchTimer = window.setTimeout(() => loadAlbums(), 250);
    });
    onlyMineInput.addEventListener('change', () => loadAlbums());

    const requestedAlbumId = Number(new URLSearchParams(window.location.search).get('id'));
    if (Number.isInteger(requestedAlbumId) && requestedAlbumId > 0) {
        loadAlbums(1, requestedAlbumId);
    } else {
        loadAlbums();
    }
})();
