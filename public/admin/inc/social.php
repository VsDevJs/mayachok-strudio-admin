<?php
/**
 * Рассылка новостей в соцсети через Google Apps Script (вебхук).
 *
 * Что и куда отправлять, задаётся в форме новости:
 *  - сети: Telegram / ВКонтакте / Instagram (отдельная галочка у каждой);
 *  - у каждого фото и видео — свои галочки сетей;
 *  - режим текста: «анонс» (анонс + ссылка «Читать далее») или «полная новость».
 *
 * Каждая включённая сеть получает отдельный POST-запрос со своими медиа.
 * Ошибка рассылки никогда не мешает сохранению новости на сайте.
 * Все попытки пишутся в private/logs/social.log.
 */
declare(strict_types=1);

if (!defined('MAYACHOK_ADMIN')) {
    http_response_code(403);
    exit('Forbidden');
}

const SOCIAL_PLATFORMS = ['telegram', 'vk', 'instagram'];
const SOCIAL_TEASER_LENGTH = 220;

function social_platform_title(string $platform): string
{
    return match ($platform) {
        'telegram' => 'Telegram',
        'vk' => 'ВКонтакте',
        'instagram' => 'Instagram',
        default => $platform,
    };
}

/** Конфиг private/config/social.php; если файла нет — пустые заглушки. */
function social_config(): array
{
    static $config = null;
    if (is_array($config)) {
        return $config;
    }
    $config = [
        'gas_webhook_url' => '',
        'telegram_bot_token' => '',
        'telegram_channel' => '',
        'vk_token' => '',
        'vk_group_id' => '',
        'instagram_token' => '',
        'instagram_user_id' => '',
    ];
    if (is_file(SOCIAL_CONFIG_FILE)) {
        $loaded = include SOCIAL_CONFIG_FILE;
        if (is_array($loaded)) {
            $config = array_merge($config, $loaded);
        }
    }
    return $config;
}

/** Абсолютный URL файла сайта (соцсети скачивают файлы по ссылке). */
function site_absolute_url(string $path): string
{
    $path = trim($path);
    if (preg_match('~^https?://~i', $path)) {
        return $path;
    }
    $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '') {
        return DEFAULT_SITE_ORIGIN . '/' . ltrim($path, '/');
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $https ? 'https' : 'http';
    return $scheme . '://' . $host . site_base() . '/' . ltrim($path, '/');
}

/** Запись в private/logs/social.log (с ротацией при разрастании). */
function social_log(string $message): void
{
    $dir = dirname(SOCIAL_LOG_FILE);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        error_log('[mayachok-social] ' . $message);
        return;
    }
    $line = '[' . iso_now() . '] ' . str_replace(["\r", "\n"], ' ', $message) . PHP_EOL;
    @file_put_contents(SOCIAL_LOG_FILE, $line, FILE_APPEND | LOCK_EX);
    if (is_file(SOCIAL_LOG_FILE) && (int)@filesize(SOCIAL_LOG_FILE) > 2 * 1024 * 1024) {
        $tail = @file_get_contents(SOCIAL_LOG_FILE, false, null, -512 * 1024);
        if (is_string($tail)) {
            @file_put_contents(SOCIAL_LOG_FILE, $tail, LOCK_EX);
        }
    }
}

/**
 * POST JSON на вебхук. Возвращает [HTTP-код, тело ответа, текст ошибки].
 * @return array{0:int,1:string,2:string}
 */
function social_http_post_json(string $url, array $payload, int $timeout = 12): array
{
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return [0, '', 'не удалось собрать JSON запроса'];
    }

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 4,
        ]);
        $body = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($body === false) {
            return [$status, '', 'cURL: ' . ($error !== '' ? $error : 'запрос не выполнен')];
        }
        return [$status, (string)$body, ''];
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
            'content' => $json,
            'timeout' => $timeout,
            'ignore_errors' => true,
            'follow_location' => 1,
            'max_redirects' => 4,
        ],
    ]);
    $body = @file_get_contents($url, false, $context);
    $status = 0;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', (string)$http_response_header[0], $m)) {
        $status = (int)$m[1];
    }
    if ($body === false) {
        return [$status, '', 'HTTP-запрос не выполнен'];
    }
    return [$status, (string)$body, ''];
}

/* ------------------------------------------------------------------ */
/*  Текст: анонс или полная новость                                     */
/* ------------------------------------------------------------------ */

/**
 * Короткий анонс из обычного текста: не длиннее $limit символов,
 * обрезка по границе слова, в конце — многоточие.
 */
function social_teaser(string $plain, int $limit = SOCIAL_TEASER_LENGTH): string
{
    $plain = trim(preg_replace('/\s+/u', ' ', $plain) ?? $plain);
    if ($plain === '') {
        return '';
    }
    $chars = preg_split('//u', $plain, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($chars) || count($chars) <= $limit) {
        return $plain;
    }
    $cut = implode('', array_slice($chars, 0, $limit));
    $next = implode('', array_slice($chars, $limit, 1));
    if ($next !== '' && !preg_match('/\s/u', $next)) {
        // Не обрываем слово посередине: отступаем к предыдущему пробелу.
        $words = preg_split('/\s+/u', $cut) ?: [];
        if (count($words) > 1) {
            array_pop($words);
            $cut = implode(' ', $words);
        }
    }
    $cut = rtrim($cut, " \t\n\r\0\x0B,.;:!?—-");
    return $cut . '…';
}

/**
 * Что отправлять в соцсети.
 * @return array{mode:string,announce:bool,text:string,excerpt:string,source:string}
 */
function social_post_body(array $post): array
{
    $plain = html_to_text((string)($post['text'] ?? ''));
    $mode = (($post['social_mode'] ?? 'announce') === 'full') ? 'full' : 'announce';
    $manual = trim((string)($post['excerpt'] ?? ''));

    if ($mode === 'announce') {
        $auto = social_teaser($plain);
        $text = $manual !== '' ? $manual : $auto;
        $source = $manual !== '' ? 'manual' : 'auto';
    } else {
        $text = $plain;
        $source = 'full';
    }

    return [
        'mode' => $mode,
        'announce' => $mode === 'announce',
        'text' => $text,
        'excerpt' => $manual,
        'source' => $source,
    ];
}

/* ------------------------------------------------------------------ */
/*  Рассылка                                                            */
/* ------------------------------------------------------------------ */

/**
 * Рассылает новость по отмеченным сетям. Учитывает сохранённые отметки об отправке:
 * если для сети ничего не изменилось с прошлого раза, повторно не отправляет.
 *
 * @param array $previousSent Карта social_sent из поста: сеть => ['signature' => …, 'at' => …].
 * @return array{results: array<int, array{platform:string,ok:bool,skipped:bool,message:string}>, sent: array<string, array{signature:string,at:string}>}
 */
function social_dispatch(array $post, array $previousSent = []): array
{
    $config = social_config();
    $webhook = trim((string)($config['gas_webhook_url'] ?? ''));
    $postId = (string)($post['id'] ?? '');
    $title = (string)($post['title'] ?? '');
    $body = social_post_body($post);
    $postUrl = site_absolute_url('/#news/' . rawurlencode($postId));

    // Все медиа поста: у каждого своя карта соцсетей.
    $photos = [];
    $videos = [];
    foreach (($post['media'] ?? []) as $item) {
        if (!is_array($item) || empty($item['src'])) {
            continue;
        }
        $entry = [
            'url' => site_absolute_url((string)$item['src']),
            'caption' => (string)($item['caption'] ?? ''),
            'social' => normalize_network_map($item['social'] ?? [], true),
        ];
        if (($item['type'] ?? 'photo') === 'video') {
            $videos[] = $entry;
        } else {
            $photos[] = $entry;
        }
    }

    $postNetworks = normalize_network_map($post['social'] ?? [], false);
    $results = [];
    $sent = is_array($previousSent) ? $previousSent : [];

    foreach (SOCIAL_PLATFORMS as $platform) {
        if (empty($postNetworks[$platform])) {
            continue;
        }

        // Медиа, отмеченные для этой сети.
        $selectedPhotos = [];
        foreach ($photos as $photo) {
            if (!empty($photo['social'][$platform])) {
                $selectedPhotos[] = ['url' => $photo['url'], 'caption' => $photo['caption']];
            }
        }
        $selectedVideos = [];
        foreach ($videos as $video) {
            if (!empty($video['social'][$platform])) {
                $selectedVideos[] = ['url' => $video['url'], 'caption' => $video['caption']];
            }
        }

        // В каждом запросе включена только одна сеть; индексы медиа — в пределах выбранного.
        $photoRange = $selectedPhotos === [] ? [] : range(0, count($selectedPhotos) - 1);
        $videoRange = $selectedVideos === [] ? [] : range(0, count($selectedVideos) - 1);
        $platforms = [];
        foreach (SOCIAL_PLATFORMS as $name) {
            $isCurrent = $name === $platform;
            $platforms[$name] = [
                'enabled' => $isCurrent,
                'photos' => $isCurrent ? $photoRange : [],
                'videos' => $isCurrent ? $videoRange : [],
                'video' => $isCurrent && $selectedVideos !== [],
            ];
        }

        // Ключи интеграций из админки («Настройки» → «API-ключи соцсетей»). Передаём только
        // то, что нужно текущей сети; Apps Script использует их, если в Script Properties пусто.
        $credentials = [];
        if ($platform === 'telegram') {
            foreach (['telegram_bot_token' => 'TELEGRAM_BOT_TOKEN', 'telegram_channel' => 'TELEGRAM_CHANNEL'] as $key => $property) {
                $value = trim((string)($config[$key] ?? ''));
                if ($value !== '') {
                    $credentials[$property] = $value;
                }
            }
        } elseif ($platform === 'vk') {
            foreach (['vk_token' => 'VK_TOKEN', 'vk_group_id' => 'VK_GROUP_ID'] as $key => $property) {
                $value = trim((string)($config[$key] ?? ''));
                if ($value !== '') {
                    $credentials[$property] = $value;
                }
            }
        } elseif ($platform === 'instagram') {
            foreach (['instagram_token' => 'IG_TOKEN', 'instagram_user_id' => 'IG_USER_ID'] as $key => $property) {
                $value = trim((string)($config[$key] ?? ''));
                if ($value !== '') {
                    $credentials[$property] = $value;
                }
            }
        }

        $payload = [
            'action' => 'publish',
            'platform' => $platform,
            'title' => $title,
            'mode' => $body['mode'],
            'announce' => $body['announce'],
            'text' => $body['text'],
            'excerpt' => $body['excerpt'],
            'post_url' => $postUrl,
            'photos' => $selectedPhotos,
            'videos' => $selectedVideos,
            // Совместимость с первой версией скрипта: одно видео отдельным полем.
            'video' => $selectedVideos[0] ?? null,
            'platforms' => $platforms,
            // Токены сети (в журнал не пишутся; наружу, кроме вебхука, не уходят).
            'credentials' => $credentials === [] ? new stdClass() : $credentials,
        ];

        // Подпись содержимого: одинаковый текст/медиа повторно не отправляем.
        $signature = hash('sha256', (string)json_encode([
            'v' => 2,
            'platform' => $platform,
            'title' => $title,
            'mode' => $body['mode'],
            'text' => $body['text'],
            'post_url' => $postUrl,
            'photos' => $selectedPhotos,
            'videos' => $selectedVideos,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        if (($sent[$platform]['signature'] ?? '') === $signature) {
            $results[] = [
                'platform' => $platform,
                'ok' => true,
                'skipped' => true,
                'message' => 'уже опубликовано, с прошлой отправки ничего не изменилось',
            ];
            social_log('post=' . $postId . ' platform=' . $platform . ' skipped="unchanged"');
            continue;
        }

        if ($webhook === '' || str_contains($webhook, '/macros/s/.../')) {
            $message = 'не настроен gas_webhook_url в private/config/social.php';
            social_log('post=' . $postId . ' platform=' . $platform . ' skipped="' . $message . '"');
            $results[] = ['platform' => $platform, 'ok' => false, 'skipped' => false, 'message' => $message];
            continue;
        }

        [$status, $responseBody, $error] = social_http_post_json($webhook, $payload, 12);
        $ok = $error === '' && $status >= 200 && $status < 300;
        $snippet = trim(preg_replace('/\s+/', ' ', $responseBody) ?? '');
        $summary = $ok ? ('HTTP ' . $status) : ($error !== '' ? $error : ('HTTP ' . $status));

        social_log(
            'post=' . $postId . ' platform=' . $platform . ' '
            . ($ok ? 'ok' : 'fail') . ' ' . $summary
            . ' mode=' . $body['mode']
            . ' photos=' . count($selectedPhotos)
            . ' videos=' . count($selectedVideos)
            . ' text_len=' . strlen($body['text'])
            . ' response="' . limit_text($snippet, 300) . '"'
        );

        if ($ok) {
            $sent[$platform] = ['signature' => $signature, 'at' => iso_now()];
        }

        $results[] = [
            'platform' => $platform,
            'ok' => $ok,
            'skipped' => false,
            'message' => $ok ? $summary : ($summary . ($snippet !== '' ? ': ' . limit_text($snippet, 160) : '')),
        ];
    }

    return ['results' => $results, 'sent' => $sent];
}
