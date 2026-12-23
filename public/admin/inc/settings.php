<?php
/**
 * Админка «Маячка» → «Настройки и интеграции».
 *
 * Здесь меняются: контакты и ссылки на соцсети, ссылка на вебхук Google Apps Script,
 * API-ключи соцсетей, почта для рассылки (отправитель, SMTP-сервер, логин, пароль)
 * и пароль администратора. Данные пишутся в private/config/social.php (и admin/data/config.php).
 *
 * Раздел защищён повторным подтверждением: изменения доступны только в «sudo-режиме» —
 * после ввода 6-значного кода из Google Authenticator доступ открывается на 15 минут.
 */
declare(strict_types=1);

if (!defined('MAYACHOK_ADMIN')) {
    http_response_code(403);
    exit('Forbidden');
}

const SETTINGS_UNLOCK_TTL = 900; // 15 минут

/* ------------------------------------------------------------------ */
/*  Доступ к разделу (sudo-режим с 2FA)                                 */
/* ------------------------------------------------------------------ */

function settings_url(string $query = ''): string
{
    $url = admin_base() . '/settings.php';
    return $query === '' ? $url : $url . '?' . $query;
}

function settings_redirect(string $query = ''): void
{
    header('Location: ' . settings_url($query));
    exit;
}

function settings_unlocked_until(): int
{
    return (int)($_SESSION['settings_unlocked_until'] ?? 0);
}

function settings_is_unlocked(): bool
{
    return settings_unlocked_until() > time();
}

function settings_unlock_remaining(): int
{
    return max(0, settings_unlocked_until() - time());
}

function settings_lock(): void
{
    unset($_SESSION['settings_unlocked_until']);
}

/* ------------------------------------------------------------------ */
/*  Схема настроек                                                      */
/* ------------------------------------------------------------------ */

function settings_defaults(): array
{
    return [
        'site_url' => DEFAULT_SITE_ORIGIN,
        'telegram_url' => '',
        'telegram_bot_url' => '',
        'vk_url' => '',
        'instagram_url' => '',
        'phone' => '',
        'email' => '',
        'gas_webhook_url' => '',
        'telegram_bot_token' => '',
        'telegram_channel' => '',
        'vk_token' => '',
        'vk_group_id' => '',
        'instagram_token' => '',
        'instagram_user_id' => '',
        'mail_from' => '',
        'mail_from_name' => 'Маячок',
        'smtp_host' => '',
        'smtp_port' => '',
        'smtp_secure' => '',
        'smtp_user' => '',
        'smtp_password' => '',
    ];
}

/** Группы полей: заголовок и пояснение к каждой. */
function settings_groups(): array
{
    return [
        'site' => [
            'title' => 'Сайт и контакты',
            'lead' => 'Публичные данные: адрес сайта, ссылки на соцсети и контакты. Сразу подставляются в футер, страницу «Новости», окно «Приобрести» и в письма подписчикам.',
        ],
        'gas' => [
            'title' => 'Google Apps Script',
            'lead' => 'Ссылка на веб-развёртывание скрипта рассылки (заканчивается на /exec). Если поле пустое, рассылка в соцсети не выполняется — новость всё равно сохраняется на сайте.',
        ],
        'keys' => [
            'title' => 'API-ключи соцсетей',
            'lead' => 'Токены и ID для рассылки. Хранятся только в private/config/social.php и передаются скрипту в запросе (credentials); на сайт и в публичный API не попадают. Если ключ здесь пустой, скрипт берёт значение из своих Script Properties.',
        ],
        'mail' => [
            'title' => 'Почта для рассылки',
            'lead' => 'От кого уходят письма подписчикам. Если SMTP-сервер не указан, используется mail() хостинга. Для Яндекс.Почты: smtp.yandex.ru, порт 465, шифрование SSL, логин — полный адрес, пароль — «пароль для приложений» из Яндекс ID.',
        ],
    ];
}

/** Поля настроек: key, группа, подпись, тип валидации, подсказка, ширина. */
function settings_fields(): array
{
    return [
        // Сайт и контакты
        ['key' => 'site_url', 'group' => 'site', 'label' => 'Адрес сайта', 'kind' => 'url', 'required' => true, 'wide' => true, 'max' => 200, 'placeholder' => 'https://mayachok-studio.ru', 'hint' => 'Без слэша на конце. Используется в ссылках писем «Читать на сайте» и «Отписаться».'],
        ['key' => 'phone', 'group' => 'site', 'label' => 'Телефон', 'kind' => 'phone', 'max' => 40, 'placeholder' => '+7 (910) 502-50-21', 'hint' => 'Кнопка «Позвонить» в контактах и окне «Приобрести».'],
        ['key' => 'email', 'group' => 'site', 'label' => 'Контактный email на сайте', 'kind' => 'email', 'max' => 120, 'placeholder' => 'mayachok.kids@yandex.ru', 'hint' => 'Виден в разделе «Контакты». Если «Email отправителя» ниже пустой, этот адрес используется и для писем.'],
        ['key' => 'telegram_url', 'group' => 'site', 'label' => 'Telegram — канал', 'kind' => 'url', 'max' => 300, 'placeholder' => 'https://t.me/+…', 'hint' => 'Ссылка в футере и в подписи новостей.'],
        ['key' => 'telegram_bot_url', 'group' => 'site', 'label' => 'Telegram — бот для записи', 'kind' => 'url', 'max' => 300, 'placeholder' => 'https://t.me/mayachok_studio_bot', 'hint' => 'Кнопки «Записаться», «Написать в Telegram» и «Приобрести».'],
        ['key' => 'vk_url', 'group' => 'site', 'label' => 'ВКонтакте', 'kind' => 'url', 'max' => 300, 'placeholder' => 'https://vk.ru/…'],
        ['key' => 'instagram_url', 'group' => 'site', 'label' => 'Instagram', 'kind' => 'url', 'max' => 300, 'placeholder' => 'https://www.instagram.com/…'],

        // Google Apps Script
        ['key' => 'gas_webhook_url', 'group' => 'gas', 'label' => 'Ссылка на вебхук Google Apps Script', 'kind' => 'url', 'wide' => true, 'max' => 500, 'placeholder' => 'https://script.google.com/macros/s/…/exec', 'hint' => 'В Google Apps Script: «Развернуть» → «Новое развёртывание» → «Веб-приложение» → скопировать URL вида https://script.google.com/macros/s/…/exec.'],

        // API-ключи соцсетей
        ['key' => 'telegram_bot_token', 'group' => 'keys', 'label' => 'Telegram: токен бота', 'kind' => 'secret', 'wide' => true, 'max' => 300, 'placeholder' => '123456789:AA…', 'hint' => 'Получить у @BotFather. Передаётся скрипту как TELEGRAM_BOT_TOKEN.'],
        ['key' => 'telegram_channel', 'group' => 'keys', 'label' => 'Telegram: канал', 'kind' => 'text', 'max' => 120, 'placeholder' => '@mayachok_channel или -100…', 'hint' => '@username канала или числовой ID (например, -1001234567890).'],
        ['key' => 'vk_token', 'group' => 'keys', 'label' => 'ВКонтакте: access token', 'kind' => 'secret', 'wide' => true, 'max' => 600, 'placeholder' => 'vk1.a.…', 'hint' => 'Токен сообщества с правами wall и photos.'],
        ['key' => 'vk_group_id', 'group' => 'keys', 'label' => 'ВКонтакте: ID сообщества', 'kind' => 'text', 'max' => 40, 'placeholder' => '243710594', 'hint' => 'Число без минуса.'],
        ['key' => 'instagram_token', 'group' => 'keys', 'label' => 'Instagram: access token', 'kind' => 'secret', 'wide' => true, 'max' => 600, 'placeholder' => 'IGQVJ…', 'hint' => 'Долгоживущий токен Graph API.'],
        ['key' => 'instagram_user_id', 'group' => 'keys', 'label' => 'Instagram: ID бизнес-аккаунта', 'kind' => 'text', 'max' => 60, 'placeholder' => '17841400000000000'],

        // Почта для рассылки
        ['key' => 'mail_from', 'group' => 'mail', 'label' => 'Email отправителя', 'kind' => 'email', 'max' => 120, 'placeholder' => 'mayachok.kids@yandex.ru', 'hint' => 'Если пусто — используется контактный email.'],
        ['key' => 'mail_from_name', 'group' => 'mail', 'label' => 'Имя отправителя', 'kind' => 'text', 'max' => 80, 'placeholder' => 'Маячок'],
        ['key' => 'smtp_host', 'group' => 'mail', 'label' => 'SMTP-сервер', 'kind' => 'text', 'max' => 200, 'placeholder' => 'smtp.yandex.ru', 'hint' => 'Пусто — отправка через mail() хостинга.'],
        ['key' => 'smtp_port', 'group' => 'mail', 'label' => 'SMTP-порт', 'kind' => 'port', 'max' => 5, 'placeholder' => '465 / 587 / 25'],
        ['key' => 'smtp_secure', 'group' => 'mail', 'label' => 'Шифрование', 'kind' => 'select', 'options' => ['' => 'Без шифрования (обычно порт 25)', 'tls' => 'STARTTLS (обычно порт 587)', 'ssl' => 'SSL/TLS (обычно порт 465)']],
        ['key' => 'smtp_user', 'group' => 'mail', 'label' => 'SMTP-логин', 'kind' => 'text', 'max' => 200, 'placeholder' => 'mayachok.kids@yandex.ru', 'hint' => 'Обычно полный адрес почты.'],
        ['key' => 'smtp_password', 'group' => 'mail', 'label' => 'SMTP-пароль', 'kind' => 'secret', 'wide' => true, 'max' => 300, 'placeholder' => 'пароль приложения', 'hint' => 'Для Яндекс.Почты — «пароль для приложений» из Яндекс ID (обычный пароль может не подойти). Хранится только в private/config/social.php.'],
    ];
}

/* ------------------------------------------------------------------ */
/*  Чтение и запись конфигурации                                        */
/* ------------------------------------------------------------------ */

/** Подключает почтовую библиотеку: из неё берём текущие значения и проверку SMTP. */
function settings_mailer(): void
{
    if (!function_exists('mailer_config') && is_file(MAILER_FILE)) {
        require_once MAILER_FILE;
    }
}

/** Текущие значения: private/config/social.php + значения по умолчанию для новых ключей. */
function settings_current_config(): array
{
    settings_mailer();
    $config = function_exists('mailer_config') ? mailer_config() : [];
    foreach (settings_defaults() as $key => $value) {
        if (!array_key_exists($key, $config)) {
            $config[$key] = $value;
        }
    }
    return $config;
}

function settings_defaults_only(array $keys): array
{
    $defaults = settings_defaults();
    $result = [];
    foreach ($keys as $key) {
        $result[$key] = $defaults[$key] ?? '';
    }
    return $result;
}

/** Атомарно пишет private/config/social.php (с резервной копией и проверкой результата). */
function settings_write_config(array $config): void
{
    $file = SOCIAL_CONFIG_FILE;
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('Не удалось создать папку private/config. Проверьте права на запись в private/.');
    }
    if ((is_file($file) && !is_writable($file)) || (!is_file($file) && !is_writable($dir))) {
        throw new RuntimeException('Нет прав на запись в private/config/social.php. Выдайте файлу и папке права 664/775.');
    }

    // Резервная копия прежних настроек — в закрытой папке private/data/backups (последние 10).
    if (is_file($file)) {
        $backupDir = PRIVATE_DIR . '/data/backups';
        if (is_dir($backupDir) || @mkdir($backupDir, 0775, true) || is_dir($backupDir)) {
            $guard = $backupDir . '/.htaccess';
            if (!is_file($guard)) {
                @file_put_contents($guard, "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
            }
            $backup = $backupDir . '/social-' . date('Ymd-His') . '-' . bin2hex(random_bytes(2)) . '.php';
            if (@copy($file, $backup)) {
                @chmod($backup, 0640);
                $backups = glob($backupDir . '/social-*.php') ?: [];
                sort($backups);
                while (count($backups) > 10) {
                    @unlink(array_shift($backups));
                }
            }
        }
    }

    $content = "<?php\n/**\n * Настройки студии «Маячок»: соцсети, контакты, площадка сайта, рассылка и интеграции.\n"
        . " * Файл обновлён в админке " . iso_now() . ".\n"
        . " * Лежит в private/ и недоступен из браузера (.htaccess). Публичный срез — api/social.php.\n */\n"
        . 'return ' . var_export($config, true) . ";\n";

    $tmp = $file . '.tmp-' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
        throw new RuntimeException('Не удалось записать новый файл настроек. Проверьте права на запись в private/config.');
    }
    @chmod($tmp, 0640);
    // Проверяем, что новый файл — корректный PHP и возвращает массив с теми же ключами.
    $check = @include $tmp;
    if (!is_array($check) || array_keys($check) !== array_keys($config)) {
        @unlink($tmp);
        throw new RuntimeException('Новый файл настроек не прошёл проверку — изменения не сохранены.');
    }
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        throw new RuntimeException('Не удалось заменить файл настроек. Проверьте права на запись в private/config.');
    }
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($file, true);
    }
}

/** Атомарно пишет admin/data/config.php (логин, хеш пароля, секрет TOTP). */
function settings_write_admin_config(array $config): void
{
    $file = CONFIG_FILE;
    if (!is_file($file) && !is_writable(DATA_DIR)) {
        throw new RuntimeException('Нет прав на запись в admin/data/config.php.');
    }
    if (is_file($file) && !is_writable($file)) {
        throw new RuntimeException('Нет прав на запись в admin/data/config.php. Выдайте файлу права 640/664.');
    }
    $content = "<?php\n// Настройки админки «Маячок»: логин, хеш пароля, секрет TOTP. Обновлено " . iso_now() . ".\n"
        . 'return ' . var_export($config, true) . ";\n";
    $tmp = $file . '.tmp-' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
        throw new RuntimeException('Не удалось записать новый файл параметров входа. Проверьте права на запись в admin/data.');
    }
    @chmod($tmp, 0640);
    $check = @include $tmp;
    if (
        !is_array($check)
        || ($check['login'] ?? '') !== ($config['login'] ?? '')
        || ($check['password_hash'] ?? '') !== ($config['password_hash'] ?? '')
        || ($check['totp_secret'] ?? '') !== ($config['totp_secret'] ?? '')
    ) {
        @unlink($tmp);
        throw new RuntimeException('Новый файл параметров входа не прошёл проверку — пароль не изменён.');
    }
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        throw new RuntimeException('Не удалось заменить admin/data/config.php — пароль не изменён.');
    }
    @chmod($file, 0640);
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($file, true);
    }
}

/* ------------------------------------------------------------------ */
/*  Проверка значений                                                   */
/* ------------------------------------------------------------------ */

function settings_clean_input(string $value): string
{
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? $value;
    return trim($value);
}

/** @return array{0:bool,1:string} [успех, нормализованное значение или текст ошибки] */
function settings_validate_field(array $field, string $value): array
{
    $label = (string)$field['label'];
    $kind = (string)$field['kind'];
    $max = (int)($field['max'] ?? 400);

    switch ($kind) {
        case 'url':
            if ($value === '') {
                return !empty($field['required']) ? [false, 'поле «' . $label . '» обязательно'] : [true, ''];
            }
            if (!preg_match('~^https?://[^\s"\'<>]+$~i', $value)) {
                return [false, '«' . $label . '»: нужен адрес вида https://…'];
            }
            return [true, rtrim($value, '/')];

        case 'email':
            if ($value === '') {
                return !empty($field['required']) ? [false, 'поле «' . $label . '» обязательно'] : [true, ''];
            }
            if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                return [false, '«' . $label . '»: некорректный email'];
            }
            return [true, $value];

        case 'phone':
            if ($value === '') {
                return [true, ''];
            }
            if (!preg_match('~^[+0-9 ()\-]{5,30}$~', $value)) {
                return [false, '«' . $label . '»: допустимы цифры, пробел, скобки, дефис и +'];
            }
            return [true, $value];

        case 'port':
            if ($value === '') {
                return [true, ''];
            }
            if (!preg_match('/^\d{1,5}$/', $value) || (int)$value < 1 || (int)$value > 65535) {
                return [false, '«' . $label . '»: порт — число от 1 до 65535'];
            }
            return [true, (string)(int)$value];

        case 'select':
            $options = is_array($field['options'] ?? null) ? $field['options'] : [];
            if (!array_key_exists($value, $options)) {
                return [false, '«' . $label . '»: недопустимое значение'];
            }
            return [true, $value];

        default: // text, secret
            if (strlen($value) > $max) {
                return [false, '«' . $label . '»: слишком длинное значение (максимум ' . $max . ' символов)'];
            }
            return [true, $value];
    }
}

/* ------------------------------------------------------------------ */
/*  Действия                                                            */
/* ------------------------------------------------------------------ */

function settings_action_unlock(): void
{
    $config = admin_config();
    if (!$config) {
        throw new RuntimeException('Админка ещё не настроена.');
    }
    if ($locked = auth_locked_for()) {
        throw new RuntimeException('Слишком много неудачных попыток. Попробуйте снова через ' . (int)ceil($locked / 60) . ' мин.');
    }
    $code = preg_replace('/[\s\-]+/', '', post('code')) ?? '';
    $step = totp_verify((string)$config['totp_secret'], $code, 1, null);
    if ($step === null) {
        auth_throttle_fail();
        usleep(400000);
        throw new RuntimeException('Код не подошёл. Введите актуальный 6-значный код из Google Authenticator.');
    }
    auth_throttle_clear();
    @session_regenerate_id(true);
    $_SESSION['settings_unlocked_until'] = time() + SETTINGS_UNLOCK_TTL;
    flash_add('ok', 'Доступ к настройкам открыт на ' . (int)(SETTINGS_UNLOCK_TTL / 60) . ' минут. Изменения сохраняются сразу после нажатия «Сохранить».');
}

function settings_action_save(): void
{
    if (!settings_is_unlocked()) {
        throw new RuntimeException('Раздел «Настройки» заблокирован. Подтвердите доступ кодом из Google Authenticator и повторите сохранение.');
    }
    $config = settings_current_config();
    $submitted = is_array($_POST['settings'] ?? null) ? $_POST['settings'] : [];
    $old = [];
    $errors = [];
    $updates = [];

    foreach (settings_fields() as $field) {
        $key = (string)$field['key'];
        $raw = is_string($submitted[$key] ?? null) ? (string)$submitted[$key] : '';
        $value = settings_clean_input($raw);
        $old[$key] = $value;
        [$ok, $result] = settings_validate_field($field, $value);
        if (!$ok) {
            $errors[] = $result;
            continue;
        }
        $updates[$key] = $result;
    }

    if ($errors !== []) {
        $_SESSION['settings_old'] = $old;
        throw new RuntimeException('Настройки не сохранены. ' . implode('; ', $errors) . '.');
    }

    foreach ($updates as $key => $value) {
        $config[$key] = $value;
    }
    settings_write_config($config);
    unset($_SESSION['settings_old']);
    flash_add('ok', 'Настройки сохранены. Публичные данные на сайте обновлены; параметры почты применяются к следующим письмам.');
}

function settings_action_password(): void
{
    if (!settings_is_unlocked()) {
        throw new RuntimeException('Раздел «Настройки» заблокирован. Подтвердите доступ кодом из Google Authenticator.');
    }
    $config = admin_config();
    if (!$config) {
        throw new RuntimeException('Админка ещё не настроена.');
    }
    if ($locked = auth_locked_for()) {
        throw new RuntimeException('Слишком много неудачных попыток. Попробуйте снова через ' . (int)ceil($locked / 60) . ' мин.');
    }

    $current = (string)($_POST['current_password'] ?? '');
    $new = (string)($_POST['new_password'] ?? '');
    $repeat = (string)($_POST['repeat_password'] ?? '');

    if ($current === '' || $new === '') {
        throw new RuntimeException('Заполните текущий и новый пароль.');
    }
    if (!password_verify($current, (string)$config['password_hash'])) {
        auth_throttle_fail();
        usleep(300000);
        throw new RuntimeException('Текущий пароль неверен — пароль не изменён.');
    }
    if (strlen($new) < 10) {
        throw new RuntimeException('Новый пароль должен быть не короче 10 символов.');
    }
    if ($new === $current) {
        throw new RuntimeException('Новый пароль должен отличаться от текущего.');
    }
    if ($new !== $repeat) {
        throw new RuntimeException('Новый пароль и подтверждение не совпадают.');
    }

    auth_throttle_clear();
    $config['password_hash'] = password_hash($new, PASSWORD_DEFAULT);
    $config['password_changed_at'] = iso_now();
    settings_write_admin_config($config);
    flash_add('ok', 'Пароль администратора изменён. Используйте новый пароль при следующем входе; код в Google Authenticator остаётся прежним.');
}

function settings_handle_action(string $action): void
{
    csrf_verify();
    try {
        if ($action === 'settings_unlock') {
            settings_action_unlock();
        } elseif ($action === 'settings_lock') {
            settings_lock();
            flash_add('ok', 'Раздел «Настройки» снова заблокирован: для изменений понадобится новый код из Google Authenticator.');
        } elseif ($action === 'settings_save') {
            settings_action_save();
        } elseif ($action === 'password_save') {
            settings_action_password();
        }
    } catch (Throwable $e) {
        flash_add('error', $e->getMessage());
    }
    settings_redirect();
}

/* ------------------------------------------------------------------ */
/*  Интерфейс                                                           */
/* ------------------------------------------------------------------ */

function settings_take_old_input(): ?array
{
    $old = $_SESSION['settings_old'] ?? null;
    unset($_SESSION['settings_old']);
    return is_array($old) ? $old : null;
}

function settings_render_lock(): void
{
    ?>
    <section class="settings-lock" aria-labelledby="settings-lock-title">
        <div class="card settings-lock__card">
            <span class="settings-lock__icon" aria-hidden="true">🔐</span>
            <p class="eyebrow">Настройки и интеграции</p>
            <h1 id="settings-lock-title">Подтвердите доступ</h1>
            <p class="lead">Ключи интеграций, почта для рассылки и пароли — чувствительные данные. Чтобы открыть раздел на 15 минут, введите 6-значный код из Google Authenticator.</p>
            <form class="form settings-lock__form" method="post" action="<?= e(settings_url()) ?>" autocomplete="off">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="settings_unlock">
                <label class="field field--code" for="settings-unlock-code">
                    <span>Код из Google Authenticator</span>
                    <input id="settings-unlock-code" class="js-code" type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="000000" autocomplete="one-time-code" required autofocus>
                </label>
                <button class="btn btn--primary btn--block" type="submit">Подтвердить и открыть настройки</button>
            </form>
            <p class="form-hint">Код тот же, что и при входе в админку. Через 15 минут раздел заблокируется автоматически; также можно нажать «Заблокировать» вручную.</p>
            <p class="form-hint"><a class="adm-link" href="<?= e(admin_url('tab=photos')) ?>">← Вернуться в админку</a></p>
        </div>
    </section>
    <?php
}

function settings_render_field(array $field, array $config, ?array $old): string
{
    $key = (string)$field['key'];
    $id = 'set-' . $key;
    $kind = (string)$field['kind'];
    $value = ($old !== null && array_key_exists($key, $old)) ? (string)$old[$key] : (string)($config[$key] ?? '');
    $wide = !empty($field['wide']);
    $placeholder = (string)($field['placeholder'] ?? '');
    $hint = isset($field['hint']) ? '<small>' . e((string)$field['hint']) . '</small>' : '';
    $isSecret = $kind === 'secret';

    ob_start();
    ?>
    <div class="field settings-field<?= $wide ? ' field--wide' : '' ?>">
        <label for="<?= e($id) ?>"><?= e((string)$field['label']) ?><?= $isSecret ? ' <small class="settings-secret-mark">секрет</small>' : '' ?></label>
        <?php if ($kind === 'select'): ?>
            <select id="<?= e($id) ?>" name="settings[<?= e($key) ?>]">
                <?php foreach ((array)($field['options'] ?? []) as $optionValue => $optionLabel): ?>
                    <option value="<?= e((string)$optionValue) ?>" <?= $value === (string)$optionValue ? 'selected' : '' ?>><?= e((string)$optionLabel) ?></option>
                <?php endforeach; ?>
            </select>
        <?php elseif ($kind === 'port'): ?>
            <input id="<?= e($id) ?>" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="5" name="settings[<?= e($key) ?>]" value="<?= e($value) ?>" placeholder="<?= e($placeholder) ?>" autocomplete="off">
        <?php elseif ($isSecret): ?>
            <input id="<?= e($id) ?>" class="js-secret" type="password" name="settings[<?= e($key) ?>]" value="<?= e($value) ?>" placeholder="<?= e($placeholder) ?>" autocomplete="new-password" spellcheck="false" autocapitalize="none">
        <?php elseif ($kind === 'url'): ?>
            <input id="<?= e($id) ?>" type="url" name="settings[<?= e($key) ?>]" value="<?= e($value) ?>" placeholder="<?= e($placeholder) ?>" autocomplete="off" spellcheck="false" autocapitalize="none" maxlength="<?= (int)($field['max'] ?? 300) ?>">
        <?php elseif ($kind === 'email'): ?>
            <input id="<?= e($id) ?>" type="email" name="settings[<?= e($key) ?>]" value="<?= e($value) ?>" placeholder="<?= e($placeholder) ?>" autocomplete="off" spellcheck="false" autocapitalize="none" maxlength="<?= (int)($field['max'] ?? 120) ?>">
        <?php elseif ($kind === 'phone'): ?>
            <input id="<?= e($id) ?>" type="tel" name="settings[<?= e($key) ?>]" value="<?= e($value) ?>" placeholder="<?= e($placeholder) ?>" autocomplete="off" maxlength="40">
        <?php else: ?>
            <input id="<?= e($id) ?>" type="text" name="settings[<?= e($key) ?>]" value="<?= e($value) ?>" placeholder="<?= e($placeholder) ?>" autocomplete="off" spellcheck="false" autocapitalize="none" maxlength="<?= (int)($field['max'] ?? 400) ?>">
        <?php endif; ?>
        <?= $hint ?>
    </div>
    <?php
    return (string)ob_get_clean();
}

function settings_render_page(array $counts, string $user): void
{
    admin_head('Настройки', 'settings', $user, $counts);

    if (!settings_is_unlocked()) {
        settings_render_lock();
        admin_foot();
        return;
    }

    $config = settings_current_config();
    $old = settings_take_old_input();
    $remaining = settings_unlock_remaining();
    $fields = settings_fields();
    $groups = settings_groups();
    $smtpOn = function_exists('mailer_smtp_enabled') && mailer_smtp_enabled();
    $smtp = function_exists('mailer_smtp_settings') ? mailer_smtp_settings() : ['host' => '', 'port' => 0, 'secure' => ''];
    $smtpLabel = $smtpOn
        ? 'SMTP ' . $smtp['host'] . ':' . $smtp['port'] . ($smtp['secure'] === 'ssl' ? ' (SSL)' : ($smtp['secure'] === 'tls' ? ' (STARTTLS)' : ''))
        : 'mail() хостинга';
    $fromEmail = function_exists('mailer_from_email') ? mailer_from_email() : (string)($config['email'] ?? '');
    ?>
    <section aria-labelledby="settings-title">
        <div class="panel-head">
            <p class="eyebrow">Настройки</p>
            <h1 id="settings-title">Настройки и интеграции</h1>
            <p class="lead">Ключи соцсетей, ссылка на Google Apps Script, почта для рассылки, контакты и пароль администратора. Раздел защищён: изменения доступны только после подтверждения кодом из Google Authenticator.</p>
        </div>

        <div class="settings-status" data-settings-unlock data-seconds-left="<?= (int)$remaining ?>">
            <span class="settings-status__badge">🔓 Доступ открыт ещё <strong data-settings-timer><?= (int)ceil($remaining / 60) ?></strong> мин.</span>
            <form class="form form--inline" method="post" action="<?= e(settings_url()) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="settings_lock">
                <button class="btn btn--ghost btn--sm" type="submit">Заблокировать</button>
            </form>
        </div>

        <form class="form" method="post" action="<?= e(settings_url()) ?>" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="settings_save">

            <?php foreach ($groups as $groupKey => $group): ?>
                <?php $groupFields = array_values(array_filter($fields, static fn (array $field): bool => ($field['group'] ?? '') === $groupKey)); ?>
                <?php if ($groupFields === []) { continue; } ?>
                <?php $hasSecrets = in_array($groupKey, ['keys', 'mail'], true); ?>
                <section class="card settings-group" aria-labelledby="settings-group-<?= e($groupKey) ?>"<?= $hasSecrets ? ' data-secrets-scope' : '' ?>>
                    <div class="settings-group__head">
                        <div>
                            <h2 class="card__title" id="settings-group-<?= e($groupKey) ?>"><?= e((string)$group['title']) ?></h2>
                            <p class="form-hint"><?= e((string)$group['lead']) ?></p>
                        </div>
                        <?php if ($hasSecrets): ?>
                            <button type="button" class="adm-link settings-reveal" data-toggle-secrets aria-pressed="false">Показать секреты</button>
                        <?php endif; ?>
                    </div>

                    <div class="form-grid">
                        <?php foreach ($groupFields as $field): ?>
                            <?= settings_render_field($field, $config, $old) ?>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($groupKey === 'gas'): ?>
                        <p class="form-hint settings-note">Скрипт лежит в <code>private/integrations/google-apps-script.gs</code>. Если ссылка не заполнена или осталась заглушкой, при сохранении новости рассылка пропускается — новость остаётся на сайте.</p>
                    <?php elseif ($groupKey === 'mail'): ?>
                        <p class="form-hint settings-note">Сейчас письма отправляются: <strong><?= e($smtpLabel) ?></strong>. Отправитель: <strong><?= e($fromEmail) ?></strong>. Если SMTP-сервер не указан, используется <code>mail()</code> хостинга.</p>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>

            <div class="form-actions blog-form-actions">
                <button class="btn btn--primary" type="submit">Сохранить настройки</button>
                <span class="form-hint">Изменения применяются сразу: публичные данные обновляются на сайте, параметры почты — со следующего письма.</span>
            </div>
        </form>

        <section class="card settings-group settings-password" aria-labelledby="settings-password-title" data-secrets-scope>
            <div class="settings-group__head">
                <div>
                    <h2 class="card__title" id="settings-password-title">Доступ администратора</h2>
                    <p class="form-hint">Логин: <strong><?= e($user) ?></strong>. Пароль можно сменить здесь — понадобятся текущий пароль и подтверждённый доступ к настройкам (код 2FA). Код в Google Authenticator остаётся прежним.</p>
                </div>
            </div>
            <form class="form" method="post" action="<?= e(settings_url()) ?>" autocomplete="off">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="password_save">
                <div class="form-grid">
                    <label class="field field--wide" for="set-current-password">
                        <span>Текущий пароль</span>
                        <input id="set-current-password" type="password" name="current_password" autocomplete="current-password" required>
                    </label>
                    <label class="field" for="set-new-password">
                        <span>Новый пароль <small>не короче 10 символов</small></span>
                        <input id="set-new-password" class="js-secret" type="password" name="new_password" autocomplete="new-password" minlength="10" required>
                    </label>
                    <label class="field" for="set-repeat-password">
                        <span>Новый пароль ещё раз</span>
                        <input id="set-repeat-password" class="js-secret" type="password" name="repeat_password" autocomplete="new-password" minlength="10" required>
                    </label>
                </div>
                <div class="form-actions">
                    <button class="btn btn--primary" type="submit">Сменить пароль</button>
                    <span class="form-hint">Вход в админку остаётся с тем же логином и тем же кодом 2FA.</span>
                </div>
            </form>
        </section>
    </section>
    <?php
    admin_foot();
}
