<?php
/**
 * Админка «Маячка» → Категории новостей (data/categories.json): CRUD фильтров.
 */
declare(strict_types=1);

define('MAYACHOK_ADMIN', true);

require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/totp.php';
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/categories.php';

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
    if (in_array($action, ['cat_add', 'cat_update', 'cat_delete'], true)) {
        categories_handle_action($action);
    }
    categories_redirect();
}

categories_render_page(admin_counts(), $user);
