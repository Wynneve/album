<?php
require dirname(__DIR__) . '/src/bootstrap.php';
use App\Models\Album;
use App\Models\Caption;
use App\Models\Photo;
use App\Services\PhotoStorage;
use App\Services\SiteSettings;

global $USER;

if(empty($USER)) {
    header('Location: /login.php');
    exit;
}

$name = $USER->name ?? '';
$error = '';
$success = '';

if($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if($action === 'save') {
        $submittedName = $_POST['name'] ?? '';
        $password = $_POST['password'] ?? '';

        if(!is_string($submittedName) || !is_string($password)) {
            $error = 'Некорректные данные.';
        } else {
            $name = trim($submittedName);
        }

        if($error === '' && preg_match('/\A.{0,100}\z/us', $name) !== 1) {
            $error = 'Имя не должно быть длиннее 100 символов.';
        } elseif($error === '') {
            $USER->name = $name === '' ? null : $name;
            if($password !== '') {
                $USER->password_hash = password_hash($password, PASSWORD_DEFAULT);
            }
            $USER->save();
            $success = 'Данные сохранены.';
        }
    } elseif($action === 'delete') {
        $photoFiles = Photo::where('uploader_id', $USER->id)->pluck('file');
        $USER->delete();
        unset($_SESSION['userId']);
        session_regenerate_id(true);
        foreach($photoFiles as $photoFile) {
            PhotoStorage::deleteIfUnreferenced((string) $photoFile);
        }
        header('Location: /login.php');
        exit;
    } else {
        http_response_code(400);
        $error = 'Неизвестное действие.';
    }
}

$photoCount = Photo::where('uploader_id', $USER->id)->count();
$albumCount = Album::where('author_id', $USER->id)->count();
$callsign = (string) $USER->callsign;
$albumMentions = Album::query()
    ->where(static function ($visibility) use ($USER): void {
        $visibility->where('is_public', true)->orWhere('author_id', $USER->id);
    })
    ->selectRaw(
        "COALESCE(SUM((CHAR_LENGTH(LOWER(topic)) - CHAR_LENGTH(REPLACE(LOWER(topic), LOWER(?), ''))) / CHAR_LENGTH(LOWER(?))), 0) AS mentions",
        [$callsign, $callsign]
    )
    ->value('mentions');
$captionMentions = Caption::query()
    ->whereHas('photo', static function ($photos) use ($USER): void {
        $photos->where(static function ($visibility) use ($USER): void {
            $visibility->where('is_public', true)->orWhere('uploader_id', $USER->id);
        })->where('is_document', false)->where('is_video', false);
    })
    ->selectRaw(
        "COALESCE(SUM((CHAR_LENGTH(LOWER(text)) - CHAR_LENGTH(REPLACE(LOWER(text), LOWER(?), ''))) / CHAR_LENGTH(LOWER(?))), 0) AS mentions",
        [$callsign, $callsign]
    )
    ->value('mentions');
$mediaDescriptionMentions = Photo::query()
    ->where(static function ($descriptions): void {
        $descriptions->where('is_document', true)->orWhere('is_video', true);
    })
    ->where(static function ($visibility) use ($USER): void {
        $visibility->where('is_public', true)->orWhere('uploader_id', $USER->id);
    })
    ->selectRaw(
        "COALESCE(SUM((CHAR_LENGTH(LOWER(content)) - CHAR_LENGTH(REPLACE(LOWER(content), LOWER(?), ''))) / CHAR_LENGTH(LOWER(?))), 0) AS mentions",
        [$callsign, $callsign]
    )
    ->value('mentions');
$callsignMentionCount = (int) $albumMentions + (int) $captionMentions + (int) $mediaDescriptionMentions;
$isAdmin = (bool) $USER->admin;
$uploadLimits = $isAdmin ? SiteSettings::uploadLimits() : null;

?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="/styles/site.css">
    <title>Личный кабинет</title>
</head>
<body class="site-page">
<?php require dirname(__DIR__) . '/src/views/header.php'; ?>
<main class="personal-page">
    <div class="personal-grid">
        <section class="personal-card" aria-labelledby="statistics-title">
            <h1 id="statistics-title">Привет, <?= htmlspecialchars($USER->callsign, ENT_QUOTES, 'UTF-8') ?></h1>
            <dl class="personal-stats">
                <div class="personal-stats__row">
                    <dt>Загружено фотографий</dt>
                    <dd><?= $photoCount ?></dd>
                </div>
                <div class="personal-stats__row">
                    <dt>Создано альбомов</dt>
                    <dd><?= $albumCount ?></dd>
                </div>
                <div class="personal-stats__row">
                    <dt>Упоминаний позывного</dt>
                    <dd><?= $callsignMentionCount ?></dd>
                </div>
            </dl>
            <form class="site-header__logout personal-logout" action="/logout.php" method="post">
                <button type="submit">Выйти</button>
            </form>
        </section>

        <section class="personal-card" aria-labelledby="account-title">
            <h2 id="account-title">Изменить данные</h2>
            <form id="personal-form" class="personal-form" method="post" action="/personal.php">
                <div class="personal-form__row">
                    <label for="name">Имя</label>
                    <input id="name" name="name" type="text" maxlength="100" value="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="personal-form__row">
                    <label for="password">Пароль</label>
                    <input id="password" name="password" type="password" autocomplete="new-password">
                </div>
                <p class="personal-form__hint">Оставьте поле пароля пустым, чтобы не менять его.</p>
                <div class="personal-form__actions">
                    <button class="personal-form__save" type="submit" name="action" value="save">Сохранить</button>
                    <button class="personal-form__delete" type="submit" name="action" value="delete" onclick="return confirm('Удалить аккаунт и связанные данные? Это действие нельзя отменить.');">Удалить аккаунт</button>
                </div>
            </form>
        </section>
        <?php if($isAdmin): ?>
            <section class="personal-card" aria-labelledby="admin-users-title">
                <h2 id="admin-users-title">Пользователи</h2>
                <div class="site-search admin-user-search">
                    <input id="admin-user-search" type="search" maxlength="100" placeholder="Поиск пользователей" aria-label="Поиск пользователей">
                    <span class="site-search__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="10.8" cy="10.8" r="6.8"></circle>
                            <path d="m16 16 5 5"></path>
                        </svg>
                    </span>
                </div>
                <p id="admin-users-message" class="personal-message" role="status">Загрузка пользователей...</p>
                <div class="admin-user-table-wrap">
                    <table class="admin-user-table">
                        <thead>
                            <tr>
                                <th scope="col">Пользователь</th>
                                <th scope="col" class="admin-user-table__admin">Администратор</th>
                                <th scope="col">Новый пароль</th>
                                <th scope="col">Удаление аккаунта</th>
                            </tr>
                        </thead>
                        <tbody id="admin-user-list" data-current-user-id="<?= (int) $USER->id ?>"></tbody>
                    </table>
                </div>
                <nav id="admin-user-pagination" class="photo-pagination" aria-label="Страницы пользователей" hidden></nav>
            </section>

            <section class="personal-card" aria-labelledby="admin-settings-title">
                <h2 id="admin-settings-title">Настройки сайта</h2>
                <form id="admin-settings-form" class="personal-form">
                    <div class="personal-form__row">
                        <label for="admin-photo-limit">Фото, МБ</label>
                        <input id="admin-photo-limit" name="photo_limit_mb" type="number" min="1" max="<?= SiteSettings::MAX_UPLOAD_LIMIT_MB ?>" required value="<?= $uploadLimits['photo'] ?>">
                    </div>
                    <div class="personal-form__row">
                        <label for="admin-video-limit">Видео, МБ</label>
                        <input id="admin-video-limit" name="video_limit_mb" type="number" min="1" max="<?= SiteSettings::MAX_UPLOAD_LIMIT_MB ?>" required value="<?= $uploadLimits['video'] ?>">
                    </div>
                    <p class="personal-form__hint">Допустимый диапазон: 1–<?= SiteSettings::MAX_UPLOAD_LIMIT_MB ?> МБ. Новые лимиты применяются сразу.</p>
                    <div class="personal-form__actions">
                        <button class="personal-form__save" type="submit">Сохранить</button>
                    </div>
                </form>
            </section>
        <?php endif; ?>
    </div>
</main>
<p id="site-toast" class="photo-action-message<?= $error !== '' ? ' is-error' : '' ?>" role="status" aria-live="polite"><?= htmlspecialchars($error !== '' ? $error : $success, ENT_QUOTES, 'UTF-8') ?></p>
<script src="/scripts/personal.js?v=<?= filemtime(__DIR__ . '/scripts/personal.js') ?>" defer></script>
<?php if($isAdmin): ?>
    <script src="/scripts/admin.js?v=<?= filemtime(__DIR__ . '/scripts/admin.js') ?>" defer></script>
<?php endif; ?>
</body>
</html>
