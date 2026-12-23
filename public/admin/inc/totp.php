<?php
/**
 * TOTP (RFC 6238) без внешних библиотек — совместимо с Google Authenticator,
 * Яндекс Ключом, Authy и другими приложениями.
 */
declare(strict_types=1);

if (!defined('MAYACHOK_ADMIN')) {
    http_response_code(403);
    exit('Forbidden');
}

const TOTP_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
const TOTP_PERIOD = 30;
const TOTP_DIGITS = 6;

function base32_encode(string $bytes): string
{
    $bits = '';
    $length = strlen($bytes);
    for ($i = 0; $i < $length; $i++) {
        $bits .= str_pad(decbin(ord($bytes[$i])), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        $out .= TOTP_ALPHABET[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
    }
    return $out;
}

function base32_decode(string $secret): string
{
    $secret = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $secret) ?? '');
    $bits = '';
    $length = strlen($secret);
    for ($i = 0; $i < $length; $i++) {
        $position = strpos(TOTP_ALPHABET, $secret[$i]);
        if ($position === false) {
            continue;
        }
        $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $out .= chr(bindec($byte));
        }
    }
    return $out;
}

function totp_code(string $secret, int $timeStep): string
{
    $key = base32_decode($secret);
    $hash = hash_hmac('sha1', pack('J', $timeStep), $key, true);
    $offset = ord($hash[19]) & 0x0F;
    $value = ((ord($hash[$offset]) & 0x7F) << 24)
        | ((ord($hash[$offset + 1]) & 0xFF) << 16)
        | ((ord($hash[$offset + 2]) & 0xFF) << 8)
        | (ord($hash[$offset + 3]) & 0xFF);
    return str_pad((string)($value % (10 ** TOTP_DIGITS)), TOTP_DIGITS, '0', STR_PAD_LEFT);
}

/**
 * Проверяет код с окном ±30 секунд.
 * $lastStep — последний использованный шаг: тот же код дважды не примут.
 * Возвращает номер шага или null.
 */
function totp_verify(string $secret, string $code, int $window = 1, ?int $lastStep = null): ?int
{
    $code = preg_replace('/[\s\-]+/', '', $code) ?? '';
    if (!preg_match('/^\d{6}$/', $code)) {
        return null;
    }
    $current = intdiv(time(), TOTP_PERIOD);
    for ($i = -$window; $i <= $window; $i++) {
        $step = $current + $i;
        if ($lastStep !== null && $step <= $lastStep) {
            continue;
        }
        if (hash_equals(totp_code($secret, $step), $code)) {
            return $step;
        }
    }
    return null;
}

function totp_new_secret(): string
{
    return base32_encode(random_bytes(20));
}

function totp_uri(string $secret, string $account, string $issuer = 'Маячок'): string
{
    return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account)
        . '?secret=' . $secret
        . '&issuer=' . rawurlencode($issuer)
        . '&algorithm=SHA1&digits=' . TOTP_DIGITS . '&period=' . TOTP_PERIOD;
}
