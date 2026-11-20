<?php
require dirname(__DIR__) . '/src/bootstrap.php';
global $USER;

if(empty($USER)) {
    header('Location: /login.php');
    exit;
}
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="/styles/site.css">
    <title>Альбомы</title>
</head>
<body class="site-page">
<?php require dirname(__DIR__) . '/src/views/header.php'; ?>
<main class="photos-page albums-page">
    <div class="photos-layout">
        <section class="photos-panel photos-sidebar" aria-labelledby="albums-title">
            <h1 id="albums-title">Альбомы</h1>
            <form id="album-search-form" class="photo-search">
                <input id="album-search" type="search" placeholder="Поиск" aria-label="Поиск альбомов">
                <button type="submit" aria-label="Искать" title="Искать">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="10.8" cy="10.8" r="6.8"></circle>
                        <path d="m16 16 5 5"></path>
                    </svg>
                </button>
            </form>
            <label class="photo-only-mine">
                <input id="album-only-mine" type="checkbox">
                Только мои
            </label>
            <button id="album-add-button" class="photo-add-button" type="button">Добавить</button>
            <form id="album-editor" class="album-editor" hidden>
                <label for="album-topic">Название альбома</label>
                <input id="album-topic" name="topic" maxlength="200" required>
                <label class="album-public-toggle">
                    <input id="album-is-public" type="checkbox" checked>
                    Публичный
                </label>
                <div class="album-editor__actions">
                    <button type="submit" class="small-button">Сохранить</button>
                    <button id="album-editor-cancel" type="button" class="small-button">Отмена</button>
                </div>
            </form>
            <p id="album-list-message" class="photo-message" role="status"></p>
            <div id="album-list" class="album-list" aria-live="polite"></div>
            <nav id="album-pagination" class="photo-pagination" aria-label="Страницы альбомов" hidden></nav>
        </section>

        <section class="photos-panel photos-detail" aria-label="Просмотр альбома">
            <p id="album-empty-state" class="photo-empty-state">Выберите альбом из списка.</p>
            <div id="album-selected" hidden>
                <div class="album-detail-heading">
                    <h1 id="album-selected-topic"></h1>
                    <div class="album-detail-actions">
                        <button id="album-edit-button" class="small-button" type="button">Изменить</button>
                        <button id="album-delete-button" class="photo-delete-button" type="button">Удалить</button>
                    </div>
                </div>
                <div id="album-photo-grid" class="album-photo-grid"></div>
            </div>
        </section>
    </div>
</main>
<p id="album-action-message" class="photo-action-message" role="status" aria-live="polite"></p>
<script src="/scripts/albums.js?v=<?= filemtime(__DIR__ . '/scripts/albums.js') ?>" defer></script>
</body>
</html>
