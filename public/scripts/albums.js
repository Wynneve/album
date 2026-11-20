(() => {
    const searchForm = document.getElementById('album-search-form');
    const searchInput = document.getElementById('album-search');
    const onlyMineInput = document.getElementById('album-only-mine');
    const addButton = document.getElementById('album-add-button');
    const editor = document.getElementById('album-editor');
    const editorCancel = document.getElementById('album-editor-cancel');
    const topicInput = document.getElementById('album-topic');
    const publicInput = document.getElementById('album-is-public');
    const listElement = document.getElementById('album-list');
    const listMessage = document.getElementById('album-list-message');
    const paginationElement = document.getElementById('album-pagination');
    const actionMessage = document.getElementById('album-action-message');
    const emptyState = document.getElementById('album-empty-state');
    const selectedElement = document.getElementById('album-selected');
    const selectedTopic = document.getElementById('album-selected-topic');
    const photoGrid = document.getElementById('album-photo-grid');
    const editButton = document.getElementById('album-edit-button');
    const deleteButton = document.getElementById('album-delete-button');

    const state = {
        page: 1,
        totalPages: 1,
        selectedId: null,
        selected: null,
        searchTimer: null,
        editingId: null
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

    function makeAlbumButton(album) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'album-thumb';
        button.dataset.albumId = String(album.id);

        const cover = document.createElement('div');
        cover.className = 'album-thumb__cover';
        if (album.cover_url) {
            const image = document.createElement('img');
            image.src = album.cover_url;
            image.alt = '';
            image.loading = 'lazy';
            cover.append(image);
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
        selectedElement.hidden = true;
        emptyState.hidden = false;
        updateSelectedThumb();
    }

    async function showAlbum(id) {
        try {
            const album = await request(`/api/albums.php?api=details&id=${encodeURIComponent(id)}`);
            state.selected = album;
            state.selectedId = album.id;
            emptyState.hidden = true;
            selectedElement.hidden = false;
            selectedTopic.textContent = album.topic;
            editButton.hidden = !album.is_mine;
            deleteButton.hidden = !album.is_mine;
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
            empty.textContent = 'В альбом пока не добавлены фотографии.';
            photoGrid.append(empty);
            return;
        }

        for (const photo of album.photos) {
            const card = document.createElement('article');
            card.className = 'album-photo-card';
            const link = document.createElement('a');
            link.href = `/photos.php?id=${photo.id}`;
            link.className = 'album-photo-card__link';
            const image = document.createElement('img');
            image.src = photo.file_url;
            image.alt = `Фотография #${photo.id}`;
            link.append(image);

            if (album.is_mine) {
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
                    data.set('photo_id', String(photo.id));
                    try {
                        await postAction(data);
                        await showAlbum(album.id);
                        showActionMessage('Обложка альбома изменена.');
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

    function openEditor(album = null) {
        state.editingId = album ? album.id : null;
        topicInput.value = album ? album.topic : '';
        publicInput.checked = album ? album.is_public : true;
        editor.hidden = false;
        topicInput.focus();
    }

    function closeEditor() {
        state.editingId = null;
        editor.hidden = true;
        editor.reset();
    }

    addButton.addEventListener('click', () => openEditor());
    editorCancel.addEventListener('click', closeEditor);
    editor.addEventListener('submit', async (event) => {
        event.preventDefault();
        const editingId = state.editingId;
        const data = new FormData(editor);
        data.set('action', editingId ? 'update' : 'create');
        data.set('is_public', publicInput.checked ? '1' : '0');
        if (editingId) {
            data.set('album_id', String(editingId));
        }
        try {
            const result = await postAction(data);
            closeEditor();
            searchInput.value = '';
            await loadAlbums(1, editingId ? editingId : result.id);
            showActionMessage(editingId ? 'Альбом сохранён.' : 'Альбом создан.');
        } catch (error) {
            showActionMessage(error.message, true);
        }
    });

    editButton.addEventListener('click', () => openEditor(state.selected));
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

    const hash = new URLSearchParams(window.location.search).get('hash');
    if (hash) {
        request(`/api/albums.php?api=details&hash=${encodeURIComponent(hash)}`)
            .then((album) => loadAlbums(1, album.id))
            .catch(() => loadAlbums());
    } else {
        loadAlbums();
    }
})();
