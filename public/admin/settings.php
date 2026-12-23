<?php
/**
 * Админка «Маячка» → «Настройки и интеграции».
 * Изменения защищены повторным подтверждением кода из Google Authenticator
 * (sudo-режим на 15 минут). Данные — private/config/social.php и admin/data/config.php.
 */
declare(strict_types=1);

define('MAYACHOK_ADMIN', true);

require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/totp.php';
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/settings.php';

if (admin_config() === null) {
    header('Location: ' . admin_base() . '/setup.php');
    exit;
}

$user = auth_user();
if ($user === null) {
    header('Location: ' . admin_url());
    exit;
}

if ((string)($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = post('action');
    if (in_array($action, ['settings_unlock', 'settings_lock', 'settings_save', 'password_save'], true)) {
        settings_handle_action($action);
    }
    settings_redirect();
}

settings_render_page(admin_counts(), $user);
