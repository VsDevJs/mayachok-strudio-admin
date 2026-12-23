import { useEffect, useMemo, useRef, useState, type ReactNode } from "react";
import { Swiper, SwiperSlide } from "swiper/react";
import { A11y, Keyboard, Navigation, Pagination } from "swiper/modules";
import "swiper/css";
import "swiper/css/navigation";
import "swiper/css/pagination";
import { Fancybox } from "@fancyapps/ui/dist/fancybox/";
import "@fancyapps/ui/dist/fancybox/fancybox.css";
import {
  ArrowDown,
  ArrowLeft,
  ArrowRight,
  ArrowUpRight,
  Camera,
  Film,
  Images,
  Search,
  Send,
  X,
} from "lucide-react";
import { site } from "@/data";
import { albums, searchTags, videos, type Album, type VideoItem } from "@/data/albums";
import { albumFilters } from "@/data/content";
import Reveal from "./Reveal";

type Tab = "photo" | "video";
// При первом открытии вкладки и по кнопке «Показать ещё» добавляем по 6 видео.
const VIDEO_BATCH_SIZE = 6;

/** Приводит строку к виду, удобному для поиска: нижний регистр, ё → е, без знаков. */
const normalize = (value: string) =>
  value
    .toLowerCase()
    .replace(/ё/g, "е")
    .replace(/[^\p{L}\p{N}]+/gu, " ")
    .replace(/\s+/g, " ")
    .trim();

/** Поиск идёт по названию, описанию, тегам и alt фотографий. */
const albumHaystack = (album: Album) =>
  normalize(
    [
      album.title,
      album.short,
      album.description,
      album.tags.join(" "),
      album.photos.map((photo) => photo.alt).join(" "),
    ].join(" ")
  );

const videoHaystack = (video: VideoItem) => normalize(`${video.title} ${video.description}`);

const matches = (haystack: string, query: string) => {
  const tokens = normalize(query).split(" ").filter(Boolean);
  return tokens.length === 0 || tokens.every((token) => haystack.includes(token));
};

const plural = (count: number, forms: [string, string, string]) => {
  const mod10 = count % 10;
  const mod100 = count % 100;
  if (mod10 === 1 && mod100 !== 11) return forms[0];
  if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) return forms[1];
  return forms[2];
};

export default function Services() {
  const [query, setQuery] = useState("");
  const [tab, setTab] = useState<Tab>("photo");
  const [visibleVideoCount, setVisibleVideoCount] = useState(VIDEO_BATCH_SIZE);
  const [openAlbumId, setOpenAlbumId] = useState<string | null>(null);
  const [albumTag, setAlbumTag] = useState("all");
  const viewerRef = useRef<HTMLDivElement>(null);

  // Именованные якоря открывают раздел и сразу применяют нужный тип контента и поиск.
  useEffect(() => {
    const openServiceShortcut = () => {
      const hash = window.location.hash.replace(/^#\/?/, "");
      if (hash !== "studio-photos" && hash !== "kak-proyti") return;
      if (hash === "kak-proyti") {
        setTab("video");
        setQuery("Как к нам пройти");
      } else {
        setTab("photo");
        setQuery("Фото нашей студии");
      }
      setVisibleVideoCount(VIDEO_BATCH_SIZE);
      setOpenAlbumId(null);
      window.setTimeout(() => {
        document.getElementById("services")?.scrollIntoView({ behavior: "smooth", block: "start" });
        // Очищаем одноразовый якорь после перехода, чтобы он не переоткрывал фильтр позже.
        if (window.location.hash.replace(/^#\/?/, "") === hash) {
          window.history.replaceState(window.history.state, "", `${window.location.pathname}${window.location.search}`);
        }
      }, 100);
    };

    openServiceShortcut();
    window.addEventListener("hashchange", openServiceShortcut);
    return () => window.removeEventListener("hashchange", openServiceShortcut);
  }, []);

  // Индексы собираем при рендере: данные могли прийти из content.json (админка).
  const albumIndex = useMemo(
    () => albums.map((album) => ({ album, haystack: albumHaystack(album) })),
    []
  );
  // Закреплённые видео идут первыми; остальные — по order от большего к меньшему.
  const videoIndex = useMemo(
    () =>
      videos
        .map((video, index) => ({ video, index, haystack: videoHaystack(video) }))
        .sort(
          (a, b) =>
            Number(Boolean(b.video.featured)) - Number(Boolean(a.video.featured)) ||
            b.video.order - a.video.order ||
            a.index - b.index
        ),
    []
  );

  // Активный фильтр — из реестра categories.json → album_filters (не из тегов альбомов).
  // Если выбранный id исчез из реестра, показываем «Все».
  const activeAlbumFilter = albumFilters.find((filter) => filter.id === albumTag) ?? albumFilters[0];
  const activeAlbumFilterId = activeAlbumFilter?.id ?? "all";
  const activeAlbumFilterLabel = activeAlbumFilter && activeAlbumFilterId !== "all" ? activeAlbumFilter.label : "";

  // Альбом попадает в кнопку-фильтр, только если привязан к ней (album.filters).
  // У старых альбомов без поля filters работает фолбэк «ID альбома как фильтр»
  // (совпадает с миграцией в PHP content_load): так фильтры работают сразу после обновления.
  const filteredAlbums = useMemo(
    () =>
      albumIndex
        .filter(
          ({ album }) =>
            activeAlbumFilterId === "all" ||
            (album.filters ?? [album.id]).includes(activeAlbumFilterId)
        )
        .filter(({ haystack }) => matches(haystack, query))
        .map(({ album }) => album),
    [albumIndex, activeAlbumFilterId, query]
  );
  const filteredVideos = useMemo(
    () => videoIndex.filter(({ haystack }) => matches(haystack, query)).map(({ video }) => video),
    [videoIndex, query]
  );
  const visibleVideos = filteredVideos.slice(0, visibleVideoCount);
  const hasMoreVideos = visibleVideos.length < filteredVideos.length;
  const activeAlbum = useMemo(
    () => albums.find((album) => album.id === openAlbumId) ?? null,
    [openAlbumId]
  );

  const cleanQuery = query.trim();

  useEffect(() => {
    setVisibleVideoCount(VIDEO_BATCH_SIZE);
  }, [query, tab]);

  const handleQuery = (value: string) => {
    setQuery(value);
    setVisibleVideoCount(VIDEO_BATCH_SIZE);
    if (openAlbumId) setOpenAlbumId(null);
  };

  // Кнопки тем заполняют строку поиска; кнопка фото студии оставляет открытыми фотоальбомы.
  const applyTag = (value: string) => {
    setQuery(value);
    setVisibleVideoCount(VIDEO_BATCH_SIZE);
    setOpenAlbumId(null);
    if (normalize(value) === normalize("Фото нашей студии")) setTab("photo");
    if (normalize(value) === normalize("Как к нам пройти")) setTab("video");
  };

  const switchTab = (next: Tab) => {
    setTab(next);
    setVisibleVideoCount(VIDEO_BATCH_SIZE);
    setOpenAlbumId(null);
  };

  const resetSearch = () => {
    setQuery("");
    setAlbumTag("all");
    setVisibleVideoCount(VIDEO_BATCH_SIZE);
    setOpenAlbumId(null);
  };

  const showMoreVideos = () => {
    setVisibleVideoCount((count) => Math.min(count + VIDEO_BATCH_SIZE, filteredVideos.length));
  };

  // при открытии альбома мягко подводим взгляд к началу просмотра
  useEffect(() => {
    if (!openAlbumId) return;
    const timer = window.setTimeout(() => {
      viewerRef.current?.scrollIntoView({ behavior: "smooth", block: "start" });
    }, 80);
    return () => window.clearTimeout(timer);
  }, [openAlbumId]);

  const albumWord = (count: number) => plural(count, ["альбом", "альбома", "альбомов"]);

  let results: ReactNode = null;
  if (tab === "video") {
    if (filteredVideos.length > 0) {
      results = (
        <>
          Найдено: <strong>{filteredVideos.length}</strong> видео
          {cleanQuery ? ` по запросу «${cleanQuery}»` : ""}
        </>
      );
    }
  } else if (activeAlbum) {
    results = (
      <>
        Альбом <strong>«{activeAlbum.title}»</strong> · {activeAlbum.photos.length} фото
      </>
    );
  } else if (filteredAlbums.length > 0) {
    results = (
      <>
        Найдено: <strong>{filteredAlbums.length}</strong> {albumWord(filteredAlbums.length)} из{" "}
        {albums.length}
        {cleanQuery ? ` по запросу «${cleanQuery}»` : ""}
        {activeAlbumFilterLabel ? ` · фильтр «${activeAlbumFilterLabel}»` : ""}
      </>
    );
  }

  return (
    <section
      className="section services"
      id="services"
      aria-labelledby="services-title"
      style={{ scrollMarginTop: 84 }}
    >
      <div className="container">
        <Reveal className="section-head">
          <p className="eyebrow">Альбомы и видео</p>
          <h2 className="section-title" id="services-title">
            Наши занятия и работы
          </h2>
          <p className="section-lead">
          Загляните в фотоальбомы и видео: здесь — наши занятия, праздники и творческие
          мастерские. Ищите по названию, теме или слову — например, «фортепиано» или «рисование».
          </p>
        </Reveal>

        <Reveal>
          <div className="toolbar">
            <div className="search">
              <Search size={19} aria-hidden="true" />
              <input
                type="search"
                value={query}
                onChange={(event) => handleQuery(event.target.value)}
                placeholder="Поиск: фортепиано, рисование, праздник…"
                aria-label="Поиск по альбомам и видео"
                autoComplete="off"
                spellCheck={false}
              />
              {query !== "" && (
                <button
                  type="button"
                  className="search__clear"
                  aria-label="Очистить поиск"
                  onClick={() => handleQuery("")}
                >
                  <X size={16} aria-hidden="true" />
                </button>
              )}
            </div>

            <div className="media-tabs" role="group" aria-label="Что показать">
              <button
                type="button"
                className={`media-tab${tab === "photo" ? " is-active" : ""}`}
                aria-pressed={tab === "photo"}
                onClick={() => switchTab("photo")}
              >
                <Images size={17} aria-hidden="true" />
                Фотоальбомы
              </button>
              <button
                type="button"
                className={`media-tab${tab === "video" ? " is-active" : ""}`}
                aria-pressed={tab === "video"}
                onClick={() => switchTab("video")}
              >
                <Film size={17} aria-hidden="true" />
                Видео
              </button>
            </div>
          </div>

          {tab === "video" && (
          <div className="tag-row" role="group" aria-label="Быстрый поиск по темам">
            {searchTags.map((tag) => {
              const isActive = normalize(query) === normalize(tag.value);
              const isDirections = tag.label === "Как к нам пройти";
              return (
                <button
                  key={tag.label}
                  type="button"
                  className={`tag${isActive ? " is-active" : ""}${isDirections ? " tag--accent" : ""}`}
                  aria-pressed={isActive}
                  onClick={() => applyTag(tag.value)}
                >
                  {tag.label}
                </button>
              );
            })}
          </div>
          )}

          {tab === "photo" && !activeAlbum && albumFilters.length > 1 && (
            <div className="tag-row album-filter-row" role="group" aria-label="Фильтр альбомов">
              {albumFilters.map((filter) => {
                const isActive = activeAlbumFilterId === filter.id;
                return (
                  <button
                    key={filter.id}
                    type="button"
                    className={`tag${isActive ? " is-active" : ""}`}
                    aria-pressed={isActive}
                    onClick={() => setAlbumTag(filter.id)}
                  >
                    {filter.label}
                  </button>
                );
              })}
            </div>
          )}

          <p className="results" role="status" aria-live="polite">
            {results}
            {tab === "video" && filteredVideos.length > VIDEO_BATCH_SIZE && (
              <span>
                {" "}· показано {visibleVideos.length} из {filteredVideos.length}
              </span>
            )}
          </p>

          {tab === "photo" ? (
            activeAlbum ? (
              <div className="album-view-wrap" ref={viewerRef}>
                <AlbumView album={activeAlbum} onBack={() => setOpenAlbumId(null)} />
              </div>
            ) : filteredAlbums.length > 0 ? (
              <div className="albums-grid">
                {filteredAlbums.map((album) => (
                  <AlbumCard
                    key={album.id}
                    album={album}
                    onOpen={() => setOpenAlbumId(album.id)}
                  />
                ))}
              </div>
            ) : (
              <EmptyState
                query={cleanQuery}
                tab={tab}
                filterLabel={activeAlbumFilterLabel}
                onReset={resetSearch}
              />
            )
          ) : filteredVideos.length > 0 ? (
            <div className="videos-grid">
              {visibleVideos.map((video) =>
                video.available ? (
                  <VideoPlayer key={video.id} video={video} />
                ) : (
                  <VideoUnavailableCard key={video.id} video={video} />
                )
              )}
            </div>
          ) : (
            <EmptyState query={cleanQuery} tab={tab} onReset={resetSearch} />
          )}

          {tab === "video" && hasMoreVideos && (
            <div className="video-more">
              <button
                type="button"
                className="btn btn--ghost video-more__button"
                onClick={showMoreVideos}
              >
                Показать ещё видео
                <ArrowDown size={17} aria-hidden="true" />
              </button>
            </div>
          )}

          <SocialChannels />
        </Reveal>
      </div>
    </section>
  );
}

function VideoPlayer({ video }: { video: VideoItem }) {
  const [failed, setFailed] = useState(false);

  if (failed) {
    return <VideoUnavailableCard video={video} />;
  }

  return (
    <article className="video-card">
      <div
        className={`video-card__frame${video.orientation === "portrait" ? " video-card__frame--portrait" : ""}`}
      >
        <video
          controls
          playsInline
          preload="metadata"
          poster={video.poster}
          width={video.orientation === "portrait" ? 1072 : 1280}
          height={video.orientation === "portrait" ? 1920 : 720}
          title={video.title}
          onError={() => setFailed(true)}
        >
          <source src={video.src} type="video/mp4" />
          Ваш браузер не поддерживает встроенное видео.{" "}
          <a href={video.src}>Открыть ролик</a>.
        </video>
      </div>
      <div className="video-card__body">
        <h3 className="video-card__title">{video.title}</h3>
        <p className="video-card__text">{video.description}</p>
      </div>
    </article>
  );
}

function VideoUnavailableCard({ video }: { video: VideoItem }) {
  return (
    <article className="video-card video-card--placeholder">
      <div
        className={`video-card__frame video-card__frame--placeholder${video.orientation === "portrait" ? " video-card__frame--portrait" : ""}`}
      >
        <img
          src={video.poster}
          alt=""
          width={1280}
          height={720}
          loading="lazy"
          decoding="async"
          onError={(event) => {
            event.currentTarget.onerror = null;
            event.currentTarget.src = "/img/about/mayachok-room.jpg";
          }}
        />
        <div className="video-card__placeholder-label">
          <span className="video-card__placeholder-icon" aria-hidden="true">
            <Film size={22} />
          </span>
          <span>Видео скоро появится, возвращайтесь!</span>
        </div>
      </div>
      <div className="video-card__body">
        <h3 className="video-card__title">{video.title}</h3>
        <p className="video-card__text">{video.description}</p>
      </div>
    </article>
  );
}

function SocialChannels() {
  return (
    <div className="services-socials">
      <p>
        Больше фото, видео и новостей — в наших каналах. Возникли вопросы?{" "}
        <a className="services-socials__contact" href="#contacts">
          Свяжитесь с нами в разделе «Контакты».
        </a>
      </p>
      <nav aria-label="Каналы студии в соцсетях">
        <a href={site.telegram} target="_blank" rel="noopener noreferrer">
          <Send size={15} aria-hidden="true" />
          Telegram
          <ArrowUpRight size={13} aria-hidden="true" />
        </a>
        <a href={site.vk} target="_blank" rel="noopener noreferrer">
          <span className="services-socials__vk" aria-hidden="true">VK</span>
          ВКонтакте
          <ArrowUpRight size={13} aria-hidden="true" />
        </a>
        <a href={site.instagram} target="_blank" rel="noopener noreferrer">
          <Camera size={15} aria-hidden="true" />
          Instagram
          <ArrowUpRight size={13} aria-hidden="true" />
        </a>
      </nav>
    </div>
  );
}

/* ------------------------------------------------------------------ */

function AlbumCard({ album, onOpen }: { album: Album; onOpen: () => void }) {
  if (album.photos.length === 0) {
    return (
      <article className="album-card album-card--empty">
        <div className="album-card__empty-visual" aria-hidden="true">
          <Images size={28} />
        </div>
        <div className="album-card__body">
          <h3 className="album-card__title">{album.title}</h3>
          <p className="album-card__text">
            Фотографии скоро будут, возвращайтесь! :)
          </p>
        </div>
      </article>
    );
  }

  const cover = album.photos[0];
  return (
    <article className="album-card">
      <div className="album-card__cover">
        <img
          src={cover.src}
          alt={cover.alt}
          width={1280}
          height={853}
          loading="lazy"
          decoding="async"
        />
        <span className="album-card__count">
          <Images size={14} aria-hidden="true" />
          {album.photos.length} фото
        </span>
      </div>
      <div className="album-card__body">
        <h3 className="album-card__title">{album.title}</h3>
        <p className="album-card__text">{album.short}</p>
        <ul className="album-card__tags" aria-label="Темы альбома">
          {album.tags.slice(0, 3).map((tag) => (
            <li key={tag}>{tag}</li>
          ))}
        </ul>
        <span className="album-card__more" aria-hidden="true">
          Смотреть альбом
          <ArrowRight size={16} aria-hidden="true" />
        </span>
      </div>
      <button
        type="button"
        className="album-card__btn"
        onClick={onOpen}
        aria-label={`Открыть альбом «${album.title}», ${album.photos.length} фото`}
      />
    </article>
  );
}

function AlbumView({ album, onBack }: { album: Album; onBack: () => void }) {
  const albumRef = useRef<HTMLDivElement>(null);
  const fancyboxGroup = `album-${album.id}`;

  useEffect(() => {
    const root = albumRef.current;
    if (!root) return;

    const selector = `[data-fancybox="${fancyboxGroup}"]`;
    // Hash: false — адресная строка используется hash-роутингом сайта.
    Fancybox.bind(root, selector, { Carousel: { infinite: false }, Hash: false });
    return () => Fancybox.unbind(root, selector);
  }, [fancyboxGroup]);

  return (
    <div className="album-view" ref={albumRef}>
      <div className="album-view__top">
        <div className="album-view__info">
          <p className="album-view__eyebrow">
            Альбом · {album.photos.length} {plural(album.photos.length, ["фотография", "фотографии", "фотографий"])}
          </p>
          <h3 className="album-view__title">{album.title}</h3>
          <p className="album-view__text">{album.description}</p>
          <div className="album-view__tags">
            {album.tags.map((tag) => (
              <span className="chip" key={tag}>
                {tag}
              </span>
            ))}
          </div>
        </div>

        <button type="button" className="btn btn--ghost btn--sm album-view__back" onClick={onBack}>
          <ArrowLeft size={16} aria-hidden="true" />
          Все альбомы
        </button>
      </div>

      {/* Swiper-листалка фотоальбома; подпись каждого фото берётся из photo.alt. */}
      <Swiper
        key={album.id}
        className="album-swiper"
        modules={[Navigation, Pagination, Keyboard, A11y]}
        navigation
        keyboard={{ enabled: true }}
        pagination={{ clickable: true }}
        speed={550}
        spaceBetween={16}
        slidesPerView={1}
        grabCursor
        breakpoints={{
          760: { slidesPerView: 2, spaceBetween: 18 },
          1180: { slidesPerView: 3, spaceBetween: 20 },
        }}
        a11y={{
          enabled: true,
          containerMessage: `Фотоальбом «${album.title}»`,
          containerRoleDescriptionMessage: "карусель фотографий",
          itemRoleDescriptionMessage: "фотография",
        }}
      >
        {album.photos.map((photo, index) => (
          <SwiperSlide key={photo.src}>
            <a
              className="album-slide-link"
              href={photo.src}
              data-fancybox={fancyboxGroup}
              data-caption={photo.alt}
              aria-label={`Открыть фото крупно: ${photo.alt}`}
            >
              <figure className="album-slide">
                {photo.featured && (
                  <span className="album-slide__badge">★ Выбор «Маячка»</span>
                )}
                <img
                  src={photo.src}
                  alt={photo.alt}
                  width={1280}
                  height={853}
                  loading={index < 3 ? "eager" : "lazy"}
                  decoding="async"
                />
                <figcaption className="album-slide__caption">{photo.alt}</figcaption>
              </figure>
            </a>
          </SwiperSlide>
        ))}
      </Swiper>
    </div>
  );
}

function EmptyState({
  query,
  tab,
  filterLabel,
  onReset,
}: {
  query: string;
  tab: Tab;
  /** Название активного фильтра альбомов (если выбран не «Все»). */
  filterLabel?: string;
  onReset: () => void;
}) {
  const hasFilter = Boolean(filterLabel && filterLabel.trim() !== "");
  return (
    <div className="empty">
      <span className="empty__icon" aria-hidden="true">
        <Search size={24} />
      </span>
      <h3>
        {query
          ? `По запросу «${query}» пока ничего не нашлось`
          : hasFilter
            ? `В фильтре «${filterLabel}» пока нет альбомов`
            : "Пока ничего не нашлось"}
      </h3>
      <p>
        {hasFilter && !query
          ? "Попробуйте выбрать другой фильтр или сбросьте его — покажем все альбомы."
          : `Попробуйте другое слово или напишите нам в Telegram — подскажем, есть ли подходящее занятие${tab === "video" ? " или видео" : " или альбом"}.`}
      </p>
      <div className="empty__actions">
        <button type="button" className="btn btn--ghost btn--sm" onClick={onReset}>
          {hasFilter ? "Сбросить фильтры" : "Сбросить поиск"}
        </button>
        <a
          className="btn btn--primary btn--sm"
          href={site.telegram}
          target="_blank"
          rel="noopener noreferrer"
        >
          <Send size={16} aria-hidden="true" />
          Спросить в Telegram
        </a>
      </div>
    </div>
  );
}
