(() => {
    const userList = document.getElementById('admin-user-list');
    const currentUserId = Number(userList.dataset.currentUserId);
    const userMessage = document.getElementById('admin-users-message');
    const userSearch = document.getElementById('admin-user-search');
    const userPagination = document.getElementById('admin-user-pagination');
    const settingsForm = document.getElementById('admin-settings-form');
    const photoLimitInput = document.getElementById('admin-photo-limit');
    const videoLimitInput = document.getElementById('admin-video-limit');
    let userPage = 1;
    let totalUserPages = 1;
    let userRequest = 0;
    let userSearchTimer = 0;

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

    async function setAdmin(user, checkbox) {
        const previousValue = user.admin;
        checkbox.disabled = true;
        user.admin = checkbox.checked;
        const data = new FormData();
        data.set('action', 'set_admin');
        data.set('user_id', String(user.id));
        data.set('admin', user.admin ? '1' : '0');
        try {
            await request('/api/admin.php?api=action', { method: 'POST', body: data });
            notify('Права пользователя обновлены.');
        } catch (error) {
            user.admin = previousValue;
            checkbox.checked = previousValue;
            notify(error.message, true);
        } finally {
            checkbox.disabled = false;
        }
    }

    async function setPassword(user, form) {
        const passwordInput = form.querySelector('input[type="password"]');
        const saveButton = form.querySelector('button[type="submit"]');
        const password = passwordInput.value;
        if (!password) {
            return;
        }

        const data = new FormData();
        data.set('action', 'set_password');
        data.set('user_id', String(user.id));
        data.set('password', password);
        passwordInput.disabled = true;
        saveButton.disabled = true;
        try {
            await request('/api/admin.php?api=action', { method: 'POST', body: data });
            passwordInput.value = '';
            notify('Пароль пользователя изменён.');
        } catch (error) {
            notify(error.message, true);
        } finally {
            passwordInput.disabled = false;
            saveButton.disabled = false;
        }
    }

    async function deleteUser(user, button) {
        if (!window.confirm(`Удалить аккаунт пользователя «${user.callsign}»? Это действие нельзя отменить.`)) {
            return;
        }

        const data = new FormData();
        data.set('action', 'delete_user');
        data.set('user_id', String(user.id));
        button.disabled = true;
        try {
            await request('/api/admin.php?api=action', { method: 'POST', body: data });
            notify('Аккаунт пользователя удалён.');
            await loadUsers(userPage);
        } catch (error) {
            notify(error.message, true);
        } finally {
            button.disabled = false;
        }
    }

    function renderUsers(users) {
        userList.replaceChildren();
        for (const user of users) {
            const row = document.createElement('tr');
            const identityCell = document.createElement('td');
            identityCell.textContent = user.name
                ? `${user.callsign} (${user.name})`
                : user.callsign;

            const adminCell = document.createElement('td');
            adminCell.className = 'admin-user-table__admin';
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.checked = user.admin;
            checkbox.setAttribute('aria-label', `Администратор: ${user.callsign}`);
            if (user.id === currentUserId) {
                checkbox.disabled = true;
                checkbox.title = 'Нельзя снять права администратора с собственного аккаунта';
            }
            checkbox.addEventListener('change', () => setAdmin(user, checkbox));
            adminCell.append(checkbox);

            const passwordCell = document.createElement('td');
            const passwordForm = document.createElement('form');
            passwordForm.className = 'admin-user-table__password-form';
            const passwordInput = document.createElement('input');
            passwordInput.type = 'password';
            passwordInput.maxLength = 4096;
            passwordInput.required = true;
            passwordInput.autocomplete = 'new-password';
            passwordInput.setAttribute('aria-label', `Новый пароль: ${user.callsign}`);
            const passwordButton = document.createElement('button');
            passwordButton.type = 'submit';
            passwordButton.textContent = 'Сохранить';
            passwordForm.append(passwordInput, passwordButton);
            passwordForm.addEventListener('submit', (event) => {
                event.preventDefault();
                setPassword(user, passwordForm);
            });
            passwordCell.append(passwordForm);

            const deleteCell = document.createElement('td');
            const deleteButton = document.createElement('button');
            deleteButton.type = 'button';
            deleteButton.className = 'admin-user-table__delete-button';
            deleteButton.textContent = 'Удалить аккаунт';
            deleteButton.addEventListener('click', () => deleteUser(user, deleteButton));
            if (user.id === currentUserId) {
                deleteButton.disabled = true;
                deleteButton.title = 'Свой аккаунт можно удалить в личном кабинете';
            }
            deleteCell.append(deleteButton);

            row.append(identityCell, adminCell, passwordCell, deleteCell);
            userList.append(row);
        }
    }

    function renderUserPagination(page, totalPages) {
        userPagination.replaceChildren();
        userPagination.hidden = totalPages <= 1;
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
            button.addEventListener('click', () => loadUsers(targetPage));
            return button;
        };

        userPagination.append(makeButton('Назад', page - 1, page <= 1));
        for (let number = Math.max(1, page - 2); number <= Math.min(totalPages, page + 2); number += 1) {
            userPagination.append(makeButton(String(number), number, false, number === page));
        }
        userPagination.append(makeButton('Вперёд', page + 1, page >= totalPages));
    }

    async function loadUsers(page = 1) {
        const requestId = ++userRequest;
        userMessage.textContent = 'Загрузка пользователей...';
        userPagination.hidden = true;
        try {
            const params = new URLSearchParams({
                api: 'users',
                q: userSearch.value.trim(),
                page: String(page)
            });
            const result = await request(`/api/admin.php?${params}`);
            if (requestId !== userRequest) {
                return;
            }
            userPage = result.page;
            totalUserPages = result.total_pages;
            renderUsers(result.users);
            renderUserPagination(userPage, totalUserPages);
            userMessage.textContent = result.users.length > 0
                ? ''
                : 'Пользователи не найдены.';
        } catch (error) {
            if (requestId === userRequest) {
                userMessage.textContent = error.message;
            }
        }
    }

    async function loadDashboard() {
        try {
            const dashboard = await request('/api/admin.php?api=dashboard');
            photoLimitInput.value = String(dashboard.upload_limits.photo);
            videoLimitInput.value = String(dashboard.upload_limits.video);
        } catch (error) {
            notify(error.message, true);
        }
    }

    function notify(message, isError = false) {
        window.dispatchEvent(new CustomEvent('site:toast', {
            detail: { message, isError }
        }));
    }

    userSearch.addEventListener('input', () => {
        window.clearTimeout(userSearchTimer);
        userSearchTimer = window.setTimeout(() => loadUsers(1), 250);
    });

    settingsForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const data = new FormData(settingsForm);
        data.set('action', 'save_upload_limits');
        const saveButton = settingsForm.querySelector('button[type="submit"]');
        saveButton.disabled = true;
        try {
            const result = await request('/api/admin.php?api=action', {
                method: 'POST',
                body: data
            });
            photoLimitInput.value = String(result.upload_limits.photo);
            videoLimitInput.value = String(result.upload_limits.video);
            notify('Настройки сохранены.');
        } catch (error) {
            notify(error.message, true);
        } finally {
            saveButton.disabled = false;
        }
    });

    loadDashboard();
    loadUsers();
})();
