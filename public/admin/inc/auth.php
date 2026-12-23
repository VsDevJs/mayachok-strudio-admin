<?php
/**
 * Вход в админку: логин + пароль, затем одноразовый код из Google Authenticator.
 */
declare(strict_types=1);

if (!defined('MAYACHOK_ADMIN')) {
    http_response_code(403);
    exit('Forbidden');
}

const THROTTLE_MAX_FAILS = 5;
const THROTTLE_LOCK_SECONDS = 900;

function auth_user(): ?string
{
    $config = admin_config();
    if (!$config || empty($_SESSION['auth']) || !is_array($_SESSION['auth'])) {
        return null;
    }
    $auth = $_SESSION['auth'];
    if (($auth['login'] ?? '') !== $config['login']) {
        unset($_SESSION['auth']);
        return null;
    }
    $now = time();
    $started = (int)($auth['at'] ?? 0);
    $seen = (int)($auth['seen'] ?? $started);
    if ($started + AUTH_MAX_AGE < $now || $seen + AUTH_IDLE < $now) {
        unset($_SESSION['auth']);
        return null;
    }
    $_SESSION['auth']['seen'] = $now;
    return (string)$config['login'];
}

function auth_pending_2fa(): bool
{
    $pending = $_SESSION['pending_2fa'] ?? null;
    if (!is_int($pending) && !is_string($pending)) {
        return false;
    }
    if ((int)$pending + PENDING_2FA_TTL < time()) {
        unset($_SESSION['pending_2fa']);
        return false;
    }
    return true;
}

/** @return array{fails:int,last:?int,locked_until:int} */
function auth_throttle(): array
{
    $state = state_load();
    $throttle = $state['throttle'] ?? [];
    $fails = (int)($throttle['fails'] ?? 0);
    $last = isset($throttle['last']) ? (int)$throttle['last'] : null;
    $lockedUntil = (int)($throttle['locked_until'] ?? 0);
    // Старые неудачи (час и более назад) больше не учитываем.
    if ($last !== null && $last + 3600 < time() && $lockedUntil < time()) {
        $fails = 0;
        $last = null;
    }
    return ['fails' => $fails, 'last' => $last, 'locked_until' => $lockedUntil];
}

function auth_throttle_fail(): void
{
    $state = state_load();
    $throttle = auth_throttle();
    $fails = $throttle['fails'] + 1;
    $state['throttle'] = ['fails' => $fails, 'last' => time(), 'locked_until' => 0];
    if ($fails >= THROTTLE_MAX_FAILS) {
        $state['throttle']['locked_until'] = time() + THROTTLE_LOCK_SECONDS;
        $state['throttle']['fails'] = 0;
    }
    state_save($state);
}

function auth_throttle_clear(): void
{
    $state = state_load();
    unset($state['throttle']);
    state_save($state);
}

function auth_locked_for(): int
{
    $throttle = auth_throttle();
    return max(0, $throttle['locked_until'] - time());
}

/** Обработка формы с логином и паролем. */
function auth_handle_login(): void
{
    csrf_verify();
    $config = admin_config();

    if ($locked = auth_locked_for()) {
        flash_add('error', 'Слишком много неудачных попыток. Попробуйте снова через ' . (int)ceil($locked / 60) . ' мин.');
        redirect('');
    }
    if (!$config) {
        redirect('');
    }

    $login = post('login');
    $password = (string)($_POST['password'] ?? '');

    if ($login === '' || $password === '') {
        flash_add('error', 'Введите логин и пароль.');
        redirect('');
    }

    $valid = hash_equals((string)$config['login'], $login)
        && password_verify($password, (string)$config['password_hash']);

    if (!$valid) {
        auth_throttle_fail();
        usleep(400000);
        flash_add('error', 'Неверный логин или пароль.');
        redirect('');
    }

    // Пароль верный — переходим ко второму шагу, доступ к админке ещё не выдан.
    session_regenerate_id(true);
    unset($_SESSION['auth']);
    $_SESSION['pending_2fa'] = time();
    redirect('step=2fa');
}

/** Обработка формы с кодом из Google Authenticator. */
function auth_handle_totp(): void
{
    csrf_verify();
    $config = admin_config();

    if (!$config || !auth_pending_2fa()) {
        flash_add('error', 'Введите пароль заново — время на подтверждение кода истекло.');
        redirect('');
    }
    if ($locked = auth_locked_for()) {
        unset($_SESSION['pending_2fa']);
        flash_add('error', 'Слишком много неудачных попыток. Попробуйте снова через ' . (int)ceil($locked / 60) . ' мин.');
        redirect('');
    }

    $code = preg_replace('/[\s\-]+/', '', post('code')) ?? '';
    $state = state_load();
    $lastStep = isset($state['totp_last_step']) ? (int)$state['totp_last_step'] : null;

    $step = totp_verify((string)$config['totp_secret'], $code, 1, $lastStep);
    if ($step === null) {
        auth_throttle_fail();
        usleep(400000);
        flash_add('error', 'Код не подошёл или уже использовался. Введите новый код из приложения (коды меняются каждые 30 секунд).');
        redirect('step=2fa');
    }

    // Код принят: запоминаем шаг (повторно этот же код не сработает) и открываем сессию.
    $state['totp_last_step'] = $step;
    unset($state['throttle']);
    state_save($state);

    session_regenerate_id(true);
    unset($_SESSION['pending_2fa']);
    $_SESSION['auth'] = ['login' => (string)$config['login'], 'at' => time(), 'seen' => time()];
    flash_add('ok', 'Вход выполнен. Приятной работы!');
    redirect('tab=photos');
}

function auth_handle_logout(): void
{
    csrf_verify();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'] ?? '/',
            'secure' => (bool)($params['secure'] ?? false),
            'httponly' => (bool)($params['httponly'] ?? true),
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
    session_start();
    flash_add('ok', 'Вы вышли из админки.');
    redirect('');
}
