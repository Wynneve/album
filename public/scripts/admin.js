(() => {
    const userList = document.getElementById('admin-user-list');
    const userMessage = document.getElementById('admin-users-message');
    const settingsForm = document.getElementById('admin-settings-form');
    const settingsMessage = document.getElementById('admin-settings-message');
    const photoLimitInput = document.getElementById('admin-photo-limit');
    const videoLimitInput = document.getElementById('admin-video-limit');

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
            userMessage.textContent = 'Права пользователя обновлены.';
        } catch (error) {
            user.admin = previousValue;
            checkbox.checked = previousValue;
            userMessage.textContent = error.message;
        } finally {
            checkbox.disabled = false;
        }
    }

    function renderUsers(users) {
        userList.replaceChildren();
        for (const user of users) {
            const item = document.createElement('li');
            item.className = 'admin-user-list__item';

            const label = document.createElement('label');
            label.className = 'admin-user-list__label';
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.checked = user.admin;
            checkbox.setAttribute('aria-label', `Администратор: ${user.callsign}`);
            checkbox.addEventListener('change', () => setAdmin(user, checkbox));

            const identity = document.createElement('span');
            identity.className = 'admin-user-list__identity';
            identity.textContent = user.name
                ? `${user.callsign} (${user.name})`
                : user.callsign;

            label.append(checkbox, identity);
            item.append(label);
            userList.append(item);
        }
    }

    async function loadDashboard() {
        try {
            const dashboard = await request('/api/admin.php?api=dashboard');
            renderUsers(dashboard.users);
            photoLimitInput.value = String(dashboard.upload_limits.photo);
            videoLimitInput.value = String(dashboard.upload_limits.video);
            userMessage.textContent = '';
        } catch (error) {
            userMessage.textContent = error.message;
        }
    }

    settingsForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        settingsMessage.textContent = '';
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
            settingsMessage.textContent = 'Настройки сохранены.';
        } catch (error) {
            settingsMessage.textContent = error.message;
        } finally {
            saveButton.disabled = false;
        }
    });

    loadDashboard();
})();
