<?php
require dirname(__DIR__, 2) . '/src/bootstrap.php';

use App\Models\Album;
use App\Models\Caption;
use App\Models\Photo;
use App\Models\User;
use App\Services\PhotoStorage;
use App\Services\SiteSettings;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\QueryException;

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
$allowedFonts = ['Arial', 'Georgia', 'Tahoma', 'Times New Roman', 'Courier New'];

$readId = static function ($value) use ($respond): int {
    if(!is_string($value) && !is_int($value)) {
        $respond(['error' => 'Некорректный идентификатор.'], 400);
    }

    $id = filter_var($value, FILTER_VALIDATE_INT);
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

$serializePhoto = static function (Photo $photo) use ($displayName, $userId, $isAdmin): array {
    $captions = [];
    if(!$photo->is_document && !$photo->is_video) {
        $captions = $photo->captions
            ->sort(static function ($left, $right): int {
                $leftOrder = $left->sort ?? $left->id;
                $rightOrder = $right->sort ?? $right->id;
                return ($leftOrder <=> $rightOrder) ?: ($left->id <=> $right->id);
            })
            ->map(static function (Caption $caption) use ($displayName, $userId, $isAdmin): array {
                return [
                    'id' => (int) $caption->id,
                    'sort' => $caption->sort === null ? null : (int) $caption->sort,
                    'text' => (string) $caption->text,
                    'font' => $caption->font ?: 'Arial',
                    'size' => (int) ($caption->size ?: 24),
                    'position_x' => $caption->position_x === null ? null : (int) $caption->position_x,
                    'position_y' => $caption->position_y === null ? null : (int) $caption->position_y,
                    'writer' => $displayName($caption->writer),
                    'can_edit' => $isAdmin || (int) $caption->writer_id === $userId,
                ];
            })->values()->all();
    }

    $albums = $photo->albums
        ->filter(static fn (Album $album): bool => $isAdmin || $album->is_public || (int) $album->author_id === $userId)
        ->map(static fn (Album $album): array => [
            'id' => (int) $album->id,
            'topic' => (string) $album->topic,
            'can_detach' => $isAdmin
                || (int) $album->author_id === $userId
                || (int) $photo->uploader_id === $userId,
        ])
        ->values()
        ->all();

    return [
        'id' => (int) $photo->id,
        'file_url' => PhotoStorage::url((int) $photo->id),
        'is_public' => (bool) $photo->is_public,
        'is_document' => (bool) $photo->is_document,
        'is_video' => (bool) $photo->is_video,
        'content' => (string) $photo->content,
        'is_mine' => (int) $photo->uploader_id === $userId,
        'can_manage' => $isAdmin || (int) $photo->uploader_id === $userId,
        'uploader' => $displayName($photo->uploader),
        'captions' => $captions,
        'albums' => $albums,
    ];
};

$findVisiblePhoto = static function (int $photoId) use ($respond, $userId, $isAdmin): Photo {
    $photo = Photo::find($photoId);
    if(!$photo || (!$isAdmin && !$photo->is_public && (int) $photo->uploader_id !== $userId)) {
        $respond(['error' => 'Фотография не найдена.'], 404);
    }

    return $photo;
};

$findOwnedPhoto = static function (int $photoId) use ($respond, $userId, $isAdmin): Photo {
    $photo = Photo::find($photoId);
    if(!$photo) {
        $respond(['error' => 'Фотография не найдена.'], 404);
    }
    if(!$isAdmin && (int) $photo->uploader_id !== $userId) {
        $respond(['error' => 'Недостаточно прав для этой фотографии.'], 403);
    }

    return $photo;
};

$findCaptionPhoto = static function (int $photoId) use ($findVisiblePhoto, $respond): Photo {
    $photo = $findVisiblePhoto($photoId);
    if($photo->is_document || $photo->is_video) {
        $respond(['error' => 'Для этого файла подписи недоступны. Используйте поле описания.'], 409);
    }
    return $photo;
};

$readCaptionFields = static function () use ($allowedFonts, $respond): array {
    $text = $_POST['text'] ?? null;
    $font = $_POST['font'] ?? null;
    $size = filter_var($_POST['size'] ?? null, FILTER_VALIDATE_INT);

    if(!is_string($text) || !is_string($font)) {
        $respond(['error' => 'Некорректные данные подписи.'], 400);
    }

    $text = trim($text);
    if($text === '' || strlen($text) > 16000) {
        $respond(['error' => 'Текст подписи должен содержать от 1 до 4000 символов.'], 400);
    }
    if(!in_array($font, $allowedFonts, true)) {
        $respond(['error' => 'Выберите шрифт из списка.'], 400);
    }
    if($size === false || $size < 8 || $size > 96) {
        $respond(['error' => 'Размер шрифта должен быть от 8 до 96.'], 400);
    }

    return ['text' => $text, 'font' => $font, 'size' => $size];
};

if($apiAction !== null) {
    if(!is_string($apiAction)) {
        $respond(['error' => 'Некорректный запрос.'], 400);
    }

    if($_SERVER['REQUEST_METHOD'] === 'GET' && $apiAction === 'list') {
        $search = $_GET['q'] ?? '';
        $mine = $_GET['mine'] ?? '0';
        $documents = $_GET['documents'] ?? '0';
        $videos = $_GET['videos'] ?? '0';
        $page = filter_var($_GET['page'] ?? '1', FILTER_VALIDATE_INT);
        if(!is_string($search) || strlen($search) > 500
            || !is_string($mine) || !in_array($mine, ['0', '1'], true)
            || !is_string($documents) || !in_array($documents, ['0', '1'], true)
            || !is_string($videos) || !in_array($videos, ['0', '1'], true)) {
            $respond(['error' => 'Некорректные параметры поиска.'], 400);
        }
        if($page === false || $page < 1) {
            $respond(['error' => 'Некорректный номер страницы.'], 400);
        }

        $query = Photo::query()->with('uploader:id,callsign,name');
        if(!$isAdmin) {
            $query->where(static function ($visibility) use ($userId): void {
                $visibility->where('is_public', true)->orWhere('uploader_id', $userId);
            });
        }

        if($mine === '1') {
            $query->where('uploader_id', $userId);
        }
        if($documents === '1' || $videos === '1') {
            $query->where(static function ($mediaTypes) use ($documents, $videos): void {
                if($documents === '1') {
                    $mediaTypes->where('is_document', true);
                }
                if($videos === '1') {
                    if($documents === '1') {
                        $mediaTypes->orWhere('is_video', true);
                    } else {
                        $mediaTypes->where('is_video', true);
                    }
                }
            });
        }

        $search = trim($search);
        if($search !== '') {
            $pattern = '%' . $search . '%';
            $query->where(static function ($matching) use ($pattern, $userId, $isAdmin): void {
                $matching
                    ->where(static function ($captionMatches) use ($pattern): void {
                        $captionMatches->where('is_document', false)
                            ->where('is_video', false)
                            ->whereHas('captions', static function ($captions) use ($pattern): void {
                                $captions
                                    ->where('text', 'like', $pattern)
                                    ->orWhereHas('writer', static function ($writer) use ($pattern): void {
                                        $writer->where('callsign', 'like', $pattern)
                                            ->orWhere('name', 'like', $pattern);
                                    });
                            });
                    })
                    ->orWhere(static function ($documentMatches) use ($pattern): void {
                        $documentMatches->where(static function ($contentTypes): void {
                            $contentTypes->where('is_document', true)
                                ->orWhere('is_video', true);
                        })
                            ->where('content', 'like', $pattern);
                    })
                    ->orWhereHas('uploader', static function ($uploader) use ($pattern): void {
                        $uploader->where('callsign', 'like', $pattern)
                            ->orWhere('name', 'like', $pattern);
                    })
                    ->orWhereHas('albums', static function ($albums) use ($pattern, $userId, $isAdmin): void {
                        $albums->where('topic', 'like', $pattern)
                            ->when(!$isAdmin, static function ($albums) use ($userId): void {
                                $albums->where(static function ($visibility) use ($userId): void {
                                    $visibility->where('is_public', true)
                                        ->orWhere('author_id', $userId);
                                });
                            });
                    });
            });
        }

        $pageSize = 24;
        $total = (clone $query)->count();
        $photos = $query->orderByDesc('id')->forPage($page, $pageSize + 1)->get();
        $hasMore = $photos->count() > $pageSize;
        $totalPages = max(1, (int) ceil($total / $pageSize));
        $items = $photos->take($pageSize)->map(static fn ($photo): array => [
            'id' => (int) $photo->id,
            'preview_url' => $photo->is_video
                ? PhotoStorage::url((int) $photo->id)
                : PhotoStorage::thumbnailUrl((int) $photo->id, 'small'),
            'uploader' => $displayName($photo->uploader),
            'is_mine' => (int) $photo->uploader_id === $userId,
            'can_manage' => $isAdmin || (int) $photo->uploader_id === $userId,
            'is_video' => (bool) $photo->is_video,
        ])->values()->all();

        $respond([
            'photos' => $items,
            'page' => $page,
            'has_more' => $hasMore,
            'total' => $total,
            'total_pages' => $totalPages,
        ]);
    }

    if($_SERVER['REQUEST_METHOD'] === 'GET' && $apiAction === 'details') {
        $photoId = $readId($_GET['id'] ?? null);
        $photo = Photo::with([
            'uploader:id,callsign,name',
            'captions.writer:id,callsign,name',
            'albums:id,topic,author_id,is_public',
        ])->find($photoId);

        if(!$photo || (!$isAdmin && !$photo->is_public && (int) $photo->uploader_id !== $userId)) {
            $respond(['error' => 'Фотография не найдена.'], 404);
        }

        $respond($serializePhoto($photo));
    }

    if($_SERVER['REQUEST_METHOD'] === 'GET' && $apiAction === 'albums') {
        $search = $_GET['q'] ?? '';
        $page = filter_var($_GET['page'] ?? '1', FILTER_VALIDATE_INT);
        if(!is_string($search) || strlen($search) > 500) {
            $respond(['error' => 'Некорректный поисковый запрос.'], 400);
        }
        if($page === false || $page < 1) {
            $respond(['error' => 'Некорректный номер страницы.'], 400);
        }

        $photoId = isset($_GET['photo_id']) ? $readId($_GET['photo_id']) : null;
        $query = Album::query()->with('author:id,callsign,name');
        if(!$isAdmin) {
            $query->where(static function ($visibility) use ($userId): void {
                $visibility->where('is_public', true)->orWhere('author_id', $userId);
            });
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
                                })->orWhere(static function ($documentMatches) use ($pattern): void {
                                    $documentMatches->where(static function ($contentTypes): void {
                                        $contentTypes->where('is_document', true)
                                            ->orWhere('is_video', true);
                                    })
                                        ->where('content', 'like', $pattern);
                                });
                            });
                    });
            });
        }

        $photoAlbumIds = $photoId === null
            ? []
            : Album::whereHas('photos', static fn ($photos) => $photos->whereKey($photoId))->pluck('id')->all();

        $pageSize = 20;
        $total = (clone $query)->count();
        $albums = $query->orderBy('topic')->forPage($page, $pageSize)->get()->map(static fn (Album $album): array => [
            'id' => (int) $album->id,
            'topic' => (string) $album->topic,
            'author' => $displayName($album->author),
            'can_manage' => $isAdmin || (int) $album->author_id === $userId,
            'is_attached' => in_array((int) $album->id, $photoAlbumIds, true),
        ])->values()->all();

        $respond([
            'albums' => $albums,
            'page' => $page,
            'has_more' => $page * $pageSize < $total,
        ]);
    }

    if($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? null;
        if(!is_string($action)) {
            $respond(['error' => 'Не указано действие.'], 400);
        }

        if($action === 'upload') {
            $file = $_FILES['photo'] ?? null;
            if(!is_array($file) || !isset($file['error'], $file['size'], $file['tmp_name'])
                || !is_int($file['error']) || !is_int($file['size']) || !is_string($file['tmp_name'])) {
                $respond(['error' => 'Не удалось получить файл.'], 400);
            }
            if($file['error'] !== UPLOAD_ERR_OK) {
                if(in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                    $respond([
                        'error' => 'Максимальный размер файла на сервере — '
                            . SiteSettings::MAX_UPLOAD_LIMIT_MB . ' МБ.',
                    ], 413);
                }
                if($file['error'] === UPLOAD_ERR_NO_TMP_DIR) {
                    error_log('Photo upload failed: PHP upload temporary directory is missing.');
                    $respond(['error' => 'На сервере не настроена временная папка для загрузки.'], 500);
                }
                if($file['error'] === UPLOAD_ERR_CANT_WRITE) {
                    error_log('Photo upload failed: PHP could not write the uploaded file to its temporary directory.');
                    $respond(['error' => 'Сервер не смог записать файл во временную папку.'], 500);
                }
                if($file['error'] === UPLOAD_ERR_EXTENSION) {
                    error_log('Photo upload failed: a PHP extension stopped the upload.');
                    $respond(['error' => 'Загрузка файла остановлена расширением PHP.'], 500);
                }

                $respond(['error' => 'Не удалось загрузить файл.'], 400);
            }
            if($file['size'] < 1) {
                $respond(['error' => 'Файл пустой.'], 400);
            }
            if(!is_uploaded_file($file['tmp_name'])) {
                $respond(['error' => 'Некорректный загруженный файл.'], 400);
            }

            $mediaInfo = PhotoStorage::mediaInfo($file['tmp_name']);
            $extensions = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/gif' => 'gif',
                'image/webp' => 'webp',
                'video/mp4' => 'mp4',
                'video/webm' => 'webm',
                'video/ogg' => 'ogv',
            ];
            if($mediaInfo === null || !isset($extensions[$mediaInfo['mime']])) {
                $respond(['error' => 'Поддерживаются изображения JPEG, PNG, GIF, WebP и видео MP4, WebM, Ogg.'], 415);
            }
            if(!$mediaInfo['is_video'] && $mediaInfo['width'] * $mediaInfo['height'] > 50000000) {
                $respond(['error' => 'Размер изображения не должен превышать 50 мегапикселей.'], 413);
            }
            $isVideo = $mediaInfo['is_video'];
            $uploadLimits = SiteSettings::uploadLimits();
            $limitMb = $uploadLimits[$isVideo ? 'video' : 'photo'];
            if($file['size'] > $limitMb * 1024 * 1024) {
                $mediaLabel = $isVideo ? 'видео' : 'фотографии';
                $respond([
                    'error' => 'Максимальный размер ' . $mediaLabel . ' — ' . $limitMb . ' МБ.',
                ], 413);
            }

            $hash = hash_file('sha256', $file['tmp_name']);
            if(!is_string($hash)) {
                $respond(['error' => 'Не удалось проверить файл.'], 500);
            }
            $existingPhoto = Photo::where('hash', $hash)->first();
            $storedExistingFile = $existingPhoto !== null;
            if($storedExistingFile) {
                $filename = (string) $existingPhoto->file;
                $existingPath = PhotoStorage::path($filename);
                if($existingPath === null || !is_file($existingPath)) {
                    error_log('Photo upload failed: existing photo row points to a missing file.');
                    $respond(['error' => 'Файл существующего файла отсутствует на сервере.'], 500);
                }
            } else {
                $directory = PhotoStorage::directory();
                if(!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
                    $error = error_get_last();
                    error_log('Photo upload failed: unable to create upload directory.'
                        . (isset($error['message']) ? ' ' . $error['message'] : ''));
                    $respond(['error' => 'Не удалось подготовить папку для файлов. Проверьте права доступа на сервере.'], 500);
                }
                if(!is_writable($directory)) {
                    error_log('Photo upload failed: upload directory is not writable by PHP-FPM.');
                    $respond(['error' => 'Папка для файлов недоступна для записи. Проверьте права доступа на сервере.'], 500);
                }

                $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mediaInfo['mime']];
                $destination = $directory . DIRECTORY_SEPARATOR . $filename;
                if(!@move_uploaded_file($file['tmp_name'], $destination)) {
                    $error = error_get_last();
                    error_log('Photo upload failed: unable to move uploaded file.'
                        . (isset($error['message']) ? ' ' . $error['message'] : ''));
                    $respond(['error' => 'Не удалось сохранить файл. Проверьте права доступа и свободное место на сервере.'], 500);
                }
            }

            if(!$isVideo) {
                try {
                    PhotoStorage::ensureThumbnails($filename);
                } catch(\RuntimeException $exception) {
                    error_log('Photo upload failed while generating thumbnails: ' . $exception->getMessage());
                    if(!$storedExistingFile) {
                        PhotoStorage::deleteIfUnreferenced($filename);
                    }
                    $respond(['error' => 'Не удалось создать миниатюры фотографии.'], 500);
                }
            }

            try {
                $photo = Photo::create([
                    'file' => $filename,
                    'uploader_id' => $userId,
                    'hash' => $hash,
                    'is_public' => true,
                    'is_video' => $isVideo,
                ]);
            } catch(QueryException $exception) {
                if(!$storedExistingFile) {
                    PhotoStorage::deleteIfUnreferenced($filename);
                }
                throw $exception;
            }

            $respond([
                'id' => (int) $photo->id,
                'shared_file' => $storedExistingFile,
                'is_video' => $isVideo,
            ], 201);
        }

        if($action === 'update_photo') {
            $photo = $findOwnedPhoto($readId($_POST['photo_id'] ?? null));
            $isPublic = $_POST['is_public'] ?? null;
            $isDocument = $_POST['is_document'] ?? ($photo->is_document ? '1' : '0');
            if(!is_string($isPublic) || !in_array($isPublic, ['0', '1'], true)
                || !is_string($isDocument) || !in_array($isDocument, ['0', '1'], true)) {
                $respond(['error' => 'Некорректные параметры фотографии.'], 400);
            }

            $photo->is_public = $isPublic === '1';
            if($photo->is_video && $isDocument === '1') {
                $respond(['error' => 'Видео использует собственное описание и не может быть документом.'], 409);
            }

            $photo->is_document = $isDocument === '1';
            $photo->save();
            $respond([
                'is_public' => (bool) $photo->is_public,
                'is_document' => (bool) $photo->is_document,
            ]);
        }

        if($action === 'update_content') {
            $photo = $findOwnedPhoto($readId($_POST['photo_id'] ?? null));
            $content = $_POST['content'] ?? null;
            if(!$photo->is_document && !$photo->is_video) {
                $respond(['error' => 'Описание доступно только для документов и видео.'], 409);
            }
            if(!is_string($content) || strlen($content) > 16000) {
                $respond(['error' => 'Описание должно быть не длиннее 4000 символов.'], 400);
            }

            $photo->content = $content;
            $photo->save();
            $respond(['updated' => true]);
        }

        if($action === 'delete_photo') {
            $photo = $findOwnedPhoto($readId($_POST['photo_id'] ?? null));
            $file = (string) $photo->file;
            $photo->delete();
            PhotoStorage::deleteIfUnreferenced($file);
            $respond(['deleted' => true]);
        }

        if($action === 'attach_album') {
            $photo = $findVisiblePhoto($readId($_POST['photo_id'] ?? null));
            $album = Album::find($readId($_POST['album_id'] ?? null));
            if(!$album) {
                $respond(['error' => 'Альбом не найден.'], 404);
            }
            if(!$isAdmin && !$album->is_public && (int) $album->author_id !== $userId) {
                $respond(['error' => 'Альбом недоступен.'], 403);
            }

            $photo->albums()->syncWithoutDetaching([
                $album->id => ['author' => $userId],
            ]);
            $respond(['attached' => true]);
        }

        if($action === 'detach_album') {
            $photo = $findVisiblePhoto($readId($_POST['photo_id'] ?? null));
            $album = Album::find($readId($_POST['album_id'] ?? null));
            if(!$album) {
                $respond(['error' => 'Альбом не найден.'], 404);
            }
            if(!$isAdmin && (int) $album->author_id !== $userId && (int) $photo->uploader_id !== $userId) {
                $respond(['error' => 'Недостаточно прав для удаления фотографии из альбома.'], 403);
            }

            if((int) $album->cover_id === (int) $photo->id) {
                $album->cover_id = null;
                $album->save();
            }
            $photo->albums()->detach($album->id);
            $respond(['detached' => true]);
        }

        if($action === 'add_caption') {
            $photo = $findCaptionPhoto($readId($_POST['photo_id'] ?? null));
            $fields = $readCaptionFields();
            $caption = Caption::create($fields + [
                'photo_id' => $photo->id,
                'writer_id' => $userId,
            ]);
            $respond(['id' => (int) $caption->id], 201);
        }

        if($action === 'update_caption') {
            $caption = Caption::find($readId($_POST['caption_id'] ?? null));
            if(!$caption) {
                $respond(['error' => 'Подпись не найдена.'], 404);
            }
            if(!$isAdmin && (int) $caption->writer_id !== $userId) {
                $respond(['error' => 'Недостаточно прав для изменения подписи.'], 403);
            }
            $findCaptionPhoto((int) $caption->photo_id);

            $caption->fill($readCaptionFields());
            $caption->save();
            $respond(['updated' => true]);
        }

        if($action === 'reorder_captions') {
            $photo = $findOwnedPhoto($readId($_POST['photo_id'] ?? null));
            $findCaptionPhoto((int) $photo->id);
            $captionIdsValue = $_POST['caption_ids'] ?? null;
            if(!is_string($captionIdsValue)) {
                $respond(['error' => 'Некорректный порядок подписей.'], 400);
            }
            $captionIds = json_decode($captionIdsValue, true);
            if(!is_array($captionIds) || !array_is_list($captionIds)) {
                $respond(['error' => 'Некорректный порядок подписей.'], 400);
            }
            foreach($captionIds as $captionId) {
                if(!is_int($captionId) || $captionId < 1) {
                    $respond(['error' => 'Некорректный порядок подписей.'], 400);
                }
            }
            if(count(array_unique($captionIds)) !== count($captionIds)) {
                $respond(['error' => 'Подпись указана в порядке несколько раз.'], 400);
            }

            $photoId = (int) $photo->id;
            $updated = Capsule::connection()->transaction(static function () use ($photoId, $captionIds): bool {
                $captions = Caption::where('photo_id', $photoId)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');
                if($captions->count() !== count($captionIds)) {
                    return false;
                }

                $orderedCaptions = [];
                foreach($captionIds as $captionId) {
                    $caption = $captions->get($captionId);
                    if(!$caption) {
                        return false;
                    }
                    $orderedCaptions[] = $caption;
                }

                foreach($orderedCaptions as $index => $caption) {
                    $caption->sort = $index + 1;
                    $caption->save();
                }
                return true;
            });
            if(!$updated) {
                $respond(['error' => 'Состав подписей изменился. Обновите страницу и попробуйте снова.'], 409);
            }
            $respond(['updated' => true]);
        }

        if($action === 'set_position') {
            $caption = Caption::find($readId($_POST['caption_id'] ?? null));
            if(!$caption) {
                $respond(['error' => 'Подпись не найдена.'], 404);
            }
            if(!$isAdmin && (int) $caption->writer_id !== $userId) {
                $respond(['error' => 'Недостаточно прав для изменения подписи.'], 403);
            }
            $findCaptionPhoto((int) $caption->photo_id);

            $x = filter_var($_POST['x'] ?? null, FILTER_VALIDATE_INT);
            $y = filter_var($_POST['y'] ?? null, FILTER_VALIDATE_INT);
            if($x === false || $y === false || $x < 0 || $y < 0 || $x > 50000000 || $y > 50000000) {
                $respond(['error' => 'Некорректное положение подписи.'], 400);
            }

            $caption->position_x = $x;
            $caption->position_y = $y;
            $caption->save();
            $respond(['updated' => true]);
        }

        if($action === 'clear_position') {
            $caption = Caption::find($readId($_POST['caption_id'] ?? null));
            if(!$caption) {
                $respond(['error' => 'Подпись не найдена.'], 404);
            }
            if(!$isAdmin && (int) $caption->writer_id !== $userId) {
                $respond(['error' => 'Недостаточно прав для изменения подписи.'], 403);
            }
            $findCaptionPhoto((int) $caption->photo_id);

            $caption->position_x = null;
            $caption->position_y = null;
            $caption->save();
            $respond(['updated' => true]);
        }

        if($action === 'delete_caption') {
            $caption = Caption::find($readId($_POST['caption_id'] ?? null));
            if(!$caption) {
                $respond(['error' => 'Подпись не найдена.'], 404);
            }
            if(!$isAdmin && (int) $caption->writer_id !== $userId) {
                $respond(['error' => 'Недостаточно прав для удаления подписи.'], 403);
            }
            $findCaptionPhoto((int) $caption->photo_id);

            $caption->delete();
            $respond(['deleted' => true]);
        }

        $respond(['error' => 'Неизвестное действие.'], 400);
    }

    header('Allow: GET, POST');
    $respond(['error' => 'Метод не поддерживается.'], 405);
}

$respond(['error' => 'Некорректный запрос.'], 400);
