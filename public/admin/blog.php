<?php
/**
 * Админка «Маячка» → Новости: список постов и форма добавления/редактирования.
 * Текст — визуальный редактор Quill.js (CDN), HTML сохраняется в data/blog.json.
 */
declare(strict_types=1);

define('MAYACHOK_ADMIN', true);

require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/totp.php';
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/actions.php';
require __DIR__ . '/inc/social.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/blog.php';
require __DIR__ . '/inc/mailing.php';

$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
$blogUrl = admin_base() . '/blog.php';

if (admin_config() === null) {
    header('Location: ' . admin_base() . '/setup.php');
    exit;
}

// Файлы больше post_max_size: PHP обнуляет $_POST и $_FILES — сообщаем понятно.
if ($method === 'POST' && $_POST === [] && $_FILES === [] && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    flash_add(
        'error',
        'Файл(ы) больше лимита сервера: post_max_size = ' . ini_get('post_max_size')
        . ', upload_max_filesize = ' . ini_get('upload_max_filesize')
        . '. Уменьшите файл или попросите хостинг увеличить лимиты.'
    );
    header('Location: ' . $blogUrl);
    exit;
}

$user = auth_user();
if ($user === null) {
    header('Location: ' . admin_url());
    exit;
}

if ($method === 'POST') {
    $action = post('action');
    if (in_array($action, ['post_save', 'post_delete'], true)) {
        blog_handle_action($action);
    }
    blog_redirect('');
}

$posts = blog_posts_load();
$editId = isset($_GET['edit']) ? (string)$_GET['edit'] : '';
$isNew = isset($_GET['new']) && $editId === '';
$editPost = null;

if ($editId !== '') {
    $editPost = blog_find_post($posts, $editId);
    if ($editPost === null) {
        flash_add('warning', 'Новость не найдена — возможно, её уже удалили.');
        blog_redirect('');
    }
}

blog_render_page($editPost, $isNew && $editPost === null, $posts, $user);
