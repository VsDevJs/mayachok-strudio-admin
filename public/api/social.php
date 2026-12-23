<?php
/**
 * Публичный срез настроек студии для фронтенда: соцсети, телефон, email.
 * Токены и вебхук наружу НЕ отдаются. Источник — private/config/social.php.
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$siteRoot = dirname(__DIR__);
$candidates = [
    dirname($siteRoot) . '/private/config/social.php', // private/ вынесена выше корня сайта
    $siteRoot . '/private/config/social.php',            // private/ внутри корня сайта
];

$config = [
    'telegram_url' => '',
    'telegram_bot_url' => '',
    'vk_url' => '',
    'instagram_url' => '',
    'phone' => '',
    'email' => '',
    'site_url' => '',
];
foreach ($candidates as $file) {
    if (is_file($file)) {
        $loaded = include $file;
        if (is_array($loaded)) {
            $config = array_merge($config, $loaded);
        }
        break;
    }
}

$pick = static function (array $source, string $key): string {
    $value = trim((string)($source[$key] ?? ''));
    if ($value === '') {
        return '';
    }
    if ($key === 'email') {
        return filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : '';
    }
    if (in_array($key, ['telegram_url', 'telegram_bot_url', 'vk_url', 'instagram_url', 'site_url'], true)) {
        return preg_match('~^https?://[^\s"\'<>]+$~i', $value) ? $value : '';
    }
    if ($key === 'phone') {
        return preg_match('~^[+0-9 ()\-]{5,}$~', $value) ? $value : '';
    }
    return '';
};

echo json_encode([
    'telegram_url' => $pick($config, 'telegram_url'),
    'telegram_bot_url' => $pick($config, 'telegram_bot_url'),
    'vk_url' => $pick($config, 'vk_url'),
    'instagram_url' => $pick($config, 'instagram_url'),
    'phone' => $pick($config, 'phone'),
    'email' => $pick($config, 'email'),
    'site_url' => $pick($config, 'site_url'),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
