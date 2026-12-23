import { useEffect, useMemo, useRef, useState } from "react";
import { Swiper, SwiperSlide } from "swiper/react";
import { A11y, Keyboard, Navigation, Pagination } from "swiper/modules";
import "swiper/css";
import "swiper/css/navigation";
import "swiper/css/pagination";
import {
  ArrowUpRight,
  CalendarDays,
  Camera,
  ChevronDown,
  ChevronUp,
  Mail,
  Newspaper,
  Search,
  SearchX,
  Send,
  X,
} from "lucide-react";
import { newsCategories, posts, socials, type NewsPost } from "@/data/content";
import { SubscribeModal } from "@/components/Subscribe";
import {
  EMPTY_NEWS_FILTER,
  filterNewsPosts,
  isDateRangeReversed,
  isNewsFilterActive,
  pluralRu,
  type NewsFilter,
} from "@/utils/news";

const NEWS_FORMS = ["новость", "новости", "новостей"] as const;
const PHOTO_FORMS = ["фотография", "фотографии", "фотографий"] as const;

const formatNewsDate = (date: string) => {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(date)) return date;
  const parsed = new Date(`${date}T12:00:00`);
  return new Intl.DateTimeFormat("ru-RU", {
    day: "2-digit",
    month: "2-digit",
    year: "numeric",
  }).format(parsed);
};

type Slide = {
  key: string;
  type: "photo" | "video";
  src: string;
  caption: string;
  poster?: string;
};

/**
 * Слайды карусели: медиафайлы поста. Обложка всегда идёт первой
 * (если её нет среди медиа — добавляется первым слайдом как превью ленты).
 */
function buildSlides(post: NewsPost): Slide[] {
  const slides: Slide[] = (post.media ?? []).map((item, index) => ({
    key: `${post.id}-${index}`,
    type: item.type === "video" ? "video" : "photo",
    src: item.src,
    caption: item.caption ?? "",
    poster: item.poster,
  }));

  const cover = (post.cover ?? "").trim();
  if (cover) {
    const index = slides.findIndex((slide) => slide.src === cover);
    if (index > 0) {
      const [coverSlide] = slides.splice(index, 1);
      slides.unshift(coverSlide);
    } else if (index === -1) {
      slides.unshift({ key: `${post.id}-cover`, type: "photo", src: cover, caption: "" });
    }
  }
  return slides;
}

export default function NewsPage() {
  const [filter, setFilter] = useState<NewsFilter>(EMPTY_NEWS_FILTER);
  const [subscribeOpen, setSubscribeOpen] = useState(false);
  const total = posts.length;

  const filtered = useMemo(() => filterNewsPosts(posts, filter), [filter]);
  const active = isNewsFilterActive(filter);
  const reversed = isDateRangeReversed(filter);

  const resetFilters = () => setFilter(EMPTY_NEWS_FILTER);

  return (
    <main id="main" tabIndex={-1} className="news-page">
      <section className="news-hero" aria-labelledby="news-title">
        <div className="container">
          <nav className="crumbs" aria-label="Хлебные крошки">
            <a href="#top">Главная</a>
            <span aria-hidden="true">/</span>
            <span aria-current="page">Новости</span>
          </nav>

          <p className="eyebrow">Новости</p>
          <h1 className="news-hero__title" id="news-title">
            Новости студии <span className="text-accent">«Маячок»</span>
          </h1>
          <p className="news-hero__lead">
            Анонсы занятий и праздников, новые фото и видео, небольшие заметки из жизни студии —
            всё самое свежее в одной ленте.
          </p>
          <p className="news-hero__social">
            Все новости также анонсируются в наших социальных сетях:{" "}
            <a href={socials.telegramUrl} target="_blank" rel="noopener noreferrer">
              <Send size={14} aria-hidden="true" />
              Telegram
            </a>{" "}
            <a href={socials.vkUrl} target="_blank" rel="noopener noreferrer">
              <span className="news-social-vk" aria-hidden="true">
                VK
              </span>
              ВКонтакте
            </a>{" "}
            <a href={socials.instagramUrl} target="_blank" rel="noopener noreferrer">
              <Camera size={14} aria-hidden="true" />
              Instagram
            </a>
          </p>
        </div>
      </section>

      <section className="news-feed" aria-label="Лента новостей">
        <div className="container">
          {total === 0 ? (
            <NoNewsYet />
          ) : (
            <>
              <div className="news-topline">
                <div className="news-cats" role="group" aria-label="Категории новостей">
                  {newsCategories.map((category) => {
                    const isActive = filter.category === category.id;
                    return (
                      <button
                        key={category.id}
                        type="button"
                        className={`news-cat${isActive ? " is-active" : ""}`}
                        aria-pressed={isActive}
                        onClick={() => setFilter((current) => ({ ...current, category: category.id }))}
                      >
                        {category.label}
                      </button>
                    );
                  })}
                </div>
                <button
                  type="button"
                  className="btn btn--primary news-subscribe"
                  onClick={() => setSubscribeOpen(true)}
                >
                  <Mail size={17} aria-hidden="true" />
                  Подписаться на рассылку
                </button>
              </div>

              <NewsFilters
                filter={filter}
                onChange={setFilter}
                onReset={resetFilters}
                active={active}
                reversed={reversed}
                total={total}
                found={filtered.length}
              />

              {filtered.length === 0 ? (
                <NothingFound onReset={resetFilters} />
              ) : (
                <div className="news-list">
                  {filtered.map((post, index) => (
                    <NewsCard key={post.id} post={post} delay={Math.min(index, 3) * 70} />
                  ))}
                </div>
              )}
              <SubscribeModal open={subscribeOpen} onClose={() => setSubscribeOpen(false)} />
            </>
          )}
        </div>
      </section>
    </main>
  );
}

/* ------------------------------------------------------------------ */
/*  Фильтры: поиск по словам/дате и диапазон дат                        */
/* ------------------------------------------------------------------ */

function NewsFilters({
  filter,
  onChange,
  onReset,
  active,
  reversed,
  total,
  found,
}: {
  filter: NewsFilter;
  onChange: (next: NewsFilter) => void;
  onReset: () => void;
  active: boolean;
  reversed: boolean;
  total: number;
  found: number;
}) {
  return (
    <form
      className="news-filters"
      role="search"
      aria-label="Поиск и фильтр новостей"
      onSubmit={(event) => event.preventDefault()}
    >
      <div className="news-filters__row">
        <div className="news-filter news-filter--search">
          <label className="news-filter__label" htmlFor="news-search">
            Поиск по новостям
          </label>
          <div className="news-filter__control">
            <Search size={18} aria-hidden="true" />
            <input
              id="news-search"
              type="search"
              value={filter.query}
              onChange={(event) => onChange({ ...filter, query: event.target.value })}
              placeholder="Заголовок, текст или дата — например, 15.12.2026"
              autoComplete="off"
              spellCheck={false}
            />
            {filter.query !== "" && (
              <button
                type="button"
                className="news-filter__clear"
                aria-label="Очистить поиск"
                onClick={() => onChange({ ...filter, query: "" })}
              >
                <X size={15} aria-hidden="true" />
              </button>
            )}
          </div>
        </div>

        <label className="news-filter news-filter--date">
          <span className="news-filter__label">С даты</span>
          <input
            className="news-filter__date"
            type="date"
            value={filter.dateFrom}
            onChange={(event) => onChange({ ...filter, dateFrom: event.target.value })}
          />
        </label>

        <label className="news-filter news-filter--date">
          <span className="news-filter__label">По дату</span>
          <input
            className="news-filter__date"
            type="date"
            value={filter.dateTo}
            onChange={(event) => onChange({ ...filter, dateTo: event.target.value })}
          />
        </label>

        <button
          type="button"
          className="btn btn--ghost btn--sm news-filters__reset"
          onClick={onReset}
          disabled={!active}
        >
          <X size={15} aria-hidden="true" />
          Сбросить
        </button>
      </div>

      <p
        className={`news-filters__status${reversed ? " news-filters__status--warn" : ""}`}
        role="status"
        aria-live="polite"
      >
        {reversed ? (
          "Дата «С даты» позже даты «По дату» — поменяйте их местами."
        ) : active ? (
          <>
            Найдено: <strong>{found}</strong> {pluralRu(found, NEWS_FORMS)} из {total}
          </>
        ) : (
          <>
            Всего новостей: <strong>{total}</strong>
          </>
        )}
      </p>
    </form>
  );
}

/* ------------------------------------------------------------------ */
/*  Заглушки                                                            */
/* ------------------------------------------------------------------ */

function NoNewsYet() {
  return (
    <div className="news-empty">
      <span className="news-empty__icon" aria-hidden="true">
        <Newspaper size={26} />
      </span>
      <h2>Новостей пока нет</h2>
      <p>
        Мы уже готовим для вас новые анонсы, фотографии и видео — обязательно всё расскажем.
        Заглядывайте сюда почаще, а пока можно заглянуть в наш Telegram-канал: там тоже всё
        самое свежее.
      </p>
      <div className="news-empty__actions">
        <a
          className="btn btn--primary btn--sm"
          href={socials.telegramUrl}
          target="_blank"
          rel="noopener noreferrer"
        >
          Наш Telegram-канал
          <ArrowUpRight size={15} aria-hidden="true" />
        </a>
      </div>
    </div>
  );
}

function NothingFound({ onReset }: { onReset: () => void }) {
  return (
    <div className="news-empty">
      <span className="news-empty__icon" aria-hidden="true">
        <SearchX size={26} />
      </span>
      <h2>Ничего не нашлось</h2>
      <p>
        По вашему запросу новостей нет. Попробуйте изменить формулировку, выбрать другой период
        или сбросить фильтры.
      </p>
      <div className="news-empty__actions">
        <button type="button" className="btn btn--ghost btn--sm" onClick={onReset}>
          Сбросить фильтры
        </button>
      </div>
    </div>
  );
}

/* ------------------------------------------------------------------ */
/*  Карточка новости                                                    */
/* ------------------------------------------------------------------ */

function NewsCard({ post, delay = 0 }: { post: NewsPost; delay?: number }) {
  const [expanded, setExpanded] = useState(false);
  const [canExpand, setCanExpand] = useState(false);
  const textRef = useRef<HTMLDivElement>(null);
  const slides = useMemo(() => buildSlides(post), [post]);

  const photoCount = (post.media ?? []).filter((item) => item.type === "photo").length;
  const videoCount = (post.media ?? []).filter((item) => item.type === "video").length;

  useEffect(() => {
    const element = textRef.current;
    if (!element) return;

    // Показываем кнопку «Читать полностью», только если текст не влез в 6 строк.
    const measure = () => {
      if (expanded) return;
      setCanExpand(element.scrollHeight > element.clientHeight + 4);
    };

    measure();
    const timer = window.setTimeout(measure, 350);
    window.addEventListener("resize", measure);
    if (typeof ResizeObserver !== "undefined") {
      const observer = new ResizeObserver(measure);
      observer.observe(element);
      return () => {
        window.clearTimeout(timer);
        window.removeEventListener("resize", measure);
        observer.disconnect();
      };
    }
    return () => {
      window.clearTimeout(timer);
      window.removeEventListener("resize", measure);
    };
  }, [expanded, post.id, post.text]);

  return (
    <article
      className={`news-card${expanded ? " is-expanded" : ""}`}
      id={`post-${post.id}`}
      aria-labelledby={`news-title-${post.id}`}
      style={delay ? { animationDelay: `${delay}ms` } : undefined}
    >
      <header className="news-card__head">
        <p className="news-card__eyebrow">
          <Newspaper size={15} aria-hidden="true" />
          Новость студии
        </p>
        <h2 className="news-card__title" id={`news-title-${post.id}`}>
          {post.title}
        </h2>
        <p className="news-card__meta">
          <CalendarDays size={16} aria-hidden="true" />
          <time dateTime={post.date}>{formatNewsDate(post.date)}</time>
          {photoCount > 0 && (
            <span className="news-card__count">
              {photoCount} {pluralRu(photoCount, PHOTO_FORMS)}
            </span>
          )}
          {videoCount > 0 && <span className="news-card__count">видео: {videoCount}</span>}
        </p>
      </header>

      {slides.length > 0 && (
        <div className="news-card__media">
          <Swiper
            className="news-swiper"
            modules={[Navigation, Pagination, Keyboard, A11y]}
            navigation
            keyboard={{ enabled: true }}
            pagination={{ clickable: true }}
            speed={500}
            spaceBetween={0}
            slidesPerView={1}
            grabCursor
            a11y={{
              enabled: true,
              containerMessage: `Медиа к новости «${post.title}»`,
              containerRoleDescriptionMessage: "карусель фото и видео",
              itemRoleDescriptionMessage: "слайд",
            }}
          >
            {slides.map((slide) => (
              <SwiperSlide key={slide.key}>
                <figure className="news-slide">
                  {slide.type === "video" ? (
                    <video
                      className="news-slide__media"
                      controls
                      playsInline
                      preload="metadata"
                      poster={slide.poster || post.cover || undefined}
                      title={slide.caption || post.title}
                    >
                      <source src={slide.src} type="video/mp4" />
                      Ваш браузер не поддерживает встроенное видео.{" "}
                      <a href={slide.src}>Открыть ролик</a>.
                    </video>
                  ) : (
                    <a
                      className="news-slide__media"
                      href={slide.src}
                      target="_blank"
                      rel="noopener noreferrer"
                      aria-label={`Открыть фото в полном размере: ${slide.caption || post.title}`}
                    >
                      <img
                        src={slide.src}
                        alt={slide.caption || post.title}
                        loading="lazy"
                        decoding="async"
                      />
                    </a>
                  )}
                  {slide.caption && (
                    <figcaption className="news-slide__caption">{slide.caption}</figcaption>
                  )}
                </figure>
              </SwiperSlide>
            ))}
          </Swiper>
        </div>
      )}

      <div className="news-card__body">
        <div
          ref={textRef}
          className={`news-card__text${expanded ? " is-expanded" : ""}`}
          // HTML из визуального редактора админки; очищается на сервере (strip_tags + белый список).
          dangerouslySetInnerHTML={{ __html: post.text }}
        />
        {(canExpand || expanded) && (
          <button
            type="button"
            className="news-card__toggle"
            aria-expanded={expanded}
            onClick={() => setExpanded((value) => !value)}
          >
            {expanded ? "Свернуть" : "Читать полностью"}
            {expanded ? (
              <ChevronUp size={16} aria-hidden="true" />
            ) : (
              <ChevronDown size={16} aria-hidden="true" />
            )}
          </button>
        )}
      </div>
    </article>
  );
}
