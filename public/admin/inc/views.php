<?php
/**
 * HTML-страницы админки: вход, подтверждение кода и три вкладки.
 */
declare(strict_types=1);

if (!defined('MAYACHOK_ADMIN')) {
    http_response_code(403);
    exit('Forbidden');
}

function source_title(string $source): string
{
    return $source === 'avito' ? 'Авито' : 'Яндекс';
}

/* ------------------------------------------------------------------ */
/*  Вход                                                                */
/* ------------------------------------------------------------------ */

function render_login_page(): void
{
    auth_head('Вход');
    ?>
    <div class="auth__card">
        <p class="eyebrow">Админка студии «Маячок»</p>
        <h1>Вход в админку</h1>
        <p class="auth__lead">Шаг 1 из 2 — логин и пароль. Затем попросим одноразовый код из Google Authenticator.</p>
        <form class="form" method="post" action="<?= e(admin_url()) ?>" autocomplete="on">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="login">
            <label class="field">
                <span>Логин</span>
                <input type="text" name="login" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus value="<?= e(post('login')) ?>">
            </label>
            <label class="field">
                <span>Пароль</span>
                <input type="password" name="password" autocomplete="current-password" required>
            </label>
            <button class="btn btn--primary btn--block" type="submit">Войти</button>
        </form>
        <p class="auth__hint">После пароля попросим 6-значный код из приложения-аутентификатора.</p>
    </div>
    <?php
    auth_foot();
}

function render_totp_page(): void
{
    auth_head('Подтверждение входа');
    ?>
    <div class="auth__card">
        <p class="eyebrow">Шаг 2 из 2</p>
        <h1>Код из приложения</h1>
        <p class="auth__lead">Откройте Google Authenticator (или другое приложение с TOTP) и введите шестизначный код для «Маячка».</p>
        <form class="form" method="post" action="<?= e(admin_url()) ?>" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="login_totp">
            <label class="field field--code">
                <span>Одноразовый код</span>
                <input class="js-code" type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="000000" autocomplete="one-time-code" required autofocus>
            </label>
            <button class="btn btn--primary btn--block" type="submit">Подтвердить вход</button>
        </form>
        <p class="auth__hint">Код действует 30 секунд. Если он не подходит, проверьте время на телефоне (автосинхронизация) и попробуйте новый код.</p>
        <p class="auth__hint"><a class="adm-link" href="<?= e(admin_url('cancel=1')) ?>">← Вернуться к вводу пароля</a></p>
    </div>
    <?php
    auth_foot();
}

/* ------------------------------------------------------------------ */
/*  Вкладка «Фото»                                                      */
/* ------------------------------------------------------------------ */

function render_photos_tab(array $content, ?string $albumId): void
{
    $album = null;
    foreach ($content['albums'] as $item) {
        if ($item['id'] === $albumId) {
            $album = $item;
            break;
        }
    }
    if ($album === null) {
        $album = $content['albums'][0] ?? null;
    }
    $return = $album !== null ? 'tab=photos&album=' . rawurlencode($album['id']) : 'tab=photos';
    // Кнопки-фильтры альбомов — из реестра categories.json (без «Все»), а не из тегов.
    $allAlbumFilters = array_values(array_filter(
        album_filters_load(),
        static fn (array $filter): bool => $filter['id'] !== 'all'
    ));
    $albumSelectedFilters = ($album !== null && is_array($album['filters'] ?? null)) ? $album['filters'] : [];
    ?>
    <section aria-labelledby="photos-title">
        <div class="panel-head">
            <p class="eyebrow">Фото</p>
            <h1 id="photos-title">Фотоальбомы</h1>
            <p class="lead">Добавляйте фотографии в альбомы и отмечайте закреплённые. Каждое фото сохраняется в папку своего альбома: <code>/img/gallery/{id-альбома}/</code>. Закреплённое фото всегда показывается первым в альбоме и получает звёздочку «Выбор «Маячка»».</p>
        </div>

        <p class="blog-toolbar">
            <a class="btn btn--ghost btn--sm" href="<?= e(admin_base() . '/filters.php') ?>">🏷️ Фильтры альбомов <span class="muted">· <?= count($allAlbumFilters) ?></span></a>
            <span class="form-hint">Кнопки-фильтры на сайте управляются отдельно от тегов альбома: здесь — «Фильтры», привязка — в настройках альбома.</span>
        </p>

        <details class="card add-box"<?= $album === null ? ' open' : '' ?>>
            <summary><span class="add-box__plus">+</span> Создать альбом</summary>
            <form class="form" method="post" action="<?= e(admin_url()) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="album_create">
                <input type="hidden" name="return" value="tab=photos">
                <div class="form-grid">
                    <label class="field field--small">
                        <span>ID альбома <small>латиницей — для папки и ссылок</small></span>
                        <input type="text" name="album_id" maxlength="60" pattern="[a-z0-9][a-z0-9\-]{1,59}" placeholder="например, tvorchestvo" autocapitalize="none" spellcheck="false">
                        <small>Если оставить пустым — получится из названия. Папка: <code>/img/gallery/{id}/</code>.</small>
                    </label>
                    <label class="field">
                        <span>Название</span>
                        <input type="text" name="title" maxlength="160" required placeholder="Например: Творчество">
                    </label>
                    <label class="field field--wide">
                        <span>Краткое описание</span>
                        <input type="text" name="short" maxlength="400" placeholder="Одна строка для карточки альбома">
                    </label>
                    <label class="field field--wide">
                        <span>Полное описание</span>
                        <textarea name="description" rows="3" placeholder="Текст для страницы альбома"></textarea>
                    </label>
                    <label class="field field--wide">
                        <span>Теги <small>темы внутри альбома — на кнопки-фильтры не влияют</small></span>
                        <input type="text" name="tags" maxlength="500" placeholder="мама и малыш, раннее развитие, совместные занятия">
                        <small>Через запятую. Теги показываются на странице альбома как темы и участвуют в поиске; кнопки-фильтры настраиваются отдельно.</small>
                    </label>
                    <div class="field field--wide">
                        <span>Фильтры альбома <small>кнопки-табы над списком альбомов на сайте</small></span>
                        <?php if ($allAlbumFilters === []): ?>
                            <p class="form-hint">Фильтров пока нет — <a href="<?= e(admin_base() . '/filters.php') ?>">добавьте первый</a>. Альбом будет виден в «Все».</p>
                        <?php else: ?>
                            <div class="cat-checks" role="group" aria-label="Фильтры нового альбома">
                                <?php foreach ($allAlbumFilters as $filter): ?>
                                    <label class="check cat-check">
                                        <input type="checkbox" name="filters[]" value="<?= e($filter['id']) ?>">
                                        <span><?= e($filter['label']) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <small>Можно отметить несколько. Альбом без фильтра показывается только в «Все». <a href="<?= e(admin_base() . '/filters.php') ?>">Управлять фильтрами →</a></small>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="form-actions">
                    <button class="btn btn--primary" type="submit">Создать альбом</button>
                    <span class="form-hint">После создания появится папка <code>/img/gallery/{id}/</code> и форма загрузки фотографий.</span>
                </div>
            </form>
        </details>

        <?php if ($album === null): ?>
            <div class="empty-state">Альбомов пока нет — создайте первый в форме выше.</div>
        </section>
        <?php
        return;
        endif;
        ?>

        <nav class="chips" aria-label="Альбомы">
            <?php foreach ($content['albums'] as $item): ?>
                <a class="chip<?= $item['id'] === $album['id'] ? ' is-active' : '' ?>"
                   href="<?= e(admin_url('tab=photos&album=' . rawurlencode($item['id']))) ?>">
                    <?= e($item['title']) ?>
                    <span class="chip__count"><?= count($item['photos']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <details class="card add-box" id="album-settings">
            <summary><span class="add-box__plus">⚙</span> Настройки альбома «<?= e($album['title']) ?>»</summary>
            <form class="form" method="post" action="<?= e(admin_url()) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="album_update">
                <input type="hidden" name="return" value="<?= e($return) ?>">
                <input type="hidden" name="album_id" value="<?= e($album['id']) ?>">
                <div class="form-grid">
                    <div class="field field--small">
                        <span>ID альбома</span>
                        <input type="text" value="<?= e($album['id']) ?>" readonly>
                        <small>Не меняется: папка <code>/img/gallery/<?= e($album['id']) ?>/</code>.</small>
                    </div>
                    <label class="field">
                        <span>Название</span>
                        <input type="text" name="title" maxlength="160" required value="<?= e($album['title']) ?>">
                    </label>
                    <label class="field field--wide">
                        <span>Краткое описание</span>
                        <input type="text" name="short" maxlength="400" value="<?= e($album['short']) ?>">
                    </label>
                    <label class="field field--wide">
                        <span>Полное описание</span>
                        <textarea name="description" rows="3"><?= e($album['description']) ?></textarea>
                    </label>
                    <label class="field field--wide">
                        <span>Теги <small>темы внутри альбома — на кнопки-фильтры не влияют</small></span>
                        <input type="text" name="tags" maxlength="500" value="<?= e(implode(', ', is_array($album['tags'] ?? null) ? $album['tags'] : [])) ?>" placeholder="мама и малыш, раннее развитие">
                        <small>Через запятую. Показываются на странице альбома как темы и участвуют в поиске.</small>
                    </label>
                    <div class="field field--wide">
                        <span>Фильтры альбома <small>в каких кнопках-фильтрах показывать этот альбом</small></span>
                        <?php if ($allAlbumFilters === []): ?>
                            <p class="form-hint">Фильтров пока нет — <a href="<?= e(admin_base() . '/filters.php') ?>">добавьте первый</a>. Альбом показывается только в «Все».</p>
                        <?php else: ?>
                            <div class="cat-checks" role="group" aria-label="Фильтры альбома">
                                <?php foreach ($allAlbumFilters as $filter): ?>
                                    <label class="check cat-check">
                                        <input type="checkbox" name="filters[]" value="<?= e($filter['id']) ?>" <?= in_array($filter['id'], $albumSelectedFilters, true) ? 'checked' : '' ?>>
                                        <span><?= e($filter['label']) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <small>Один альбом можно привязать к нескольким фильтрам. Снять все галочки — альбом останется только в «Все». <a href="<?= e(admin_base() . '/filters.php') ?>">Управлять фильтрами →</a></small>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="form-actions">
                    <button class="btn btn--primary" type="submit">Сохранить настройки</button>
                    <span class="form-hint">Фотографии и их подписи при этом не меняются.</span>
                </div>
            </form>
        </details>

        <div class="card">
            <h2 class="card__title">Добавить фото в «<?= e($album['title']) ?>»</h2>
            <form class="form" method="post" action="<?= e(admin_url()) ?>" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="photo_add">
                <input type="hidden" name="return" value="<?= e($return) ?>">
                <input type="hidden" name="album_id" value="<?= e($album['id']) ?>">
                <div class="form-grid">
                    <label class="field field--wide">
                        <span>Фотографии <small>можно выбрать несколько сразу</small></span>
                        <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp,image/gif,image/avif" multiple required data-files>
                    </label>
                    <label class="field field--wide">
                        <span>Подпись (alt) для новых фото</span>
                        <input type="text" name="alt" maxlength="300" placeholder="Например: Дети рисуют за большим столом">
                        <small>Если оставить пустым, подставим «Фото из альбома «…»». Подписи можно уточнить в списке ниже.</small>
                    </label>
                    <label class="field field--small">
                        <span>Порядок</span>
                        <input type="number" name="order" value="0" step="1">
                        <small>Большее число — выше среди обычных фото.</small>
                    </label>
                    <label class="check">
                        <input type="hidden" name="featured" value="0">
                        <input type="checkbox" name="featured" value="1">
                        <span>Закрепить (признак featured) — фото встанет первым</span>
                    </label>
                </div>
                <div class="form-actions">
                    <button class="btn btn--primary" type="submit">Загрузить фото</button>
                    <span class="form-hint">Файлы сохраняются в <code>/img/gallery/<?= e($album['id']) ?>/</code> (фото — в папку именно этого альбома). JPG, PNG, WebP, GIF, AVIF · до 25 МБ; GD сжимает до 1200px по ширине, качество 85%. Лимиты сервера: upload_max_filesize = <?= e((string)ini_get('upload_max_filesize')) ?>, post_max_size = <?= e((string)ini_get('post_max_size')) ?>.</span>
                </div>
            </form>
        </div>

        <h2 class="list-title">Фото в альбоме <span class="muted">· <?= count($album['photos']) ?></span></h2>

        <?php if ($album['photos'] === []): ?>
            <div class="empty-state">В этом альбоме пока нет фото — добавьте первые в форме выше.</div>
        <?php else: ?>
            <div class="media-list">
                <?php foreach ($album['photos'] as $photo): ?>
                    <?php $featured = !empty($photo['featured']); ?>
                    <article class="media-card<?= $featured ? ' is-featured' : '' ?>">
                        <a class="media-card__thumb" href="<?= e(media_url($photo['src'])) ?>" target="_blank" rel="noopener" title="Открыть оригинал">
                            <img src="<?= e(media_url($photo['src'])) ?>" alt="" loading="lazy">
                            <?php if ($featured): ?><span class="media-card__star" title="Закреплено">★</span><?php endif; ?>
                        </a>
                        <div class="media-card__body">
                            <form class="form" method="post" action="<?= e(admin_url()) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="photo_update">
                                <input type="hidden" name="return" value="<?= e($return) ?>">
                                <input type="hidden" name="album_id" value="<?= e($album['id']) ?>">
                                <input type="hidden" name="src" value="<?= e($photo['src']) ?>">
                                <div class="form-grid">
                                    <label class="field field--wide">
                                        <span>Подпись (alt)</span>
                                        <input type="text" name="alt" maxlength="300" value="<?= e($photo['alt']) ?>">
                                    </label>
                                    <label class="field field--small">
                                        <span>Порядок</span>
                                        <input type="number" name="order" value="<?= (int)($photo['order'] ?? 0) ?>" step="1">
                                    </label>
                                    <label class="check">
                                        <input type="hidden" name="featured" value="0">
                                        <input type="checkbox" name="featured" value="1" <?= $featured ? 'checked' : '' ?>>
                                        <span>Закреплено (featured)</span>
                                    </label>
                                </div>
                                <div class="form-actions">
                                    <button class="btn btn--primary btn--sm" type="submit">Сохранить</button>
                                </div>
                            </form>

                            <div class="media-card__footer">
                                <span class="meta"><?= e($photo['src']) ?><?= !empty($photo['createdAt']) ? ' · добавлено ' . e(format_dt($photo['createdAt'])) : '' ?></span>
                                <form class="form form--inline" method="post" action="<?= e(admin_url()) ?>" data-confirm="Удалить это фото из альбома? Файл тоже удалится, если он больше нигде не используется.">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="photo_delete">
                                    <input type="hidden" name="return" value="<?= e($return) ?>">
                                    <input type="hidden" name="album_id" value="<?= e($album['id']) ?>">
                                    <input type="hidden" name="src" value="<?= e($photo['src']) ?>">
                                    <button class="btn btn--ghost btn--sm btn--danger" type="submit">Удалить</button>
                                </form>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php
}

/* ------------------------------------------------------------------ */
/*  Вкладка «Видео»                                                     */
/* ------------------------------------------------------------------ */

function render_videos_tab(array $content): void
{
    $return = 'tab=videos';
    $videoAccept = 'video/mp4,video/webm,video/quicktime,video/x-m4v,.mp4,.webm,.m4v,.mov';
    ?>
    <section aria-labelledby="videos-title">
        <div class="panel-head">
            <p class="eyebrow">Видео</p>
            <h1 id="videos-title">Видео студии</h1>
            <p class="lead">Закреплённые ролики (featured) всегда идут первыми, остальные — по порядку: большее число выше. При равном порядке новые показываются раньше.</p>
        </div>

        <details class="card add-box">
            <summary><span class="add-box__plus">+</span> Добавить видео</summary>
            <form class="form" method="post" action="<?= e(admin_url()) ?>" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="video_add">
                <input type="hidden" name="return" value="<?= e($return) ?>">
                <div class="form-grid">
                    <label class="field field--wide">
                        <span>Название</span>
                        <input type="text" name="title" maxlength="140" required placeholder="Например: Учимся считать с весёлой гусеницей">
                    </label>
                    <label class="field field--wide">
                        <span>Описание</span>
                        <textarea name="description" rows="4" placeholder="Текст под роликом. По нему тоже работает поиск на сайте."></textarea>
                    </label>
                    <label class="field field--wide">
                        <span>Видеофайл <small>MP4, WebM, M4V или MOV</small></span>
                        <input type="file" name="video_file" accept="<?= e($videoAccept) ?>">
                        <small>Или укажите ссылку на уже готовый ролик:</small>
                        <input type="text" name="src_url" placeholder="/video/name.mp4 или https://…">
                    </label>
                    <label class="field field--wide">
                        <span>Постер (обложка)</span>
                        <input type="file" name="poster_file" accept="image/jpeg,image/png,image/webp,image/avif">
                        <small>Или путь/ссылка на картинку (если не выбрать файл):</small>
                        <input type="text" name="poster_url" placeholder="/img/video/poster.jpg">
                    </label>
                    <label class="field field--small">
                        <span>Ориентация</span>
                        <select name="orientation">
                            <option value="portrait" selected>Вертикальное (portrait)</option>
                            <option value="landscape">Горизонтальное (landscape)</option>
                        </select>
                    </label>
                    <label class="field field--small">
                        <span>Порядок</span>
                        <input type="number" name="order" value="0" step="1">
                    </label>
                    <label class="check">
                        <input type="hidden" name="featured" value="0">
                        <input type="checkbox" name="featured" value="1">
                        <span>Закрепить (featured) — ролик встанет в начало</span>
                    </label>
                    <label class="check">
                        <input type="hidden" name="available" value="0">
                        <input type="checkbox" name="available" value="1" checked>
                        <span>Показывать видео (снять галочку — будет заглушка «Видео скоро появится»)</span>
                    </label>
                </div>
                <div class="form-actions">
                    <button class="btn btn--primary" type="submit">Добавить видео</button>
                    <span class="form-hint">Видео сохраняются в <code>/video/</code>, постеры — в <code>/img/video/</code>. При наличии FFmpeg ролик перекодируется в 720p, H.264, CRF 28, AAC. До 512 МБ, но реальный лимит задаёт сервер: upload_max_filesize = <?= e((string)ini_get('upload_max_filesize')) ?>, post_max_size = <?= e((string)ini_get('post_max_size')) ?>.</span>
                </div>
            </form>
        </details>

        <h2 class="list-title">Ролики <span class="muted">· <?= count($content['videos']) ?></span></h2>

        <?php if ($content['videos'] === []): ?>
            <div class="empty-state">Видео пока нет — добавьте первый ролик.</div>
        <?php else: ?>
            <div class="media-list">
                <?php foreach ($content['videos'] as $video): ?>
                    <?php $videoFeatured = !empty($video['featured']); ?>
                    <article class="media-card media-card--video<?= $videoFeatured ? ' is-featured' : '' ?>">
                        <a class="media-card__thumb" href="<?= e(media_url($video['poster'])) ?>" target="_blank" rel="noopener" title="Открыть постер">
                            <img src="<?= e(media_url($video['poster'])) ?>" alt="" loading="lazy">
                            <?php if ($videoFeatured): ?><span class="media-card__star" title="Закреплено">★</span><?php endif; ?>
                        </a>
                        <div class="media-card__body">
                            <header class="media-card__head">
                                <h3><?= e($video['title']) ?></h3>
                                <p class="badges">
                                    <?php if ($videoFeatured): ?><span class="badge badge--star">★ Закреплено</span><?php endif; ?>
                                    <?php if (empty($video['available'])): ?><span class="badge">Заглушка</span><?php endif; ?>
                                    <span class="badge">Порядок: <?= (int)$video['order'] ?></span>
                                    <span class="badge"><?= $video['orientation'] === 'landscape' ? 'Горизонтальное' : 'Вертикальное' ?></span>
                                </p>
                            </header>
                            <?php if ($video['description'] !== ''): ?>
                                <p class="media-card__text"><?= nl2br(e($video['description'])) ?></p>
                            <?php endif; ?>

                            <details class="edit-box">
                                <summary>Редактировать</summary>
                                <form class="form" method="post" action="<?= e(admin_url()) ?>" enctype="multipart/form-data">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="video_update">
                                    <input type="hidden" name="return" value="<?= e($return) ?>">
                                    <input type="hidden" name="id" value="<?= e($video['id']) ?>">
                                    <div class="form-grid">
                                        <label class="field field--wide">
                                            <span>Название</span>
                                            <input type="text" name="title" maxlength="140" required value="<?= e($video['title']) ?>">
                                        </label>
                                        <label class="field field--wide">
                                            <span>Описание</span>
                                            <textarea name="description" rows="4"><?= e($video['description']) ?></textarea>
                                        </label>
                                        <label class="field field--wide">
                                            <span>Видеофайл <small>заменит текущий</small></span>
                                            <input type="file" name="video_file" accept="<?= e($videoAccept) ?>">
                                            <small>Текущий путь (можно заменить ссылкой):</small>
                                            <input type="text" name="src_url" value="<?= e($video['src']) ?>">
                                        </label>
                                        <label class="field field--wide">
                                            <span>Постер <small>заменит текущий</small></span>
                                            <input type="file" name="poster_file" accept="image/jpeg,image/png,image/webp,image/avif">
                                            <small>Текущий постер (можно заменить путём/ссылкой):</small>
                                            <input type="text" name="poster_url" value="<?= e($video['poster']) ?>">
                                        </label>
                                        <label class="field field--small">
                                            <span>Ориентация</span>
                                            <select name="orientation">
                                                <option value="portrait" <?= $video['orientation'] !== 'landscape' ? 'selected' : '' ?>>Вертикальное (portrait)</option>
                                                <option value="landscape" <?= $video['orientation'] === 'landscape' ? 'selected' : '' ?>>Горизонтальное (landscape)</option>
                                            </select>
                                        </label>
                                        <label class="field field--small">
                                            <span>Порядок</span>
                                            <input type="number" name="order" value="<?= (int)$video['order'] ?>" step="1">
                                        </label>
                                        <label class="check">
                                            <input type="hidden" name="featured" value="0">
                                            <input type="checkbox" name="featured" value="1" <?= $videoFeatured ? 'checked' : '' ?>>
                                            <span>Закрепить (featured)</span>
                                        </label>
                                        <label class="check">
                                            <input type="hidden" name="available" value="0">
                                            <input type="checkbox" name="available" value="1" <?= !empty($video['available']) ? 'checked' : '' ?>>
                                            <span>Показывать видео</span>
                                        </label>
                                    </div>
                                    <div class="form-actions">
                                        <button class="btn btn--primary btn--sm" type="submit">Сохранить изменения</button>
                                    </div>
                                </form>
                            </details>

                            <div class="media-card__footer">
                                <span class="meta">id: <?= e($video['id']) ?><?= !empty($video['createdAt']) ? ' · добавлено ' . e(format_dt($video['createdAt'])) : '' ?></span>
                                <form class="form form--inline" method="post" action="<?= e(admin_url()) ?>" data-confirm="Удалить видео «<?= e($video['title']) ?>»? Файл тоже удалится, если он больше нигде не используется.">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="video_delete">
                                    <input type="hidden" name="return" value="<?= e($return) ?>">
                                    <input type="hidden" name="id" value="<?= e($video['id']) ?>">
                                    <button class="btn btn--ghost btn--sm btn--danger" type="submit">Удалить видео</button>
                                </form>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php
}

/* ------------------------------------------------------------------ */
/*  Вкладка «Отзывы»                                                    */
/* ------------------------------------------------------------------ */

function render_reviews_tab(array $content): void
{
    $return = 'tab=reviews';
    ?>
    <section aria-labelledby="reviews-admin-title">
        <div class="panel-head">
            <p class="eyebrow">Отзывы</p>
            <h1 id="reviews-admin-title">Отзывы и комментарии</h1>
            <p class="lead">Оценка у всех отзывов — 5 из 5. Закреплённые отзывы (featured) показываются первыми, остальные сортируются по дате добавления: новые выше. К отзыву можно прикрепить несколько фото.</p>
        </div>

        <details class="card add-box">
            <summary><span class="add-box__plus">+</span> Добавить отзыв</summary>
            <form class="form" method="post" action="<?= e(admin_url()) ?>" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="review_add">
                <input type="hidden" name="return" value="<?= e($return) ?>">
                <div class="form-grid">
                    <label class="field">
                        <span>Имя автора</span>
                        <input type="text" name="name" maxlength="120" required placeholder="Например: Анна">
                    </label>
                    <label class="field field--small">
                        <span>Площадка</span>
                        <select name="source">
                            <option value="yandex">Яндекс</option>
                            <option value="avito">Авито</option>
                        </select>
                    </label>
                    <label class="field field--small">
                        <span>Дата отзыва</span>
                        <input type="date" name="date" value="<?= e(date('Y-m-d')) ?>">
                    </label>
                    <label class="field field--small">
                        <span>Порядок среди закреплённых</span>
                        <input type="number" name="order" value="0" step="1">
                    </label>
                    <label class="check">
                        <input type="hidden" name="featured" value="0">
                        <input type="checkbox" name="featured" value="1">
                        <span>Закрепить (featured) — отзыв встанет первым</span>
                    </label>
                    <label class="field field--wide">
                        <span>Текст отзыва</span>
                        <textarea name="text" rows="5" required placeholder="Текст комментария…"></textarea>
                    </label>
                    <label class="field field--wide">
                        <span>Фотографии к отзыву <small>можно несколько</small></span>
                        <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp,image/gif,image/avif" multiple data-files>
                    </label>
                </div>
                <div class="form-actions">
                    <button class="btn btn--primary" type="submit">Добавить отзыв</button>
                    <span class="form-hint">Оценка автоматически — 5 из 5. Фото сохраняются в <code>/img/reviews/</code> и открываются на сайте крупно по клику.</span>
                </div>
            </form>
        </details>

        <h2 class="list-title">Отзывы <span class="muted">· <?= count($content['reviews']) ?></span></h2>

        <?php if ($content['reviews'] === []): ?>
            <div class="empty-state">Отзывов пока нет — добавьте первый.</div>
        <?php else: ?>
            <div class="media-list">
                <?php foreach ($content['reviews'] as $review): ?>
                    <?php $reviewFeatured = !empty($review['featured']); ?>
                    <article class="media-card media-card--review<?= $reviewFeatured ? ' is-featured' : '' ?>">
                        <div class="media-card__body">
                            <header class="media-card__head media-card__head--review">
                                <div>
                                    <h3><?= e($review['name']) ?></h3>
                                    <p class="badges">
                                        <?php if ($reviewFeatured): ?><span class="badge badge--star">★ Закреплено</span><?php endif; ?>
                                        <span class="badge"><?= e(source_title($review['source'])) ?></span>
                                        <span class="badge"><?= e(format_dt($review['date'])) ?></span>
                                        <span class="badge">Порядок: <?= (int)($review['order'] ?? 0) ?></span>
                                    </p>
                                </div>
                                <span class="stars" aria-label="Оценка 5 из 5">★★★★★</span>
                            </header>

                            <p class="media-card__text"><?= nl2br(e($review['text'])) ?></p>

                            <?php if (!empty($review['photos'])): ?>
                                <div class="review-photos">
                                    <?php foreach ($review['photos'] as $photo): ?>
                                        <div class="review-photo">
                                            <a href="<?= e(media_url($photo['src'])) ?>" target="_blank" rel="noopener" title="Открыть фото">
                                                <img src="<?= e(media_url($photo['src'])) ?>" alt="<?= e($photo['alt'] ?? '') ?>" loading="lazy">
                                            </a>
                                            <form class="form form--inline" method="post" action="<?= e(admin_url()) ?>" data-confirm="Удалить это фото из отзыва?">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="review_photo_delete">
                                                <input type="hidden" name="return" value="<?= e($return) ?>">
                                                <input type="hidden" name="id" value="<?= e($review['id']) ?>">
                                                <input type="hidden" name="src" value="<?= e($photo['src']) ?>">
                                                <button class="review-photo__del" type="submit" aria-label="Удалить фото" title="Удалить фото">×</button>
                                            </form>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <details class="edit-box">
                                <summary>Редактировать</summary>
                                <form class="form" method="post" action="<?= e(admin_url()) ?>" enctype="multipart/form-data">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="review_update">
                                    <input type="hidden" name="return" value="<?= e($return) ?>">
                                    <input type="hidden" name="id" value="<?= e($review['id']) ?>">
                                    <div class="form-grid">
                                        <label class="field">
                                            <span>Имя автора</span>
                                            <input type="text" name="name" maxlength="120" required value="<?= e($review['name']) ?>">
                                        </label>
                                        <label class="field field--small">
                                            <span>Площадка</span>
                                            <select name="source">
                                                <option value="yandex" <?= $review['source'] !== 'avito' ? 'selected' : '' ?>>Яндекс</option>
                                                <option value="avito" <?= $review['source'] === 'avito' ? 'selected' : '' ?>>Авито</option>
                                            </select>
                                        </label>
                                        <label class="field field--small">
                                            <span>Дата отзыва</span>
                                            <input type="date" name="date" value="<?= e($review['date']) ?>">
                                        </label>
                                        <label class="field field--small">
                                            <span>Порядок среди закреплённых</span>
                                            <input type="number" name="order" value="<?= (int)($review['order'] ?? 0) ?>" step="1">
                                        </label>
                                        <label class="check">
                                            <input type="hidden" name="featured" value="0">
                                            <input type="checkbox" name="featured" value="1" <?= $reviewFeatured ? 'checked' : '' ?>>
                                            <span>Закрепить (featured)</span>
                                        </label>
                                        <label class="field field--wide">
                                            <span>Текст отзыва</span>
                                            <textarea name="text" rows="5" required><?= e($review['text']) ?></textarea>
                                        </label>
                                        <label class="field field--wide">
                                            <span>Добавить фото к отзыву</span>
                                            <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp,image/gif,image/avif" multiple data-files>
                                        </label>
                                    </div>
                                    <div class="form-actions">
                                        <button class="btn btn--primary btn--sm" type="submit">Сохранить изменения</button>
                                        <span class="form-hint">Оценка всегда остаётся 5 из 5.</span>
                                    </div>
                                </form>
                            </details>

                            <div class="media-card__footer">
                                <span class="meta">id: <?= e($review['id']) ?><?= !empty($review['createdAt']) ? ' · добавлен ' . e(format_dt($review['createdAt'])) : '' ?></span>
                                <form class="form form--inline" method="post" action="<?= e(admin_url()) ?>" data-confirm="Удалить отзыв «<?= e($review['name']) ?>» вместе с фото?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="review_delete">
                                    <input type="hidden" name="return" value="<?= e($return) ?>">
                                    <input type="hidden" name="id" value="<?= e($review['id']) ?>">
                                    <button class="btn btn--ghost btn--sm btn--danger" type="submit">Удалить отзыв</button>
                                </form>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Сброс изменений отключён: data/content.json — единственный источник контента сайта. -->
    </section>
    <?php
}
