<?php
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use App\Services\PhotoStorage;

global $USER;

$respond = static function (array $payload, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
};

$apiAction = $_GET['api'] ?? ($_SERVER['REQUEST_METHOD'] === 'POST' ? 'action' : null);
if(empty($USER)) {
    if($apiAction !== null) {
        $respond(['error' => 'Необходимо войти в аккаунт.'], 401);
    }
    header('Location: /login.php');
    exit;
}

$userId = (int) $USER->id;
$isAdmin = (bool) $USER->admin;
$readId = static function ($value) use ($respond): int {
    $id = is_string($value) || is_int($value) ? filter_var($value, FILTER_VALIDATE_INT) : false;
    if($id === false || $id < 1) {
        $respond(['error' => 'Некорректный идентификатор.'], 400);
    }
    return $id;
};

$displayName = static function (?User $user): string {
    if(!$user) {
        return '';
    }
    $name = trim((string) $user->name);
    return $name !== '' ? $name : (string) $user->callsign;
};

$findVisibleAlbum = static function (int $albumId) use ($respond, $userId, $isAdmin): Album {
    $album = Album::find($albumId);
    if(!$album || (!$isAdmin && !$album->is_public && (int) $album->author_id !== $userId)) {
        $respond(['error' => 'Альбом не найден.'], 404);
    }
    return $album;
};

$findOwnedAlbum = static function (int $albumId) use ($respond, $userId, $isAdmin): Album {
    $album = Album::find($albumId);
    if(!$album) {
        $respond(['error' => 'Альбом не найден.'], 404);
    }
    if(!$isAdmin && (int) $album->author_id !== $userId) {
        $respond(['error' => 'Недостаточно прав для этого альбома.'], 403);
    }
    return $album;
};

$serializeAlbum = static function (Album $album) use ($displayName, $userId, $isAdmin): array {
    $photoQuery = $album->photos()
        ->with('uploader:id,callsign,name')
        ->orderByDesc('photos.id');
    if(!$isAdmin) {
        $photoQuery->where(static function ($visibility) use ($album, $userId): void {
            $visibility->where('is_public', true);
            if(!$album->is_public && (int) $album->author_id === $userId) {
                $visibility->orWhere('uploader_id', $userId);
            }
        });
    }
    $photos = $photoQuery->get();

    $coverPhoto = null;
    if($album->cover_id !== null) {
        $coverPhoto = $photos->first(static fn (Photo $photo): bool => (int) $photo->id === (int) $album->cover_id);
    }

    return [
        'id' => (int) $album->id,
        'topic' => (string) $album->topic,
        'is_public' => (bool) $album->is_public,
        'is_mine' => (int) $album->author_id === $userId,
        'can_manage' => $isAdmin || (int) $album->author_id === $userId,
        'author' => $displayName($album->author),
        'cover_id' => $coverPhoto ? (int) $coverPhoto->id : null,
        'photos' => $photos->map(static fn (Photo $photo): array => [
            'id' => (int) $photo->id,
            'preview_url' => $photo->is_video
                ? PhotoStorage::url((int) $photo->id)
                : PhotoStorage::thumbnailUrl((int) $photo->id, 'medium'),
            'uploader' => $displayName($photo->uploader),
            'is_video' => (bool) $photo->is_video,
        ])->values()->all(),
    ];
};

if($apiAction !== null) {
    if($_SERVER['REQUEST_METHOD'] === 'GET' && $apiAction === 'list') {
        $search = $_GET['q'] ?? '';
        $mine = $_GET['mine'] ?? '0';
        $page = filter_var($_GET['page'] ?? '1', FILTER_VALIDATE_INT);
        if(!is_string($search) || strlen($search) > 500
            || !is_string($mine) || !in_array($mine, ['0', '1'], true)) {
            $respond(['error' => 'Некорректные параметры поиска.'], 400);
        }
        if($page === false || $page < 1) {
            $respond(['error' => 'Некорректный номер страницы.'], 400);
        }

        $query = Album::query()->with(['author:id,callsign,name', 'cover', 'photos']);
        if(!$isAdmin) {
            $query->where(static function ($visibility) use ($userId): void {
                $visibility->where('is_public', true)->orWhere('author_id', $userId);
            });
        }
        if($mine === '1') {
            $query->where('author_id', $userId);
        }

        $search = trim($search);
        if($search !== '') {
            $pattern = '%' . $search . '%';
            $query->where(static function ($matching) use ($pattern, $userId, $isAdmin): void {
                $matching->where('topic', 'like', $pattern)
                    ->orWhereHas('author', static function ($author) use ($pattern): void {
                        $author->where('callsign', 'like', $pattern)
                            ->orWhere('name', 'like', $pattern);
                    })
                    ->orWhereHas('photos', static function ($photos) use ($pattern, $userId, $isAdmin): void {
                        $photos
                            ->when(!$isAdmin, static function ($photos) use ($userId): void {
                                $photos->where(static function ($visibility) use ($userId): void {
                                    $visibility->where('is_public', true)
                                        ->orWhere(static function ($ownPrivate) use ($userId): void {
                                            $ownPrivate->where('uploader_id', $userId)
                                                ->whereHas('albums', static function ($privateAlbums) use ($userId): void {
                                                    $privateAlbums->where('is_public', false)
                                                        ->where('author_id', $userId);
                                                });
                                        });
                                });
                            })
                            ->where(static function ($matches) use ($pattern): void {
                                $matches->where(static function ($captionMatches) use ($pattern): void {
                                    $captionMatches->where('is_document', false)
                                        ->where('is_video', false)
                                        ->whereHas('captions', static function ($captions) use ($pattern): void {
                                            $captions->where('text', 'like', $pattern);
                                        });
                                })->orWhere(static function ($contentMatches) use ($pattern): void {
                                    $contentMatches->where(static function ($contentTypes): void {
                                        $contentTypes->where('is_document', true)
                                            ->orWhere('is_video', true);
                                    })
                                        ->where('content', 'like', $pattern);
                                });
                            });
                    });
            });
        }

        $pageSize = 24;
        $total = (clone $query)->count();
        $albums = $query->orderByDesc('id')->forPage($page, $pageSize)->get();
        $items = $albums->map(static function (Album $album) use ($displayName, $userId, $isAdmin): array {
            $cover = $album->cover;
            if(!$isAdmin && $cover && !$cover->is_public
                && ((bool) $album->is_public || (int) $album->author_id !== $userId
                    || (int) $cover->uploader_id !== $userId)) {
                $cover = null;
            }
            return [
                'id' => (int) $album->id,
                'topic' => (string) $album->topic,
                'is_public' => (bool) $album->is_public,
                'is_mine' => (int) $album->author_id === $userId,
                'can_manage' => $isAdmin || (int) $album->author_id === $userId,
                'author' => $displayName($album->author),
                'cover_url' => $cover
                    ? ($cover->is_video
                        ? PhotoStorage::url((int) $cover->id)
                        : PhotoStorage::thumbnailUrl((int) $cover->id, 'medium'))
                    : null,
                'cover_is_video' => (bool) ($cover && $cover->is_video),
            ];
        })->values()->all();

        $respond([
            'albums' => $items,
            'page' => $page,
            'total_pages' => max(1, (int) ceil($total / $pageSize)),
        ]);
    }

    if($_SERVER['REQUEST_METHOD'] === 'GET' && $apiAction === 'details') {
        $album = $findVisibleAlbum($readId($_GET['id'] ?? null));
        $album->load('author:id,callsign,name');
        $respond($serializeAlbum($album));
    }

    if($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? null;
        if(!is_string($action)) {
            $respond(['error' => 'Не указано действие.'], 400);
        }

        if($action === 'create') {
            $topic = trim((string) ($_POST['topic'] ?? ''));
            $isPublic = $_POST['is_public'] ?? '1';
            if($topic === '' || strlen($topic) > 200) {
                $respond(['error' => 'Название альбома должно содержать от 1 до 200 символов.'], 400);
            }
            if(!in_array($isPublic, ['0', '1'], true)) {
                $respond(['error' => 'Некорректное значение видимости.'], 400);
            }
            $album = Album::create([
                'topic' => $topic,
                'author_id' => $userId,
                'is_public' => $isPublic === '1',
                'cover_id' => null,
            ]);
            $respond(['id' => (int) $album->id], 201);
        }

        if($action === 'update') {
            $album = $findOwnedAlbum($readId($_POST['album_id'] ?? null));
            $topic = trim((string) ($_POST['topic'] ?? ''));
            $isPublic = $_POST['is_public'] ?? null;
            if($topic === '' || strlen($topic) > 200) {
                $respond(['error' => 'Название альбома должно содержать от 1 до 200 символов.'], 400);
            }
            if(!is_string($isPublic) || !in_array($isPublic, ['0', '1'], true)) {
                $respond(['error' => 'Некорректное значение видимости.'], 400);
            }
            $album->topic = $topic;
            $album->is_public = $isPublic === '1';
            $album->save();
            $respond(['updated' => true]);
        }

        if($action === 'set_cover') {
            $album = $findOwnedAlbum($readId($_POST['album_id'] ?? null));
            $photoIdValue = $_POST['photo_id'] ?? null;
            if($photoIdValue === null || $photoIdValue === '') {
                $album->cover_id = null;
                $album->save();
                $respond(['cover_id' => null]);
            }
            $photo = Photo::find($readId($_POST['photo_id'] ?? null));
            if(!$photo) {
                $respond(['error' => 'Фотография не найдена.'], 404);
            }
            if(!$photo || !$album->photos()->where('photos.id', $photo->id)->exists()) {
                $respond(['error' => 'Фотография не входит в этот альбом.'], 404);
            }
            $album->cover_id = (int) $album->cover_id === (int) $photo->id ? null : $photo->id;
            $album->save();
            $respond(['cover_id' => $album->cover_id === null ? null : (int) $album->cover_id]);
        }

        if($action === 'delete') {
            $album = $findOwnedAlbum($readId($_POST['album_id'] ?? null));
            $album->delete();
            $respond(['deleted' => true]);
        }

        $respond(['error' => 'Неизвестное действие.'], 400);
    }

    header('Allow: GET, POST');
    $respond(['error' => 'Метод не поддерживается.'], 405);
}

http_response_code(400);
echo 'Bad Request';
