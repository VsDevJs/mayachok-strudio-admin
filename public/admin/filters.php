<?php
/**
 * Админка «Маячка» → Фильтры альбомов (data/categories.json → album_filters): CRUD.
 * Кнопки-фильтры управляются вручную и не зависят от тегов альбомов.
 */
declare(strict_types=1);

define('MAYACHOK_ADMIN', true);

require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/totp.php';
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/album-filters.php';

$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

if (admin_config() === null) {
    header('Location: ' . admin_base() . '/setup.php');
    exit;
}

$user = auth_user();
if ($user === null) {
    header('Location: ' . admin_url());
    exit;
}

if ($method === 'POST') {
    $action = post('action');
    if (in_array($action, ['af_add', 'af_update', 'af_delete'], true)) {
        album_filters_handle_action($action);
    }
    album_filters_redirect();
}

album_filters_render_page(admin_counts(), $user);
