<?php
/**
 * Фильтры альбомов (data/categories.json → album_filters): CRUD кнопок-табов
 * над списком фотоальбомов. Это отдельная сущность от тегов альбома (tags):
 * теги остаются темами внутри альбома, фильтры управляются здесь вручную
 * и привязываются к альбомам чекбоксами в настройках альбома (вкладка «Фото»).
 */
declare(strict_types=1);

if (!defined('MAYACHOK_ADMIN')) {
    http_response_code(403);
    exit('Forbidden');
}

function album_filters_redirect(): void
{
    header('Location: ' . admin_base() . '/filters.php');
    exit;
}

/** @return array<int, array{id:string,label:string}> Редактируемые фильтры (без «Все»). */
function album_filters_editable(): array
{
    return array_values(array_filter(
        album_filters_load(),
        static fn (array $filter): bool => $filter['id'] !== CATEGORY_ALL['id']
    ));
}

function album_filters_handle_action(string $action): void
{
    csrf_verify();
    try {
        $editable = album_filters_editable();
        $ids = array_column($editable, 'id');

        if ($action === 'af_add') {
            $label = limit_text(post('label'), 60);
            if ($label === '') {
                throw new RuntimeException('Укажите название фильтра.');
            }
            $id = strtolower(trim(post('id')));
            if ($id === '') {
                $id = slugify($label);
                if (strlen($id) > 40) {
                    $id = rtrim(substr($id, 0, 40), '-');
                }
            }
            if ($id === 'all') {
                throw new RuntimeException('ID «all» зарезервирован для кнопки «Все» — выберите другой.');
            }
            if (!preg_match('/^[a-z0-9][a-z0-9\-]{0,39}$/', $id)) {
                throw new RuntimeException('ID фильтра: латиница, цифры и дефис, до 40 символов (например, mini-sad).');
            }
            if (in_array($id, $ids, true)) {
                throw new RuntimeException('Фильтр с ID «' . $id . '» уже есть.');
            }
            foreach ($editable as $filter) {
                if (strcasecmp($filter['label'], $label) === 0) {
                    throw new RuntimeException('Фильтр с названием «' . $label . '» уже есть.');
                }
            }
            $editable[] = ['id' => $id, 'label' => $label];
            album_filters_save($editable);
            flash_add('ok', 'Фильтр «' . $label . '» добавлен (ID: ' . $id . '). Привяжите к нему альбомы в разделе «Фото» → «Настройки альбома».');
        } elseif ($action === 'af_update') {
            $id = post('id');
            $label = limit_text(post('label'), 60);
            if ($label === '') {
                throw new RuntimeException('Название фильтра не может быть пустым.');
            }
            $found = false;
            foreach ($editable as &$filter) {
                if ($filter['id'] === $id) {
                    $filter['label'] = $label;
                    $found = true;
                    break;
                }
            }
            unset($filter);
            if (!$found) {
                throw new RuntimeException('Фильтр не найден — возможно, его уже удалили.');
            }
            album_filters_save($editable);
            flash_add('ok', 'Фильтр переименован в «' . $label . '».');
        } elseif ($action === 'af_delete') {
            $id = post('id');
            $next = [];
            $removed = null;
            foreach ($editable as $filter) {
                if ($filter['id'] === $id) {
                    $removed = $filter;
                    continue;
                }
                $next[] = $filter;
            }
            if ($removed === null) {
                throw new RuntimeException('Фильтр не найден — возможно, его уже удалили.');
            }
            album_filters_save($next);
            album_filters_purge($id);
            flash_add('ok', 'Фильтр «' . $removed['label'] . '» удалён и убран из альбомов, где был отмечен.');
        }
    } catch (Throwable $e) {
        flash_add('error', $e->getMessage());
    }
    album_filters_redirect();
}

function album_filters_render_page(array $counts, string $user): void
{
    $filters = album_filters_editable();
    $content = content_load();

    // Какие альбомы привязаны к каждому фильтру.
    $usage = [];
    foreach ($content['albums'] as $album) {
        foreach ((is_array($album['filters'] ?? null) ? $album['filters'] : []) as $filterId) {
            $usage[$filterId][] = $album['title'];
        }
    }

    admin_head('Фильтры альбомов', 'filters', $user, $counts);
    ?>
    <section aria-labelledby="album-filters-title">
        <div class="panel-head">
            <p class="eyebrow"><a class="adm-link" href="<?= e(admin_url('tab=photos')) ?>">← Фотоальбомы</a></p>
            <h1 id="album-filters-title">🏷️ Управление фильтрами альбомов</h1>
            <p class="lead">Кнопки-фильтры над списком альбомов на сайте. Это отдельная сущность от тегов альбома: теги — темы внутри альбома, а фильтры выбираются вручную здесь и привязываются к альбомам в разделе «Фото» → «Настройки альбома». Хранятся в <code>data/categories.json</code> → <code>album_filters</code>.</p>
        </div>

        <p class="blog-toolbar">
            <a class="btn btn--ghost btn--sm" href="<?= e(admin_url('tab=photos')) ?>">← К фотоальбомам</a>
            <a class="btn btn--ghost btn--sm" href="<?= e(admin_base() . '/categories.php') ?>">Категории новостей</a>
            <a class="btn btn--ghost btn--sm" href="<?= e(site_url('')) ?>#services" target="_blank" rel="noopener">Посмотреть фильтры на сайте ↗</a>
        </p>

        <div class="card">
            <h2 class="card__title">Текущие фильтры</h2>
            <?php if ($filters === []): ?>
                <p class="form-hint">Фильтров пока нет — на сайте над списком альбомов будет только кнопка «Все». Добавьте первый в форме ниже.</p>
            <?php else: ?>
                <div class="chips filter-chips-preview" aria-label="Как кнопки выглядят на сайте">
                    <span class="chip is-active">Все</span>
                    <?php foreach ($filters as $filter): ?>
                        <span class="chip"><?= e($filter['label']) ?></span>
                    <?php endforeach; ?>
                </div>
                <p class="form-hint">На сайте кнопки идут в этом порядке: «Все» → фильтры из списка ниже. Альбом попадает в кнопку, только если он привязан к ней в настройках альбома; теги альбома на фильтры не влияют.</p>
            <?php endif; ?>
        </div>

        <details class="card add-box" open>
            <summary><span class="add-box__plus">+</span> Добавить фильтр</summary>
            <form class="form" method="post" action="<?= e(admin_base() . '/filters.php') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="af_add">
                <div class="form-grid">
                    <label class="field">
                        <span>Название</span>
                        <input type="text" name="label" maxlength="60" required placeholder="Например: Развивающие занятия">
                        <small>Так кнопка будет называться на сайте.</small>
                    </label>
                    <label class="field field--small">
                        <span>ID <small>латиницей, необязательно</small></span>
                        <input type="text" name="id" maxlength="40" pattern="[a-z0-9][a-z0-9\-]{0,39}" placeholder="razvivayushchie-zanyatiya" autocapitalize="none" spellcheck="false">
                        <small>Если пусто — получится из названия. «all» зарезервирован для «Все».</small>
                    </label>
                </div>
                <div class="form-actions">
                    <button class="btn btn--primary" type="submit">Сохранить</button>
                    <span class="form-hint">Новый фильтр сразу появится кнопкой на сайте; привяжите к нему альбомы в разделе «Фото».</span>
                </div>
            </form>
        </details>

        <h2 class="list-title">Существующие фильтры <span class="muted">· <?= count($filters) ?> + «Все»</span></h2>

        <div class="media-list">
            <article class="media-card media-card--row">
                <div class="media-card__body">
                    <p class="badges">
                        <span class="badge">ID: all</span>
                        <span class="badge badge--ok">зарезервирован</span>
                        <span class="badge">альбомов: <?= count($content['albums']) ?></span>
                    </p>
                    <p class="media-card__text"><strong>Все</strong> — кнопка есть всегда и показывает все альбомы. Её нельзя удалить или переименовать.</p>
                </div>
            </article>

            <?php foreach ($filters as $filter): ?>
                <?php $bound = $usage[$filter['id']] ?? []; ?>
                <article class="media-card media-card--row">
                    <div class="media-card__body">
                        <p class="badges">
                            <span class="badge">ID: <?= e($filter['id']) ?></span>
                            <span class="badge">альбомов: <?= count($bound) ?></span>
                        </p>
                        <p class="media-card__text">
                            <?php if ($bound !== []): ?>
                                Альбомы: <?= e(implode(', ', $bound)) ?>
                            <?php else: ?>
                                Пока не привязан ни к одному альбому — кнопка на сайте будет пустой. Привяжите альбомы в разделе «Фото» → «Настройки альбома».
                            <?php endif; ?>
                        </p>
                        <form class="form form--row" method="post" action="<?= e(admin_base() . '/filters.php') ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="af_update">
                            <input type="hidden" name="id" value="<?= e($filter['id']) ?>">
                            <label class="field field--grow">
                                <span>Название фильтра</span>
                                <input type="text" name="label" maxlength="60" required value="<?= e($filter['label']) ?>">
                            </label>
                            <button class="btn btn--primary btn--sm" type="submit">Переименовать</button>
                        </form>
                        <div class="media-card__footer">
                            <span class="meta">data/categories.json → album_filters</span>
                            <form class="form form--inline" method="post" action="<?= e(admin_base() . '/filters.php') ?>" data-confirm="Удалить фильтр «<?= e($filter['label']) ?>»? Он исчезнет с сайта и будет убран из альбомов, где отмечен.<?= $bound !== [] ? ' Привязанные альбомы: ' . e(implode(', ', $bound)) . '.' : '' ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="af_delete">
                                <input type="hidden" name="id" value="<?= e($filter['id']) ?>">
                                <button class="btn btn--ghost btn--sm btn--danger" type="submit">Удалить фильтр</button>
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
