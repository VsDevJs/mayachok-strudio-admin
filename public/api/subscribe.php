<?php
/**
 * AJAX-подписка на рассылку и отписка (без перезагрузки страницы).
 *
 * POST JSON: { "action": "subscribe", "name": "Анна", "email": "anna@example.com" }
 *            { "action": "unsubscribe", "email": "anna@example.com" }
 * Ответ: JSON { ok, status, message, subscribers }.
 * Хранение: private/data/subscribers.json (вне public).
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function api_respond(int $code, array $payload): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    api_respond(405, ['ok' => false, 'status' => 'error', 'message' => 'Метод не поддерживается.']);
}

$siteRoot = dirname(__DIR__);
$mailerFile = null;
foreach ([
    dirname($siteRoot) . '/private/inc/mailer.php',
    $siteRoot . '/private/inc/mailer.php',
] as $candidate) {
    if (is_file($candidate)) {
        $mailerFile = $candidate;
        break;
    }
}
if ($mailerFile === null) {
    api_respond(500, ['ok' => false, 'status' => 'error', 'message' => 'Почтовый модуль не найден (private/inc/mailer.php).']);
}
require $mailerFile;

$raw = (string)file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
    $data = $_POST;
}

$action = is_string($data['action'] ?? null) ? trim($data['action']) : '';
$email = is_string($data['email'] ?? null) ? trim($data['email']) : '';
$name = is_string($data['name'] ?? null) ? trim($data['name']) : '';

if ($action === 'subscribe') {
    $result = subscriber_add($email, $name);
    $ok = in_array($result['status'], ['added', 'exists'], true);
    api_respond($ok ? 200 : ($result['status'] === 'invalid' ? 422 : 500), [
        'ok' => $ok,
        'status' => $result['status'],
        'message' => $result['message'],
        'subscribers' => $result['subscribers'],
    ]);
}

if ($action === 'unsubscribe') {
    $result = subscriber_remove($email);
    $ok = in_array($result['status'], ['unsubscribed', 'not_found'], true);
    api_respond($ok ? 200 : ($result['status'] === 'invalid' ? 422 : 500), [
        'ok' => $ok,
        'status' => $result['status'],
        'message' => $result['message'],
        'subscribers' => $result['subscribers'],
    ]);
}

api_respond(400, ['ok' => false, 'status' => 'error', 'message' => 'Неизвестное действие.']);
