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
    <title>Фотографии</title>
</head>
<body class="site-page">
<?php require dirname(__DIR__) . '/src/views/header.php'; ?>
<main class="photos-page">
    <div class="photos-layout">
        <section class="photos-panel photos-sidebar" aria-labelledby="photos-title">
            <h1 id="photos-title">Фотографии</h1>
            <form id="photo-search-form" class="site-search">
                <input id="photo-search" type="search" placeholder="Поиск" aria-label="Поиск фотографий">
                <span class="site-search__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="10.8" cy="10.8" r="6.8"></circle>
                        <path d="m16 16 5 5"></path>
                    </svg>
                </span>
            </form>
            <div class="photo-filter-options">
                <label class="photo-only-mine">
                    <input id="photo-only-mine" type="checkbox">
                    Только мои
                </label>
                <label class="photo-only-mine">
                    <input id="photo-only-documents" type="checkbox">
                    Документы
                </label>
                <label class="photo-only-mine">
                    <input id="photo-only-videos" type="checkbox">
                    Видео
                </label>
            </div>

            <input id="photo-upload-input" type="file" accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,video/ogg" hidden>
            <button id="photo-upload-button" class="photo-add-button add-badge" type="button">Добавить...</button>
            <div id="photo-upload-progress-wrap" class="photo-upload-progress" hidden>
                <progress id="photo-upload-progress" max="100" value="0" aria-label="Прогресс загрузки файла"></progress>
                <span id="photo-upload-progress-label" aria-live="polite"></span>
            </div>
            <p id="photo-list-message" class="photo-message" role="status"></p>
            <div id="photo-list" class="photo-list" aria-live="polite"></div>
            <nav id="photo-pagination" class="photo-pagination" aria-label="Страницы фотографий" hidden></nav>
        </section>

        <section class="photos-panel photos-detail" aria-label="Просмотр файла">
            <p id="photo-empty-state" class="photo-empty-state">Выберите файл из списка.</p>
            <div id="photo-selected" hidden>
                <div id="photo-viewer" class="photo-viewer">
                    <div id="photo-stage" class="photo-stage">
                        <img id="selected-photo" alt="">
                        <video id="selected-video" controls playsinline preload="metadata" hidden></video>
                        <div id="caption-overlays" class="caption-overlays"></div>
                    </div>
                    <p id="photo-media-status" class="photo-media-status" role="status" aria-live="polite" hidden></p>
                    <button id="photo-fullscreen-button" class="icon-button photo-fullscreen-button" type="button" title="Открыть полноэкранный просмотр" aria-label="Открыть полноэкранный просмотр" aria-controls="photo-lightbox" aria-expanded="false">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 9V3h6M21 9V3h-6M3 15v6h6M21 15v6h-6"></path></svg>
                    </button>
                </div>
                <p id="photo-position-help" class="photo-position-help" hidden>Нажмите на фотографию, чтобы установить положение подписи.</p>
                <div class="photo-toolbar">
                    <label class="photo-public-toggle">
                        <input id="photo-public" type="checkbox">
                        Публичное
                    </label>
                    <label id="photo-document-toggle" class="photo-public-toggle">
                        <input id="photo-is-document" type="checkbox">
                        Документ
                    </label>
                    <label class="photo-captions-toggle">
                        <input id="photo-captions-visible" type="checkbox" checked>
                        Подписи
                    </label>
                    <span id="photo-owner" class="photo-owner"></span>
                    <button id="photo-delete" class="photo-delete-button icon-button" type="button" title="Удалить файл" aria-label="Удалить файл">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6m5 5v5m4-5v5"></path></svg>
                    </button>
                </div>
                <div class="photo-subcolumns">
                    <section class="photo-subpanel" aria-labelledby="captions-title">
                        <div class="photo-subpanel__heading">
                            <h2 id="captions-title">Подписи</h2>
                            <label id="caption-order-toggle" class="caption-order-toggle">
                                <input id="caption-newest-first" type="checkbox">
                                Новые сверху
                            </label>
                            <button id="caption-add" class="small-button add-badge" type="button">Добавить</button>
                        </div>
                        <div id="caption-editor"></div>
                        <div id="caption-list" class="caption-list"></div>
                    </section>
                    <section class="photo-subpanel" aria-labelledby="albums-title">
                        <h2 id="albums-title">Альбомы</h2>
                        <ul id="photo-albums" class="photo-albums"></ul>
                        <div class="photo-album-picker">
                            <label for="photo-album-search">Добавить в альбом</label>
                            <div class="site-search">
                                <input id="photo-album-search" type="search" placeholder="Поиск альбомов" autocomplete="off">
                                <span class="site-search__icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" aria-hidden="true">
                                        <circle cx="10.8" cy="10.8" r="6.8"></circle>
                                        <path d="m16 16 5 5"></path>
                                    </svg>
                                </span>
                            </div>
                            <div id="photo-album-results" class="photo-album-results"></div>
                        </div>
                    </section>
                </div>
            </div>
        </section>
    </div>
</main>
<div id="photo-lightbox" class="photo-lightbox" role="dialog" aria-modal="true" aria-label="Полноэкранный просмотр фотографии" hidden></div>
<p id="photo-action-message" class="photo-action-message" role="status" aria-live="polite"></p>
<script src="/scripts/photos.js?v=<?= filemtime(__DIR__ . '/scripts/photos.js') ?>" defer></script>
</body>
</html>
