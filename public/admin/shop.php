<?php
/**
 * Админка «Маячка» → Магазин: товары и категории (data/shop.json).
 */
declare(strict_types=1);

define('MAYACHOK_ADMIN', true);

require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/totp.php';
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/actions.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/shop.php';

$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

if (admin_config() === null) {
    header('Location: ' . admin_base() . '/setup.php');
    exit;
}

if ($method === 'POST' && $_POST === [] && $_FILES === [] && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    flash_add(
        'error',
        'Файл(ы) больше лимита сервера: post_max_size = ' . ini_get('post_max_size')
        . ', upload_max_filesize = ' . ini_get('upload_max_filesize')
        . '. Уменьшите файл или попросите хостинг увеличить лимиты.'
    );
    header('Location: ' . admin_base() . '/shop.php');
    exit;
}

$user = auth_user();
if ($user === null) {
    header('Location: ' . admin_url());
    exit;
}

if ($method === 'POST') {
    $action = post('action');
    if (in_array($action, ['product_save', 'product_delete', 'shopcat_add', 'shopcat_update', 'shopcat_delete'], true)) {
        shop_handle_action($action);
    }
    shop_redirect('');
}

$shop = shop_load();
$editId = isset($_GET['edit']) ? (string)$_GET['edit'] : '';
$isNew = isset($_GET['new']) && $editId === '';
$editProduct = null;

if ($editId !== '') {
    $editProduct = shop_find_product($shop['products'], $editId);
    if ($editProduct === null) {
        flash_add('warning', 'Товар не найден — возможно, его уже удалили.');
        shop_redirect('');
    }
}

shop_render_page($editProduct, $isNew && $editProduct === null, $shop, $user);
