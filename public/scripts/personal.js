(() => {
    const toast = document.getElementById('site-toast');
    let toastTimer = 0;

    function showToast(message, isError = false) {
        window.clearTimeout(toastTimer);
        toast.textContent = message;
        toast.classList.toggle('is-error', isError);
        if (message !== '') {
            toastTimer = window.setTimeout(() => {
                toast.textContent = '';
                toast.classList.remove('is-error');
            }, 5000);
        }
    }

    if (toast.textContent !== '') {
        toastTimer = window.setTimeout(() => showToast(''), 5000);
    }

    window.addEventListener('site:toast', (event) => {
        const detail = event.detail;
        if (detail && typeof detail.message === 'string') {
            showToast(detail.message, Boolean(detail.isError));
        }
    });

    const form = document.getElementById('personal-form');
    form.addEventListener('submit', async (event) => {
        if (event.submitter?.value === 'delete') {
            return;
        }

        event.preventDefault();
        const saveButton = form.querySelector('button[type="submit"]');
        const passwordInput = form.querySelector('input[name="password"]');
        const data = new FormData(form);
        data.set('action', 'save');
        saveButton.disabled = true;

        try {
            const response = await fetch('/api/personal.php', {
                method: 'POST',
                body: data
            });
            let result;
            try {
                result = await response.json();
            } catch {
                throw new Error(`Сервер вернул некорректный ответ (HTTP ${response.status}).`);
            }
            if (!response.ok) {
                throw new Error(result.error || 'Не удалось сохранить данные.');
            }
            passwordInput.value = '';
            showToast(result.message);
        } catch (error) {
            showToast(error.message, true);
        } finally {
            saveButton.disabled = false;
        }
    });
})();
