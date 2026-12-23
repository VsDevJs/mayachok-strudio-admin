<?php
/**
 * Магазин студии (shop.php, данные — data/shop.json): товары и категории.
 *
 * Фото: /img/shop/{product_id}/photo-N.jpg (GD: до 1200px, 85%),
 * видео: /video/shop/{product_id}/video-N.mp4 (FFmpeg: 720p, H.264, CRF 28, AAC).
 */
declare(strict_types=1);

if (!defined('MAYACHOK_ADMIN')) {
    http_response_code(403);
    exit('Forbidden');
}

function shop_redirect(string $query = ''): void
{
    $url = admin_base() . '/shop.php';
    header('Location: ' . ($query !== '' ? $url . '?' . $query : $url));
    exit;
}

/* ------------------------------------------------------------------ */
/*  Вспомогательные функции                                             */
/* ------------------------------------------------------------------ */

function shop_find_product(array $products, string $id): ?array
{
    foreach ($products as $product) {
        if ($product['id'] === $id) {
            return $product;
        }
    }
    return null;
}

function shop_next_media_number(string $dir, string $prefix): int
{
    $max = 0;
    foreach (glob($dir . '/' . $prefix . '-*') ?: [] as $path) {
        if (preg_match('/^' . preg_quote($prefix, '/') . '-(\d+)\./i', basename($path), $m)) {
            $max = max($max, (int)$m[1]);
        }
    }
    return $max + 1;
}

/** Число из поля формы: «1 500,50 ₽» → 1500.5. */
function shop_parse_price(string $value): float
{
    $clean = preg_replace('/[^\d,.\-]/u', '', $value) ?? '';
    $clean = str_replace(',', '.', $clean);
    return round((float)$clean, 2);
}

function shop_format_price(float $price): string
{
    $decimals = (abs($price - round($price)) > 0.004) ? 2 : 0;
    $formatted = number_format($price, $decimals, ',', ' ');
    return $formatted . ' ₽';
}

/* ------------------------------------------------------------------ */
/*  Действия: товары                                                    */
/* ------------------------------------------------------------------ */

function shop_action_product_save(): void
{
    $shop = shop_load();
    $products = $shop['products'];
    $postedId = post('id');
    $isNew = $postedId === '';
    $existing = null;
    $existingIndex = null;

    if (!$isNew) {
        foreach ($products as $index => $item) {
            if ($item['id'] === $postedId) {
                $existing = $item;
                $existingIndex = $index;
                break;
            }
        }
        if ($existing === null) {
            throw new RuntimeException('Товар не найден — возможно, его уже удалили.');
        }
    }

    $title = limit_text(post('title'), 160);
    if ($title === '') {
        throw new RuntimeException('Укажите название товара.');
    }
    $description = sanitize_html((string)($_POST['description'] ?? ''));
    $price = shop_parse_price(post('price', '0'));
    if ($price <= 0) {
        throw new RuntimeException('Укажите цену товара больше нуля.');
    }
    $oldPrice = shop_parse_price(post('old_price', '0'));
    if ($oldPrice > 0 && $oldPrice <= $price) {
        $oldPrice = 0; // старая цена имеет смысл только если она больше текущей
    }
    $category = post('category');
    if (!in_array($category, array_column($shop['categories'], 'id'), true)) {
        $category = '';
    }
    $published = post('published') === '1';

    if ($isNew) {
        $ids = array_flip(array_column($products, 'id'));
        $id = unique_id(substr(slugify($title) ?: 'product', 0, 60), $ids);
    } else {
        $id = $existing['id'];
    }

    $imgDir = SHOP_IMG_DIR . '/' . $id;
    $videoDir = SHOP_VIDEO_DIR . '/' . $id;
    $oldPhotos = $existing['photos'] ?? [];
    $oldVideo = (string)($existing['video'] ?? '');
    $uploadedNow = [];

    try {
        // Фото: оставляем отмеченные, удаляем отмеченные «удалить», добавляем новые.
        $removePhotos = is_array($_POST['photo_remove'] ?? null) ? array_map('strval', $_POST['photo_remove']) : [];
        $photos = [];
        foreach ($oldPhotos as $src) {
            if (!in_array($src, $removePhotos, true)) {
                $photos[] = $src;
            }
        }
        foreach (uploaded_files('photos') as $file) {
            if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $number = shop_next_media_number($imgDir, 'photo');
            $url = store_photo($file, $imgDir, '/img/shop/' . $id, 'photo-' . $number, MAX_PHOTO_BYTES);
            $uploadedNow[] = $url;
            $photos[] = $url;
        }

        // Видео: одно на товар; новое заменяет старое.
        $video = post('video_remove') === '1' ? '' : $oldVideo;
        $videoFiles = uploaded_files('video_file');
        if ($videoFiles !== [] && (int)($videoFiles[0]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $number = shop_next_media_number($videoDir, 'video');
            $video = store_video($videoFiles[0], $videoDir, '/video/shop/' . $id, 'video-' . $number, MAX_VIDEO_BYTES);
            $uploadedNow[] = $video;
        }

        $product = [
            'id' => $id,
            'title' => $title,
            'description' => $description,
            'price' => $price,
            'old_price' => $oldPrice,
            'category' => $category,
            'photos' => array_values(array_unique($photos)),
            'video' => $video,
            'published' => $published,
            'createdAt' => $existing['createdAt'] ?? iso_now(),
            'updatedAt' => iso_now(),
        ];
        if ($existingIndex !== null) {
            $products[$existingIndex] = $product;
        } else {
            array_unshift($products, $product); // новые товары — в начале списка
        }
        shop_save(['categories' => $shop['categories'], 'products' => $products]);

        // Удаляем файлы, которые больше не используются товаром.
        $removed = array_values(array_diff(array_unique(array_merge($oldPhotos, [$oldVideo])), array_merge($photos, [$video])));
        delete_media_if_unused($removed);
        remove_dir_if_empty($imgDir);
        remove_dir_if_empty($videoDir);

        flash_add('ok', $isNew ? 'Товар «' . $title . '» добавлен.' : 'Товар «' . $title . '» сохранён.');
        shop_redirect('edit=' . rawurlencode($id));
    } catch (Throwable $e) {
        foreach ($uploadedNow as $url) {
            delete_media_file($url);
        }
        throw $e;
    }
}

function shop_action_product_delete(): void
{
    $shop = shop_load();
    $id = post('id');
    $removed = [];
    $found = false;
    $products = [];
    foreach ($shop['products'] as $product) {
        if ($product['id'] === $id) {
            $found = true;
            $removed = array_merge($removed, $product['photos'], [$product['video']]);
            foreach (glob(SHOP_IMG_DIR . '/' . $id . '/*') ?: [] as $file) {
                $removed[] = '/img/shop/' . $id . '/' . basename($file);
            }
            foreach (glob(SHOP_VIDEO_DIR . '/' . $id . '/*') ?: [] as $file) {
                $removed[] = '/video/shop/' . $id . '/' . basename($file);
            }
            continue;
        }
        $products[] = $product;
    }
    if (!$found) {
        flash_add('warning', 'Товар не найден.');
        return;
    }
    shop_save(['categories' => $shop['categories'], 'products' => $products]);
    delete_media_if_unused($removed);
    remove_dir_if_empty(SHOP_IMG_DIR . '/' . $id);
    remove_dir_if_empty(SHOP_VIDEO_DIR . '/' . $id);
    flash_add('ok', 'Товар удалён вместе с фото и видео.');
}

/* ------------------------------------------------------------------ */
/*  Действия: категории магазина                                        */
/* ------------------------------------------------------------------ */

function shop_action_category_add(): void
{
    $shop = shop_load();
    $label = limit_text(post('label'), 60);
    if ($label === '') {
        throw new RuntimeException('Укажите название категории магазина.');
    }
    $id = strtolower(post('id'));
    if ($id === '') {
        $id = slugify($label);
    }
    if (!preg_match('/^[a-z0-9][a-z0-9\-]{0,39}$/', $id)) {
        throw new RuntimeException('ID категории: латиница, цифры и дефис, до 40 символов.');
    }
    if (in_array($id, array_column($shop['categories'], 'id'), true)) {
        throw new RuntimeException('Категория с ID «' . $id . '» уже есть.');
    }
    foreach ($shop['categories'] as $category) {
        if (strcasecmp($category['label'], $label) === 0) {
            throw new RuntimeException('Категория с названием «' . $label . '» уже есть.');
        }
    }
    $shop['categories'][] = ['id' => $id, 'label' => $label];
    shop_save($shop);
    flash_add('ok', 'Категория «' . $label . '» добавлена в магазин.');
}

function shop_action_category_update(): void
{
    $shop = shop_load();
    $id = post('id');
    $label = limit_text(post('label'), 60);
    if ($label === '') {
        throw new RuntimeException('Название категории не может быть пустым.');
    }
    $found = false;
    foreach ($shop['categories'] as &$category) {
        if ($category['id'] === $id) {
            $category['label'] = $label;
            $found = true;
            break;
        }
    }
    unset($category);
    if (!$found) {
        throw new RuntimeException('Категория не найдена.');
    }
    shop_save($shop);
    flash_add('ok', 'Категория переименована в «' . $label . '».');
}

function shop_action_category_delete(): void
{
    $shop = shop_load();
    $id = post('id');
    $next = [];
    $removed = false;
    foreach ($shop['categories'] as $category) {
        if ($category['id'] === $id) {
            $removed = true;
            continue;
        }
        $next[] = $category;
    }
    if (!$removed) {
        throw new RuntimeException('Категория не найдена.');
    }
    $shop['categories'] = $next;
    foreach ($shop['products'] as &$product) {
        if (($product['category'] ?? '') === $id) {
            $product['category'] = '';
        }
    }
    unset($product);
    shop_save($shop);
    flash_add('ok', 'Категория удалена; товары из неё остались без категории.');
}

function shop_handle_action(string $action): void
{
    csrf_verify();
    try {
        match ($action) {
            'product_save' => shop_action_product_save(), // при успехе сам делает редирект
            'product_delete' => shop_action_product_delete(),
            'shopcat_add' => shop_action_category_add(),
            'shopcat_update' => shop_action_category_update(),
            'shopcat_delete' => shop_action_category_delete(),
            default => null,
        };
    } catch (Throwable $e) {
        flash_add('error', $e->getMessage());
    }
    shop_redirect(action_return());
}

/* ------------------------------------------------------------------ */
/*  Интерфейс                                                           */
/* ------------------------------------------------------------------ */

/** Три маленькие галочки соцсетей для медиафайла. */
function shop_render_page(?array $editProduct, bool $isNew, array $shop, string $user): void
{
    $counts = admin_counts();
    if ($isNew || $editProduct !== null) {
        shop_render_form($isNew ? null : $editProduct, $shop, $counts, $user);
        return;
    }
    shop_render_list($shop, $counts, $user);
}

function shop_render_list(array $shop, array $counts, string $user): void
{
    $shopUrl = admin_base() . '/shop.php';
    $products = $shop['products'];
    $catLabels = [];
    foreach ($shop['categories'] as $category) {
        $catLabels[$category['id']] = $category['label'];
    }

    admin_head('Магазин', 'shop', $user, $counts);
    ?>
    <section aria-labelledby="shop-admin-title">
        <div class="panel-head">
            <p class="eyebrow">Магазин</p>
            <h1 id="shop-admin-title">Товары студии</h1>
            <p class="lead">Страница «Магазин» на сайте: карточки товаров с фото и видео, фильтр по категориям и кнопка «Приобрести». Опубликованные товары сразу появляются на сайте, черновики видите только вы.</p>
        </div>

        <p class="blog-toolbar">
            <a class="btn btn--primary" href="<?= e($shopUrl) ?>?new=1"><span class="add-box__plus">+</span> Добавить товар</a>
            <a class="btn btn--ghost" href="<?= e(site_url('')) ?>#shop" target="_blank" rel="noopener">Открыть магазин на сайте ↗</a>
        </p>

        <div class="card">
            <h2 class="card__title">Категории магазина <span class="muted">· <?= count($shop['categories']) ?></span></h2>
            <p class="form-hint">Это кнопки-фильтры на странице «Магазин»: «Все», «Игрушки», «Материалы», «Поделки» и любые другие. Хранятся в <code>data/shop.json</code> → <code>categories</code>.</p>

            <div class="shop-cats">
                <?php foreach ($shop['categories'] as $category): ?>
                    <div class="shop-cat">
                        <form class="form form--row" method="post" action="<?= e($shopUrl) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="shopcat_update">
                            <input type="hidden" name="return" value="">
                            <input type="hidden" name="id" value="<?= e($category['id']) ?>">
                            <span class="badge">ID: <?= e($category['id']) ?></span>
                            <label class="field field--grow">
                                <span class="sr-only">Название категории</span>
                                <input type="text" name="label" maxlength="60" required value="<?= e($category['label']) ?>" aria-label="Название категории <?= e($category['id']) ?>">
                            </label>
                            <button class="btn btn--ghost btn--sm" type="submit">Сохранить</button>
                        </form>
                        <form class="form form--inline" method="post" action="<?= e($shopUrl) ?>" data-confirm="Удалить категорию «<?= e($category['label']) ?>»? Товары из неё останутся без категории.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="shopcat_delete">
                            <input type="hidden" name="return" value="">
                            <input type="hidden" name="id" value="<?= e($category['id']) ?>">
                            <button class="btn btn--ghost btn--sm btn--danger" type="submit">Удалить</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>

            <form class="form form--row shop-cat-add" method="post" action="<?= e($shopUrl) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="shopcat_add">
                <input type="hidden" name="return" value="">
                <label class="field">
                    <span>Название новой категории</span>
                    <input type="text" name="label" maxlength="60" required placeholder="Например: Наборы">
                </label>
                <label class="field field--small">
                    <span>ID <small>латиницей, необязательно</small></span>
                    <input type="text" name="id" maxlength="40" pattern="[a-z0-9][a-z0-9\-]{0,39}" placeholder="sets" autocapitalize="none" spellcheck="false">
                </label>
                <button class="btn btn--ghost btn--sm" type="submit">+ Добавить категорию</button>
            </form>
        </div>

        <h2 class="list-title">Товары <span class="muted">· <?= count($products) ?></span></h2>

        <?php if ($products === []): ?>
            <div class="empty-state">Товаров пока нет — добавьте первый в форме выше.</div>
        <?php else: ?>
            <div class="media-list">
                <?php foreach ($products as $product): ?>
                    <?php $thumb = $product['photos'][0] ?? ''; ?>
                    <article class="media-card media-card--post<?= empty($product['published']) ? ' is-draft' : '' ?>">
                        <div class="media-card__thumb">
                            <?php if ($thumb !== ''): ?>
                                <img src="<?= e(media_url($thumb)) ?>" alt="" loading="lazy">
                            <?php else: ?>
                                <span class="media-card__noimg">Нет фото</span>
                            <?php endif; ?>
                        </div>
                        <div class="media-card__body">
                            <header class="media-card__head">
                                <h3><?= e($product['title']) ?></h3>
                                <p class="badges">
                                    <?php if (!empty($product['published'])): ?>
                                        <span class="badge badge--ok">Опубликован</span>
                                    <?php else: ?>
                                        <span class="badge badge--draft">Черновик</span>
                                    <?php endif; ?>
                                    <span class="badge"><?= e(shop_format_price((float)$product['price'])) ?></span>
                                    <?php if (!empty($product['old_price'])): ?>
                                        <span class="badge badge--old"><s><?= e(shop_format_price((float)$product['old_price'])) ?></s></span>
                                    <?php endif; ?>
                                    <span class="badge"><?= $product['category'] !== '' ? e($catLabels[$product['category']] ?? $product['category']) : 'Без категории' ?></span>
                                    <span class="badge">Фото: <?= count($product['photos']) ?></span>
                                    <?php if ($product['video'] !== ''): ?><span class="badge">Видео</span><?php endif; ?>
                                </p>
                            </header>
                            <div class="media-card__footer">
                                <span class="meta">id: <?= e($product['id']) ?> · обновлён <?= e(format_dt($product['updatedAt'] ?? '')) ?></span>
                                <span class="blog-card-actions">
                                    <a class="btn btn--primary btn--sm" href="<?= e($shopUrl . '?edit=' . rawurlencode($product['id'])) ?>">Редактировать</a>
                                    <form class="form form--inline" method="post" action="<?= e($shopUrl) ?>" data-confirm="Удалить товар «<?= e($product['title']) ?>» вместе с фото и видео?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="product_delete">
                                        <input type="hidden" name="return" value="">
                                        <input type="hidden" name="id" value="<?= e($product['id']) ?>">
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

function shop_render_form(?array $editProduct, array $shop, array $counts, string $user): void
{
    $shopUrl = admin_base() . '/shop.php';
    $isEdit = is_array($editProduct);
    $product = $editProduct ?? [
        'id' => '',
        'title' => '',
        'description' => '',
        'price' => 0,
        'old_price' => 0,
        'category' => '',
        'photos' => [],
        'video' => '',
        'published' => true,
    ];

    admin_head(
        $isEdit ? 'Редактирование товара' : 'Новый товар',
        'shop',
        $user,
        $counts,
        '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.snow.css">'
    );
    ?>
    <section aria-labelledby="product-form-title">
        <div class="panel-head">
            <p class="eyebrow"><a class="adm-link" href="<?= e($shopUrl) ?>">← Все товары</a></p>
            <h1 id="product-form-title"><?= $isEdit ? 'Редактирование товара' : 'Новый товар' ?></h1>
            <p class="lead">Карточка товара на странице «Магазин»: фото и видео в карусели, заголовок, краткое описание, цена и кнопка «Приобрести». Данные хранятся в <code>data/shop.json</code>.</p>
        </div>

        <form class="form" method="post" action="<?= e($shopUrl) ?>" enctype="multipart/form-data" id="post-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="product_save">
            <input type="hidden" name="return" value="">
            <input type="hidden" name="id" value="<?= e($product['id']) ?>">

            <div class="card">
                <h2 class="card__title">Основное</h2>
                <div class="form-grid">
                    <label class="field field--wide">
                        <span>Заголовок</span>
                        <input type="text" name="title" maxlength="160" required value="<?= e($product['title']) ?>" placeholder="Например: Сенсорная коробочка «Животные»">
                    </label>
                    <label class="field field--small">
                        <span>Цена, ₽</span>
                        <input type="text" name="price" inputmode="decimal" required value="<?= e($product['price'] > 0 ? rtrim(rtrim(number_format((float)$product['price'], 2, '.', ''), '0'), '.') : '') ?>" placeholder="1500">
                    </label>
                    <label class="field field--small">
                        <span>Старая цена, ₽ <small>необязательно</small></span>
                        <input type="text" name="old_price" inputmode="decimal" value="<?= e(!empty($product['old_price']) ? rtrim(rtrim(number_format((float)$product['old_price'], 2, '.', ''), '0'), '.') : '') ?>" placeholder="2000">
                        <small>Показывается зачёркнутой, если больше текущей цены.</small>
                    </label>
                    <label class="field">
                        <span>Категория</span>
                        <select name="category">
                            <option value="">Без категории</option>
                            <?php foreach ($shop['categories'] as $category): ?>
                                <option value="<?= e($category['id']) ?>" <?= $product['category'] === $category['id'] ? 'selected' : '' ?>><?= e($category['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small>Список категорий — из <code>data/shop.json</code>; управлять можно в списке товаров.</small>
                    </label>
                    <label class="check">
                        <input type="hidden" name="published" value="0">
                        <input type="checkbox" name="published" value="1" <?= !empty($product['published']) ? 'checked' : '' ?>>
                        <span>Опубликован <small>(снять галочку — черновик, на сайте не виден)</small></span>
                    </label>
                </div>
            </div>

            <div class="card">
                <h2 class="card__title">Описание</h2>
                <div class="field field--wide">
                    <span>Полное описание <small>визуальный редактор Quill</small></span>
                    <div class="editor-wrap rich-text" data-rich-text>
                        <div class="rich-editor" data-initial="<?= e($product['description']) ?>" data-placeholder="Расскажите о товаре…"></div>
                        <input type="hidden" name="description" value="<?= e($product['description']) ?>">
                    </div>
                    <small>На сайте HTML очищается сервером (белый список тегов), в карточке показывается кратко, а в окне «Приобрести» — целиком.</small>
                </div>
            </div>

            <div class="card">
                <h2 class="card__title">Фото и видео</h2>

                <?php if ($product['photos'] !== []): ?>
                    <p class="form-hint">Уже загруженные фото. Отметьте «удалить», чтобы убрать фото (файл исчезнет с сайта). Первое фото становится обложкой карточки.</p>
                    <div class="shop-photo-grid">
                        <?php foreach ($product['photos'] as $index => $src): ?>
                            <div class="shop-photo<?= $index === 0 ? ' is-cover' : '' ?>">
                                <a href="<?= e(media_url($src)) ?>" target="_blank" rel="noopener"><img src="<?= e(media_url($src)) ?>" alt="" loading="lazy"></a>
                                <?php if ($index === 0): ?><span class="shop-photo__tag">Обложка</span><?php endif; ?>
                                <label class="check check--net">
                                    <input type="checkbox" name="photo_remove[]" value="<?= e($src) ?>">
                                    <span>Удалить</span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="form-grid">
                    <label class="field field--wide">
                        <span>Добавить фото <small>можно несколько сразу</small></span>
                        <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp,image/gif,image/avif" multiple data-files>
                        <small>Сохраняются в <code>/img/shop/<?= $isEdit ? e($product['id']) : '{id}' ?>/photo-N.jpg</code> · GD: ширина до 1200px, качество 85%.</small>
                    </label>
                </div>

                <?php if ($isEdit && $product['video'] !== ''): ?>
                    <div class="shop-video">
                        <video src="<?= e(media_url($product['video'])) ?>" controls preload="metadata" muted playsinline></video>
                        <div>
                            <p class="meta"><?= e($product['video']) ?></p>
                            <label class="check">
                                <input type="checkbox" name="video_remove" value="1">
                                <span>Удалить видео у товара</span>
                            </label>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="form-grid">
                    <label class="field field--wide">
                        <span>Загрузить видео <small>MP4, WebM, M4V, MOV · необязательно</small></span>
                        <input type="file" name="video_file" accept="video/mp4,video/webm,video/quicktime,video/x-m4v,.mp4,.webm,.m4v,.mov">
                        <small>Сохраняется в <code>/video/shop/<?= $isEdit ? e($product['id']) : '{id}' ?>/video-N.mp4</code> · FFmpeg: 720p, H.264, CRF 28, AAC. Новое видео заменяет старое.</small>
                    </label>
                </div>
            </div>

            <div class="form-actions blog-form-actions">
                <button class="btn btn--primary" type="submit"><?= $isEdit ? 'Сохранить товар' : 'Создать товар' ?></button>
                <a class="btn btn--ghost" href="<?= e($shopUrl) ?>">Отмена</a>
                <span class="form-hint">После сохранения откроется эта же форма с обновлёнными фото и видео.</span>
            </div>
        </form>
    </section>

    <script src="https://cdn.jsdelivr.net/npm/quill@2.0.2/dist/quill.js"></script>
    <script src="<?= e(admin_asset('rich-text.js')) ?>"></script>
    <?php
    admin_foot();
}
