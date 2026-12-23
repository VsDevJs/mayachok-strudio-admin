<?php
/**
 * «Маячок» — ядро админки: пути, хранилище, нормализация данных, утилиты.
 * Без базы данных: контент сайта — JSON-файлы в /data, настройки — в /admin/data.
 */
declare(strict_types=1);

if (!defined('MAYACHOK_ADMIN')) {
    http_response_code(403);
    exit('Forbidden');
}

/* ------------------------------------------------------------------ */
/*  Пути                                                                */
/* ------------------------------------------------------------------ */

define('ADMIN_DIR', dirname(__DIR__));
define('SITE_ROOT', dirname(ADMIN_DIR));           // корень сайта (dist / public_html)
define('DATA_DIR', ADMIN_DIR . '/data');           // настройки и состояние админки
define('CONFIG_FILE', DATA_DIR . '/config.php');
define('STATE_FILE', DATA_DIR . '/state.json');
define('LOCK_FILE', DATA_DIR . '/content.lock');
define('ALBUMS_FILE', DATA_DIR . '/albums.json');  // заготовки альбомов (без фото)

define('SITE_DATA_DIR', SITE_ROOT . '/data');
define('CONTENT_FILE', SITE_DATA_DIR . '/content.json');
define('BLOG_FILE', SITE_DATA_DIR . '/blog.json');
define('CATEGORIES_FILE', SITE_DATA_DIR . '/categories.json'); // категории фильтров новостей
define('SHOP_FILE', SITE_DATA_DIR . '/shop.json');             // товары и категории магазина
define('BACKUP_DIR', SITE_DATA_DIR . '/backups');

define('GALLERY_DIR', SITE_ROOT . '/img/gallery');
define('BLOG_IMG_DIR', SITE_ROOT . '/img/blog');
define('BLOG_VIDEO_DIR', SITE_ROOT . '/video/blog');
define('REVIEW_IMG_DIR', SITE_ROOT . '/img/reviews');
define('VIDEO_DIR', SITE_ROOT . '/video');
define('POSTER_DIR', SITE_ROOT . '/img/video');
define('SHOP_IMG_DIR', SITE_ROOT . '/img/shop');
define('SHOP_VIDEO_DIR', SITE_ROOT . '/video/shop');

/** Приватная папка: сначала ищем рядом с корнем сайта (вне веб-доступа), затем внутри него. */
$mayachokPrivate = dirname(SITE_ROOT) . '/private';
if (!is_dir($mayachokPrivate)) {
    $mayachokPrivate = SITE_ROOT . '/private';
}
define('PRIVATE_DIR', $mayachokPrivate);
define('SOCIAL_CONFIG_FILE', PRIVATE_DIR . '/config/social.php');
define('SOCIAL_LOG_FILE', PRIVATE_DIR . '/logs/social.log');
define('DEFAULT_SITE_ORIGIN', 'https://mayachok-studio.ru');
define('MAILER_FILE', PRIVATE_DIR . '/inc/mailer.php');

define('MAX_PHOTO_BYTES', 25 * 1024 * 1024);
define('MAX_VIDEO_BYTES', 512 * 1024 * 1024);
/** Новости: каждый загружаемый файл и вся загрузка целиком — не больше 50 МБ. */
define('BLOG_UPLOAD_LIMIT_BYTES', 50 * 1024 * 1024);
define('AUTH_MAX_AGE', 12 * 3600);
define('AUTH_IDLE', 2 * 3600);
define('PENDING_2FA_TTL', 600);

date_default_timezone_set('Europe/Moscow');

if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('mayachok_admin');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');
    session_start();

    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
    }
}

/* ------------------------------------------------------------------ */
/*  Базовые помощники                                                   */
/* ------------------------------------------------------------------ */

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function post(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

function client_ip(): string
{
    return (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}

function iso_now(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/Moscow')))->format('c');
}

function human_filesize(int $bytes): string
{
    if ($bytes >= 1024 * 1024 * 1024) {
        return round($bytes / (1024 * 1024 * 1024), 1) . ' ГБ';
    }
    if ($bytes >= 1024 * 1024) {
        return round($bytes / (1024 * 1024), 1) . ' МБ';
    }
    if ($bytes >= 1024) {
        return round($bytes / 1024) . ' КБ';
    }
    return $bytes . ' Б';
}

function format_dt(?string $iso): string
{
    if (!$iso) {
        return '—';
    }
    try {
        $date = new DateTimeImmutable($iso);
        return $date->setTimezone(new DateTimeZone('Europe/Moscow'))->format('d.m.Y H:i');
    } catch (Throwable) {
        return $iso;
    }
}

/** Ограничение длины строки в символах (без обязательного mbstring). */
function limit_text(string $text, int $limit): string
{
    $limited = preg_replace('/^(.{1,' . $limit . '}).*$/us', '$1', $text);
    return $limited ?? $text;
}

/** Транслитерация для id новостей и видео. */
function slugify(string $text): string
{
    $map = [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e',
        'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
        'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
        'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch', 'ъ' => '',
        'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
    ];
    $mapUpper = [
        'А' => 'a', 'Б' => 'b', 'В' => 'v', 'Г' => 'g', 'Д' => 'd', 'Е' => 'e', 'Ё' => 'e',
        'Ж' => 'zh', 'З' => 'z', 'И' => 'i', 'Й' => 'y', 'К' => 'k', 'Л' => 'l', 'М' => 'm',
        'Н' => 'n', 'О' => 'o', 'П' => 'p', 'Р' => 'r', 'С' => 's', 'Т' => 't', 'У' => 'u',
        'Ф' => 'f', 'Х' => 'h', 'Ц' => 'c', 'Ч' => 'ch', 'Ш' => 'sh', 'Щ' => 'sch', 'Ъ' => '',
        'Ы' => 'y', 'Ь' => '', 'Э' => 'e', 'Ю' => 'yu', 'Я' => 'ya',
    ];
    $text = strtr($text, $map + $mapUpper);
    $text = strtolower($text);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    $text = trim($text, '-');
    $text = substr($text, 0, 60);
    return $text === '' ? 'item' : $text;
}

/** Уникальный id среди уже существующих. */
function unique_id(string $base, array $existing): string
{
    $base = $base !== '' ? $base : 'item';
    $candidate = substr($base, 0, 60);
    $tries = 0;
    while (isset($existing[$candidate]) && $tries < 20) {
        $tries++;
        $candidate = substr($base, 0, 52) . '-' . strtolower(bin2hex(random_bytes(3)));
    }
    return $candidate;
}

function is_safe_media_url(string $url): bool
{
    $url = trim($url);
    if ($url === '') {
        return false;
    }
    return (bool)preg_match('~^(https?://[^\s"\'<>]+|/(?!/)[A-Za-z0-9._/\-%]+)$~i', $url);
}

function normalize_date(mixed $value): string
{
    $raw = is_string($value) ? trim($value) : '';
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
    return ($date && $date->format('Y-m-d') === $raw) ? $raw : '';
}

/* ------------------------------------------------------------------ */
/*  HTML из визуального редактора: strip_tags + белый список тегов      */
/* ------------------------------------------------------------------ */

const HTML_ALLOWED_TAGS = '<p><br><strong><b><em><i><u><s><a><ul><ol><li><h2><h3><blockquote><span>';

/**
 * Очищает HTML новости: strip_tags() с белым списком тегов, затем удаляет
 * все атрибуты, кроме безопасных href у ссылок и классов выравнивания Quill.
 */
function sanitize_html(string $html): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }

    $clean = strip_tags($html, HTML_ALLOWED_TAGS);

    $clean = preg_replace_callback('/<([a-zA-Z0-9]+)(\s[^>]*)?\/?>/', static function (array $m): string {
        $tag = strtolower($m[1]);
        $attrs = $m[2] ?? '';
        $allowed = '';

        if ($tag === 'a' && preg_match('/href\s*=\s*("|\')(.*?)\1/is', $attrs, $hm)) {
            $href = html_entity_decode(trim($hm[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('~^(https?://|mailto:|tel:|/(?!/))~i', $href)) {
                $allowed .= ' href="' . htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    . '" rel="noopener noreferrer" target="_blank"';
            }
        }

        if (in_array($tag, ['p', 'h2', 'h3', 'li', 'span', 'blockquote'], true)
            && preg_match('/class\s*=\s*("|\')([^"\']*)\1/i', $attrs, $cm)) {
            $classes = [];
            foreach (preg_split('/\s+/', $cm[2]) ?: [] as $class) {
                if (preg_match('/^ql-align-(center|right|justify)$/', $class)) {
                    $classes[] = $class;
                }
            }
            if ($classes !== []) {
                $allowed .= ' class="' . implode(' ', $classes) . '"';
            }
        }

        return '<' . $tag . $allowed . ($tag === 'br' ? ' /' : '') . '>';
    }, $clean) ?? $clean;

    // Закрывающие теги не должны нести атрибуты.
    $clean = preg_replace('/<\/([a-zA-Z0-9]+)\s*>/', '</$1>', $clean) ?? $clean;
    // Убираем пустые абзацы, которые редактор оставляет после себя.
    $clean = preg_replace('~<p>(?:\s|&nbsp;|<br\s*/?>)*</p>~u', '', $clean) ?? $clean;
    $clean = preg_replace('~(<br\s*/?>\s*){3,}~u', '<br /><br />', $clean) ?? $clean;

    return trim($clean);
}

/** HTML → обычный текст для рассылки в соцсети. */
function html_to_text(string $html): string
{
    $text = preg_replace('~<(br|/p|/h2|/h3|/li|/blockquote)[^>]*>~i', "\n", $html) ?? $html;
    $text = preg_replace('~<li[^>]*>~i', '• ', $text) ?? $text;
    $text = strip_tags($text);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
    $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
    return trim($text);
}

/* ------------------------------------------------------------------ */
/*  Уведомления и CSRF                                                  */
/* ------------------------------------------------------------------ */

function flash_add(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flash_take(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($items) ? $items : [];
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    $sent = (string)($_POST['csrf'] ?? '');
    if ($sent === '' || empty($_SESSION['csrf']) || !hash_equals((string)$_SESSION['csrf'], $sent)) {
        http_response_code(400);
        exit('Сессия устарела. Вернитесь назад, обновите страницу и попробуйте ещё раз.');
    }
}

/* ------------------------------------------------------------------ */
/*  Пути и ссылки                                                       */
/* ------------------------------------------------------------------ */

function admin_base(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/admin/index.php'));
    $dir = rtrim(dirname($script), '/');
    if ($dir === '.' || $dir === '/') {
        $dir = '';
    }
    return $base = $dir;
}

/** Базовый путь сайта: '' для корня или '/subdir'. */
function site_base(): string
{
    $base = admin_base();
    if ($base === '') {
        return '';
    }
    $root = rtrim(str_replace('\\', '/', dirname($base)), '/');
    return $root === '/' ? '' : $root;
}

function site_url(string $path = ''): string
{
    return site_base() . '/' . ltrim($path, '/');
}

/** Публичный URL медиафайла: локальный путь дополняется адресом сайта. */
function media_url(string $src): string
{
    $src = trim($src);
    if ($src === '') {
        return '';
    }
    return preg_match('~^https?://~i', $src) ? $src : site_url(ltrim($src, '/'));
}

function admin_url(string $query = ''): string
{
    $url = admin_base() . '/index.php';
    return $query === '' ? $url : $url . '?' . $query;
}

function admin_asset(string $file): string
{
    $path = ADMIN_DIR . '/assets/' . $file;
    $version = is_file($path) ? (string)filemtime($path) : '1';
    return admin_base() . '/assets/' . $file . '?v=' . $version;
}

function redirect(string $query = ''): void
{
    header('Location: ' . admin_url($query));
    exit;
}

/** Куда вернуться после действия: только безопасный querystring. */
function action_return(): string
{
    $return = (string)($_POST['return'] ?? '');
    return preg_match('/^[A-Za-z0-9_=&%.\-]{0,200}$/', $return) ? $return : '';
}

/* ------------------------------------------------------------------ */
/*  JSON-хранилище                                                      */
/* ------------------------------------------------------------------ */

function json_read_file(string $file): ?array
{
    if (!is_file($file)) {
        return null;
    }
    $raw = file_get_contents($file);
    if ($raw === false || trim($raw) === '') {
        return null;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

function json_write_atomic(string $file, array $data): bool
{
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return false;
    }
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($json === false) {
        return false;
    }
    $json .= "\n";
    $tmp = $file . '.tmp-' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, $json, LOCK_EX) === false) {
        return false;
    }
    @chmod($tmp, 0644);
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

/** Резервная копия JSON-файла в data/backups (храним последние 20 на тип). */
function backup_json_file(string $file, string $prefix): void
{
    if (!is_file($file)) {
        return;
    }
    if (!is_dir(BACKUP_DIR) && !@mkdir(BACKUP_DIR, 0775, true) && !is_dir(BACKUP_DIR)) {
        return;
    }
    $name = $prefix . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(2)) . '.json';
    @copy($file, BACKUP_DIR . '/' . $name);
    $files = glob(BACKUP_DIR . '/' . $prefix . '-*.json') ?: [];
    sort($files);
    while (count($files) > 20) {
        @unlink(array_shift($files));
    }
}

/* ------------------------------------------------------------------ */
/*  Конфигурация и состояние админки                                    */
/* ------------------------------------------------------------------ */

function admin_config(): ?array
{
    static $config = false;
    if ($config !== false) {
        return $config;
    }
    if (!is_file(CONFIG_FILE)) {
        return $config = null;
    }
    $data = include CONFIG_FILE;
    if (!is_array($data) || empty($data['login']) || empty($data['password_hash']) || empty($data['totp_secret'])) {
        return $config = null;
    }
    return $config = $data;
}

function state_load(): array
{
    $state = json_read_file(STATE_FILE);
    return is_array($state) ? $state : [];
}

function state_save(array $state): void
{
    if (!json_write_atomic(STATE_FILE, $state)) {
        error_log('[mayachok-admin] Не удалось сохранить state.json');
    }
}

/* ------------------------------------------------------------------ */
/*  Нормализация данных                                                 */
/* ------------------------------------------------------------------ */

function normalize_gallery_photo(mixed $raw, string $albumTitle = ''): ?array
{
    if (!is_array($raw)) {
        return null;
    }
    $src = trim((string)($raw['src'] ?? ''));
    if (!is_safe_media_url($src)) {
        return null;
    }
    return [
        'src' => $src,
        'alt' => limit_text(trim((string)($raw['alt'] ?? '')), 300)
            ?: ('Фото из альбома «' . $albumTitle . '»'),
        'featured' => !empty($raw['featured']),
        'order' => (int)($raw['order'] ?? 0),
        'createdAt' => trim((string)($raw['createdAt'] ?? '')),
    ];
}

function normalize_album(mixed $raw): ?array
{
    if (!is_array($raw)) {
        return null;
    }
    $id = strtolower(trim((string)($raw['id'] ?? '')));
    if (!preg_match('/^[a-z0-9\-]{2,60}$/', $id)) {
        return null;
    }
    $title = trim((string)($raw['title'] ?? '')) ?: $id;
    $photos = [];
    foreach ((is_array($raw['photos'] ?? null) ? $raw['photos'] : []) as $photo) {
        $normalized = normalize_gallery_photo($photo, $title);
        if ($normalized !== null) {
            $photos[] = $normalized;
        }
    }
    // Привязка к кнопкам-фильтрам (id из categories.json → album_filters, без «Все»).
    // Теги альбома (tags) — отдельная сущность: темы внутри альбома, на фильтры не влияют.
    $filters = [];
    foreach ((is_array($raw['filters'] ?? null) ? $raw['filters'] : []) as $filterId) {
        $filterId = strtolower(trim((string)$filterId));
        if ($filterId === '' || $filterId === 'all' || in_array($filterId, $filters, true)) {
            continue;
        }
        if (preg_match('/^[a-z0-9][a-z0-9\-]{0,39}$/', $filterId)) {
            $filters[] = $filterId;
        }
    }
    return [
        'id' => $id,
        'title' => $title,
        'short' => (string)($raw['short'] ?? ''),
        'description' => (string)($raw['description'] ?? ''),
        'tags' => array_values(array_map('strval', is_array($raw['tags'] ?? null) ? $raw['tags'] : [])),
        'filters' => $filters,
        'photos' => $photos,
    ];
}

function normalize_video(mixed $raw): ?array
{
    if (!is_array($raw)) {
        return null;
    }
    $id = strtolower(trim((string)($raw['id'] ?? '')));
    $title = trim((string)($raw['title'] ?? ''));
    $src = trim((string)($raw['src'] ?? ''));
    if ($id === '' || $title === '' || !is_safe_media_url($src)) {
        return null;
    }
    $poster = trim((string)($raw['poster'] ?? ''));
    return [
        'id' => $id,
        'title' => $title,
        'description' => (string)($raw['description'] ?? ''),
        'src' => $src,
        'poster' => is_safe_media_url($poster) ? $poster : '/img/about/mayachok-room.jpg',
        'available' => !array_key_exists('available', $raw) || (bool)$raw['available'],
        'orientation' => ($raw['orientation'] ?? 'portrait') === 'landscape' ? 'landscape' : 'portrait',
        'featured' => !empty($raw['featured']),
        'order' => (int)($raw['order'] ?? 0),
        'createdAt' => trim((string)($raw['createdAt'] ?? '')),
    ];
}

function normalize_review(mixed $raw): ?array
{
    if (!is_array($raw)) {
        return null;
    }
    $id = trim((string)($raw['id'] ?? ''));
    $name = trim((string)($raw['name'] ?? ''));
    $text = trim((string)($raw['text'] ?? ''));
    if ($id === '' || $name === '' || $text === '') {
        return null;
    }
    $photos = [];
    foreach ((is_array($raw['photos'] ?? null) ? $raw['photos'] : []) as $photo) {
        if (is_string($photo)) {
            $photo = ['src' => $photo];
        }
        if (!is_array($photo)) {
            continue;
        }
        $src = trim((string)($photo['src'] ?? ''));
        if (!is_safe_media_url($src)) {
            continue;
        }
        $photos[] = [
            'src' => $src,
            'alt' => trim((string)($photo['alt'] ?? '')) ?: ('Фото к отзыву ' . $name),
        ];
    }
    $date = normalize_date($raw['date'] ?? '');
    return [
        'id' => $id,
        'source' => ($raw['source'] ?? 'yandex') === 'avito' ? 'avito' : 'yandex',
        'name' => $name,
        'date' => $date !== '' ? $date : date('Y-m-d'),
        'rating' => 5,
        'text' => $text,
        'photos' => $photos,
        'featured' => !empty($raw['featured']),
        'order' => (int)($raw['order'] ?? 0),
        'createdAt' => trim((string)($raw['createdAt'] ?? '')),
    ];
}

function normalize_source(mixed $raw): ?array
{
    if (!is_array($raw) || !in_array($raw['id'] ?? '', ['yandex', 'avito'], true)) {
        return null;
    }
    return [
        'id' => (string)$raw['id'],
        'label' => (string)($raw['label'] ?? $raw['id']),
        'writeLabel' => (string)($raw['writeLabel'] ?? ''),
        'writeUrl' => (string)($raw['writeUrl'] ?? ''),
        'emptyTitle' => (string)($raw['emptyTitle'] ?? ''),
        'emptyText' => (string)($raw['emptyText'] ?? ''),
    ];
}

/* ------------------------------------------------------------------ */
/*  Фильтры и категории (data/categories.json)                          */
/*                                                                      */
/*  Один реестр из трёх независимых списков:                            */
/*    album_filters   — кнопки-фильтры над списком альбомов;             */
/*    news_categories — кнопки-фильтры ленты новостей;                   */
/*    shop_categories — категории товаров магазина.                      */
/*  «Все» (id=all) есть только у альбомов и новостей и не редактируется. */
/* ------------------------------------------------------------------ */

const CATEGORY_ALL = ['id' => 'all', 'label' => 'Все'];
const NEWS_ALL_CATEGORY = CATEGORY_ALL;

/** Чистит список категорий: id — латиница/цифры/дефис, уникальные, без «all». */
function normalize_category_list(mixed $raw, string $fallbackLabel = ''): array
{
    $list = [];
    $seen = [];
    foreach ((is_array($raw) ? $raw : []) as $item) {
        if (!is_array($item)) {
            continue;
        }
        $id = strtolower(trim((string)($item['id'] ?? '')));
        $label = limit_text(trim((string)($item['label'] ?? '')), 60);
        if ($id === 'all' || $id === '' || $label === '' || isset($seen[$id])) {
            continue;
        }
        if (!preg_match('/^[a-z0-9][a-z0-9\-]{0,39}$/', $id)) {
            continue;
        }
        $seen[$id] = true;
        $list[] = ['id' => $id, 'label' => $label];
    }
    if ($list === [] && $fallbackLabel !== '') {
        $list[] = ['id' => 'other', 'label' => $fallbackLabel];
    }
    return $list;
}

/** Стартовый набор для нового файла категорий. */
function categories_registry_defaults(): array
{
    return [
        // Кнопки-фильтры альбомов (дальше управляются вручную: админка → «Фильтры»).
        'album_filters' => [
            ['id' => 'mama-i-malysh', 'label' => 'мама и малыш'],
            ['id' => 'mini-sad', 'label' => 'мини-сад'],
            ['id' => 'fortepiano', 'label' => 'фортепиано'],
        ],
        'news_categories' => [
            ['id' => 'important', 'label' => 'Важное'],
            ['id' => 'holidays', 'label' => 'Праздники'],
            ['id' => 'classes', 'label' => 'Занятия'],
        ],
        'shop_categories' => [
            ['id' => 'toys', 'label' => 'Игрушки'],
            ['id' => 'materials', 'label' => 'Материалы'],
            ['id' => 'crafts', 'label' => 'Поделки'],
        ],
    ];
}

/**
 * Реестр фильтров и категорий: читает data/categories.json.
 * Старые файлы поддерживаются: если ключа нет, берутся значения по умолчанию,
 * а категории магазина при отсутствии shop_categories читаются из data/shop.json.
 */
function categories_registry_load(): array
{
    $raw = json_read_file(CATEGORIES_FILE);
    $raw = is_array($raw) ? $raw : [];
    $defaults = categories_registry_defaults();

    $registry = ['album_filters' => [], 'news_categories' => [], 'shop_categories' => []];

    $registry['album_filters'] = array_key_exists('album_filters', $raw)
        ? normalize_category_list($raw['album_filters'])
        : $defaults['album_filters'];

    $registry['news_categories'] = array_key_exists('news_categories', $raw)
        ? normalize_category_list($raw['news_categories'])
        : $defaults['news_categories'];

    if (array_key_exists('shop_categories', $raw)) {
        $registry['shop_categories'] = normalize_category_list($raw['shop_categories']);
    } else {
        // Совместимость: раньше категории магазина хранились только в data/shop.json.
        $legacyShop = json_read_file(SHOP_FILE);
        $legacy = is_array($legacyShop['categories'] ?? null) ? $legacyShop['categories'] : [];
        $registry['shop_categories'] = $legacy !== []
            ? normalize_category_list($legacy)
            : $defaults['shop_categories'];
    }

    return $registry;
}

/** Сохраняет все три списка разом, чтобы правка одного не затирала остальные. */
function categories_registry_save(array $registry): void
{
    $clean = [
        'album_filters' => array_merge([CATEGORY_ALL], normalize_category_list($registry['album_filters'] ?? [])),
        'news_categories' => array_merge([CATEGORY_ALL], normalize_category_list($registry['news_categories'] ?? [])),
        'shop_categories' => normalize_category_list($registry['shop_categories'] ?? []),
    ];
    backup_json_file(CATEGORIES_FILE, 'categories');
    if (!json_write_atomic(CATEGORIES_FILE, $clean)) {
        throw new RuntimeException('Не удалось сохранить data/categories.json. Проверьте права на запись для папки data в корне сайта.');
    }
}

/**
 * Читает реестр, отдаёт обработчику и сохраняет результат под блокировкой.
 * Если обработчик вернёт не массив, изменения не записываются.
 */
function categories_registry_update(callable $mutator): void
{
    $lock = @fopen(DATA_DIR . '/categories.lock', 'c');
    if ($lock === false) {
        throw new RuntimeException('Не удалось открыть файл блокировки в admin/data. Проверьте права на запись.');
    }
    try {
        if (!flock($lock, LOCK_EX)) {
            throw new RuntimeException('Не удалось заблокировать файл категорий. Попробуйте ещё раз.');
        }
        $registry = categories_registry_load();
        $updated = $mutator($registry);
        if (is_array($updated)) {
            categories_registry_save($updated);
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/* --- Фильтры альбомов ------------------------------------------------- */

/** @return array<int, array{id:string,label:string}> Фильтры альбомов с «Все» в начале. */
function album_filters_load(): array
{
    return array_merge([CATEGORY_ALL], categories_registry_load()['album_filters']);
}

/**
 * @param array<int, array{id:string,label:string}> $list Фильтры без «Все»
 *        (если «Все» передать — он отбрасывается и добавляется сам).
 */
function album_filters_save(array $list): void
{
    categories_registry_update(static function (array $registry) use ($list): array {
        $registry['album_filters'] = $list;
        return $registry;
    });
}

/** Убирает фильтр из всех альбомов (data/content.json и admin/data/albums.json). */
function album_filters_purge(string $filterId): void
{
    $purge = static function (mixed $filters) use ($filterId): array {
        $filters = is_array($filters) ? $filters : [];
        return array_values(array_diff(array_map('strval', $filters), [$filterId]));
    };

    content_update(static function (array $content) use ($purge): array {
        foreach ($content['albums'] as &$album) {
            $album['filters'] = $purge($album['filters'] ?? []);
        }
        unset($album);
        return $content;
    });

    $skeleton = json_read_file(ALBUMS_FILE);
    if (is_array($skeleton['albums'] ?? null)) {
        foreach ($skeleton['albums'] as &$album) {
            $album['filters'] = $purge($album['filters'] ?? []);
        }
        unset($album);
        json_write_atomic(ALBUMS_FILE, ['albums' => $skeleton['albums']]);
    }
}

/* --- Категории новостей ----------------------------------------------- */

/** @return array<int, array{id:string,label:string}> Категории новостей с «Все» в начале. */
function news_categories_load(): array
{
    return array_merge([NEWS_ALL_CATEGORY], categories_registry_load()['news_categories']);
}

/** @param array<int, array{id:string,label:string}> $list Категории без «Все» (или с ним — он отбрасывается). */
function news_categories_save(array $list): void
{
    categories_registry_update(static function (array $registry) use ($list): array {
        $registry['news_categories'] = $list;
        return $registry;
    });
}

/** Убирает id категории из всех новостей (blog.json + content.json). */
function news_categories_purge(string $categoryId): void
{
    $posts = blog_posts_load();
    $changed = false;
    foreach ($posts as &$post) {
        $before = $post['categories'] ?? [];
        $after = array_values(array_diff($before, [$categoryId]));
        if ($after !== $before) {
            $post['categories'] = $after;
            $changed = true;
        }
    }
    unset($post);
    if ($changed) {
        blog_posts_save($posts);
    }
}

/* --- Категории магазина ----------------------------------------------- */

/** @return array<int, array{id:string,label:string}> Категории магазина (без «Все»). */
function shop_categories_load(): array
{
    return categories_registry_load()['shop_categories'];
}

/** @param array<int, array{id:string,label:string}> $list Категории магазина. */
function shop_categories_save(array $list): void
{
    categories_registry_update(static function (array $registry) use ($list): array {
        $registry['shop_categories'] = $list;
        return $registry;
    });
}

/* ------------------------------------------------------------------ */
/*  Магазин (data/shop.json): категории и товары                        */
/* ------------------------------------------------------------------ */

function normalize_shop_product(mixed $raw): ?array
{
    if (!is_array($raw)) {
        return null;
    }
    $id = strtolower(trim((string)($raw['id'] ?? '')));
    $title = limit_text(trim((string)($raw['title'] ?? '')), 160);
    if ($id === '' || !preg_match('/^[a-z0-9][a-z0-9\-]{0,59}$/', $id) || $title === '') {
        return null;
    }
    $photos = [];
    foreach ((is_array($raw['photos'] ?? null) ? $raw['photos'] : []) as $photo) {
        $src = is_array($photo) ? trim((string)($photo['src'] ?? '')) : trim((string)$photo);
        if (is_safe_media_url($src)) {
            $photos[] = $src;
        }
    }
    $video = trim((string)($raw['video'] ?? ''));
    $price = round((float)($raw['price'] ?? 0), 2);
    $oldPrice = round((float)($raw['old_price'] ?? 0), 2);
    return [
        'id' => $id,
        'title' => $title,
        'description' => sanitize_html((string)($raw['description'] ?? '')),
        'price' => $price,
        'old_price' => $oldPrice > $price ? $oldPrice : 0,
        'category' => trim((string)($raw['category'] ?? '')),
        'photos' => array_values(array_unique($photos)),
        'video' => is_safe_media_url($video) ? $video : '',
        'published' => array_key_exists('published', $raw) ? (bool)$raw['published'] : true,
        'createdAt' => trim((string)($raw['createdAt'] ?? '')) ?: iso_now(),
        'updatedAt' => trim((string)($raw['updatedAt'] ?? '')) ?: iso_now(),
    ];
}

/** @return array{categories:array<int,array{id:string,label:string}>,products:array<int,array<string,mixed>>} */
function shop_load(): array
{
    $raw = json_read_file(SHOP_FILE);
    $raw = is_array($raw) ? $raw : [];
    // Категории магазина — из общего реестра data/categories.json (shop_categories).
    $categories = shop_categories_load();
    $products = [];
    $seen = [];
    foreach ((is_array($raw['products'] ?? null) ? $raw['products'] : []) as $item) {
        $product = normalize_shop_product($item);
        if ($product === null || isset($seen[$product['id']])) {
            continue;
        }
        $seen[$product['id']] = true;
        $products[] = $product;
    }
    return ['categories' => $categories, 'products' => $products];
}

function shop_save(array $shop): void
{
    $categories = normalize_category_list($shop['categories'] ?? []);
    $products = [];
    foreach (($shop['products'] ?? []) as $item) {
        $product = normalize_shop_product($item);
        if ($product !== null) {
            $products[] = $product;
        }
    }

    // Категории — в общий реестр (не затрагивая фильтры альбомов и категории новостей).
    shop_categories_save($categories);

    // products — в data/shop.json; categories дублируются туда же для совместимости.
    $clean = ['categories' => $categories, 'products' => $products];
    backup_json_file(SHOP_FILE, 'shop');
    if (!json_write_atomic(SHOP_FILE, $clean)) {
        throw new RuntimeException('Не удалось сохранить data/shop.json. Проверьте права на запись для папки data в корне сайта.');
    }
}

/** Безопасное чтение конфига соцсетей для админки (все ключи, включая токены). */
function social_defaults(): array
{
    return [
        'site_url' => DEFAULT_SITE_ORIGIN,
        'telegram_url' => 'https://t.me/+qqn97VnsTYo0ZDUy',
        'telegram_bot_url' => 'https://t.me/mayachok_studio_bot',
        'vk_url' => 'https://vk.ru/club243710594',
        'instagram_url' => 'https://www.instagram.com/mayachokkids_',
        'phone' => '',
        'email' => '',
        'gas_webhook_url' => '',
        'vk_token' => '',
        'vk_group_id' => '',
        'instagram_token' => '',
        'telegram_channel' => '',
    ];
}

/** Соцсети, в которые умеет рассылать админка. */
function social_networks(): array
{
    return ['telegram', 'vk', 'instagram'];
}

/** Приводит карту «соцсеть → вкл/выкл» к полному виду; отсутствующие — по умолчанию. */
function normalize_network_map(mixed $raw, bool $default = false): array
{
    $raw = is_array($raw) ? $raw : [];
    $map = [];
    foreach (social_networks() as $network) {
        $map[$network] = array_key_exists($network, $raw) ? (bool)$raw[$network] : $default;
    }
    return $map;
}

/** Пост новости: единый формат для blog.json и content.json. */
function normalize_post(mixed $raw): ?array
{
    if (!is_array($raw)) {
        return null;
    }
    $id = strtolower(preg_replace('/[^a-zA-Z0-9\-]/', '', (string)($raw['id'] ?? '')) ?? '');
    $title = limit_text(trim((string)($raw['title'] ?? '')), 160);
    if ($id === '' || $title === '') {
        return null;
    }
    $date = normalize_date($raw['date'] ?? '');
    if ($date === '') {
        $date = date('Y-m-d');
    }

    $media = [];
    foreach ((is_array($raw['media'] ?? null) ? $raw['media'] : []) as $item) {
        if (!is_array($item)) {
            continue;
        }
        $src = trim((string)($item['src'] ?? ''));
        if (!is_safe_media_url($src)) {
            continue;
        }
        $entry = [
            'type' => (($item['type'] ?? 'photo') === 'video') ? 'video' : 'photo',
            'src' => $src,
            'caption' => limit_text(trim((string)($item['caption'] ?? '')), 400),
        ];
        $poster = trim((string)($item['poster'] ?? ''));
        if ($entry['type'] === 'video' && is_safe_media_url($poster)) {
            $entry['poster'] = $poster;
        }
        // Для старых записей без карты соцсетей считаем, что файл можно отправлять во все сети.
        $entry['social'] = normalize_network_map($item['social'] ?? [], true);
        $media[] = $entry;
    }

    $cover = trim((string)($raw['cover'] ?? ''));
    if (!is_safe_media_url($cover)) {
        $cover = '';
    }
    if ($cover === '') {
        foreach ($media as $item) {
            if ($item['type'] === 'photo') {
                $cover = $item['src'];
                break;
            }
        }
    }

    // Отметки о состоявшейся рассылке (подпись контента + время) — только в blog.json.
    $sent = [];
    foreach ((is_array($raw['social_sent'] ?? null) ? $raw['social_sent'] : []) as $network => $record) {
        if (!in_array($network, social_networks(), true) || !is_array($record)) {
            continue;
        }
        $signature = trim((string)($record['signature'] ?? ''));
        if ($signature === '') {
            continue;
        }
        $sent[$network] = [
            'signature' => $signature,
            'at' => trim((string)($record['at'] ?? '')),
        ];
    }

    return [
        'id' => $id,
        'title' => $title,
        'date' => $date,
        'text' => sanitize_html((string)($raw['text'] ?? '')),
        'excerpt' => limit_text(trim((string)($raw['excerpt'] ?? '')), 600),
        'social_mode' => (($raw['social_mode'] ?? 'announce') === 'full') ? 'full' : 'announce',
        'social' => normalize_network_map($raw['social'] ?? [], false),
        'social_sent' => $sent,
        'categories' => array_values(array_unique(array_filter(
            array_map(
                static fn (mixed $category): string => is_string($category) ? trim($category) : '',
                is_array($raw['categories'] ?? null) ? $raw['categories'] : []
            ),
            static fn (string $category): bool => $category !== '' && preg_match('/^[a-z0-9][a-z0-9\-]{0,39}$/', $category) === 1
        ))),
        'mail_sent_at' => trim((string)($raw['mail_sent_at'] ?? '')),
        'media' => $media,
        'cover' => $cover,
        'pinned' => !empty($raw['pinned']),
        'pinned_order' => max(0, (int)($raw['pinned_order'] ?? 0)),
        'published' => array_key_exists('published', $raw) ? (bool)$raw['published'] : true,
        'createdAt' => trim((string)($raw['createdAt'] ?? '')) ?: iso_now(),
        'updatedAt' => trim((string)($raw['updatedAt'] ?? '')) ?: iso_now(),
    ];
}

/** @return array<int, array<string, mixed>> */
function normalize_posts(mixed $raw): array
{
    $posts = [];
    $seen = [];
    foreach ((is_array($raw) ? $raw : []) as $item) {
        $post = normalize_post($item);
        if ($post === null || isset($seen[$post['id']])) {
            continue;
        }
        $seen[$post['id']] = true;
        $posts[] = $post;
    }
    return $posts;
}

/** Порядок новостей: закреплённые выше (pinned_order по возрастанию), затем по дате. */
function sort_posts(array $posts): array
{
    usort($posts, static function (array $a, array $b): int {
        $ap = !empty($a['pinned']) ? 1 : 0;
        $bp = !empty($b['pinned']) ? 1 : 0;
        if ($ap !== $bp) {
            return $bp <=> $ap;
        }
        if ($ap === 1) {
            $byOrder = ((int)($a['pinned_order'] ?? 0)) <=> ((int)($b['pinned_order'] ?? 0));
            if ($byOrder !== 0) {
                return $byOrder;
            }
        }
        return strcmp((string)($b['date'] ?? ''), (string)($a['date'] ?? ''))
            ?: strcmp((string)($b['createdAt'] ?? ''), (string)($a['createdAt'] ?? ''))
            ?: strcmp((string)($a['id'] ?? ''), (string)($b['id'] ?? ''));
    });
    return array_values($posts);
}

function content_normalize(mixed $data): array
{
    $data = is_array($data) ? $data : [];
    $result = [
        'version' => 1,
        'albums' => [],
        'videos' => [],
        'reviews' => [],
        'sources' => [],
        'posts' => [],
    ];
    foreach ((is_array($data['albums'] ?? null) ? $data['albums'] : []) as $album) {
        $normalized = normalize_album($album);
        if ($normalized !== null) {
            $result['albums'][] = $normalized;
        }
    }
    foreach ((is_array($data['videos'] ?? null) ? $data['videos'] : []) as $video) {
        $normalized = normalize_video($video);
        if ($normalized !== null) {
            $result['videos'][] = $normalized;
        }
    }
    foreach ((is_array($data['reviews'] ?? null) ? $data['reviews'] : []) as $review) {
        $normalized = normalize_review($review);
        if ($normalized !== null) {
            $result['reviews'][] = $normalized;
        }
    }
    foreach ((is_array($data['sources'] ?? null) ? $data['sources'] : []) as $source) {
        $normalized = normalize_source($source);
        if ($normalized !== null) {
            $result['sources'][] = $normalized;
        }
    }
    $result['posts'] = sort_posts(
        array_values(array_filter(normalize_posts($data['posts'] ?? []), static fn (array $p): bool => !empty($p['published'])))
    );
    return $result;
}

/* ------------------------------------------------------------------ */
/*  Контент сайта (data/content.json)                                   */
/* ------------------------------------------------------------------ */

/** Заготовки альбомов из admin/data/albums.json (метаданные без фотографий). */
function content_default(): array
{
    $content = ['version' => 1, 'albums' => [], 'videos' => [], 'reviews' => [], 'sources' => [], 'posts' => []];
    $raw = json_read_file(ALBUMS_FILE);
    if (is_array($raw)) {
        foreach ((is_array($raw['albums'] ?? null) ? $raw['albums'] : []) as $album) {
            $normalized = normalize_album($album);
            if ($normalized !== null) {
                $normalized['photos'] = [];
                $content['albums'][] = $normalized;
            }
        }
    }
    return $content;
}

/** Текущий контент сайта: data/content.json + недостающие альбомы-заготовки. */
function content_load(): array
{
    $skeleton = content_default();
    $saved = json_read_file(CONTENT_FILE);
    if (!is_array($saved)) {
        return $skeleton;
    }
    $content = content_normalize($saved);

    // Совместимость со старыми данными: если у альбома в content.json ещё нет поля filters,
    // привязываем его к одноимённому фильтру из реестра (если такой есть). Настройки альбома
    // в админке покажут эту привязку, а первое же сохранение закрепит её в файле.
    $legacyIds = [];
    foreach ((is_array($saved['albums'] ?? null) ? $saved['albums'] : []) as $rawAlbum) {
        if (is_array($rawAlbum) && !array_key_exists('filters', $rawAlbum)) {
            $legacyIds[(string)($rawAlbum['id'] ?? '')] = true;
        }
    }
    if ($legacyIds !== []) {
        $filterIds = array_column(categories_registry_load()['album_filters'], 'id');
        foreach ($content['albums'] as &$album) {
            if (isset($legacyIds[$album['id']]) && in_array($album['id'], $filterIds, true)) {
                $album['filters'] = [$album['id']];
            }
        }
        unset($album);
    }

    $ids = array_column($content['albums'], 'id');
    foreach ($skeleton['albums'] as $album) {
        if (!in_array($album['id'], $ids, true)) {
            $content['albums'][] = $album;
        }
    }
    return $content;
}

function content_save(array $content): void
{
    $content = content_normalize($content);
    $content['version'] = 1;
    $content['updatedAt'] = iso_now();
    backup_json_file(CONTENT_FILE, 'content');
    if (!json_write_atomic(CONTENT_FILE, $content)) {
        throw new RuntimeException(
            'Не удалось сохранить data/content.json. Проверьте права на запись для папки data в корне сайта (нужно 775).'
        );
    }
}

/**
 * Читает контент, отдаёт обработчику и сохраняет результат под блокировкой.
 * Если обработчик вернёт не массив, изменения не записываются.
 */
function content_update(callable $mutator): void
{
    $lock = @fopen(LOCK_FILE, 'c');
    if ($lock === false) {
        throw new RuntimeException('Не удалось открыть файл блокировки в admin/data. Проверьте права на запись.');
    }
    try {
        if (!flock($lock, LOCK_EX)) {
            throw new RuntimeException('Не удалось заблокировать файл данных. Попробуйте ещё раз.');
        }
        $content = content_load();
        $updated = $mutator($content);
        if (is_array($updated)) {
            content_save($updated);
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/* ------------------------------------------------------------------ */
/*  Новости (data/blog.json — все посты, включая черновики)             */
/* ------------------------------------------------------------------ */

/** @return array<int, array<string, mixed>> Все посты, включая черновики. */
function blog_posts_load(): array
{
    $raw = json_read_file(BLOG_FILE);
    if (is_array($raw) && array_key_exists('posts', $raw)) {
        return normalize_posts($raw['posts']);
    }
    // Если blog.json ещё не создан — берём опубликованные посты из content.json.
    return normalize_posts(content_load()['posts']);
}

/**
 * Сохраняет blog.json и зеркалит опубликованные посты в data/content.json.
 * @param array<int, array<string, mixed>> $posts
 */
function blog_posts_save(array $posts): void
{
    $posts = sort_posts(normalize_posts($posts));
    backup_json_file(BLOG_FILE, 'blog');
    $payload = ['version' => 1, 'updatedAt' => iso_now(), 'posts' => $posts];
    if (!json_write_atomic(BLOG_FILE, $payload)) {
        throw new RuntimeException(
            'Не удалось сохранить data/blog.json. Проверьте права на запись для папки data в корне сайта.'
        );
    }
    $published = array_values(array_filter($posts, static fn (array $post): bool => !empty($post['published'])));
    content_update(static function (array $content) use ($published): array {
        $content['posts'] = $published;
        return $content;
    });
}

/* ------------------------------------------------------------------ */
/*  Проверка прав записи                                                */
/* ------------------------------------------------------------------ */

function writable_issues(): array
{
    $issues = [];
    if (!is_writable(DATA_DIR)) {
        $issues[] = 'Папка admin/data недоступна для записи — настройки и данные не сохранятся.';
    }
    $dataParent = is_dir(SITE_DATA_DIR) ? SITE_DATA_DIR : SITE_ROOT;
    if (!is_writable($dataParent)) {
        $issues[] = 'Каталог data в корне сайта недоступен для записи — content.json и blog.json не обновятся.';
    }
    $dirs = [
        GALLERY_DIR => 'img/gallery',
        BLOG_IMG_DIR => 'img/blog',
        BLOG_VIDEO_DIR => 'video/blog',
        REVIEW_IMG_DIR => 'img/reviews',
        VIDEO_DIR => 'video',
        POSTER_DIR => 'img/video',
        SHOP_IMG_DIR => 'img/shop',
        SHOP_VIDEO_DIR => 'video/shop',
    ];
    foreach ($dirs as $dir => $label) {
        $ok = is_dir($dir) ? is_writable($dir) : is_writable(dirname($dir));
        if (!$ok) {
            $issues[] = 'Папка ' . $label . ' недоступна для записи — файлы не загрузятся.';
        }
    }
    $logDir = dirname(SOCIAL_LOG_FILE);
    $ok = is_dir($logDir) ? is_writable($logDir) : is_writable(PRIVATE_DIR);
    if (!$ok) {
        $issues[] = 'Папка private/logs недоступна для записи — журнал рассылки не сможет сохраниться.';
    }
    // «Настройки» сохраняют конфигурацию в private/config/social.php.
    $configDir = dirname(SOCIAL_CONFIG_FILE);
    $configWritable = is_file(SOCIAL_CONFIG_FILE)
        ? is_writable(SOCIAL_CONFIG_FILE)
        : (is_dir($configDir) ? is_writable($configDir) : is_writable(PRIVATE_DIR));
    if (!$configWritable) {
        $issues[] = 'private/config/social.php недоступен для записи — раздел «Настройки» не сможет сохранить изменения (нужны права 664 на файл и 775 на папку).';
    }
    $privateDataDir = PRIVATE_DIR . '/data';
    if (is_dir($privateDataDir) && !is_writable($privateDataDir)) {
        $issues[] = 'Папка private/data недоступна для записи — подписка на рассылку и резервные копии настроек не сохранятся.';
    }
    if (!is_file(CATEGORIES_FILE) && !is_writable(SITE_DATA_DIR)) {
        $issues[] = 'Не удастся создать data/categories.json — папка data в корне сайта недоступна для записи.';
    }
    if (!is_file(SHOP_FILE) && !is_writable(SITE_DATA_DIR)) {
        $issues[] = 'Не удастся создать data/shop.json — папка data в корне сайта недоступна для записи.';
    }
    return $issues;
}

/** Счётчики для вкладок админки. */
function admin_counts(): array
{
    $content = content_load();
    return [
        'photos' => array_sum(array_map(static fn (array $album): int => count($album['photos']), $content['albums'])),
        'videos' => count($content['videos']),
        'reviews' => count($content['reviews']),
        'posts' => count(blog_posts_load()),
        'products' => count(shop_load()['products']),
        'subscribers' => count(subscribers_load_admin()),
        'filters' => max(0, count(album_filters_load()) - 1),
    ];
}

/** Количество подписчиков для счётчика в админке (без подключения почтовой библиотеки). */
function subscribers_load_admin(): array
{
    $file = PRIVATE_DIR . '/data/subscribers.json';
    $data = json_read_file($file);
    $list = is_array($data['subscribers'] ?? null) ? $data['subscribers'] : [];
    return is_array($list) ? $list : [];
}
