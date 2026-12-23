<?php
/**
 * Админка «Маячка» → Email-рассылка: письмо подписчикам, список, CSV, журнал.
 *
 * Отправка — mail() с HTML-шаблоном (кнопка «Читать на сайте» + «Отписаться»),
 * пауза 2 секунды между письмами. Подписчики: private/data/subscribers.json.
 * Журнал: private/logs/mail.log.
 */
declare(strict_types=1);

define('MAYACHOK_ADMIN', true);

require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/totp.php';
require __DIR__ . '/inc/auth.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/mailing.php';

if (admin_config() === null) {
    header('Location: ' . admin_base() . '/setup.php');
    exit;
}

$user = auth_user();
if ($user === null) {
    header('Location: ' . admin_url());
    exit;
}

/* ------------------------------------------------------------------ */
/*  Скачать CSV (только для вошедшего администратора)                   */
/* ------------------------------------------------------------------ */
if (($_GET['export'] ?? '') === 'csv') {
    mailing_library();
    $subscribers = subscribers_load();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="subscribers-' . date('Ymd-His') . '.csv"');
    header('Cache-Control: no-store');
    echo "\xEF\xBB\xBF"; // BOM, чтобы Excel корректно открыл кириллицу
    echo "Имя;Email;Дата подписки\r\n";
    foreach ($subscribers as $subscriber) {
        echo '"' . str_replace('"', '""', $subscriber['name']) . '";'
            . '"' . str_replace('"', '""', $subscriber['email']) . '";'
            . '"' . str_replace('"', '""', $subscriber['date']) . "\"\r\n";
    }
    exit;
}

/* ------------------------------------------------------------------ */
/*  Действия                                                            */
/* ------------------------------------------------------------------ */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_verify();
    $action = post('action');
    try {
        mailing_library();
        if ($action === 'send') {
            $subject = limit_text(post('subject'), 160);
            $text = sanitize_html((string)($_POST['text'] ?? ''));
            if ($subject === '') {
                throw new RuntimeException('Укажите тему письма.');
            }
            if (trim(html_to_text($text)) === '') {
                throw new RuntimeException('Добавьте текст письма (поле может быть пустым только до заполнения редактора).');
            }
            $stats = mailing_send_newsletter($subject, $text);
            if ($stats['total'] === 0) {
                flash_add('warning', 'Подписчиков пока нет — письмо отправлять некому.');
            } elseif ($stats['sent'] > 0 && $stats['failed'] === 0) {
                flash_add('ok', 'Письмо отправлено всем подписчикам: ' . $stats['sent'] . ' из ' . $stats['total'] . '.');
            } elseif ($stats['sent'] > 0) {
                flash_add('warning', 'Отправлено ' . $stats['sent'] . ' из ' . $stats['total'] . ', ошибок: ' . $stats['failed'] . '. Подробности — private/logs/mail.log.');
            } else {
                flash_add('error', 'Не удалось отправить письма (0 из ' . $stats['total'] . '). Проверьте работу mail() на хостинге; подробности — private/logs/mail.log.');
            }
        } elseif ($action === 'sub_delete') {
            $result = subscriber_remove(post('email'));
            if ($result['status'] === 'unsubscribed') {
                flash_add('ok', 'Подписчик удалён из списка.');
            } else {
                flash_add('warning', $result['message']);
            }
        }
    } catch (Throwable $e) {
        flash_add('error', $e->getMessage());
    }
    header('Location: ' . admin_base() . '/mailing.php');
    exit;
}

/* ------------------------------------------------------------------ */
/*  Страница                                                            */
/* ------------------------------------------------------------------ */
mailing_library();
$subscribers = subscribers_load();
$counts = admin_counts();
$logFile = mailer_log_file();
$logLines = [];
if (is_file($logFile)) {
    $raw = @file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    $logLines = array_slice($raw, -30);
}
$logLines = array_reverse($logLines);
$defaultSubject = 'Новости студии «Маячок»';

admin_head(
    'Рассылка',
    'mail',
    $user,
    $counts,
    '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.snow.css">'
);
?>
<section aria-labelledby="mailing-title">
    <div class="panel-head">
        <p class="eyebrow">Рассылка</p>
        <h1 id="mailing-title">📬 Email-рассылка</h1>
        <p class="lead">Письмо получат все, кто подписался на новости через сайт. Отправка идёт через <code>mail()</code> с HTML-шаблоном: заголовок, текст, кнопка «Читать на сайте» и ссылка «Отписаться». Между письмами — пауза 2 секунды. Журнал отправки — <code>private/logs/mail.log</code>.</p>
    </div>

    <div class="mail-stats">
        <div class="mail-stat">
            <span class="mail-stat__label">Подписчиков</span>
            <strong class="mail-stat__value"><?= count($subscribers) ?></strong>
        </div>
        <div class="mail-stat">
            <span class="mail-stat__label">Хранилище</span>
            <code class="mail-stat__file">private/data/subscribers.json</code>
        </div>
        <div class="mail-stat">
            <span class="mail-stat__label">Последнее письмо</span>
            <strong class="mail-stat__value mail-stat__value--sm"><?= $logLines !== [] ? e(limit_text($logLines[0], 90)) : 'ещё не отправляли' ?></strong>
        </div>
    </div>

    <form class="form" method="post" action="<?= e(admin_base() . '/mailing.php') ?>" id="post-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="send">

        <div class="card">
            <h2 class="card__title">Новое письмо</h2>
            <div class="form-grid">
                <label class="field field--wide">
                    <span>Тема</span>
                    <input type="text" name="subject" maxlength="160" required value="<?= e($defaultSubject) ?>" placeholder="Например: Новогодний мастер-класс в «Маячке»">
                </label>
            </div>
            <div class="field field--wide" style="margin-top:14px">
                <span>Текст письма <small>визуальный редактор Quill</small></span>
                <div class="editor-wrap rich-text" data-rich-text>
                    <div class="rich-editor" data-initial="" data-placeholder="Текст письма подписчикам…"></div>
                    <input type="hidden" name="text" value="">
                </div>
                <small>HTML очищается на сервере (белый список тегов). В каждом письме автоматически появятся кнопка «Читать на сайте» и ссылка «Отписаться».</small>
            </div>
        </div>

        <div class="form-actions blog-form-actions">
            <button class="btn btn--primary" type="submit"<?= $subscribers === [] ? ' disabled title="Пока нет подписчиков"' : '' ?>>📬 Разослать всем</button>
            <a class="btn btn--ghost" href="#subscribers">📋 Список подписчиков</a>
            <a class="btn btn--ghost" href="<?= e(admin_base() . '/mailing.php?export=csv') ?>">📥 Скачать CSV</a>
            <span class="form-hint"><?= $subscribers === [] ? 'Подписчиков пока нет: кнопка отправки станет активной после первой подписки на сайте.' : 'Писем будет отправлено: ' . count($subscribers) . '.' ?></span>
        </div>
    </form>

    <details class="card add-box" id="subscribers"<?= $subscribers === [] ? '' : ' open' ?>>
        <summary><span class="add-box__plus">📋</span> Список подписчиков <span class="muted">· <?= count($subscribers) ?></span></summary>
        <?php if ($subscribers === []): ?>
            <p class="form-hint">Подписчиков пока нет. Форма подписки есть на странице «Новости» и во всплывающем окне на сайте.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="adm-table">
                    <thead>
                        <tr><th>Имя</th><th>Email</th><th>Дата подписки</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($subscribers as $subscriber): ?>
                            <tr>
                                <td><?= $subscriber['name'] !== '' ? e($subscriber['name']) : '—' ?></td>
                                <td><?= e($subscriber['email']) ?></td>
                                <td><?= e($subscriber['date']) ?></td>
                                <td class="adm-table__actions">
                                    <form class="form form--inline" method="post" action="<?= e(admin_base() . '/mailing.php') ?>" data-confirm="Удалить подписчика <?= e($subscriber['email']) ?> из списка?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="sub_delete">
                                        <input type="hidden" name="email" value="<?= e($subscriber['email']) ?>">
                                        <button class="btn btn--ghost btn--sm btn--danger" type="submit">Удалить</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="form-hint">Этот же список можно выгрузить в CSV кнопкой выше (открывается в Excel, разделитель — точка с запятой).</p>
        <?php endif; ?>
    </details>

    <details class="card add-box">
        <summary><span class="add-box__plus">📜</span> Журнал отправки <span class="muted">· последние 30 записей</span></summary>
        <?php if ($logLines === []): ?>
            <p class="form-hint">Журнал пуст: писем ещё не отправляли. Файл: <code>private/logs/mail.log</code>.</p>
        <?php else: ?>
            <pre class="log-view"><?= e(implode("\n", $logLines)) ?></pre>
            <p class="form-hint">Полный журнал: <code>private/logs/mail.log</code>. Строки «fail» означают, что почтовый сервер хостинга не принял письмо.</p>
        <?php endif; ?>
    </details>
</section>

<script src="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.js"></script>
<script src="<?= e(admin_asset('rich-text.js')) ?>"></script>
<?php
admin_foot();
