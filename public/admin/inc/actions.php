<?php
/**
 * Фото, видео и отзывы: загрузка файлов и обновление data/content.json.
 *
 * Фото альбомов сохраняются в /img/gallery/{album_id}/ (папка конкретного альбома),
 * видео — в /video/ (постеры в /img/video/), фото отзывов — в /img/reviews/.
 * Новости и их медиа обслуживает inc/blog.php (/img/blog/{id}/ и /video/blog/{id}/).
 */
declare(strict_types=1);

if (!defined('MAYACHOK_ADMIN')) {
    http_response_code(403);
    exit('Forbidden');
}

/* ------------------------------------------------------------------ */
/*  Загрузка файлов                                                     */
/* ------------------------------------------------------------------ */

function upload_error_message(int $code): string
{
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'файл больше лимита сервера (upload_max_filesize = '
            . ini_get('upload_max_filesize') . ', post_max_size = ' . ini_get('post_max_size') . ')',
        UPLOAD_ERR_PARTIAL => 'файл загрузился не полностью, попробуйте ещё раз',
        UPLOAD_ERR_NO_FILE => 'файл не выбран',
        UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'сервер не смог сохранить файл',
        UPLOAD_ERR_EXTENSION => 'загрузка заблокирована расширением PHP',
        default => 'не удалось загрузить файл (код ' . $code . ')',
    };
}

/** Превращает $_FILES[field] (в том числе с name[]) в список отдельных файлов. */
function uploaded_files(string $field): array
{
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        return [];
    }
    $files = $_FILES[$field];
    if (!is_array($files['name'] ?? null)) {
        return (int)($files['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? [] : [$files];
    }
    $list = [];
    foreach ($files['name'] as $index => $name) {
        $list[] = [
            'name' => (string)$name,
            'type' => (string)($files['type'][$index] ?? ''),
            'tmp_name' => (string)($files['tmp_name'][$index] ?? ''),
            'error' => (int)($files['error'][$index] ?? UPLOAD_ERR_NO_FILE),
            'size' => (int)($files['size'][$index] ?? 0),
        ];
    }
    return $list;
}

/** Создаёт папку назначения; при невозможности — понятная ошибка. */
function ensure_dir(string $dir): void
{
    if (is_dir($dir)) {
        if (!is_writable($dir)) {
            throw new RuntimeException('Папка ' . str_replace(SITE_ROOT, '', $dir) . ' недоступна для записи. Выдайте ей права 775.');
        }
        return;
    }
    if (!@mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('Не удалось создать папку ' . str_replace(SITE_ROOT, '', $dir) . '. Проверьте права на запись в корне сайта.');
    }
}

function detect_image_extension(string $path): ?string
{
    $map = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/avif' => 'avif',
    ];
    $mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $mime = (string)finfo_file($finfo, $path);
            finfo_close($finfo);
        }
    }
    if (isset($map[$mime])) {
        return $map[$mime];
    }
    $info = @getimagesize($path);
    if (is_array($info)) {
        $mime = (string)($info['mime'] ?? '');
        return $map[$mime] ?? null;
    }
    return null;
}

function detect_video_extension(array $file, string $path): ?string
{
    $extension = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($extension, ['mp4', 'webm', 'm4v', 'mov'], true)) {
        return null;
    }
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $mime = (string)finfo_file($finfo, $path);
            finfo_close($finfo);
            if (str_starts_with($mime, 'text/') || str_starts_with($mime, 'image/')) {
                return null;
            }
        }
    }
    return $extension;
}

/** Свободное имя файла в папке (без расширения): base, base-2, base-3… */
function unique_file_basename(string $dir, string $base): string
{
    $base = $base !== '' ? $base : 'file';
    $candidate = $base;
    $counter = 2;
    while (glob($dir . '/' . $candidate . '.*') !== []) {
        $candidate = $base . '-' . $counter;
        $counter++;
        if ($counter > 200) {
            $candidate = $base . '-' . bin2hex(random_bytes(3));
            break;
        }
    }
    return $candidate;
}

/** Следующий свободный номер в папке галереи: 01, 02, 03… */
function next_gallery_number(string $dir): int
{
    $max = 0;
    foreach (glob($dir . '/*') ?: [] as $path) {
        if (preg_match('/^(\d+)\.(jpe?g|png|webp|gif|avif)$/i', basename($path), $m)) {
            $max = max($max, (int)$m[1]);
        }
    }
    return $max + 1;
}

/* ------------------------------------------------------------------ */
/*  Оптимизация изображений (GD)                                        */
/* ------------------------------------------------------------------ */

/** Пережимает изображение в JPEG: ширина не больше $maxWidth, качество $quality. */
function gd_convert_to_jpeg(string $source, string $target, int $maxWidth = 1200, int $quality = 85): bool
{
    if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
        return false;
    }
    $data = @file_get_contents($source);
    if ($data === false) {
        return false;
    }
    $image = @imagecreatefromstring($data);
    if ($image === false) {
        return false;
    }
    $width = imagesx($image);
    $height = imagesy($image);
    if ($width < 1 || $height < 1) {
        imagedestroy($image);
        return false;
    }
    $newWidth = min($width, $maxWidth);
    $newHeight = (int)max(1, round($height * ($newWidth / $width)));
    $canvas = imagecreatetruecolor($newWidth, $newHeight);
    // Прозрачность PNG/WebP заливаем белым — сохраняем в JPEG.
    $white = imagecolorallocate($canvas, 255, 255, 255);
    imagefilledrectangle($canvas, 0, 0, $newWidth, $newHeight, $white);
    imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
    $ok = imagejpeg($canvas, $target, $quality);
    imagedestroy($canvas);
    imagedestroy($image);
    return $ok && is_file($target) && (int)filesize($target) > 0;
}

/**
 * Сохраняет загруженное фото в $targetDir и возвращает публичный URL.
 * С GD фото пережимается в JPEG (до 1200px по ширине, качество 85);
 * без GD файл сохраняется как есть (с проверкой MIME).
 */
function store_photo(array $file, string $targetDir, string $publicPrefix, ?string $basename = null, ?int $maxBytes = null): string
{
    $limit = $maxBytes ?? MAX_PHOTO_BYTES;
    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException(upload_error_message($error));
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('загрузка не подтверждена сервером');
    }
    if ((int)filesize($tmp) > $limit) {
        throw new RuntimeException('фото больше ' . human_filesize($limit));
    }
    $extension = detect_image_extension($tmp);
    if ($extension === null) {
        throw new RuntimeException('поддерживаются только JPG, PNG, WebP, GIF и AVIF');
    }

    ensure_dir($targetDir);
    $name = unique_file_basename($targetDir, $basename !== null && $basename !== '' ? $basename : 'photo-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)));

    $jpegTarget = $targetDir . '/' . $name . '.jpg';
    if (gd_convert_to_jpeg($tmp, $jpegTarget, 1200, 85)) {
        @chmod($jpegTarget, 0644);
        return $publicPrefix . '/' . $name . '.jpg';
    }
    @unlink($jpegTarget);

    // GD недоступна: сохраняем оригинал с правильным расширением.
    $target = $targetDir . '/' . $name . '.' . ($extension === 'jpeg' ? 'jpg' : $extension);
    if (!@move_uploaded_file($tmp, $target)) {
        throw new RuntimeException('не удалось сохранить файл в ' . str_replace(SITE_ROOT, '', $targetDir));
    }
    @chmod($target, 0644);
    return $publicPrefix . '/' . $name . '.' . ($extension === 'jpeg' ? 'jpg' : $extension);
}

/* ------------------------------------------------------------------ */
/*  Видео (FFmpeg: 720p, H.264, CRF 28, AAC)                            */
/* ------------------------------------------------------------------ */

function ffmpeg_binary(): ?string
{
    static $binary = false;
    if ($binary !== false) {
        return $binary;
    }
    $binary = null;
    if (!function_exists('shell_exec')) {
        return $binary;
    }
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    if (in_array('shell_exec', $disabled, true)) {
        return $binary;
    }
    $output = @shell_exec('command -v ffmpeg 2>/dev/null');
    if (is_string($output) && trim($output) !== '') {
        $binary = trim($output);
    }
    return $binary;
}

/** Перекодирует видео в MP4: 720p, H.264, CRF 28, AAC (все пути — через escapeshellarg). */
function convert_video_ffmpeg(string $source, string $target): bool
{
    $ffmpeg = ffmpeg_binary();
    if ($ffmpeg === null) {
        return false;
    }
    // Вписываем в 1280x720 с сохранением пропорций (портретные станут 405x720).
    $scale = 'scale=1280:720:force_original_aspect_ratio=decrease:force_divisible_by=2';
    $command = escapeshellarg($ffmpeg)
        . ' -y -hide_banner -loglevel error -i ' . escapeshellarg($source)
        . ' -vf ' . escapeshellarg($scale)
        . ' -c:v libx264 -preset veryfast -crf 28 -pix_fmt yuv420p'
        . ' -c:a aac -b:a 128k -ac 2 -movflags +faststart '
        . escapeshellarg($target) . ' 2>&1';
    $output = @shell_exec($command);
    if (is_file($target) && (int)filesize($target) > 0) {
        return true;
    }
    error_log('[mayachok-admin] ffmpeg: ' . limit_text(trim((string)$output), 400)
        . (is_file($target) ? ' (пустой файл)' : ' (файл не создан)'));
    @unlink($target);
    return false;
}

/**
 * Сохраняет загруженное видео в $targetDir и возвращает публичный URL.
 * С FFmpeg ролик перекодируется в MP4 (720p, H.264, CRF 28, AAC);
 * без FFmpeg остаётся оригинал (MP4/WebM/M4V/MOV).
 */
function store_video(array $file, string $targetDir, string $publicPrefix, string $basename, ?int $maxBytes = null): string
{
    $limit = $maxBytes ?? MAX_VIDEO_BYTES;
    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException(upload_error_message($error));
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('загрузка не подтверждена сервером');
    }
    if ((int)filesize($tmp) > $limit) {
        throw new RuntimeException('видео больше ' . human_filesize($limit));
    }
    $extension = detect_video_extension($file, $tmp);
    if ($extension === null) {
        throw new RuntimeException('поддерживаются только MP4, WebM, M4V и MOV');
    }

    ensure_dir($targetDir);
    $name = unique_file_basename($targetDir, $basename !== '' ? $basename : 'video-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)));

    // Сначала кладём оригинал во временный файл, затем перекодируем.
    $sourcePath = $targetDir . '/.' . $name . '-source.' . $extension;
    if (!@move_uploaded_file($tmp, $sourcePath)) {
        throw new RuntimeException('не удалось сохранить видео в ' . str_replace(SITE_ROOT, '', $targetDir));
    }
    $mp4Target = $targetDir . '/' . $name . '.mp4';
    if (convert_video_ffmpeg($sourcePath, $mp4Target)) {
        @unlink($sourcePath);
        @chmod($mp4Target, 0644);
        return $publicPrefix . '/' . $name . '.mp4';
    }

    // FFmpeg недоступна или не смогла перекодировать: оставляем оригинал.
    $fallback = $targetDir . '/' . $name . '.' . $extension;
    if (!@rename($sourcePath, $fallback)) {
        @unlink($sourcePath);
        throw new RuntimeException('не удалось сохранить видео');
    }
    @chmod($fallback, 0644);
    return $publicPrefix . '/' . $name . '.' . $extension;
}

/** Проверяет ссылку, введённую вручную: локальный путь или http(s). */
function safe_input_url(string $url, bool $allowExternal = true): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    if (preg_match('~^/(?!/)[A-Za-z0-9._/\-%]+$~', $url)) {
        return $url;
    }
    if ($allowExternal && preg_match('~^https?://[^\s"\'<>]+$~i', $url)) {
        return $url;
    }
    throw new RuntimeException('ссылка «' . $url . '» выглядит некорректно — укажите путь вида /video/file.mp4 или адрес https://…');
}

/* ------------------------------------------------------------------ */
/*  Удаление медиафайлов (только если они больше нигде не используются) */
/* ------------------------------------------------------------------ */

/** Все медиа-URL, на которые ссылается контент (content.json + blog.json). */
function media_urls_in_use(): array
{
    $used = [];
    $content = content_load();
    foreach ($content['albums'] as $album) {
        foreach ($album['photos'] as $photo) {
            $used[$photo['src']] = true;
        }
    }
    foreach ($content['videos'] as $video) {
        $used[$video['src']] = true;
        $used[$video['poster']] = true;
    }
    foreach ($content['reviews'] as $review) {
        foreach ($review['photos'] as $photo) {
            $used[$photo['src']] = true;
        }
    }
    $posts = blog_posts_load();
    foreach ($posts as $post) {
        $used[$post['cover'] ?? ''] = true;
        foreach ($post['media'] as $item) {
            $used[$item['src']] = true;
            if (!empty($item['poster'])) {
                $used[$item['poster']] = true;
            }
        }
    }
    foreach (shop_load()['products'] as $product) {
        foreach ($product['photos'] as $photo) {
            $used[$photo] = true;
        }
        if ($product['video'] !== '') {
            $used[$product['video']] = true;
        }
    }
    unset($used['']);
    return $used;
}

/** Удаляет локальный медиафайл, только если он лежит в разрешённой папке сайта. */
function delete_media_file(string $url): void
{
    if ($url === '' || !str_starts_with($url, '/')) {
        return;
    }
    $allowedPrefixes = ['/img/gallery/', '/img/blog/', '/img/shop/', '/img/reviews/', '/img/video/', '/video/blog/', '/video/shop/', '/video/'];
    $allowed = false;
    foreach ($allowedPrefixes as $prefix) {
        if (str_starts_with($url, $prefix)) {
            $allowed = true;
            break;
        }
    }
    if (!$allowed) {
        return;
    }
    $base = realpath(SITE_ROOT);
    $path = realpath(SITE_ROOT . '/' . ltrim($url, '/'));
    if ($base === false || $path === false || !is_file($path)) {
        return;
    }
    if (!str_starts_with($path, $base . DIRECTORY_SEPARATOR)) {
        return;
    }
    @unlink($path);
}

function delete_media_if_unused(string|array $urls, array $extraUsed = []): void
{
    $used = media_urls_in_use() + $extraUsed;
    foreach (array_unique((array)$urls) as $url) {
        if (is_string($url) && $url !== '' && !isset($used[$url])) {
            delete_media_file($url);
        }
    }
}

/** Удаляет пустую папку (например, img/blog/{id} после удаления новости). */
function remove_dir_if_empty(string $dir): void
{
    $entries = @scandir($dir);
    if (is_array($entries) && count(array_diff($entries, ['.', '..'])) === 0) {
        @rmdir($dir);
    }
}

/* ------------------------------------------------------------------ */
/*  Альбомы: создание нового альбома                                    */
/* ------------------------------------------------------------------ */

/** Теги альбома (темы внутри альбома) из поля формы: через запятую или «;». */
function album_parse_tags(string $raw): array
{
    $tags = [];
    foreach (preg_split('/[,;]+/u', $raw) ?: [] as $tag) {
        $tag = limit_text(trim($tag), 40);
        if ($tag !== '' && !in_array($tag, $tags, true)) {
            $tags[] = $tag;
        }
        if (count($tags) >= 20) {
            break;
        }
    }
    return $tags;
}

/** Отмеченные в форме фильтры альбома: только существующие в реестре, без «Все». */
function album_posted_filters(): array
{
    $allowed = array_column(array_slice(album_filters_load(), 1), 'id');
    $posted = is_array($_POST['filters'] ?? null) ? array_map('strval', $_POST['filters']) : [];
    return array_values(array_intersect($allowed, $posted));
}

/** Пишет метаданные альбома в заготовку admin/data/albums.json (фото там не хранятся). */
function album_sync_skeleton(string $id, array $meta): void
{
    $skeleton = json_read_file(ALBUMS_FILE);
    $list = is_array($skeleton['albums'] ?? null) ? $skeleton['albums'] : [];
    $found = false;
    foreach ($list as &$album) {
        if (!is_array($album) || ($album['id'] ?? '') !== $id) {
            continue;
        }
        $album['title'] = $meta['title'];
        $album['short'] = $meta['short'];
        $album['description'] = $meta['description'];
        $album['tags'] = $meta['tags'];
        $album['filters'] = $meta['filters'];
        $found = true;
        break;
    }
    unset($album);
    if (!$found) {
        $list[] = [
            'id' => $id,
            'title' => $meta['title'],
            'short' => $meta['short'],
            'description' => $meta['description'],
            'tags' => $meta['tags'],
            'filters' => $meta['filters'],
            'photos' => [],
        ];
    }
    if (!json_write_atomic(ALBUMS_FILE, ['albums' => $list])) {
        throw new RuntimeException('Не удалось сохранить admin/data/albums.json — проверьте права на запись.');
    }
}

function action_album_create(): void
{
    $title = limit_text(post('title'), 160);
    if ($title === '') {
        throw new RuntimeException('Укажите название альбома.');
    }
    $id = strtolower(post('album_id'));
    if ($id === '') {
        $id = slugify($title);
    }
    if ($id === 'item' && post('album_id') === '') {
        throw new RuntimeException('Не удалось подобрать ID из названия — укажите ID альбома латиницей (например, tvorchestvo).');
    }
    if (!preg_match('/^[a-z0-9][a-z0-9\-]{1,59}$/', $id)) {
        throw new RuntimeException('ID альбома: латиница, цифры и дефис, от 2 до 60 символов (например, tvorchestvo).');
    }

    $existing = content_load();
    foreach ($existing['albums'] as $album) {
        if ($album['id'] === $id) {
            throw new RuntimeException('Альбом с ID «' . $id . '» уже существует — выберите другой ID или откройте его в списке.');
        }
    }

    $meta = [
        'title' => $title,
        'short' => limit_text(post('short'), 400),
        'description' => (string)($_POST['description'] ?? ''),
        'tags' => album_parse_tags(post('tags')),
        'filters' => album_posted_filters(),
    ];

    // 1. Заготовка альбома (метаданные) — в admin/data/albums.json.
    album_sync_skeleton($id, $meta);

    // 2. Альбом в общем контенте сайта (content.json).
    content_update(static function (array $content) use ($id, $meta): array {
        foreach ($content['albums'] as $album) {
            if ($album['id'] === $id) {
                return $content;
            }
        }
        $content['albums'][] = [
            'id' => $id,
            'title' => $meta['title'],
            'short' => $meta['short'],
            'description' => $meta['description'],
            'tags' => $meta['tags'],
            'filters' => $meta['filters'],
            'photos' => [],
        ];
        return $content;
    });

    // 3. Папка под фотографии: /img/gallery/{album_id}/.
    ensure_dir(GALLERY_DIR . '/' . $id);

    flash_add('ok', 'Альбом «' . $title . '» создан: папка /img/gallery/' . $id . '/, фильтры: '
        . (count($meta['filters']) > 0 ? count($meta['filters']) : 'не выбраны (виден в «Все»)') . '.');
    header('Location: ' . admin_url('tab=photos&album=' . rawurlencode($id)));
    exit;
}

function action_album_update(): void
{
    $albumId = post('album_id');
    $title = limit_text(post('title'), 160);
    if ($title === '') {
        throw new RuntimeException('Название альбома не может быть пустым.');
    }

    $content = content_load();
    $exists = false;
    foreach ($content['albums'] as $album) {
        if ($album['id'] === $albumId) {
            $exists = true;
            break;
        }
    }
    if (!$exists) {
        throw new RuntimeException('Альбом не найден — возможно, его уже удалили.');
    }

    $meta = [
        'title' => $title,
        'short' => limit_text(post('short'), 400),
        'description' => (string)($_POST['description'] ?? ''),
        'tags' => album_parse_tags(post('tags')),
        'filters' => album_posted_filters(),
    ];

    // Фото не трогаем: обновляем только название, описания, теги и привязку к фильтрам.
    content_update(static function (array $content) use ($albumId, $meta): array {
        foreach ($content['albums'] as &$album) {
            if ($album['id'] !== $albumId) {
                continue;
            }
            $album['title'] = $meta['title'];
            $album['short'] = $meta['short'];
            $album['description'] = $meta['description'];
            $album['tags'] = $meta['tags'];
            $album['filters'] = $meta['filters'];
            break;
        }
        unset($album);
        return $content;
    });

    album_sync_skeleton($albumId, $meta);

    flash_add('ok', 'Настройки альбома «' . $title . '» сохранены. Фильтры: '
        . (count($meta['filters']) > 0 ? count($meta['filters']) : 'не выбраны (виден в «Все»)') . '.');
    header('Location: ' . admin_url('tab=photos&album=' . rawurlencode($albumId)));
    exit;
}

/* ------------------------------------------------------------------ */
/*  Фото в альбомах                                                     */
/* ------------------------------------------------------------------ */

function action_photo_add(): void
{
    $albumId = post('album_id');
    $alt = limit_text(post('alt'), 300);
    $featured = post('featured') === '1';
    $order = (int)post('order', '0');
    $files = uploaded_files('photos');

    if ($files === []) {
        throw new RuntimeException('Выберите хотя бы один файл изображения.');
    }
    $content = content_load();
    $album = null;
    foreach ($content['albums'] as $item) {
        if ($item['id'] === $albumId) {
            $album = $item;
            break;
        }
    }
    if ($album === null) {
        throw new RuntimeException('Альбом не найден.');
    }

    $albumDir = GALLERY_DIR . '/' . $album['id'];
    $publicPrefix = '/img/gallery/' . $album['id'];
    ensure_dir($albumDir);

    $stored = [];
    $errors = [];
    foreach ($files as $file) {
        if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        try {
            // Файлы попадают в папку своего альбома: 01.jpg, 02.jpg, 03.jpg…
            $number = next_gallery_number($albumDir);
            $basename = sprintf('%02d', $number);
            $stored[] = store_photo($file, $albumDir, $publicPrefix, $basename);
        } catch (RuntimeException $e) {
            $errors[] = trim((string)($file['name'] ?? 'файл')) . ': ' . $e->getMessage();
        }
    }
    if ($stored === []) {
        throw new RuntimeException($errors !== [] ? implode('; ', $errors) : 'Не удалось загрузить фотографии.');
    }

    try {
        content_update(function (array $content) use ($albumId, $stored, $alt, $featured, $order): array {
            foreach ($content['albums'] as &$album) {
                if ($album['id'] !== $albumId) {
                    continue;
                }
                foreach ($stored as $url) {
                    $album['photos'][] = [
                        'src' => $url,
                        'alt' => $alt !== '' ? $alt : 'Фото из альбома «' . $album['title'] . '»',
                        'featured' => $featured,
                        'order' => $order,
                        'createdAt' => iso_now(),
                    ];
                }
                break;
            }
            unset($album);
            return $content;
        });
    } catch (Throwable $e) {
        foreach ($stored as $url) {
            delete_media_file($url);
        }
        throw $e;
    }

    foreach ($errors as $error) {
        flash_add('warning', 'Не всё загрузилось: ' . $error);
    }
    flash_add(
        'ok',
        'В альбом «' . $album['title'] . '» добавлено фото: ' . count($stored)
        . '. Файлы сохранены в /img/gallery/' . $album['id'] . '/. Признак «Закреплено»: ' . ($featured ? 'да' : 'нет') . '.'
    );
}

function action_photo_update(): void
{
    $albumId = post('album_id');
    $src = post('src');
    $alt = limit_text(post('alt'), 300);
    $featured = post('featured') === '1';
    $order = (int)post('order', '0');

    content_update(function (array $content) use ($albumId, $src, $alt, $featured, $order): array {
        foreach ($content['albums'] as &$album) {
            if ($album['id'] !== $albumId) {
                continue;
            }
            foreach ($album['photos'] as &$photo) {
                if ($photo['src'] !== $src) {
                    continue;
                }
                $photo['alt'] = $alt !== '' ? $alt : 'Фото из альбома «' . $album['title'] . '»';
                $photo['featured'] = $featured;
                $photo['order'] = $order;
                break;
            }
            unset($photo);
            break;
        }
        unset($album);
        return $content;
    });
    flash_add('ok', 'Фото обновлено.');
}

function action_photo_delete(): void
{
    $albumId = post('album_id');
    $src = post('src');

    content_update(function (array $content) use ($albumId, $src): array {
        foreach ($content['albums'] as &$album) {
            if ($album['id'] !== $albumId) {
                continue;
            }
            foreach ($album['photos'] as $index => $photo) {
                if ($photo['src'] === $src) {
                    array_splice($album['photos'], $index, 1);
                    break;
                }
            }
            break;
        }
        unset($album);
        return $content;
    });
    delete_media_if_unused([$src]);
    flash_add('ok', 'Фото удалено из альбома.');
}

/* ------------------------------------------------------------------ */
/*  Видео                                                               */
/* ------------------------------------------------------------------ */

function action_video_add(): void
{
    $title = limit_text(post('title'), 140);
    $description = (string)($_POST['description'] ?? '');
    $orientation = post('orientation') === 'landscape' ? 'landscape' : 'portrait';
    $featured = post('featured') === '1';
    $available = post('available') === '1';
    $order = (int)post('order', '0');
    if ($title === '') {
        throw new RuntimeException('Укажите название видео.');
    }

    $slug = substr(slugify($title), 0, 48);
    $src = '';
    $poster = '/img/about/mayachok-room.jpg';
    $uploadedNow = [];
    try {
        $videoFiles = uploaded_files('video_file');
        if ($videoFiles !== []) {
            // Видео — в /video/ (рядом с остальными роликами сайта).
            $src = store_video($videoFiles[0], VIDEO_DIR, '/video', 'video-' . $slug);
            $uploadedNow[] = $src;
        } else {
            $src = safe_input_url(post('src_url'));
        }
        if ($src === '') {
            throw new RuntimeException('Загрузите видеофайл или укажите ссылку на готовый ролик.');
        }

        $posterFiles = uploaded_files('poster_file');
        if ($posterFiles !== []) {
            // Постеры — в /img/video/.
            $poster = store_photo($posterFiles[0], POSTER_DIR, '/img/video', 'video-' . $slug . '-poster');
            $uploadedNow[] = $poster;
        } else {
            $manualPoster = safe_input_url(post('poster_url'));
            if ($manualPoster !== '') {
                $poster = $manualPoster;
            }
        }

        content_update(function (array $content) use ($title, $description, $src, $poster, $orientation, $featured, $available, $order): array {
            $existing = [];
            foreach ($content['videos'] as $video) {
                $existing[$video['id']] = true;
            }
            $id = unique_id(slugify($title) ?: 'video', $existing);
            $content['videos'][] = [
                'id' => $id,
                'title' => $title,
                'description' => $description,
                'src' => $src,
                'poster' => $poster,
                'available' => $available,
                'orientation' => $orientation,
                'featured' => $featured,
                'order' => $order,
                'createdAt' => iso_now(),
            ];
            return $content;
        });
    } catch (Throwable $e) {
        foreach ($uploadedNow as $url) {
            delete_media_file($url);
        }
        throw $e;
    }

    flash_add('ok', 'Видео «' . $title . '» добавлено.');
}

function action_video_update(): void
{
    $id = post('id');
    $title = limit_text(post('title'), 140);
    if ($title === '') {
        throw new RuntimeException('Название видео не может быть пустым.');
    }
    $description = (string)($_POST['description'] ?? '');
    $orientation = post('orientation') === 'landscape' ? 'landscape' : 'portrait';
    $featured = post('featured') === '1';
    $available = post('available') === '1';
    $order = (int)post('order', '0');

    $content = content_load();
    $current = null;
    foreach ($content['videos'] as $video) {
        if ($video['id'] === $id) {
            $current = $video;
            break;
        }
    }
    if ($current === null) {
        throw new RuntimeException('Видео не найдено — возможно, его уже удалили.');
    }

    $slug = substr(slugify($title), 0, 48);
    $src = $current['src'];
    $poster = $current['poster'];
    $replaced = [];
    $uploadedNow = [];
    try {
        $videoFiles = uploaded_files('video_file');
        if ($videoFiles !== []) {
            $src = store_video($videoFiles[0], VIDEO_DIR, '/video', 'video-' . $slug);
            $uploadedNow[] = $src;
            $replaced[] = $current['src'];
        } else {
            $manual = post('src_url');
            if ($manual !== '' && $manual !== $current['src']) {
                $src = safe_input_url($manual);
                $replaced[] = $current['src'];
            }
        }

        $posterFiles = uploaded_files('poster_file');
        if ($posterFiles !== []) {
            $poster = store_photo($posterFiles[0], POSTER_DIR, '/img/video', 'video-' . $slug . '-poster');
            $uploadedNow[] = $poster;
            $replaced[] = $current['poster'];
        } else {
            $manual = post('poster_url');
            if ($manual !== '' && $manual !== $current['poster']) {
                $poster = safe_input_url($manual);
                $replaced[] = $current['poster'];
            }
        }

        content_update(function (array $content) use ($id, $title, $description, $src, $poster, $orientation, $featured, $available, $order): array {
            foreach ($content['videos'] as &$video) {
                if ($video['id'] !== $id) {
                    continue;
                }
                $video['title'] = $title;
                $video['description'] = $description;
                $video['src'] = $src;
                $video['poster'] = $poster;
                $video['orientation'] = $orientation;
                $video['featured'] = $featured;
                $video['available'] = $available;
                $video['order'] = $order;
                break;
            }
            unset($video);
            return $content;
        });
    } catch (Throwable $e) {
        foreach ($uploadedNow as $url) {
            delete_media_file($url);
        }
        throw $e;
    }
    delete_media_if_unused($replaced);
    flash_add('ok', 'Видео обновлено.');
}

function action_video_delete(): void
{
    $id = post('id');
    $removed = [];
    content_update(function (array $content) use ($id, &$removed): array {
        foreach ($content['videos'] as $index => $video) {
            if ($video['id'] !== $id) {
                continue;
            }
            $removed = [$video['src'], $video['poster']];
            array_splice($content['videos'], $index, 1);
            break;
        }
        return $content;
    });
    delete_media_if_unused($removed);
    flash_add('ok', $removed === [] ? 'Видео не найдено.' : 'Видео удалено.');
}

/* ------------------------------------------------------------------ */
/*  Отзывы                                                              */
/* ------------------------------------------------------------------ */

function store_review_photos(array $files, string $reviewName, int $alreadyCount, array &$errors): array
{
    $urls = [];
    foreach ($files as $file) {
        if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        try {
            // Фото отзывов — в /img/reviews/ (отдельная папка, не uploads).
            $urls[] = store_photo($file, REVIEW_IMG_DIR, '/img/reviews', null);
        } catch (RuntimeException $e) {
            $errors[] = trim((string)($file['name'] ?? 'файл')) . ': ' . $e->getMessage();
        }
    }
    $photos = [];
    foreach ($urls as $offset => $url) {
        $photos[] = [
            'src' => $url,
            'alt' => 'Фото к отзыву ' . $reviewName . ' №' . ($alreadyCount + $offset + 1),
        ];
    }
    return $photos;
}

function action_review_add(): void
{
    $name = limit_text(post('name'), 120);
    $text = trim((string)($_POST['text'] ?? ''));
    $source = post('source') === 'avito' ? 'avito' : 'yandex';
    $dateRaw = post('date');
    $date = normalize_date($dateRaw) !== '' ? $dateRaw : date('Y-m-d');
    $featured = post('featured') === '1';
    $order = (int)post('order', '0');

    if ($name === '' || $text === '') {
        throw new RuntimeException('Заполните имя автора и текст отзыва.');
    }

    $errors = [];
    $photos = store_review_photos(uploaded_files('photos'), $name, 0, $errors);

    try {
        content_update(function (array $content) use ($name, $text, $source, $date, $featured, $order, $photos): array {
            $existing = [];
            foreach ($content['reviews'] as $review) {
                $existing[$review['id']] = true;
            }
            $id = unique_id(($source === 'avito' ? 'avito' : 'yandex') . '-' . (slugify($name) ?: 'guest') . '-' . $date, $existing);
            $content['reviews'][] = [
                'id' => $id,
                'source' => $source,
                'name' => $name,
                'date' => $date,
                'rating' => 5,
                'text' => $text,
                'photos' => $photos,
                'featured' => $featured,
                'order' => $order,
                'createdAt' => iso_now(),
            ];
            return $content;
        });
    } catch (Throwable $e) {
        foreach ($photos as $photo) {
            delete_media_file($photo['src']);
        }
        throw $e;
    }

    if ($errors !== []) {
        flash_add('warning', 'Отзыв сохранён, но не все фото загрузились: ' . implode('; ', $errors));
    }
    flash_add('ok', 'Отзыв добавлен. Оценка — 5 из 5.');
}

function action_review_update(): void
{
    $id = post('id');
    $name = limit_text(post('name'), 120);
    $text = trim((string)($_POST['text'] ?? ''));
    $source = post('source') === 'avito' ? 'avito' : 'yandex';
    $dateRaw = post('date');
    $date = normalize_date($dateRaw) !== '' ? $dateRaw : date('Y-m-d');
    $featured = post('featured') === '1';
    $order = (int)post('order', '0');

    if ($name === '' || $text === '') {
        throw new RuntimeException('Имя автора и текст отзыва не могут быть пустыми.');
    }

    $content = content_load();
    $current = null;
    foreach ($content['reviews'] as $review) {
        if ($review['id'] === $id) {
            $current = $review;
            break;
        }
    }
    if ($current === null) {
        throw new RuntimeException('Отзыв не найден — возможно, его уже удалили.');
    }

    $errors = [];
    $newPhotos = store_review_photos(uploaded_files('photos'), $name, count($current['photos']), $errors);

    try {
        content_update(function (array $content) use ($id, $name, $text, $source, $date, $featured, $order, $newPhotos): array {
            foreach ($content['reviews'] as &$review) {
                if ($review['id'] !== $id) {
                    continue;
                }
                $review['name'] = $name;
                $review['text'] = $text;
                $review['source'] = $source;
                $review['date'] = $date;
                $review['rating'] = 5;
                $review['featured'] = $featured;
                $review['order'] = $order;
                $review['photos'] = array_merge($review['photos'], $newPhotos);
                break;
            }
            unset($review);
            return $content;
        });
    } catch (Throwable $e) {
        foreach ($newPhotos as $photo) {
            delete_media_file($photo['src']);
        }
        throw $e;
    }

    if ($errors !== []) {
        flash_add('warning', 'Отзыв сохранён, но не все фото загрузились: ' . implode('; ', $errors));
    }
    flash_add('ok', 'Отзыв обновлён.');
}

function action_review_photo_delete(): void
{
    $id = post('id');
    $src = post('src');
    content_update(function (array $content) use ($id, $src): array {
        foreach ($content['reviews'] as &$review) {
            if ($review['id'] !== $id) {
                continue;
            }
            foreach ($review['photos'] as $index => $photo) {
                if ($photo['src'] === $src) {
                    array_splice($review['photos'], $index, 1);
                    break;
                }
            }
            break;
        }
        unset($review);
        return $content;
    });
    delete_media_if_unused([$src]);
    flash_add('ok', 'Фото отзыва удалено.');
}

function action_review_delete(): void
{
    $id = post('id');
    $removed = [];
    content_update(function (array $content) use ($id, &$removed): array {
        foreach ($content['reviews'] as $index => $review) {
            if ($review['id'] !== $id) {
                continue;
            }
            foreach ($review['photos'] as $photo) {
                $removed[] = $photo['src'];
            }
            array_splice($content['reviews'], $index, 1);
            break;
        }
        return $content;
    });
    delete_media_if_unused($removed);
    flash_add('ok', $removed === [] ? 'Отзыв не найден.' : 'Отзыв удалён.');
}

/* ------------------------------------------------------------------ */
/*  Диспетчер (фото, видео, отзывы; новости — в inc/blog.php)           */
/* ------------------------------------------------------------------ */

function admin_handle_action(string $action): void
{
    $allowed = [
        'album_create', 'album_update',
        'photo_add', 'photo_update', 'photo_delete',
        'video_add', 'video_update', 'video_delete',
        'review_add', 'review_update', 'review_photo_delete', 'review_delete',
    ];
    if (!in_array($action, $allowed, true)) {
        redirect(action_return());
    }

    try {
        match ($action) {
            'album_create' => action_album_create(),
            'album_update' => action_album_update(),
            'photo_add' => action_photo_add(),
            'photo_update' => action_photo_update(),
            'photo_delete' => action_photo_delete(),
            'video_add' => action_video_add(),
            'video_update' => action_video_update(),
            'video_delete' => action_video_delete(),
            'review_add' => action_review_add(),
            'review_update' => action_review_update(),
            'review_photo_delete' => action_review_photo_delete(),
            'review_delete' => action_review_delete(),
        };
    } catch (Throwable $e) {
        flash_add('error', $e->getMessage());
    }

    redirect(action_return());
}
