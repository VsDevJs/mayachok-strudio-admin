<?php
/**
 * Обёртка страниц админки: шапка, вкладки, уведомления, подвал.
 */
declare(strict_types=1);

if (!defined('MAYACHOK_ADMIN')) {
    http_response_code(403);
    exit('Forbidden');
}

function admin_notices(): void
{
    $items = flash_take();
    if ($items === []) {
        return;
    }
    echo '<div class="notices" role="status">';
    foreach ($items as $item) {
        $type = in_array($item['type'] ?? '', ['ok', 'warning', 'error'], true) ? $item['type'] : 'ok';
        echo '<div class="notice notice--' . e($type) . '">' . e((string)($item['message'] ?? '')) . '</div>';
    }
    echo '</div>';
}

/**
 * Начало страницы.
 *
 * @param string $title    Заголовок <title>.
 * @param string $active   Активная вкладка (photos|videos|reviews|news) или '' для страниц входа.
 * @param string|null $user Логин вошедшего пользователя или null.
 * @param array{photos?:int,videos?:int,reviews?:int,posts?:int} $counts Счётчики для вкладок.
 * @param string $headHtml Дополнительные теги для <head> (например, CSS Quill).
 */
function admin_head(string $title, string $active = '', ?string $user = null, array $counts = [], string $headHtml = ''): void
{
    $tabs = [
        'photos' => ['label' => 'Фото', 'href' => admin_url('tab=photos'), 'count' => $counts['photos'] ?? null],
        'videos' => ['label' => 'Видео', 'href' => admin_url('tab=videos'), 'count' => $counts['videos'] ?? null],
        'reviews' => ['label' => 'Отзывы', 'href' => admin_url('tab=reviews'), 'count' => $counts['reviews'] ?? null],
        'news' => ['label' => 'Новости', 'href' => admin_base() . '/blog.php', 'count' => $counts['posts'] ?? null],
        'filters' => ['label' => 'Фильтры', 'href' => admin_base() . '/filters.php', 'count' => $counts['filters'] ?? null],
        'shop' => ['label' => 'Магазин', 'href' => admin_base() . '/shop.php', 'count' => $counts['products'] ?? null],
        'mail' => ['label' => 'Рассылка', 'href' => admin_base() . '/mailing.php', 'count' => $counts['subscribers'] ?? null],
        'settings' => ['label' => 'Настройки', 'href' => admin_base() . '/settings.php', 'count' => null],
    ];
    ?><!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> — админка «Маячок»</title>
    <link rel="icon" type="image/png" href="<?= e(site_url('img/logo.png')) ?>">
    <link rel="stylesheet" href="<?= e(admin_asset('admin.css')) ?>">
    <?= $headHtml ?>
</head>
<body class="adm<?= $user === null ? ' adm--auth' : '' ?>">
<?php if ($user !== null): ?>
<header class="adm-top">
    <div class="adm-top__inner">
        <a class="adm-brand" href="<?= e(admin_url()) ?>">
            <img src="<?= e(site_url('img/logo.png')) ?>" alt="" width="40" height="40">
            <span class="adm-brand__text"><strong>Маячок</strong><small>админка студии</small></span>
        </a>

        <nav class="adm-tabs" aria-label="Разделы админки">
            <?php foreach ($tabs as $key => $tab): ?>
                <a class="adm-tab<?= $active === $key ? ' is-active' : '' ?>"
                   href="<?= e($tab['href']) ?>"
                   <?= $active === $key ? 'aria-current="page"' : '' ?>>
                    <?= e($tab['label']) ?>
                    <?php if ($tab['count'] !== null): ?><span class="adm-tab__count"><?= (int)$tab['count'] ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="adm-top__actions">
            <a class="adm-link" href="<?= e(site_url('')) ?>" target="_blank" rel="noopener">Открыть сайт ↗</a>
            <form method="post" action="<?= e(admin_url()) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="logout">
                <button class="adm-link adm-link--button" type="submit">Выйти</button>
            </form>
        </div>
    </div>
</header>
<?php endif; ?>
<main class="adm-main">
<?php if ($user !== null): ?>
    <?php admin_notices(); ?>
    <?php foreach (writable_issues() as $issue): ?>
        <div class="notice notice--warning"><?= e($issue) ?></div>
    <?php endforeach; ?>
<?php endif; ?>
<?php
}

function admin_foot(bool $withQr = false): void
{
    ?>
</main>
<?php if (!str_contains($_SERVER['SCRIPT_NAME'] ?? '', 'setup.php')): ?>
<footer class="adm-foot">
    <span>Админка студии «Маячок» · медиа — в <code>img/</code> и <code>video/</code>, данные — в <code>data/content.json</code> и <code>data/blog.json</code></span>
</footer>
<?php endif; ?>
<?php if ($withQr): ?>
<script src="<?= e(admin_asset('qrcode.js')) ?>"></script>
<?php endif; ?>
<script src="<?= e(admin_asset('admin.js')) ?>"></script>
</body>
</html>
<?php
}

/** Оболочка страниц входа (без шапки с вкладками). */
function auth_head(string $title): void
{
    admin_head($title);
    ?>
<div class="auth">
    <div class="auth__logo">
        <img src="<?= e(site_url('img/logo.png')) ?>" alt="Логотип студии «Маячок»" width="72" height="72">
    </div>
    <?php admin_notices(); ?>
<?php
}

function auth_foot(): void
{
    ?>
</div>
<?php
    admin_foot();
}
