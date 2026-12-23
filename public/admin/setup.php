<?php
/**
 * ОДНОРАЗОВАЯ настройка админки: логин, пароль и подключение Google Authenticator.
 * После привязки приложения ОБЯЗАТЕЛЬНО удалите этот файл с сервера.
 */
declare(strict_types=1);

define('MAYACHOK_ADMIN', true);

require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/totp.php';
require __DIR__ . '/inc/layout.php';

$configExists = admin_config() !== null;
$done = false;
$error = '';
$warning = '';
$secret = '';
$login = 'admin';
$loginUrl = admin_url();

if (!$configExists && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_verify();

    $login = trim(post('login'));
    $password = (string)($_POST['password'] ?? '');
    $password2 = (string)($_POST['password2'] ?? '');
    $secret = totp_new_secret();

    if (!preg_match('/^[A-Za-z0-9_.@\-]{3,40}$/', $login)) {
        $error = 'Логин: от 3 до 40 символов — латиница, цифры, точка, дефис, @ или _.';
    } elseif (strlen($password) < 10) {
        $error = 'Пароль должен быть не короче 10 символов.';
    } elseif ($password !== $password2) {
        $error = 'Пароли не совпадают.';
    } elseif (!is_writable(DATA_DIR)) {
        $error = 'Папка admin/data недоступна для записи. Выдайте ей права на запись (например, chmod 775) и обновите страницу.';
    } elseif (is_file(CONFIG_FILE)) {
        $error = 'Файл admin/data/config.php уже существует. Удалите его вручную, если действительно хотите перенастроить вход.';
    } else {
        $config = [
            'login' => $login,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'totp_secret' => $secret,
            'created_at' => iso_now(),
        ];
        $export = "<?php\n// Настройки админки «Маячок» (логин, хеш пароля, секрет TOTP).\nreturn " . var_export($config, true) . ";\n";

        if (file_put_contents(CONFIG_FILE, $export, LOCK_EX) === false) {
            $error = 'Не удалось записать admin/data/config.php. Проверьте права на запись.';
            $secret = '';
        } else {
            @chmod(CONFIG_FILE, 0640);
            if (!is_file(STATE_FILE)) {
                state_save(['totp_last_step' => 0]);
            }
            // Если data/content.json ещё нет — создаём пустые заготовки (без медиа).
            if (!is_file(CONTENT_FILE)) {
                $initial = content_default();
                $initial['version'] = 1;
                $initial['updatedAt'] = iso_now();
                if (!json_write_atomic(CONTENT_FILE, $initial)) {
                    $warning = 'Вход настроен, но data/content.json создать не удалось — проверьте права на запись для папки data в корне сайта. Админка попробует сохранить его при первом изменении.';
                }
            }
            $done = true;
        }
    }
}

admin_head('Настройка входа', '', null);
?>
<div class="auth auth--wide">
    <div class="auth__logo">
        <img src="<?= e(site_url('img/logo.png')) ?>" alt="Логотип студии «Маячок»" width="72" height="72">
    </div>
    <?php if ($error !== ''): ?>
        <div class="notices"><div class="notice notice--error"><?= e($error) ?></div></div>
    <?php endif; ?>
    <?php if ($warning !== '' && $done): ?>
        <div class="notices"><div class="notice notice--warning"><?= e($warning) ?></div></div>
    <?php endif; ?>

    <div class="auth__card auth__card--wide">
        <?php if ($done): ?>
            <?php
            $account = $login . '@' . (string)($_SERVER['HTTP_HOST'] ?? 'mayachok.ru');
            $uri = totp_uri($secret, $account);
            $groupedSecret = trim(chunk_split($secret, 4, ' '));
            ?>
            <p class="eyebrow">Готово</p>
            <h1>Подключите Google Authenticator</h1>
            <p class="auth__lead">Вход в админку настроен. Осталось добавить приложение-аутентификатор — и можно входить.</p>

            <div class="setup-grid">
                <div class="setup-qr">
                    <div id="totp-qr" data-uri="<?= e($uri) ?>" role="img" aria-label="QR-код для Google Authenticator"></div>
                    <noscript><p class="form-hint">Включите JavaScript, чтобы увидеть QR-код, или введите ключ вручную.</p></noscript>
                </div>
                <div class="setup-steps">
                    <ol class="steps">
                        <li>Откройте <strong>Google Authenticator</strong> → «+» → «Ввести ключ настройки» (или отсканируйте QR).</li>
                        <li>Название — «Маячок», тип — «По времени». Ключ:<br>
                            <code class="secret"><?= e($groupedSecret) ?></code>
                        </li>
                        <li>Нажмите «Добавить». В приложении появится код для «Маячка».</li>
                        <li>Перейдите на страницу входа: <a href="<?= e($loginUrl) ?>"><?= e($loginUrl) ?></a>.<br>Логин — <strong><?= e($login) ?></strong>, пароль — тот, что вы задали. Затем введите 6-значный код из приложения.</li>
                        <li><strong class="danger-text">Удалите setup.php с сервера</strong> — он больше не нужен и не должен оставаться доступным.</li>
                    </ol>
                    <p class="form-hint">Сохраните ключ в надёжном месте: без него при потере телефона войти не получится. Ссылка для ручного добавления: <code class="wrap"><?= e($uri) ?></code></p>
                </div>
            </div>
            <?php
            $qrFooter = true;
            ?>
        <?php elseif ($configExists): ?>
            <p class="eyebrow">Настройка уже выполнена</p>
            <h1>Админка уже настроена</h1>
            <p class="auth__lead">Файл <code>admin/data/config.php</code> уже существует, поэтому повторная настройка через setup.php отключена.</p>
            <ol class="steps">
                <li>Если вы ещё не сделали этого — <strong>удалите setup.php</strong> с сервера.</li>
                <li>Войдите в админку: <a href="<?= e($loginUrl) ?>"><?= e($loginUrl) ?></a>.</li>
            </ol>
            <p class="form-hint">Нужно перенастроить логин, пароль или 2FA? Удалите на сервере <code>admin/data/config.php</code>, загрузите setup.php заново и повторите настройку. Старые коды Google Authenticator после этого перестанут подходить.</p>
            <p><a class="btn btn--primary btn--block" href="<?= e($loginUrl) ?>">Перейти ко входу</a></p>
        <?php else: ?>
            <p class="eyebrow">Первый запуск</p>
            <h1>Настройка админки</h1>
            <p class="auth__lead">Придумайте логин и пароль. Затем эта страница покажет QR-код для Google Authenticator — после привязки удалите <code>setup.php</code> с сервера.</p>
            <form class="form" method="post" action="setup.php" autocomplete="off">
                <?= csrf_field() ?>
                <label class="field">
                    <span>Логин</span>
                    <input type="text" name="login" value="<?= e($login) ?>" maxlength="40" required autocapitalize="none" spellcheck="false">
                    <small>Латиница, цифры, точка, дефис, @ или _; от 3 символов.</small>
                </label>
                <label class="field">
                    <span>Пароль</span>
                    <input type="password" name="password" minlength="10" autocomplete="new-password" required>
                    <small>Не короче 10 символов. Лучше — случайный длинный пароль.</small>
                </label>
                <label class="field">
                    <span>Пароль ещё раз</span>
                    <input type="password" name="password2" minlength="10" autocomplete="new-password" required>
                </label>
                <button class="btn btn--primary btn--block" type="submit">Сохранить и показать QR-код</button>
            </form>
            <p class="auth__hint">Секрет для Google Authenticator генерируется здесь же на сервере и никуда не отправляется.</p>
            <p class="auth__hint">Если <code>mayachok.ru</code> использует HTTPS — отлично; после настройки админка будет доступна по адресу <code>/admin/</code>.</p>
        <?php endif; ?>
    </div>
</div>
<?php
admin_foot(!empty($qrFooter));
