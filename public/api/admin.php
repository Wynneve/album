<?php
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use App\Models\User;
use App\Models\Photo;
use App\Services\PhotoStorage;
use App\Services\SiteSettings;
use Illuminate\Database\Capsule\Manager as Capsule;

global $USER;

$respond = static function (array $payload, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    );
    exit;
};

if(empty($USER)) {
    $respond(['error' => 'Необходимо войти в аккаунт.'], 401);
}
if(!$USER->admin) {
    $respond(['error' => 'Недостаточно прав.'], 403);
}

$apiAction = $_GET['api'] ?? ($_SERVER['REQUEST_METHOD'] === 'POST' ? 'action' : null);
if($_SERVER['REQUEST_METHOD'] === 'GET' && $apiAction === 'dashboard') {
    $respond(['upload_limits' => SiteSettings::uploadLimits()]);
}

if($_SERVER['REQUEST_METHOD'] === 'GET' && $apiAction === 'users') {
    $search = $_GET['q'] ?? '';
    $page = filter_var($_GET['page'] ?? '1', FILTER_VALIDATE_INT);
    if(!is_string($search) || strlen($search) > 100) {
        $respond(['error' => 'Некорректный поисковый запрос.'], 400);
    }
    if($page === false || $page < 1) {
        $respond(['error' => 'Некорректный номер страницы.'], 400);
    }

    $query = User::query()->select(['id', 'callsign', 'name', 'admin']);
    $search = trim($search);
    if($search !== '') {
        $pattern = '%' . addcslashes($search, '\\%_') . '%';
        $query->where(static function ($matches) use ($pattern): void {
            $matches->where('callsign', 'like', $pattern)
                ->orWhere('name', 'like', $pattern);
        });
    }

    $pageSize = 20;
    $total = (clone $query)->count();
    $totalPages = max(1, (int) ceil($total / $pageSize));
    $page = min($page, $totalPages);
    $users = $query
        ->orderBy('callsign')
        ->forPage($page, $pageSize)
        ->get()
        ->map(static fn ($user): array => [
            'id' => (int) $user->id,
            'callsign' => (string) $user->callsign,
            'name' => (string) ($user->name ?? ''),
            'admin' => (bool) $user->admin,
        ])
        ->values()
        ->all();

    $respond([
        'users' => $users,
        'page' => $page,
        'total_pages' => $totalPages,
    ]);
}

if($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? null;
    if(!is_string($action)) {
        $respond(['error' => 'Не указано действие.'], 400);
    }

    if($action === 'set_admin') {
        $targetId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
        $isAdmin = $_POST['admin'] ?? null;
        if($targetId === false || $targetId < 1
            || !is_string($isAdmin) || !in_array($isAdmin, ['0', '1'], true)) {
            $respond(['error' => 'Некорректные данные пользователя.'], 400);
        }

        $target = User::find($targetId);
        if(!$target) {
            $respond(['error' => 'Пользователь не найден.'], 404);
        }
        if($isAdmin === '0' && (int) $target->id === (int) $USER->id) {
            $respond(['error' => 'Нельзя снять права администратора с собственного аккаунта.'], 409);
        }
        if($isAdmin === '0' && $target->admin
            && User::where('admin', true)->count() <= 1) {
            $respond(['error' => 'Нельзя снять права у последнего администратора.'], 409);
        }

        $target->admin = $isAdmin === '1';
        $target->save();
        $respond(['updated' => true]);
    }

    if($action === 'set_password') {
        $targetId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
        $password = $_POST['password'] ?? null;
        if($targetId === false || $targetId < 1
            || !is_string($password) || $password === '' || strlen($password) > 4096) {
            $respond(['error' => 'Пароль должен содержать от 1 до 4096 байт.'], 400);
        }

        $target = User::find($targetId);
        if(!$target) {
            $respond(['error' => 'Пользователь не найден.'], 404);
        }

        $target->password_hash = password_hash($password, PASSWORD_DEFAULT);
        if(!$target->save()) {
            $respond(['error' => 'Не удалось сохранить новый пароль.'], 500);
        }
        $respond(['updated' => true]);
    }

    if($action === 'delete_user') {
        $targetId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
        if($targetId === false || $targetId < 1) {
            $respond(['error' => 'Некорректный пользователь.'], 400);
        }

        $currentUserId = (int) $USER->id;
        $result = Capsule::connection()->transaction(
            static function () use ($targetId, $currentUserId): array {
                $admins = User::where('admin', true)->lockForUpdate()->get(['id']);
                $target = User::where('id', $targetId)->lockForUpdate()->first();
                if(!$target) {
                    return ['error' => 'Пользователь не найден.', 'status' => 404];
                }
                if((int) $target->id === $currentUserId) {
                    return ['error' => 'Удалите свой аккаунт из личного кабинета.', 'status' => 409];
                }
                if($target->admin && $admins->count() <= 1) {
                    return ['error' => 'Нельзя удалить последнего администратора.', 'status' => 409];
                }

                $photoFiles = Photo::where('uploader_id', $target->id)->pluck('file')->all();
                if(!$target->delete()) {
                    return ['error' => 'Не удалось удалить пользователя.', 'status' => 500];
                }

                return ['photo_files' => $photoFiles];
            }
        );
        if(isset($result['error'])) {
            $respond(['error' => $result['error']], $result['status']);
        }

        foreach($result['photo_files'] as $photoFile) {
            PhotoStorage::deleteIfUnreferenced((string) $photoFile);
        }
        $respond(['deleted' => true]);
    }

    if($action === 'save_upload_limits') {
        $photoLimit = filter_var($_POST['photo_limit_mb'] ?? null, FILTER_VALIDATE_INT);
        $videoLimit = filter_var($_POST['video_limit_mb'] ?? null, FILTER_VALIDATE_INT);
        if($photoLimit === false || $videoLimit === false
            || $photoLimit < 1 || $photoLimit > SiteSettings::MAX_UPLOAD_LIMIT_MB
            || $videoLimit < 1 || $videoLimit > SiteSettings::MAX_UPLOAD_LIMIT_MB) {
            $respond([
                'error' => 'Укажите лимиты от 1 до '
                    . SiteSettings::MAX_UPLOAD_LIMIT_MB . ' МБ.',
            ], 400);
        }

        SiteSettings::saveUploadLimits($photoLimit, $videoLimit);
        $respond([
            'updated' => true,
            'upload_limits' => ['photo' => $photoLimit, 'video' => $videoLimit],
        ]);
    }

    $respond(['error' => 'Неизвестное действие.'], 400);
}

header('Allow: GET, POST');
$respond(['error' => 'Метод не поддерживается.'], 405);
