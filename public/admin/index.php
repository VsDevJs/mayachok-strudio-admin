<?php
/**
 * Админка студии «Маячок» — точка входа: вход (пароль + код Google Authenticator)
 * и вкладки «Фото», «Видео», «Отзывы». Новости живут в blog.php.
 */
declare(strict_types=1);

define('MAYACHOK_ADMIN', true);

require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/totp.php';
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/actions.php';
require __DIR__ . '/inc/social.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/views.php';

$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');

// Если админка ещё не настроена — отправляем на одноразовый setup.php.
if (admin_config() === null) {
    header('Location: ' . admin_base() . '/setup.php');
    exit;
}

// Файлы больше post_max_size: PHP обнуляет и $_POST, и $_FILES — сообщаем об этом понятно.
if ($method === 'POST' && $_POST === [] && $_FILES === [] && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    flash_add(
        'error',
        'Файл(ы) больше лимита сервера: post_max_size = ' . ini_get('post_max_size')
        . ', upload_max_filesize = ' . ini_get('upload_max_filesize')
        . '. Уменьшите файл или попросите хостинг увеличить лимиты.'
    );
    $tabOnError = (string)($_GET['tab'] ?? '');
    if ($tabOnError === 'news') {
        header('Location: ' . admin_base() . '/blog.php');
        exit;
    }
    header('Location: ' . admin_url($tabOnError !== '' ? 'tab=' . rawurlencode($tabOnError) : ''));
    exit;
}

$action = post('action');

if ($method === 'POST') {
    if ($action === 'login') {
        auth_handle_login();
    }
    if ($action === 'login_totp') {
        auth_handle_totp();
    }
    if ($action === 'logout') {
        auth_handle_logout();
    }
    if (auth_user() !== null) {
        admin_handle_action($action);
    }
    flash_add('error', 'Сессия истекла. Войдите заново.');
    redirect('');
}

if (isset($_GET['cancel'])) {
    unset($_SESSION['pending_2fa']);
    redirect('');
}

$user = auth_user();
if ($user === null) {
    if (auth_pending_2fa()) {
        render_totp_page();
    } else {
        render_login_page();
    }
    exit;
}

$tab = (string)($_GET['tab'] ?? 'photos');
if ($tab === 'news') {
    header('Location: ' . admin_base() . '/blog.php');
    exit;
}
if (!in_array($tab, ['photos', 'videos', 'reviews'], true)) {
    $tab = 'photos';
}

$content = content_load();
$counts = admin_counts();
$titles = ['photos' => 'Фотоальбомы', 'videos' => 'Видео', 'reviews' => 'Отзывы'];

admin_head($titles[$tab], $tab, $user, $counts);

if ($tab === 'photos') {
    render_photos_tab($content, isset($_GET['album']) ? (string)$_GET['album'] : null);
} elseif ($tab === 'videos') {
    render_videos_tab($content);
} else {
    render_reviews_tab($content);
}

admin_foot();
