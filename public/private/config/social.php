<?php
/**
 * Настройки студии «Маячок»: соцсети, контакты, площадка сайта, рассылка и интеграции.
 * Файл лежит в private/ и недоступен из браузера (.htaccess).
 *
 * Редактируется в админке: раздел «Настройки» (требует подтверждения кода из Google Authenticator).
 * Публичный срез (без токенов и паролей) отдаёт api/social.php.
 * Рассылку в соцсети выполняет Google Apps Script (private/integrations/google-apps-script.gs).
 */
return [
    // Адрес сайта (используется в письмах: ссылки «Читать на сайте» и «Отписаться»)
    'site_url' => 'https://mayachok-studio.ru',

    // Соцсети и контакты (видны на сайте: футер, новости, окно «Приобрести»)
    'telegram_url' => 'https://t.me/+qqn97VnsTYo0ZDUy',
    'telegram_bot_url' => 'https://t.me/mayachok_studio_bot',
    'vk_url' => 'https://vk.ru/club243710594',
    'instagram_url' => 'https://www.instagram.com/mayachokkids_',
    'phone' => '+7 (910) 502-50-21',
    'email' => 'mayachok.kids@yandex.ru',

    // Google Apps Script — вебхук для рассылки в соцсети
    'gas_webhook_url' => 'https://script.google.com/macros/s/.../exec',

    // API-ключи и токены соцсетей (админка → «Настройки» → «API-ключи соцсетей»)
    'telegram_bot_token' => '',
    'telegram_channel' => '',
    'vk_token' => '',
    'vk_group_id' => '',
    'instagram_token' => '',
    'instagram_user_id' => '',

    // Почта для рассылки (админка → «Настройки» → «Почта для рассылки»)
    'mail_from' => '',
    'mail_from_name' => 'Маячок',
    'smtp_host' => '',
    'smtp_port' => '',
    'smtp_secure' => '',
    'smtp_user' => '',
    'smtp_password' => '',
];
