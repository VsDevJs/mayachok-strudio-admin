<?php
/**
 * Новости студии (blog.php): добавление, редактирование, удаление, рассылка.
 *
 * Медиа: фото → /img/blog/{post_id}/photo-N.jpg, видео → /video/blog/{post_id}/video-N.mp4
 * (обложка → /img/blog/{post_id}/cover.jpg). Посты хранятся в data/blog.json,
 * опубликованные — зеркалятся в data/content.json для сайта.
 *
 * У каждого фото/видео свои галочки соцсетей. Текст для соцсетей — анонс
 * (поле excerpt или авто-обрезка ~220 символов) либо полная новость.
 */
declare(strict_types=1);

if (!defined('MAYACHOK_ADMIN')) {
    http_response_code(403);
    exit('Forbidden');
}

function blog_redirect(string $query = ''): void
{
    $url = admin_base() . '/blog.php';
    header('Location: ' . ($query !== '' ? $url . '?' . $query : $url));
    exit;
}

/* ------------------------------------------------------------------ */
/*  Вспомогательные функции                                             */
/* ------------------------------------------------------------------ */

/** Следующий номер медиафайла в папке новости: photo-1, photo-2… / video-1, video-2… */
function blog_next_media_number(string $dir, string $prefix): int
{
    $max = 0;
    foreach (glob($dir . '/' . $prefix . '-*') ?: [] as $path) {
        if (preg_match('/^' . preg_quote($prefix, '/') . '-(\d+)\./i', basename($path), $m)) {
            $max = max($max, (int)$m[1]);
        }
    }
    return $max + 1;
}

function blog_find_post(array $posts, string $id): ?array
{
    foreach ($posts as $post) {
        if ($post['id'] === $id) {
            return $post;
        }
    }
    return null;
}

/**
 * Файлы, загруженные в строки формы с индексами: photo_file[0], photo_file[1]…
 * @return array<int, array{name:string,type:string,tmp_name:string,error:int,size:int}>
 */
function blog_indexed_uploads(string $field): array
{
    $files = $_FILES[$field] ?? null;
    if (!is_array($files) || !is_array($files['name'] ?? null)) {
        return [];
    }
    $rows = [];
    foreach ($files['name'] as $index => $name) {
        $rows[(int)$index] = [
            'name' => (string)$name,
            'type' => (string)($files['type'][$index] ?? ''),
            'tmp_name' => (string)($files['tmp_name'][$index] ?? ''),
            'error' => (int)($files['error'][$index] ?? UPLOAD_ERR_NO_FILE),
            'size' => (int)($files['size'][$index] ?? 0),
        ];
    }
    return $rows;
}

/** Карта соцсетей из чекбоксов строки формы: photo_social[0][telegram]=1 … */
function blog_row_social(string $field, int $index): array
{
    $raw = $_POST[$field][$index] ?? [];
    return normalize_network_map(is_array($raw) ? $raw : [], false);
}

/** Все файлы, которые пользователь приложил к форме (для проверки 50 МБ). */
function blog_upload_entries(): array
{
    $entries = [];
    foreach (blog_indexed_uploads('photo_file') as $file) {
        if ((int)$file['error'] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $entries[] = ['label' => 'Фото «' . trim((string)$file['name']) . '»', 'file' => $file];
    }
    foreach (blog_indexed_uploads('video_file') as $file) {
        if ((int)$file['error'] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $entries[] = ['label' => 'Видео «' . trim((string)$file['name']) . '»', 'file' => $file];
    }
    foreach (uploaded_files('cover_file') as $file) {
        if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $entries[] = ['label' => 'Обложка «' . trim((string)$file['name']) . '»', 'file' => $file];
    }
    return $entries;
}

/**
 * Проверка размеров до сохранения: каждый файл — не больше 50 МБ,
 * и вся загрузка целиком — не больше 50 МБ.
 */
function blog_validate_uploads(): void
{
    $total = 0;
    foreach (blog_upload_entries() as $entry) {
        $file = $entry['file'];
        $error = (int)$file['error'];
        if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new RuntimeException(
                $entry['label'] . ': ' . upload_error_message($error)
                . '. Уменьшите файл или попросите хостинг увеличить лимиты PHP.'
            );
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException($entry['label'] . ': ' . upload_error_message($error));
        }
        $size = (int)($file['size'] ?? 0);
        if ($size > BLOG_UPLOAD_LIMIT_BYTES) {
            throw new RuntimeException(
                $entry['label'] . ' весит ' . human_filesize($size) . ' — это больше лимита '
                . human_filesize(BLOG_UPLOAD_LIMIT_BYTES) . ' на один файл.'
            );
        }
        $total += $size;
    }
    if ($total > BLOG_UPLOAD_LIMIT_BYTES) {
        throw new RuntimeException(
            'Суммарный размер файлов в этой загрузке — ' . human_filesize($total) . ', это больше лимита '
            . human_filesize(BLOG_UPLOAD_LIMIT_BYTES) . '. Уменьшите файлы или загрузите их по частям.'
        );
    }
}

/** Соцсети, отмеченные в форме на уровне новости. */
function blog_posted_networks(): array
{
    $raw = $_POST['networks'] ?? [];
    $raw = is_array($raw) ? array_map('strval', $raw) : [];
    $map = [];
    foreach (social_networks() as $network) {
        $map[$network] = in_array($network, $raw, true);
    }
    return $map;
}

/* ------------------------------------------------------------------ */
/*  Действия                                                            */
/* ------------------------------------------------------------------ */

function blog_action_save(): void
{
    $posts = blog_posts_load();
    $postedId = post('id');
    $isNew = $postedId === '';
    $existing = null;
    $existingIndex = null;

    if (!$isNew) {
        foreach ($posts as $index => $item) {
            if ($item['id'] === $postedId) {
                $existing = $item;
                $existingIndex = $index;
                break;
            }
        }
        if ($existing === null) {
            throw new RuntimeException('Новость не найдена — возможно, её уже удалили.');
        }
    }

    $title = limit_text(post('title'), 160);
    if ($title === '') {
        throw new RuntimeException('Укажите заголовок новости.');
    }
    $dateRaw = post('date');
    $date = normalize_date($dateRaw) !== '' ? $dateRaw : date('Y-m-d');
    $text = sanitize_html((string)($_POST['text'] ?? ''));
    if ($text === '') {
        throw new RuntimeException('Добавьте текст новости — без него новость не сохранить.');
    }
    $excerpt = limit_text(trim((string)($_POST['excerpt'] ?? '')), 600);
    $socialMode = post('social_mode') === 'full' ? 'full' : 'announce';
    $social = blog_posted_networks();

    // Категории новостей (data/categories.json): в новости можно отметить несколько.
    $allowedCategoryIds = array_column(array_slice(news_categories_load(), 1), 'id');
    $postedCategoryIds = is_array($_POST['categories'] ?? null) ? array_map('strval', $_POST['categories']) : [];
    $categories = array_values(array_intersect($allowedCategoryIds, $postedCategoryIds));

    // В форме перед чекбоксами стоят hidden-поля со значением 0, поэтому важно именно значение:
    // отмеченный чекбокс приходит последним как «1», снятый — как «0».
    $published = post('published') === '1';
    $pinned = post('pinned') === '1';
    $pinnedOrder = max(0, (int)post('pinned_order', '0'));

    // Проверка размеров до любых изменений на диске (лимит — 50 МБ).
    blog_validate_uploads();

    if ($isNew) {
        $ids = array_flip(array_column($posts, 'id'));
        $id = unique_id(substr($date . '-' . (slugify($title) ?: 'news'), 0, 60), $ids);
    } else {
        $id = $existing['id'];
    }

    $imgDir = BLOG_IMG_DIR . '/' . $id;
    $videoDir = BLOG_VIDEO_DIR . '/' . $id;
    $uploadedNow = [];

    try {
        // 1. Уже загруженные медиа: подписи, галочки соцсетей и удаление.
        $media = [];
        $srcList = is_array($_POST['media_src'] ?? null) ? $_POST['media_src'] : [];
        $typeList = is_array($_POST['media_type'] ?? null) ? $_POST['media_type'] : [];
        $captionList = is_array($_POST['media_caption'] ?? null) ? $_POST['media_caption'] : [];
        $socialList = is_array($_POST['media_social'] ?? null) ? $_POST['media_social'] : [];
        $removeList = is_array($_POST['media_remove'] ?? null) ? $_POST['media_remove'] : [];
        $posterList = is_array($_POST['media_poster'] ?? null) ? $_POST['media_poster'] : [];

        foreach ($srcList as $index => $src) {
            if (isset($removeList[$index])) {
                continue;
            }
            $src = trim((string)$src);
            if (!is_safe_media_url($src)) {
                continue;
            }
            $type = (($typeList[$index] ?? 'photo') === 'video') ? 'video' : 'photo';
            $item = [
                'type' => $type,
                'src' => $src,
                'caption' => limit_text(trim((string)($captionList[$index] ?? '')), 400),
                'social' => normalize_network_map(is_array($socialList[$index] ?? null) ? $socialList[$index] : [], false),
            ];
            $oldPoster = trim((string)($posterList[$index] ?? ''));
            if ($type === 'video' && is_safe_media_url($oldPoster)) {
                $item['poster'] = $oldPoster;
            }
            $media[] = $item;
        }

        // 2. Новые фото (строки формы) → /img/blog/{id}/photo-N.jpg (GD: до 1200px, 85%).
        $photoCaptionList = is_array($_POST['photo_caption'] ?? null) ? $_POST['photo_caption'] : [];
        foreach (blog_indexed_uploads('photo_file') as $rowIndex => $file) {
            if ((int)$file['error'] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $number = blog_next_media_number($imgDir, 'photo');
            $url = store_photo($file, $imgDir, '/img/blog/' . $id, 'photo-' . $number, BLOG_UPLOAD_LIMIT_BYTES);
            $uploadedNow[] = $url;
            $media[] = [
                'type' => 'photo',
                'src' => $url,
                'caption' => limit_text(trim((string)($photoCaptionList[$rowIndex] ?? '')), 400),
                'social' => blog_row_social('photo_social', (int)$rowIndex),
            ];
        }

        // 3. Новые видео (строки формы) → /video/blog/{id}/video-N.mp4 (FFmpeg: 720p, H.264, CRF 28, AAC).
        $videoCaptionList = is_array($_POST['video_caption'] ?? null) ? $_POST['video_caption'] : [];
        foreach (blog_indexed_uploads('video_file') as $rowIndex => $file) {
            if ((int)$file['error'] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $number = blog_next_media_number($videoDir, 'video');
            $url = store_video($file, $videoDir, '/video/blog/' . $id, 'video-' . $number, BLOG_UPLOAD_LIMIT_BYTES);
            $uploadedNow[] = $url;
            $media[] = [
                'type' => 'video',
                'src' => $url,
                'caption' => limit_text(trim((string)($videoCaptionList[$rowIndex] ?? '')), 400),
                'social' => blog_row_social('video_social', (int)$rowIndex),
            ];
        }

        // 4. Обложка: новый файл, сброс или прежняя; по умолчанию — первое фото.
        $cover = trim((string)($_POST['cover_current'] ?? ''));
        if (!is_safe_media_url($cover)) {
            $cover = '';
        }
        $coverFiles = uploaded_files('cover_file');
        if ($coverFiles !== [] && (int)($coverFiles[0]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $cover = store_photo($coverFiles[0], $imgDir, '/img/blog/' . $id, 'cover', BLOG_UPLOAD_LIMIT_BYTES);
            $uploadedNow[] = $cover;
        } elseif (isset($_POST['cover_reset'])) {
            $cover = '';
        }
        if ($cover === '') {
            foreach ($media as $item) {
                if ($item['type'] === 'photo') {
                    $cover = $item['src'];
                    break;
                }
            }
        }

        // 5. Сохранение: blog.json + зеркало опубликованных постов в content.json.
        $oldMedia = $existing['media'] ?? [];
        $oldCover = $existing['cover'] ?? '';
        $post = [
            'id' => $id,
            'title' => $title,
            'date' => $date,
            'text' => $text,
            'excerpt' => $excerpt,
            'social_mode' => $socialMode,
            'social' => $social,
            'social_sent' => $existing['social_sent'] ?? [],
            'categories' => $categories,
            'mail_sent_at' => $existing['mail_sent_at'] ?? '',
            'media' => $media,
            'cover' => $cover,
            'pinned' => $pinned,
            'pinned_order' => $pinnedOrder,
            'published' => $published,
            'createdAt' => $existing['createdAt'] ?? iso_now(),
            'updatedAt' => iso_now(),
        ];
        if ($existingIndex !== null) {
            $posts[$existingIndex] = $post;
        } else {
            $posts[] = $post;
            // Запоминаем индекс нового поста: ниже в него запишутся отметки о рассылке.
            $existingIndex = count($posts) - 1;
        }
        blog_posts_save($posts);

        // Удаляем файлы, которые больше не используются постом.
        $removed = [];
        foreach ($oldMedia as $item) {
            $removed[] = $item['src'];
            if (!empty($item['poster'])) {
                $removed[] = $item['poster'];
            }
        }
        $removed[] = $oldCover;
        $removed = array_values(array_diff(array_unique($removed), array_merge(array_column($media, 'src'), [$cover])));
        delete_media_if_unused($removed);
        remove_dir_if_empty($imgDir);
        remove_dir_if_empty($videoDir);

        flash_add('ok', $isNew ? 'Новость «' . $title . '» создана.' : 'Новость «' . $title . '» сохранена.');

        // 6. Рассылка в соцсети: только в отмеченные сети, каждая — отдельным запросом.
        //    Любая ошибка здесь не отменяет сохранение новости.
        $hasNetworks = in_array(true, $social, true);
        if (!$published) {
            if ($hasNetworks) {
                flash_add('warning', 'Новость сохранена как черновик — рассылка не выполнялась. Опубликуйте новость, чтобы отправить её в соцсети.');
            }
        } elseif (!$hasNetworks) {
            flash_add('ok', 'Соцсети не отмечены — новость опубликована только на сайте.');
        } else {
            try {
                $previousSent = is_array($post['social_sent'] ?? null) ? $post['social_sent'] : [];
                $dispatched = social_dispatch($post, $previousSent);
                $sentNow = [];
                $skipped = [];
                $failed = [];
                foreach ($dispatched['results'] as $result) {
                    $name = social_platform_title((string)$result['platform']);
                    if (!empty($result['ok']) && !empty($result['skipped'])) {
                        $skipped[] = $name;
                    } elseif (!empty($result['ok'])) {
                        $sentNow[] = $name;
                    } else {
                        $failed[] = $name . ' — ' . $result['message'];
                    }
                }
                if ($sentNow !== []) {
                    flash_add('ok', 'Рассылка: ' . implode(', ', $sentNow) . ' — текст ' . ($socialMode === 'full' ? 'новости' : 'анонса') . ' отправлен.');
                }
                if ($skipped !== []) {
                    flash_add('ok', 'Без изменений с прошлой отправки: ' . implode(', ', $skipped) . ' — повторно не отправляли.');
                }
                if ($failed !== []) {
                    flash_add('warning', 'Рассылка не удалась: ' . implode('; ', $failed) . '. Новость при этом сохранена на сайте.');
                }
                if ($dispatched['sent'] !== $previousSent) {
                    $post['social_sent'] = $dispatched['sent'];
                    if ($existingIndex !== null) {
                        $posts[$existingIndex] = $post;
                    }
                    blog_posts_save($posts);
                }
            } catch (Throwable $e) {
                social_log('post=' . $id . ' dispatch_error="' . $e->getMessage() . '"');
                flash_add('warning', 'Рассылка не удалась: ' . $e->getMessage() . '. Новость сохранена на сайте.');
            }
        }

        // 7. Рассылка по почте подписчикам — только для опубликованной новости и по галочке.
        if ($published && post('send_mail') === '1') {
            try {
                $mailStats = mailing_send_new_post($post);
                if ($mailStats['total'] === 0) {
                    flash_add('warning', 'Подписчиков пока нет — письмо отправлять некому.');
                } elseif ($mailStats['sent'] > 0) {
                    flash_add('ok', 'Письмо подписчикам: отправлено ' . $mailStats['sent'] . ' из ' . $mailStats['total']
                        . ($mailStats['failed'] > 0 ? ', ошибок: ' . $mailStats['failed'] : '') . '.');
                } else {
                    flash_add('warning', 'Письмо подписчикам не отправлено (ошибок: ' . $mailStats['failed'] . '). Подробности — private/logs/mail.log.');
                }
                if ($mailStats['sent'] > 0 || $mailStats['failed'] > 0) {
                    $post['mail_sent_at'] = iso_now();
                    if ($existingIndex !== null) {
                        $posts[$existingIndex] = $post;
                    }
                    blog_posts_save($posts);
                }
            } catch (Throwable $e) {
                flash_add('warning', 'Письмо подписчикам не отправлено: ' . $e->getMessage());
            }
        }

        blog_redirect('edit=' . rawurlencode($id));
    } catch (Throwable $e) {
        foreach ($uploadedNow as $url) {
            delete_media_file($url);
        }
        throw $e;
    }
}

function blog_action_delete(): void
{
    $posts = blog_posts_load();
    $id = post('id');
    $removed = [];
    $found = false;

    foreach ($posts as $index => $post) {
        if ($post['id'] !== $id) {
            continue;
        }
        $found = true;
        $removed[] = $post['cover'] ?? '';
        foreach ($post['media'] as $item) {
            $removed[] = $item['src'];
            if (!empty($item['poster'])) {
                $removed[] = $item['poster'];
            }
        }
        // Заодно подчищаем все файлы из папок этой новости.
        foreach (glob(BLOG_IMG_DIR . '/' . $id . '/*') ?: [] as $file) {
            $removed[] = '/img/blog/' . $id . '/' . basename($file);
        }
        foreach (glob(BLOG_VIDEO_DIR . '/' . $id . '/*') ?: [] as $file) {
            $removed[] = '/video/blog/' . $id . '/' . basename($file);
        }
        array_splice($posts, $index, 1);
        break;
    }

    if (!$found) {
        flash_add('warning', 'Новость не найдена.');
        return;
    }

    blog_posts_save($posts);
    delete_media_if_unused($removed);
    remove_dir_if_empty(BLOG_IMG_DIR . '/' . $id);
    remove_dir_if_empty(BLOG_VIDEO_DIR . '/' . $id);
    flash_add('ok', 'Новость удалена вместе с медиафайлами.');
}

function blog_handle_action(string $action): void
{
    csrf_verify();
    try {
        if ($action === 'post_save') {
            blog_action_save(); // при успехе сам делает редирект
            return;
        }
        if ($action === 'post_delete') {
            blog_action_delete();
        }
    } catch (Throwable $e) {
        flash_add('error', $e->getMessage());
    }
    blog_redirect(action_return());
}

/* ------------------------------------------------------------------ */
/*  Интерфейс: список новостей                                          */
/* ------------------------------------------------------------------ */

function blog_post_excerpt(array $post, int $length = 200): string
{
    $plain = html_to_text((string)($post['text'] ?? ''));
    return $plain === '' ? '' : limit_text($plain, $length);
}

function blog_render_list(array $posts, array $counts, string $user): void
{
    $blogUrl = admin_base() . '/blog.php';
    $ordered = sort_posts($posts);
    $catLabels = [];
    foreach (news_categories_load() as $category) {
        $catLabels[$category['id']] = $category['label'];
    }

    admin_head('Новости', 'news', $user, $counts);
    ?>
    <section aria-labelledby="blog-admin-title">
        <div class="panel-head">
            <p class="eyebrow">Новости</p>
            <h1 id="blog-admin-title">Новости студии</h1>
            <p class="lead">Лента новостей на сайте. Закреплённые посты показываются первыми (по порядку закрепления), остальные — по дате, новые сверху. Черновики на сайте не видны.</p>
        </div>

        <p class="blog-toolbar">
            <a class="btn btn--primary" href="<?= e($blogUrl) ?>?new=1"><span class="add-box__plus">+</span> Добавить новость</a>
            <a class="btn btn--ghost" href="<?= e(admin_base() . '/categories.php') ?>">Категории новостей</a>
            <a class="btn btn--ghost" href="<?= e(site_url('')) ?>#news" target="_blank" rel="noopener">Открыть раздел на сайте ↗</a>
        </p>

        <?php if ($ordered === []): ?>
            <div class="empty-state">Новостей пока нет — добавьте первую.</div>
        <?php else: ?>
            <div class="media-list">
                <?php foreach ($ordered as $post): ?>
                    <?php
                    $thumb = $post['cover'] ?? '';
                    if ($thumb === '') {
                        foreach ($post['media'] as $item) {
                            $thumb = $item['type'] === 'video' ? ($item['poster'] ?? '') : $item['src'];
                            if ($thumb !== '') {
                                break;
                            }
                        }
                    }
                    $photos = 0;
                    $videos = 0;
                    foreach ($post['media'] as $item) {
                        $item['type'] === 'video' ? $videos++ : $photos++;
                    }
                    $netLabels = [];
                    foreach (social_networks() as $network) {
                        if (!empty($post['social'][$network])) {
                            $netLabels[] = social_platform_title($network);
                        }
                    }
                    ?>
                    <article class="media-card media-card--post<?= !empty($post['pinned']) ? ' is-featured' : '' ?>">
                        <div class="media-card__thumb">
                            <?php if ($thumb !== ''): ?>
                                <img src="<?= e(media_url($thumb)) ?>" alt="" loading="lazy">
                            <?php endif; ?>
                            <?php if (!empty($post['pinned'])): ?><span class="media-card__star" title="Закреплено">★</span><?php endif; ?>
                        </div>
                        <div class="media-card__body">
                            <header class="media-card__head">
                                <h3><?= e($post['title']) ?></h3>
                                <p class="badges">
                                    <?php if (!empty($post['published'])): ?>
                                        <span class="badge badge--ok">Опубликована</span>
                                    <?php else: ?>
                                        <span class="badge badge--draft">Черновик</span>
                                    <?php endif; ?>
                                    <?php if (!empty($post['pinned'])): ?>
                                        <span class="badge badge--star">★ Закреплена · порядок <?= (int)$post['pinned_order'] ?></span>
                                    <?php endif; ?>
                                    <span class="badge"><?= e((new DateTimeImmutable($post['date']))->format('d.m.Y')) ?></span>
                                    <span class="badge">Фото: <?= $photos ?> · Видео: <?= $videos ?></span>
                                    <?php if (!empty($post['categories'])): ?>
                                        <?php $postCatLabels = []; foreach ($post['categories'] as $catId) { $postCatLabels[] = $catLabels[$catId] ?? $catId; } ?>
                                        <span class="badge">Категории: <?= e(implode(', ', $postCatLabels)) ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($post['mail_sent_at'])): ?>
                                        <span class="badge badge--ok">Письмо подписчикам: <?= e(format_dt($post['mail_sent_at'])) ?></span>
                                    <?php endif; ?>
                                    <?php if ($netLabels !== []): ?>
                                        <span class="badge">Соцсети: <?= e(implode(', ', $netLabels)) ?></span>
                                    <?php endif; ?>
                                </p>
                            </header>
                            <p class="media-card__text"><?= e(blog_post_excerpt($post)) ?></p>
                            <div class="media-card__footer">
                                <span class="meta">id: <?= e($post['id']) ?> · обновлено <?= e(format_dt($post['updatedAt'] ?? '')) ?></span>
                                <span class="blog-card-actions">
                                    <a class="btn btn--primary btn--sm" href="<?= e($blogUrl . '?edit=' . rawurlencode($post['id'])) ?>">Редактировать</a>
                                    <form class="form form--inline" method="post" action="<?= e($blogUrl) ?>" data-confirm="Удалить новость «<?= e($post['title']) ?>» вместе с медиафайлами?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="post_delete">
                                        <input type="hidden" name="return" value="">
                                        <input type="hidden" name="id" value="<?= e($post['id']) ?>">
                                        <button class="btn btn--ghost btn--sm btn--danger" type="submit">Удалить</button>
                                    </form>
                                </span>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php
    admin_foot();
}

/* ------------------------------------------------------------------ */
/*  Интерфейс: форма добавления / редактирования                        */
/* ------------------------------------------------------------------ */

/** Три маленькие галочки соцсетей для медиафайла. */
function blog_social_checks(string $namePrefix, array $selected): string
{
    $html = '';
    foreach (social_networks() as $network) {
        $checked = !empty($selected[$network]) ? ' checked' : '';
        $html .= '<label class="check check--net"><input type="checkbox" name="' . e($namePrefix) . '[' . e($network) . ']" value="1"' . $checked . '><span>' . e(social_platform_title($network)) . '</span></label>';
    }
    return $html;
}

/** Строка загрузки нового файла (фото или видео): файл, подпись, галочки соцсетей. */
function blog_upload_row(string $kind, string $index): string
{
    $isVideo = $kind === 'video';
    $fileField = $isVideo ? 'video_file' : 'photo_file';
    $captionField = $isVideo ? 'video_caption' : 'photo_caption';
    $socialField = $isVideo ? 'video_social' : 'photo_social';
    $accept = $isVideo
        ? 'video/mp4,video/webm,video/quicktime,video/x-m4v,.mp4,.webm,.m4v,.mov'
        : 'image/jpeg,image/png,image/webp,image/gif,image/avif';
    $placeholder = $isVideo ? 'Подпись к видео (необязательно)' : 'Подпись к фото (необязательно)';
    $typeLabel = $isVideo ? 'Видео' : 'Фото';
    $allSelected = array_fill_keys(social_networks(), true);

    ob_start();
    ?>
    <div class="upload-row" data-upload-row data-kind="<?= e($kind) ?>">
        <div class="upload-row__main">
            <input type="file" name="<?= e($fileField) ?>[<?= e($index) ?>]" accept="<?= e($accept) ?>" data-file-input data-max-bytes="<?= (int)BLOG_UPLOAD_LIMIT_BYTES ?>" aria-label="<?= e($typeLabel) ?>: выбрать файл">
            <button type="button" class="upload-row__remove" data-upload-remove aria-label="Убрать эту строку" title="Убрать строку">×</button>
        </div>
        <p class="upload-row__meta" data-file-meta></p>
        <input type="text" name="<?= e($captionField) ?>[<?= e($index) ?>]" maxlength="400" placeholder="<?= e($placeholder) ?>" aria-label="<?= e($typeLabel) ?>: подпись">
        <div class="upload-row__social" role="group" aria-label="Куда отправить этот файл">
            <span class="upload-row__social-label">Отправить в соцсети:</span>
            <?= blog_social_checks($socialField . '[' . $index . ']', $allSelected) ?>
        </div>
    </div>
    <?php
    return (string)ob_get_clean();
}

function blog_render_form(?array $editPost, array $counts, string $user): void
{
    $blogUrl = admin_base() . '/blog.php';
    $isEdit = is_array($editPost);
    $post = $editPost ?? [
        'id' => '',
        'title' => '',
        'date' => date('Y-m-d'),
        'text' => '',
        'categories' => [],
        'excerpt' => '',
        'social_mode' => 'announce',
        'social' => ['telegram' => true, 'vk' => true, 'instagram' => false],
        'social_sent' => [],
        'media' => [],
        'cover' => '',
        'pinned' => false,
        'pinned_order' => 1,
        'published' => true,
    ];
    $media = is_array($post['media'] ?? null) ? $post['media'] : [];
    $postNetworks = normalize_network_map($post['social'] ?? [], false);
    $sentMarks = is_array($post['social_sent'] ?? null) ? $post['social_sent'] : [];
    $socialMode = ($post['social_mode'] ?? 'announce') === 'full' ? 'full' : 'announce';
    $postCategories = is_array($post['categories'] ?? null) ? $post['categories'] : [];
    $formCategories = array_values(array_filter(
        news_categories_load(),
        static fn (array $category): bool => $category['id'] !== NEWS_ALL_CATEGORY['id']
    ));
    $subscriberCount = count(subscribers_load_admin());
    $sitePostBase = site_absolute_url('/#news/');
    $postIdForUrl = (string)($post['id'] ?? '');

    admin_head(
        $isEdit ? 'Редактирование новости' : 'Новая новость',
        'news',
        $user,
        $counts,
        '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.snow.css">'
    );
    ?>
    <section aria-labelledby="blog-form-title">
        <div class="panel-head">
            <p class="eyebrow"><a class="adm-link" href="<?= e($blogUrl) ?>">← Все новости</a></p>
            <h1 id="blog-form-title"><?= $isEdit ? 'Редактирование новости' : 'Новая новость' ?></h1>
            <p class="lead">Текст редактируется в визуальном редакторе и сохраняется как HTML. Медиафайлы и обложка попадают в папки этой новости, а сам пост — в <code>data/blog.json</code> и <code>data/content.json</code>.</p>
        </div>

        <form class="form" method="post" action="<?= e($blogUrl) ?>" enctype="multipart/form-data" id="post-form" data-site-post-base="<?= e($sitePostBase) ?>" data-post-id="<?= e($postIdForUrl) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="post_save">
            <input type="hidden" name="return" value="">
            <input type="hidden" name="id" value="<?= e($post['id']) ?>">

            <div class="card">
                <h2 class="card__title">Основное</h2>
                <div class="form-grid">
                    <label class="field field--wide">
                        <span>Заголовок</span>
                        <input type="text" name="title" id="post-title" maxlength="160" required value="<?= e($post['title']) ?>" placeholder="Например: Новогодний мастер-класс">
                    </label>
                    <label class="field field--small">
                        <span>Дата</span>
                        <input type="date" name="date" value="<?= e($post['date']) ?>" required>
                        <small>Можно указать вручную — например, старую дату при повторной публикации.</small>
                    </label>
                    <?php if ($isEdit): ?>
                        <div class="field field--small">
                            <span>Адрес новости</span>
                            <input type="text" value="<?= e($post['id']) ?>" readonly>
                            <small>id поста; используется в папках медиа и ссылке <code>#news/…</code>.</small>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card">
                <h2 class="card__title">Текст новости</h2>
                <div class="field field--wide">
                    <span>Текст <small>визуальный редактор Quill</small></span>
                    <div class="editor-wrap">
                        <div id="editor" data-initial="<?= e($post['text']) ?>"></div>
                    </div>
                    <input type="hidden" name="text" id="post-text" value="<?= e($post['text']) ?>">
                    <small>На сайте HTML очищается сервером: разрешены абзацы, заголовки, списки, ссылки, выделение и цитаты. На странице выводится как HTML.</small>
                </div>
            </div>

            <div class="card">
                <h2 class="card__title">Медиа: фото и видео</h2>

                <?php if ($media !== []): ?>
                    <p class="form-hint">Уже загруженные файлы. Подписи можно изменить, отметить, в какие соцсети отправлять файл, или удалить его (файл исчезнет с сайта, если больше нигде не используется).</p>
                    <div class="blog-media-list">
                        <?php foreach ($media as $index => $item): ?>
                            <?php
                            $isVideo = ($item['type'] ?? 'photo') === 'video';
                            $itemSocial = normalize_network_map($item['social'] ?? [], true);
                            ?>
                            <article class="blog-media<?= $isVideo ? ' blog-media--video' : '' ?>">
                                <div class="blog-media__thumb">
                                    <?php if ($isVideo): ?>
                                        <video src="<?= e(media_url($item['src'])) ?>" <?= !empty($item['poster']) ? 'poster="' . e(media_url($item['poster'])) . '"' : '' ?> controls preload="metadata" muted></video>
                                    <?php else: ?>
                                        <a href="<?= e(media_url($item['src'])) ?>" target="_blank" rel="noopener"><img src="<?= e(media_url($item['src'])) ?>" alt="" loading="lazy"></a>
                                    <?php endif; ?>
                                </div>
                                <div class="blog-media__body">
                                    <input type="hidden" name="media_src[<?= (int)$index ?>]" value="<?= e($item['src']) ?>">
                                    <input type="hidden" name="media_type[<?= (int)$index ?>]" value="<?= $isVideo ? 'video' : 'photo' ?>">
                                    <?php if ($isVideo && !empty($item['poster'])): ?>
                                        <input type="hidden" name="media_poster[<?= (int)$index ?>]" value="<?= e($item['poster']) ?>">
                                    <?php endif; ?>
                                    <p class="badges"><span class="badge"><?= $isVideo ? 'Видео' : 'Фото' ?></span><span class="meta"><?= e($item['src']) ?></span></p>
                                    <label class="field">
                                        <span>Подпись</span>
                                        <input type="text" name="media_caption[<?= (int)$index ?>]" maxlength="400" value="<?= e($item['caption'] ?? '') ?>" placeholder="Подпись под фото или видео">
                                    </label>
                                    <div class="media-social" role="group" aria-label="Куда отправить этот файл">
                                        <span class="upload-row__social-label">Отправить в соцсети:</span>
                                        <?= blog_social_checks('media_social[' . (int)$index . ']', $itemSocial) ?>
                                    </div>
                                    <label class="check">
                                        <input type="checkbox" name="media_remove[<?= (int)$index ?>]" value="1">
                                        <span>Удалить из новости</span>
                                    </label>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="upload-zone">
                    <h3 class="upload-zone__title">Добавить новые файлы</h3>
                    <p class="form-hint">Нажмите «+ Ещё фото» или «+ Ещё видео», чтобы добавить строку. В каждой строке — свой файл, своя подпись и свои галочки соцсетей. Файлы сохраняются в <code>/img/blog/<?= $isEdit ? e($post['id']) : '{id}' ?>/</code> и <code>/video/blog/<?= $isEdit ? e($post['id']) : '{id}' ?>/</code>.</p>

                    <div class="upload-group" data-upload-group="photo">
                        <p class="upload-group__label">Фотографии <small>GD: ширина до 1200px, качество 85%</small></p>
                        <div class="upload-rows" data-upload-rows="photo" data-next-index="1">
                            <?= blog_upload_row('photo', '0') ?>
                        </div>
                        <button type="button" class="upload-add" data-upload-add="photo">+ Ещё фото</button>
                        <template id="photo-row-template"><?= blog_upload_row('photo', '__INDEX__') ?></template>
                    </div>

                    <div class="upload-group" data-upload-group="video">
                        <p class="upload-group__label">Видео <small>MP4, WebM, M4V, MOV · FFmpeg: 720p, H.264, CRF 28, AAC</small></p>
                        <div class="upload-rows" data-upload-rows="video" data-next-index="1">
                            <?= blog_upload_row('video', '0') ?>
                        </div>
                        <button type="button" class="upload-add" data-upload-add="video">+ Ещё видео</button>
                        <template id="video-row-template"><?= blog_upload_row('video', '__INDEX__') ?></template>
                    </div>

                    <p class="upload-limit" role="note">
                        Ограничение: каждый файл — не больше <strong>50 МБ</strong>, и все файлы в одной загрузке — суммарно не больше <strong>50 МБ</strong>.
                        Лимиты сервера: upload_max_filesize = <?= e((string)ini_get('upload_max_filesize')) ?>, post_max_size = <?= e((string)ini_get('post_max_size')) ?>.
                    </p>
                    <p class="upload-error" data-upload-error role="alert" hidden></p>
                </div>
            </div>

            <div class="card">
                <h2 class="card__title">Обложка</h2>
                <div class="form-grid">
                    <div class="field">
                        <span>Текущая обложка</span>
                        <?php if ($post['cover'] !== ''): ?>
                            <div class="blog-cover-preview">
                                <img src="<?= e(media_url($post['cover'])) ?>" alt="Обложка новости">
                            </div>
                        <?php else: ?>
                            <p class="form-hint">Не задана — будет выбрано первое фото новости.</p>
                        <?php endif; ?>
                    </div>
                    <div class="form-grid" style="align-content:start">
                        <label class="field field--wide">
                            <span>Загрузить новую обложку</span>
                            <input type="file" name="cover_file" accept="image/jpeg,image/png,image/webp,image/gif,image/avif" data-file-input data-max-bytes="<?= (int)BLOG_UPLOAD_LIMIT_BYTES ?>">
                            <small>Сохраняется как /img/blog/<?= $isEdit ? e($post['id']) : '{id}' ?>/cover.jpg. Если не выбирать файл, обложка останется прежней.</small>
                        </label>
                        <label class="check">
                            <input type="hidden" name="cover_current" value="<?= e($post['cover']) ?>">
                            <input type="checkbox" name="cover_reset" value="1">
                            <span>Сбросить обложку (использовать первое фото новости)</span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="card">
                <h2 class="card__title">Публикация</h2>
                <div class="form-grid">
                    <label class="check">
                        <input type="hidden" name="published" value="0">
                        <input type="checkbox" name="published" value="1" <?= !empty($post['published']) ? 'checked' : '' ?>>
                        <span>Опубликована <small>(снять галочку — черновик, на сайте не виден)</small></span>
                    </label>
                    <label class="check">
                        <input type="hidden" name="pinned" value="0">
                        <input type="checkbox" name="pinned" value="1" <?= !empty($post['pinned']) ? 'checked' : '' ?>>
                        <span>Закрепить (pinned) — пост вверху ленты</span>
                    </label>
                    <label class="field field--small">
                        <span>Порядок закрепления</span>
                        <input type="number" name="pinned_order" min="0" step="1" value="<?= (int)($post['pinned_order'] ?? 1) ?>">
                        <small>1 = выше всех, 2 = следующий и т. д.</small>
                    </label>
                    <label class="check">
                        <input type="hidden" name="send_mail" value="0">
                        <input type="checkbox" name="send_mail" value="1">
                        <span>Отправить по почте подписчикам <small>(после публикации; подписчиков: <?= (int)$subscriberCount ?>, пауза 2 сек. между письмами)</small></span>
                    </label>
                </div>
                <p class="form-hint">Письмо уйдёт только для опубликованной новости: полный текст, кнопка «Читать на сайте» и ссылка «Отписаться». Журнал — <code>private/logs/mail.log</code>.</p>
            </div>

            <div class="card">
                <h2 class="card__title">Категории новостей</h2>
                <p class="form-hint">Отметьте одну или несколько категорий — по ним работают кнопки-фильтры на странице «Новости». <a class="adm-link" href="<?= e(admin_base() . '/categories.php') ?>">Управлять категориями →</a></p>
                <?php if ($formCategories === []): ?>
                    <p class="form-hint">Категорий пока нет — <a href="<?= e(admin_base() . '/categories.php') ?>">добавьте первую</a>. Пока новость будет видна только в фильтре «Все».</p>
                <?php else: ?>
                    <div class="cat-checks" role="group" aria-label="Категории новости">
                        <?php foreach ($formCategories as $category): ?>
                            <label class="check cat-check">
                                <input type="checkbox" name="categories[]" value="<?= e($category['id']) ?>" <?= in_array($category['id'], $postCategories, true) ? 'checked' : '' ?>>
                                <span><?= e($category['label']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card" id="social-card">
                <h2 class="card__title">Рассылка в соцсети</h2>
                <p class="form-hint">Отметьте сети, в которые нужно опубликовать новость при сохранении: каждая получает отдельный запрос, ошибка не мешает сохранению. Одинаковый текст повторно не отправляется — если для сети с прошлой отправки ничего не изменилось, она пропускается. Журнал — <code>private/logs/social.log</code>.</p>

                <div class="social-networks" role="group" aria-label="Соцсети для публикации">
                    <?php foreach (social_networks() as $network): ?>
                        <?php $sentAt = $sentMarks[$network]['at'] ?? ''; ?>
                        <div class="net-option<?= $postNetworks[$network] ? ' is-checked' : '' ?>" data-net-option>
                            <label class="check check--lead">
                                <input type="checkbox" name="networks[]" value="<?= e($network) ?>" <?= $postNetworks[$network] ? 'checked' : '' ?> data-network>
                                <span><?= e(social_platform_title($network)) ?></span>
                            </label>
                            <?php if ($sentAt !== ''): ?>
                                <span class="badge badge--ok net-option__sent">отправлено <?= e(format_dt($sentAt)) ?></span>
                            <?php else: ?>
                                <span class="badge net-option__sent">ещё не отправлялось</span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="social-compose">
                    <div class="social-mode" role="radiogroup" aria-label="Что публиковать в соцсети">
                        <label class="mode-option">
                            <input type="radio" name="social_mode" value="announce" <?= $socialMode === 'announce' ? 'checked' : '' ?> data-social-mode>
                            <span>
                                <strong>Анонс</strong>
                                <small>Короткий текст, затем «Читать далее» со ссылкой на новость</small>
                            </span>
                        </label>
                        <label class="mode-option">
                            <input type="radio" name="social_mode" value="full" <?= $socialMode === 'full' ? 'checked' : '' ?> data-social-mode>
                            <span>
                                <strong>Полная новость</strong>
                                <small>Весь текст новости целиком, затем ссылка</small>
                            </span>
                        </label>
                    </div>

                    <div class="field field--wide">
                        <label for="social-excerpt">Текст анонса <small>до 600 символов; используется, когда выбран режим «Анонс»</small></label>
                        <textarea id="social-excerpt" name="excerpt" rows="3" maxlength="600" placeholder="Например: В субботу приглашаем на новогодний мастер-класс — будем мастерить открытки и водить хоровод."><?= e($post['excerpt'] ?? '') ?></textarea>
                        <small class="excerpt-counter"><span data-excerpt-count><?= e((string)strlen((string)($post['excerpt'] ?? ''))) ?></span> / 600</small>
                        <small>Если оставить поле пустым, анонс соберётся автоматически: первые ~<?= (int)SOCIAL_TEASER_LENGTH ?> символов текста новости (обрезка по границе слова, с многоточием).</small>
                    </div>

                    <div class="social-preview" aria-live="polite">
                        <p class="social-preview__label">Предпросмотр: что именно уйдёт в соцсети</p>
                        <pre class="social-preview__box" data-social-preview></pre>
                        <p class="form-hint" data-social-preview-note></p>
                    </div>

                    <ul class="social-rules">
                        <li>Фото и видео уходят только те, у которых отмечена нужная соцсеть (галочки стоят у каждого файла — в списке выше и в строках новой загрузки).</li>
                        <li>Если в новости нет текста для выбранного режима (например, пустой текст), рассылка всё равно отправит ссылку на публикацию.</li>
                        <li>Telegram принимает сообщение длиной до 4096 символов — более длинный текст скрипт рассылки обрежет.</li>
                        <li>Рассылка выполняется только для опубликованной новости: черновик в соцсети не уходит.</li>
                    </ul>
                </div>
            </div>

            <div class="form-actions blog-form-actions">
                <button class="btn btn--primary" type="submit"><?= $isEdit ? 'Сохранить новость' : 'Создать новость' ?></button>
                <a class="btn btn--ghost" href="<?= e($blogUrl) ?>">Отмена</a>
                <span class="form-hint">После сохранения откроется эта же форма с обновлёнными медиа и обложкой.</span>
            </div>
        </form>
    </section>

    <script src="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.js"></script>
    <script src="<?= e(admin_asset('blog-form.js')) ?>"></script>
    <?php
    admin_foot();
}

/** Точка входа отрисовки: выбрать список или форму. */
function blog_render_page(?array $editPost, bool $isNew, array $posts, string $user): void
{
    $counts = admin_counts();
    if ($isNew || $editPost !== null) {
        blog_render_form($isNew ? null : $editPost, $counts, $user);
        return;
    }
    blog_render_list($posts, $counts, $user);
}
