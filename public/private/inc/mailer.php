<?php
/**
 * «Маячок» — подписчики, письма и журнал рассылки (общая библиотека).
 *
 * Используется публичным API (api/subscribe.php) и админкой (inc/mailing.php, inc/blog.php).
 * Данные: private/data/subscribers.json, журнал: private/logs/mail.log.
 * Без БД и Composer; письма уходят через mail().
 */
declare(strict_types=1);

if (!defined('MAYACHOK_MAILER')) {
    define('MAYACHOK_MAILER', true);
}

/* ------------------------------------------------------------------ */
/*  Конфиг и пути                                                       */
/* ------------------------------------------------------------------ */

function mailer_private_dir(): string
{
    return dirname(__DIR__); // …/private
}

/** Настройки из private/config/social.php (с безопасными значениями по умолчанию). */
function mailer_config(): array
{
    static $config = null;
    if (is_array($config)) {
        return $config;
    }
    $config = [
        'site_url' => 'https://mayachok-studio.ru',
        'telegram_url' => 'https://t.me/+qqn97VnsTYo0ZDUy',
        'telegram_bot_url' => 'https://t.me/mayachok_studio_bot',
        'vk_url' => 'https://vk.ru/club243710594',
        'instagram_url' => 'https://www.instagram.com/mayachokkids_',
        'phone' => '+7 (910) 502-50-21',
        'email' => 'mayachok.kids@yandex.ru',
        'gas_webhook_url' => '',
        'telegram_bot_token' => '',
        'telegram_channel' => '',
        'vk_token' => '',
        'vk_group_id' => '',
        'instagram_token' => '',
        'instagram_user_id' => '',
        'mail_from' => '',
        'mail_from_name' => 'Маячок',
        'smtp_host' => '',
        'smtp_port' => '',
        'smtp_secure' => '',
        'smtp_user' => '',
        'smtp_password' => '',
    ];
    $file = mailer_private_dir() . '/config/social.php';
    if (is_file($file)) {
        $loaded = include $file;
        if (is_array($loaded)) {
            $config = array_merge($config, $loaded);
        }
    }
    return $config;
}

function mailer_site_url(): string
{
    $url = trim((string)(mailer_config()['site_url'] ?? ''));
    return rtrim($url !== '' ? $url : 'https://mayachok-studio.ru', '/');
}

function mailer_data_dir(): string
{
    return mailer_private_dir() . '/data';
}

function subscribers_file(): string
{
    return mailer_data_dir() . '/subscribers.json';
}

function mailer_log_file(): string
{
    return mailer_private_dir() . '/logs/mail.log';
}

/** Создаёт папку и закрывает её .htaccess (Apache). */
function mailer_ensure_guard(string $dir): void
{
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return;
    }
    $guard = $dir . '/.htaccess';
    if (!is_file($guard)) {
        @file_put_contents(
            $guard,
            "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n"
        );
    }
}

/** Атомарная запись JSON (через временный файл). */
function mailer_write_json(string $file, array $data): bool
{
    $dir = dirname($file);
    mailer_ensure_guard($dir);
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($json === false) {
        return false;
    }
    $tmp = $file . '.tmp-' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
        return false;
    }
    @chmod($tmp, 0640);
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

/* ------------------------------------------------------------------ */
/*  Подписчики                                                          */
/* ------------------------------------------------------------------ */

/** @return array<int, array{email:string,name:string,date:string}> */
function subscribers_load(): array
{
    $file = subscribers_file();
    if (!is_file($file)) {
        return [];
    }
    $data = json_decode((string)@file_get_contents($file), true);
    $list = [];
    foreach ((is_array($data['subscribers'] ?? null) ? $data['subscribers'] : []) as $item) {
        if (!is_array($item) || empty($item['email'])) {
            continue;
        }
        $list[] = [
            'email' => (string)$item['email'],
            'name' => (string)($item['name'] ?? ''),
            'date' => (string)($item['date'] ?? ''),
        ];
    }
    return $list;
}

/** @param array<int, array{email:string,name:string,date:string}> $list */
function subscribers_save(array $list): bool
{
    $clean = [];
    $seen = [];
    foreach ($list as $item) {
        $email = subscriber_normalize_email((string)($item['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || isset($seen[$email])) {
            continue;
        }
        $seen[$email] = true;
        $clean[] = [
            'email' => $email,
            'name' => trim((string)($item['name'] ?? '')),
            'date' => (string)($item['date'] ?? date('d.m.Y')),
        ];
    }
    return mailer_write_json(subscribers_file(), ['subscribers' => $clean]);
}

function subscriber_normalize_email(string $email): string
{
    return strtolower(trim($email));
}

/**
 * Добавляет подписчика. Проверяет дубликат email.
 * @return array{status:string,message:string,subscribers:int}
 */
function subscriber_add(string $email, string $name = ''): array
{
    $email = subscriber_normalize_email($email);
    $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
    $name = preg_replace('/^(.{1,80}).*$/us', '$1', $name) ?? $name;

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['status' => 'invalid', 'message' => 'Проверьте, пожалуйста, адрес электронной почты.', 'subscribers' => count(subscribers_load())];
    }

    $list = subscribers_load();
    foreach ($list as $item) {
        if ($item['email'] === $email) {
            return ['status' => 'exists', 'message' => 'Вы уже подписаны!', 'subscribers' => count($list)];
        }
    }

    $list[] = ['email' => $email, 'name' => $name, 'date' => date('d.m.Y')];
    if (!subscribers_save($list)) {
        return ['status' => 'error', 'message' => 'Не удалось сохранить подписку. Попробуйте ещё раз чуть позже.', 'subscribers' => count($list) - 1];
    }
    return ['status' => 'added', 'message' => 'Спасибо за подписку! 💛', 'subscribers' => count($list)];
}

/**
 * Удаляет подписчика по email.
 * @return array{status:string,message:string,subscribers:int}
 */
function subscriber_remove(string $email): array
{
    $email = subscriber_normalize_email($email);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['status' => 'invalid', 'message' => 'Не указан или некорректен адрес электронной почты.', 'subscribers' => count(subscribers_load())];
    }
    $list = subscribers_load();
    $found = false;
    foreach ($list as $index => $item) {
        if ($item['email'] === $email) {
            $found = true;
            array_splice($list, $index, 1);
            break;
        }
    }
    if (!$found) {
        return ['status' => 'not_found', 'message' => 'Этот адрес не найден среди подписчиков — возможно, вы уже отписались.', 'subscribers' => count($list)];
    }
    if (!subscribers_save($list)) {
        return ['status' => 'error', 'message' => 'Не удалось сохранить изменения. Попробуйте ещё раз чуть позже.', 'subscribers' => count($list) + 1];
    }
    return ['status' => 'unsubscribed', 'message' => 'Вы отписаны от рассылки. Больше писем не будет.', 'subscribers' => count($list)];
}

/* ------------------------------------------------------------------ */
/*  Журнал писем                                                        */
/* ------------------------------------------------------------------ */

/** Обрезает строку до $limit символов (локальная функция: модуль работает и без админки). */
function mailer_trim(string $text, int $limit): string
{
    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, $limit, 'UTF-8');
    }
    $cut = substr($text, 0, $limit);
    // Не обрываем многобайтовый символ посередине.
    return preg_replace('/[\x80-\xBF]+$/', '', $cut) ?? $cut;
}

function mailer_log(string $message): void
{
    $file = mailer_log_file();
    $dir = dirname($file);
    if (!is_dir($dir)) {
        mailer_ensure_guard($dir);
    }
    $line = '[' . date('c') . '] ' . str_replace(["\r", "\n"], ' ', $message) . PHP_EOL;
    @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    if (is_file($file) && (int)@filesize($file) > 2 * 1024 * 1024) {
        $tail = @file_get_contents($file, false, null, -512 * 1024);
        if (is_string($tail)) {
            @file_put_contents($file, $tail, LOCK_EX);
        }
    }
}

/* ------------------------------------------------------------------ */
/*  Письма                                                              */
/* ------------------------------------------------------------------ */

/** Email отправителя: mail_from → контактный email → запасной адрес. */
function mailer_from_email(): string
{
    $config = mailer_config();
    foreach (['mail_from', 'email'] as $key) {
        $email = trim((string)($config[$key] ?? ''));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $email;
        }
    }
    return 'no-reply@mayachok-studio.ru';
}

/** Имя отправителя (без переводов строк). */
function mailer_from_name(): string
{
    $name = trim(str_replace(["\r", "\n"], ' ', (string)(mailer_config()['mail_from_name'] ?? '')));
    return $name !== '' ? $name : 'Маячок';
}

/** Настройки SMTP из конфига; пустой host — отправка через mail() хостинга. */
function mailer_smtp_settings(): array
{
    $config = mailer_config();
    $secure = strtolower(trim((string)($config['smtp_secure'] ?? '')));
    if (!in_array($secure, ['tls', 'ssl'], true)) {
        $secure = '';
    }
    $port = (int)trim((string)($config['smtp_port'] ?? ''));
    if ($port <= 0 || $port > 65535) {
        $port = $secure === 'ssl' ? 465 : ($secure === 'tls' ? 587 : 25);
    }
    return [
        'host' => trim((string)($config['smtp_host'] ?? '')),
        'port' => $port,
        'secure' => $secure,
        'user' => trim((string)($config['smtp_user'] ?? '')),
        'password' => (string)($config['smtp_password'] ?? ''),
    ];
}

/** Включена ли отправка через SMTP (заполнен smtp_host). */
function mailer_smtp_enabled(): bool
{
    return mailer_smtp_settings()['host'] !== '';
}

/** Кодирует тему письма в UTF-8 (без обязательного mbstring). */
function mailer_encode_subject(string $subject): string
{
    if (function_exists('mb_encode_mimeheader')) {
        return mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n");
    }
    return '=?UTF-8?B?' . base64_encode($subject) . '?=';
}

/** Читает ответ SMTP-сервера (в том числе многострочный): [код, текст]. */
function mailer_smtp_read($fp): array
{
    $text = '';
    $code = 0;
    for ($i = 0; $i < 80; $i++) {
        $line = fgets($fp, 515);
        if ($line === false) {
            break;
        }
        $text .= $line;
        $code = (int)substr(ltrim($line), 0, 3);
        // «250-…» — продолжение ответа, «250 …» — последняя строка.
        if (strlen($line) < 4 || $line[3] !== '-') {
            break;
        }
    }
    return [$code, trim($text)];
}

/** Отправляет команду SMTP и проверяет код ответа. */
function mailer_smtp_cmd($fp, string $command, array $expect, string $log): void
{
    if ($command !== '') {
        fwrite($fp, $command . "\r\n");
    }
    [$code, $text] = mailer_smtp_read($fp);
    if ($code === 0 || !in_array($code, $expect, true)) {
        throw new RuntimeException($log . ': ' . ($text !== '' ? $text : 'сервер не ответил'));
    }
}

/** Полное письмо (заголовки + тело) для SMTP. */
function mailer_message(string $to, string $subject, string $html): string
{
    $from = mailer_from_email();
    $fromName = mailer_from_name();
    $host = preg_replace('/[^a-z0-9.\-]/i', '', (string)($_SERVER['SERVER_NAME'] ?? '')) ?: 'mayachok-studio.ru';
    $headers = [
        'Date: ' . date('r'),
        'From: =?UTF-8?B?' . base64_encode($fromName) . '?= <' . $from . '>',
        'To: <' . $to . '>',
        'Subject: ' . mailer_encode_subject($subject),
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $host . '>',
        'X-Mailer: Mayachok',
    ];
    return implode("\r\n", $headers) . "\r\n\r\n" . $html;
}

/**
 * Отправка через SMTP (AUTH LOGIN, при необходимости STARTTLS/SSL).
 * Возвращает true при успехе; причину ошибки пишет в $error.
 */
function mailer_smtp_send(string $to, string $subject, string $html, string &$error = ''): bool
{
    $smtp = mailer_smtp_settings();
    $error = '';
    if (!function_exists('stream_socket_client')) {
        $error = 'функция stream_socket_client недоступна на хостинге';
        return false;
    }
    $remote = ($smtp['secure'] === 'ssl' ? 'ssl://' : 'tcp://') . $smtp['host'] . ':' . $smtp['port'];
    $context = stream_context_create([
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => $smtp['host'],
            'SNI_enabled' => true,
        ],
    ]);
    $errno = 0;
    $errstr = '';
    $fp = @stream_socket_client($remote, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $context);
    if (!is_resource($fp)) {
        $error = 'не удалось подключиться к ' . $smtp['host'] . ':' . $smtp['port'] . ($errstr !== '' ? ' (' . $errstr . ')' : '');
        return false;
    }
    stream_set_timeout($fp, 15);

    $serverName = preg_replace('/[^a-z0-9.\-]/i', '', (string)($_SERVER['SERVER_NAME'] ?? '')) ?: 'localhost';
    try {
        mailer_smtp_cmd($fp, '', [220], 'приветствие сервера');
        mailer_smtp_cmd($fp, 'EHLO ' . $serverName, [250], 'EHLO');
        if ($smtp['secure'] === 'tls') {
            mailer_smtp_cmd($fp, 'STARTTLS', [220], 'STARTTLS');
            $crypto = STREAM_CRYPTO_METHOD_TLS_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
                $crypto |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            }
            if (!@stream_socket_enable_crypto($fp, true, $crypto)) {
                throw new RuntimeException('STARTTLS: не удалось включить шифрование (проверьте сертификат и порт)');
            }
            mailer_smtp_cmd($fp, 'EHLO ' . $serverName, [250], 'EHLO после STARTTLS');
        }
        if ($smtp['user'] !== '') {
            fwrite($fp, "AUTH LOGIN\r\n");
            [$code, $text] = mailer_smtp_read($fp);
            if ($code !== 334) {
                throw new RuntimeException('AUTH LOGIN: ' . ($text !== '' ? $text : 'сервер отклонил авторизацию'));
            }
            mailer_smtp_cmd($fp, base64_encode($smtp['user']), [334], 'AUTH логин');
            mailer_smtp_cmd($fp, base64_encode($smtp['password']), [235], 'AUTH пароль');
        }
        mailer_smtp_cmd($fp, 'MAIL FROM:<' . mailer_from_email() . '>', [250], 'MAIL FROM');
        mailer_smtp_cmd($fp, 'RCPT TO:<' . $to . '>', [250, 251], 'RCPT TO');
        mailer_smtp_cmd($fp, 'DATA', [354], 'DATA');
        $data = mailer_message($to, $subject, $html) . "\r\n";
        $data = preg_replace('/^\./m', '..', $data) ?? $data;
        fwrite($fp, $data . "\r\n.\r\n");
        [$code, $text] = mailer_smtp_read($fp);
        if ($code !== 250) {
            throw new RuntimeException('письмо не принято: ' . ($text !== '' ? $text : 'сервер не ответил'));
        }
        @fwrite($fp, "QUIT\r\n");
        @fclose($fp);
        return true;
    } catch (Throwable $e) {
        $error = $e->getMessage();
        @fclose($fp);
        return false;
    }
}

/**
 * Отправляет одно HTML-письмо: через SMTP, если он настроен в «Настройках»,
 * иначе через mail() хостинга. Результат пишется в журнал private/logs/mail.log.
 */
function mailer_send(string $to, string $subject, string $html, string $logContext = ''): bool
{
    $to = str_replace(["\r", "\n"], '', trim($to));
    $subject = str_replace(["\r", "\n"], ' ', $subject);
    $from = mailer_from_email();
    $context = $logContext !== '' ? ' ' . $logContext : '';

    if (mailer_smtp_enabled()) {
        $error = '';
        $ok = mailer_smtp_send($to, $subject, $html, $error);
        mailer_log(
            'to=' . $to . ' subject="' . str_replace('"', "'", $subject) . '" '
            . ($ok ? 'ok' : 'fail') . ' via=smtp'
            . ($ok ? '' : ' error="' . str_replace(['"', "\r", "\n"], ["'", ' ', ' '], mailer_trim($error, 300)) . '"')
            . $context
        );
        return $ok;
    }

    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
        'From: =?UTF-8?B?' . base64_encode(mailer_from_name()) . '?= <' . $from . '>',
        'Reply-To: ' . $from,
        'X-Mailer: Mayachok',
    ];
    $ok = @mail($to, mailer_encode_subject($subject), $html, implode("\r\n", $headers), '-f' . $from);
    mailer_log(
        'to=' . $to . ' subject="' . str_replace('"', "'", $subject) . '" '
        . ($ok ? 'ok' : 'fail') . ' via=mail' . $context
    );
    return (bool)$ok;
}

/** HTML-шаблон письма: шапка, контент, кнопка «Читать на сайте», подвал с отпиской. */
function mailer_template(string $title, string $innerHtml, string $readUrl, string $unsubscribeEmail, ?string $siteUrl = null): string
{
    $siteUrl = rtrim($siteUrl ?? mailer_site_url(), '/');
    $unsubUrl = $siteUrl . '/#unsubscribe?email=' . rawurlencode($unsubscribeEmail);
    $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $button = '';
    if ($readUrl !== '') {
        $button = '<p style="margin:26px 0 6px;text-align:center">'
            . '<a href="' . $e($readUrl) . '" style="display:inline-block;padding:13px 28px;border-radius:999px;background:#e2593f;color:#ffffff;font-weight:700;font-size:15px;text-decoration:none">Читать на сайте</a>'
            . '</p>'
            . '<p style="margin:0 0 8px;text-align:center;font-size:12px;line-height:1.6;color:#6c7c8c;word-break:break-all">'
            . 'Если кнопка не открывается, скопируйте ссылку: ' . $e($readUrl)
            . '</p>';
    }

    return '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $e($title) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#fbf5ea;font-family:Arial,Helvetica,sans-serif;color:#0f2b45">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fbf5ea;padding:24px 12px"><tr><td align="center">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#fffdf8;border:1px solid #eadfcb;border-radius:18px;overflow:hidden">'
        . '<tr><td style="padding:22px 28px 10px;text-align:center">'
        . '<div style="font-family:Arial,Helvetica,sans-serif;font-size:20px;font-weight:800;letter-spacing:.14em;color:#0f2b45">МАЯЧОК</div>'
        . '<div style="margin-top:4px;font-size:11px;letter-spacing:.18em;text-transform:uppercase;color:#6c7c8c">детская студия развития</div>'
        . '</td></tr>'
        . '<tr><td style="padding:10px 28px 24px">'
        . '<h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;color:#0f2b45">' . $e($title) . '</h1>'
        . '<div style="font-size:15px;line-height:1.7;color:#48596c">' . $innerHtml . '</div>'
        . $button
        . '</td></tr>'
        . '<tr><td style="padding:18px 28px 24px;border-top:1px solid #eadfcb;background:#fffaf3;font-size:12px;line-height:1.7;color:#6c7c8c">'
        . '<p style="margin:0 0 8px">Вы получили это письмо, потому что подписались на новости детской студии «Маячок».</p>'
        . '<p style="margin:0 0 10px"><a href="' . $e($unsubUrl) . '" style="color:#c8472f;text-decoration:underline">Отписаться от рассылки</a>'
        . ' &nbsp;·&nbsp; <a href="' . $e($siteUrl) . '" style="color:#48596c;text-decoration:underline">' . $e(preg_replace('~^https?://~i', '', $siteUrl) ?? $siteUrl) . '</a></p>'
        . '<p style="margin:0;word-break:break-all">Ссылка для отписки: ' . $e($unsubUrl) . '</p>'
        . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

/**
 * Рассылает письмо всем подписчикам (пауза 2 секунды между письмами).
 * @return array{total:int,sent:int,failed:int}
 */
function mailer_broadcast(string $subject, string $innerHtml, string $readUrl = ''): array
{
    $list = subscribers_load();
    $total = count($list);
    $sent = 0;
    $failed = 0;
    if ($total === 0) {
        return ['total' => 0, 'sent' => 0, 'failed' => 0];
    }
    if (function_exists('set_time_limit')) {
        @set_time_limit(0);
    }
    @ignore_user_abort(true);

    foreach ($list as $index => $subscriber) {
        $html = mailer_template($subject, $innerHtml, $readUrl, $subscriber['email']);
        if (mailer_send($subscriber['email'], $subject, $html, 'broadcast')) {
            $sent++;
        } else {
            $failed++;
        }
        if ($index < $total - 1) {
            sleep(2); // пауза между письмами, чтобы не попасть под лимиты почтового сервера
        }
    }
    return ['total' => $total, 'sent' => $sent, 'failed' => $failed];
}
