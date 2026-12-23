<?php
/**
 * Категории фильтров новостей (data/categories.json): добавление, переименование, удаление.
 * Категория «Все» (id=all) зарезервирована и не редактируется.
 */
declare(strict_types=1);

if (!defined('MAYACHOK_ADMIN')) {
    http_response_code(403);
    exit('Forbidden');
}

function categories_redirect(): void
{
    header('Location: ' . admin_base() . '/categories.php');
    exit;
}

/** @return array<int, array{id:string,label:string}> Редактируемые категории (без «Все»). */
function categories_editable(): array
{
    return array_values(array_filter(
        news_categories_load(),
        static fn (array $category): bool => $category['id'] !== NEWS_ALL_CATEGORY['id']
    ));
}

function categories_handle_action(string $action): void
{
    csrf_verify();
    try {
        $editable = categories_editable();
        $ids = array_column($editable, 'id');

        if ($action === 'cat_add') {
            $label = limit_text(post('label'), 60);
            if ($label === '') {
                throw new RuntimeException('Укажите название категории.');
            }
            $id = strtolower(trim(post('id')));
            if ($id === '') {
                $id = slugify($label);
            }
            if ($id === 'all') {
                throw new RuntimeException('ID «all» зарезервирован для фильтра «Все» — выберите другой.');
            }
            if (!preg_match('/^[a-z0-9][a-z0-9\-]{0,39}$/', $id)) {
                throw new RuntimeException('ID категории: латиница, цифры и дефис, до 40 символов (например, holidays).');
            }
            if (in_array($id, $ids, true)) {
                throw new RuntimeException('Категория с ID «' . $id . '» уже есть.');
            }
            foreach ($editable as $category) {
                if (strcasecmp($category['label'], $label) === 0) {
                    throw new RuntimeException('Категория с названием «' . $label . '» уже есть.');
                }
            }
            $editable[] = ['id' => $id, 'label' => $label];
            news_categories_save($editable);
            flash_add('ok', 'Категория «' . $label . '» добавлена (ID: ' . $id . ').');
        } elseif ($action === 'cat_update') {
            $id = post('id');
            $label = limit_text(post('label'), 60);
            if ($label === '') {
                throw new RuntimeException('Название категории не может быть пустым.');
            }
            $found = false;
            foreach ($editable as &$category) {
                if ($category['id'] === $id) {
                    $category['label'] = $label;
                    $found = true;
                    break;
                }
            }
            unset($category);
            if (!$found) {
                throw new RuntimeException('Категория не найдена — возможно, её уже удалили.');
            }
            news_categories_save($editable);
            flash_add('ok', 'Категория переименована в «' . $label . '».');
        } elseif ($action === 'cat_delete') {
            $id = post('id');
            $next = [];
            $removed = false;
            foreach ($editable as $category) {
                if ($category['id'] === $id) {
                    $removed = true;
                    continue;
                }
                $next[] = $category;
            }
            if (!$removed) {
                throw new RuntimeException('Категория не найдена — возможно, её уже удалили.');
            }
            news_categories_save($next);
            news_categories_purge($id);
            flash_add('ok', 'Категория удалена и убрана из новостей, где была отмечена.');
        }
    } catch (Throwable $e) {
        flash_add('error', $e->getMessage());
    }
    categories_redirect();
}

function categories_render_page(array $counts, string $user): void
{
    $categories = categories_editable();
    $posts = blog_posts_load();
    $usage = [];
    foreach ($posts as $post) {
        foreach (($post['categories'] ?? []) as $categoryId) {
            $usage[$categoryId] = ($usage[$categoryId] ?? 0) + 1;
        }
    }

    admin_head('Категории новостей', 'news', $user, $counts);
    ?>
    <section aria-labelledby="categories-title">
        <div class="panel-head">
            <p class="eyebrow"><a class="adm-link" href="<?= e(admin_base() . '/blog.php') ?>">← Все новости</a></p>
            <h1 id="categories-title">Категории новостей</h1>
            <p class="lead">Кнопки-фильтры на странице «Новости»: «Все», «Важное», «Праздники», «Занятия» и любые другие. Категории хранятся в <code>data/categories.json</code>; в новости можно отметить несколько категорий.</p>
        </div>

        <div class="card">
            <h2 class="card__title">Добавить категорию</h2>
            <form class="form" method="post" action="<?= e(admin_base() . '/categories.php') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="cat_add">
                <div class="form-grid">
                    <label class="field">
                        <span>Название</span>
                        <input type="text" name="label" maxlength="60" required placeholder="Например: Мастер-классы">
                    </label>
                    <label class="field field--small">
                        <span>ID <small>латиницей, необязательно</small></span>
                        <input type="text" name="id" maxlength="40" pattern="[a-z0-9][a-z0-9\-]{0,39}" placeholder="master-classes" autocapitalize="none" spellcheck="false">
                        <small>Если пусто — получится из названия. «all» зарезервирован для «Все».</small>
                    </label>
                </div>
                <div class="form-actions">
                    <button class="btn btn--primary" type="submit">Добавить категорию</button>
                    <span class="form-hint">Новая категория сразу появится в фильтрах на сайте и в форме новости.</span>
                </div>
            </form>
        </div>

        <h2 class="list-title">Категории <span class="muted">· <?= count($categories) ?> + «Все»</span></h2>

        <div class="media-list">
            <article class="media-card media-card--row">
                <div class="media-card__body">
                    <p class="badges"><span class="badge">ID: all</span><span class="badge badge--ok">зарезервирована</span><span class="badge">новостей: <?= count($posts) ?></span></p>
                    <p class="media-card__text"><strong>Все</strong> — показываются все новости. Этот фильтр есть всегда, его нельзя удалить или переименовать.</p>
                </div>
            </article>

            <?php foreach ($categories as $category): ?>
                <article class="media-card media-card--row">
                    <div class="media-card__body">
                        <p class="badges">
                            <span class="badge">ID: <?= e($category['id']) ?></span>
                            <span class="badge">новостей: <?= (int)($usage[$category['id']] ?? 0) ?></span>
                        </p>
                        <form class="form form--row" method="post" action="<?= e(admin_base() . '/categories.php') ?>" data-confirm="">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="cat_update">
                            <input type="hidden" name="id" value="<?= e($category['id']) ?>">
                            <label class="field field--grow">
                                <span>Название категории</span>
                                <input type="text" name="label" maxlength="60" required value="<?= e($category['label']) ?>">
                            </label>
                            <button class="btn btn--primary btn--sm" type="submit">Переименовать</button>
                        </form>
                        <div class="media-card__footer">
                            <span class="meta">Файл: data/categories.json</span>
                            <form class="form form--inline" method="post" action="<?= e(admin_base() . '/categories.php') ?>" data-confirm="Удалить категорию «<?= e($category['label']) ?>»? Она также исчезнет из новостей, где была отмечена.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="cat_delete">
                                <input type="hidden" name="id" value="<?= e($category['id']) ?>">
                                <button class="btn btn--ghost btn--sm btn--danger" type="submit">Удалить категорию</button>
                            </form>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
    <?php
    admin_foot();
}
