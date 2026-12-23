<?php
/**
 * Email-рассылка: подписчики, письма, журнал.
 * Тонкая обёртка над private/inc/mailer.php (общая библиотека с публичным API).
 */
declare(strict_types=1);

if (!defined('MAYACHOK_ADMIN')) {
    http_response_code(403);
    exit('Forbidden');
}

/** Подключает почтовую библиотеку (подписчики, шаблон письма, mail()). */
function mailing_library(): void
{
    static $loaded = false;
    if ($loaded) {
        return;
    }
    if (!is_file(MAILER_FILE)) {
        throw new RuntimeException('Не найден почтовый модуль private/inc/mailer.php. Загрузите папку private целиком.');
    }
    require_once MAILER_FILE;
    $loaded = true;
}

/**
 * Рассылает письмо подписчикам о новой новости (полный текст + кнопка «Читать на сайте»).
 * @return array{total:int,sent:int,failed:int}
 */
function mailing_send_new_post(array $post): array
{
    mailing_library();
    $siteUrl = rtrim((string)(mailer_config()['site_url'] ?? DEFAULT_SITE_ORIGIN), '/');
    $readUrl = $siteUrl . '/#news/' . rawurlencode((string)$post['id']);
    $html = (string)($post['text'] ?? '');
    if (trim(html_to_text($html)) === '' && trim((string)($post['excerpt'] ?? '')) !== '') {
        $html = '<p>' . e((string)$post['excerpt']) . '</p>';
    }
    return mailer_broadcast((string)$post['title'], $html, $readUrl);
}

/** Рассылает произвольное письмо из раздела «Рассылка». */
function mailing_send_newsletter(string $subject, string $html): array
{
    mailing_library();
    $siteUrl = rtrim((string)(mailer_config()['site_url'] ?? DEFAULT_SITE_ORIGIN), '/');
    return mailer_broadcast($subject, $html, $siteUrl . '/#news');
}
