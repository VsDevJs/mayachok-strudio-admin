import {
  albums,
  videos,
  type Album,
  type GalleryPhoto,
  type VideoItem,
} from "./albums";
import siteJson from "./site.json";

/**
 * Живой контент сайта.
 *
 * В сборке нет ни одной реальной фотографии, видео, отзыва или новости:
 * здесь только пустые заготовки и типы. Всё наполнение приходит из
 * /data/content.json — файл создаёт и обновляет PHP-админка (папка admin).
 * Если файла нет или он недоступен, сайт покажет пустые разделы-заглушки.
 */

/* ------------------------------------------------------------------ */
/*  Отзывы                                                             */
/* ------------------------------------------------------------------ */

export type ReviewSourceId = "yandex" | "avito";

export type ReviewSource = {
  id: ReviewSourceId;
  label: string;
  writeLabel: string;
  writeUrl: string;
  emptyTitle: string;
  emptyText: string;
};

export type ReviewPhoto = {
  src: string;
  alt: string;
};

export type ReviewEntry = {
  id: string;
  source: ReviewSourceId;
  name: string;
  date: string;
  rating: number;
  text: string;
  photos?: ReviewPhoto[];
  /** Закреплённый отзыв показывается первым. */
  featured?: boolean;
  /** Порядок среди закреплённых: большее число — выше. */
  order?: number;
  /** Момент добавления (ISO): обычные отзывы сортируются по нему, новые выше. */
  createdAt?: string;
};

/* ------------------------------------------------------------------ */
/*  Новости                                                             */
/* ------------------------------------------------------------------ */

export type NewsMedia = {
  type: "photo" | "video";
  src: string;
  caption?: string;
  /** Постер для видео (если не задан — используется обложка поста). */
  poster?: string;
};

export type NewsPost = {
  id: string;
  title: string;
  date: string;
  /** HTML из визуального редактора (очищен на сервере). */
  text: string;
  media: NewsMedia[];
  /** Обложка для превью в ленте. */
  cover?: string;
  /** Категории фильтра (id из data/categories.json); «all» не хранится. */
  categories?: string[];
  pinned?: boolean;
  /** Индекс закрепления: 1 = выше всех. */
  pinned_order?: number;
  published?: boolean;
  createdAt?: string;
  updatedAt?: string;
};

/* ------------------------------------------------------------------ */
/*  Заготовки по умолчанию (без медиа)                                  */
/* ------------------------------------------------------------------ */

const fallbackSources: ReviewSource[] = [
  {
    id: "yandex",
    label: "Отзывы Яндекс",
    writeLabel: "Оставить отзыв на Яндексе",
    writeUrl: "",
    emptyTitle: "Пока отзывов нет",
    emptyText: "Будем рады вашей обратной связи — мы всегда открыты к улучшениям!",
  },
  {
    id: "avito",
    label: "Отзывы Авито",
    writeLabel: "Оставить отзыв на Авито",
    writeUrl: "",
    emptyTitle: "Пока отзывов на Авито нет",
    emptyText: "Пока ещё нет отзывов, скоро будут :)",
  },
];

/* ------------------------------------------------------------------ */
/*  Категории, магазин и соцсети (данные из JSON/PHP)                   */
/* ------------------------------------------------------------------ */

export type Category = { id: string; label: string };

export type ShopProduct = {
  id: string;
  title: string;
  /** HTML из редактора админки. */
  description: string;
  price: number;
  oldPrice?: number;
  category?: string;
  photos: string[];
  video?: string;
  published?: boolean;
  createdAt?: string;
};

export type SocialLinks = {
  telegramUrl: string;
  telegramBotUrl: string;
  vkUrl: string;
  instagramUrl: string;
  phone: string;
  phoneHref: string;
  email: string;
  siteUrl: string;
};

export const reviewSources: ReviewSource[] = fallbackSources.map((source) => ({ ...source }));
export const reviews: ReviewEntry[] = [];
export const posts: NewsPost[] = [];

/** Фильтры новостей: «Все» есть всегда, остальные приходят из data/categories.json → news_categories. */
export const newsCategories: Category[] = [{ id: "all", label: "Все" }];
/** Кнопки-фильтры альбомов: только из data/categories.json → album_filters (не из тегов альбомов). */
export const albumFilters: Category[] = [{ id: "all", label: "Все" }];
/** Категории магазина: data/categories.json → shop_categories (фолбэк — data/shop.json → categories). */
export const shopCategories: Category[] = [];
/** Товары из data/shop.json (только опубликованные). */
export const products: ShopProduct[] = [];

/** Соцсети и контакты: public API читает их из private/config/social.php. */
export const socials: SocialLinks = {
  // Значения по умолчанию — из site.json; при загрузке их заменяет ответ api/social.php
  // (источник — private/config/social.php). Здесь нельзя вызывать функции, объявленные ниже.
  telegramUrl: siteJson.telegram,
  telegramBotUrl: siteJson.telegramBot,
  vkUrl: siteJson.vk,
  instagramUrl: siteJson.instagram,
  phone: siteJson.phone,
  phoneHref: siteJson.phoneHref,
  email: siteJson.email,
  siteUrl: "https://mayachok-studio.ru",
};

/* ------------------------------------------------------------------ */
/*  Помощники                                                           */
/* ------------------------------------------------------------------ */

const asString = (value: unknown, fallback = ""): string =>
  typeof value === "string" ? value : typeof value === "number" ? String(value) : fallback;

const asNumber = (value: unknown, fallback = 0): number => {
  const parsed = typeof value === "number" ? value : Number.parseFloat(asString(value));
  return Number.isFinite(parsed) ? parsed : fallback;
};

const asFeatured = (value: unknown): boolean => value === true || value === 1 || value === "1";

const asRemoteUrl = (value: unknown): string => {
  const src = asString(value).trim();
  if (!src) return "";
  // Разрешаем только локальные пути и http(s)-ссылки.
  if (/^(https?:\/\/|\/)/i.test(src)) return src;
  return "";
};

const sortPhotos = (photos: GalleryPhoto[]): GalleryPhoto[] =>
  photos
    .map((photo, index) => ({ photo, index }))
    .sort(
      (a, b) =>
        Number(Boolean(b.photo.featured)) - Number(Boolean(a.photo.featured)) ||
        asNumber(b.photo.order) - asNumber(a.photo.order) ||
        (b.photo.createdAt ?? "").localeCompare(a.photo.createdAt ?? "") ||
        a.index - b.index
    )
    .map(({ photo }) => photo);

const sortVideos = (list: VideoItem[]): VideoItem[] =>
  list
    .map((video, index) => ({ video, index }))
    .sort(
      (a, b) =>
        Number(Boolean(b.video.featured)) - Number(Boolean(a.video.featured)) ||
        asNumber(b.video.order) - asNumber(a.video.order) ||
        (b.video.createdAt ?? "").localeCompare(a.video.createdAt ?? "") ||
        a.index - b.index
    )
    .map(({ video }) => video);

export const sortReviews = (list: ReviewEntry[]): ReviewEntry[] =>
  list
    .map((review, index) => ({ review, index }))
    .sort((a, b) => {
      const aFeatured = Number(Boolean(a.review.featured));
      const bFeatured = Number(Boolean(b.review.featured));
      if (aFeatured !== bFeatured) return bFeatured - aFeatured;
      const aPinned = aFeatured === 1;
      const bPinned = bFeatured === 1;
      const aOrder = aPinned ? asNumber(a.review.order) : 0;
      const bOrder = bPinned ? asNumber(b.review.order) : 0;
      if (aOrder !== bOrder) return bOrder - aOrder;
      // У обычных отзывов роль «даты добавления» играет дата отзыва.
      const aCreated = aPinned ? a.review.createdAt ?? "" : a.review.createdAt ?? a.review.date;
      const bCreated = bPinned ? b.review.createdAt ?? "" : b.review.createdAt ?? b.review.date;
      return bCreated.localeCompare(aCreated) || a.index - b.index;
    })
    .map(({ review }) => review);

/**
 * Порядок новостей: закреплённые выше (pinned_order по возрастанию),
 * затем обычные по дате — новые сверху.
 */
export const sortPosts = (list: NewsPost[]): NewsPost[] =>
  list
    .filter((post) => post.published !== false)
    .map((post, index) => ({ post, index }))
    .sort((a, b) => {
      const aPinned = Number(Boolean(a.post.pinned));
      const bPinned = Number(Boolean(b.post.pinned));
      if (aPinned !== bPinned) return bPinned - aPinned;
      if (aPinned === 1) {
        const byOrder = asNumber(a.post.pinned_order, 999) - asNumber(b.post.pinned_order, 999);
        if (byOrder !== 0) return byOrder;
      }
      return (
        b.post.date.localeCompare(a.post.date) ||
        (b.post.createdAt ?? "").localeCompare(a.post.createdAt ?? "") ||
        a.index - b.index
      );
    })
    .map(({ post }) => post);

/* ------------------------------------------------------------------ */
/*  Разбор content.json                                                 */
/* ------------------------------------------------------------------ */

const sanitizePhoto = (raw: unknown, title: string): GalleryPhoto | null => {
  if (!raw || typeof raw !== "object") return null;
  const item = raw as Record<string, unknown>;
  const src = asRemoteUrl(item.src);
  if (!src) return null;
  const photo: GalleryPhoto = {
    src,
    alt: asString(item.alt).trim() || `Фото из альбома «${title}»`,
  };
  if (asFeatured(item.featured)) photo.featured = true;
  const order = asNumber(item.order, 0);
  if (order !== 0) photo.order = order;
  const createdAt = asString(item.createdAt);
  if (createdAt) photo.createdAt = createdAt;
  return photo;
};

const sanitizeAlbum = (raw: unknown): Album | null => {
  if (!raw || typeof raw !== "object") return null;
  const item = raw as Record<string, unknown>;
  const id = asString(item.id).trim();
  if (!/^[a-z0-9-]{2,60}$/i.test(id)) return null;
  const title = asString(item.title).trim() || id;
  const photos = Array.isArray(item.photos)
    ? (item.photos.map((photo) => sanitizePhoto(photo, title)).filter(Boolean) as GalleryPhoto[])
    : [];
  const tags = Array.isArray(item.tags)
    ? item.tags.map((tag) => asString(tag).trim()).filter(Boolean)
    : [];
  // Привязка к кнопкам-фильтрам (id из album_filters); «all» не хранится.
  const filters = Array.isArray(item.filters)
    ? Array.from(
        new Set(
          item.filters
            .map((value) => asString(value).trim().toLowerCase())
            .filter((value) => /^[a-z0-9][a-z0-9-]{0,39}$/.test(value) && value !== "all")
        )
      )
    : [];
  const album: Album = {
    id,
    title,
    short: asString(item.short),
    description: asString(item.description),
    tags,
    photos: sortPhotos(photos),
  };
  // У старых альбомов (content.json без key filters) поле не выставляем — тогда на сайте
  // работает фолбэк «ID альбома как фильтр»; явный пустой массив означает «только Все».
  if (Array.isArray(item.filters)) album.filters = filters;
  return album;
};

const sanitizeVideo = (raw: unknown): VideoItem | null => {
  if (!raw || typeof raw !== "object") return null;
  const item = raw as Record<string, unknown>;
  const id = asString(item.id).trim();
  const title = asString(item.title).trim();
  const src = asRemoteUrl(item.src);
  if (!id || !title || !src) return null;
  const video: VideoItem = {
    id,
    title,
    description: asString(item.description),
    src,
    poster: asRemoteUrl(item.poster),
    available: item.available !== false,
    orientation: item.orientation === "landscape" ? "landscape" : "portrait",
    order: asNumber(item.order, 0),
  };
  if (asFeatured(item.featured)) video.featured = true;
  const createdAt = asString(item.createdAt);
  if (createdAt) video.createdAt = createdAt;
  return video;
};

const sanitizeReviewPhoto = (raw: unknown, name: string): ReviewPhoto | null => {
  if (typeof raw === "string") {
    const src = asRemoteUrl(raw);
    return src ? { src, alt: `Фото к отзыву ${name}` } : null;
  }
  if (!raw || typeof raw !== "object") return null;
  const record = raw as Record<string, unknown>;
  const src = asRemoteUrl(record.src);
  if (!src) return null;
  return { src, alt: asString(record.alt).trim() || `Фото к отзыву ${name}` };
};

const sanitizeReview = (raw: unknown): ReviewEntry | null => {
  if (!raw || typeof raw !== "object") return null;
  const item = raw as Record<string, unknown>;
  const id = asString(item.id).trim();
  const name = asString(item.name).trim();
  const text = asString(item.text).trim();
  if (!id || !name || !text) return null;

  const source: ReviewSourceId = item.source === "avito" ? "avito" : "yandex";
  const dateRaw = asString(item.date);
  const date = /^\d{4}-\d{2}-\d{2}$/.test(dateRaw) ? dateRaw : new Date().toISOString().slice(0, 10);

  const photos = Array.isArray(item.photos)
    ? (item.photos
        .map((photo) => sanitizeReviewPhoto(photo, name))
        .filter(Boolean) as ReviewPhoto[])
    : [];

  const review: ReviewEntry = {
    id,
    source,
    name,
    date,
    rating: 5,
    text,
  };
  if (photos.length > 0) review.photos = photos;
  if (asFeatured(item.featured)) review.featured = true;
  const order = asNumber(item.order, 0);
  if (order !== 0) review.order = order;
  const createdAt = asString(item.createdAt);
  if (createdAt) review.createdAt = createdAt;
  return review;
};

const sanitizeSource = (raw: unknown): ReviewSource | null => {
  if (!raw || typeof raw !== "object") return null;
  const item = raw as Record<string, unknown>;
  if (item.id !== "yandex" && item.id !== "avito") return null;
  return {
    id: item.id,
    label: asString(item.label) || item.id,
    writeLabel: asString(item.writeLabel),
    writeUrl: asString(item.writeUrl),
    emptyTitle: asString(item.emptyTitle),
    emptyText: asString(item.emptyText),
  };
};

const sanitizeMedia = (raw: unknown): NewsMedia | null => {
  if (!raw || typeof raw !== "object") return null;
  const item = raw as Record<string, unknown>;
  const src = asRemoteUrl(item.src);
  if (!src) return null;
  const media: NewsMedia = {
    type: item.type === "video" ? "video" : "photo",
    src,
    caption: asString(item.caption).trim(),
  };
  const poster = asRemoteUrl(item.poster);
  if (poster) media.poster = poster;
  return media;
};

const sanitizePost = (raw: unknown): NewsPost | null => {
  if (!raw || typeof raw !== "object") return null;
  const item = raw as Record<string, unknown>;
  const id = asString(item.id).trim();
  const title = asString(item.title).trim();
  if (!id || !title) return null;

  const dateRaw = asString(item.date);
  const date = /^\d{4}-\d{2}-\d{2}$/.test(dateRaw) ? dateRaw : "";

  const media = Array.isArray(item.media)
    ? (item.media.map(sanitizeMedia).filter(Boolean) as NewsMedia[])
    : [];

  const categories = Array.isArray(item.categories)
    ? Array.from(
        new Set(
          item.categories
            .map((category) => asString(category).trim().toLowerCase())
            .filter((category) => /^[a-z0-9][a-z0-9-]{0,39}$/.test(category) && category !== "all")
        )
      )
    : [];

  const post: NewsPost = {
    id,
    title,
    date,
    text: asString(item.text),
    categories,
    media,
    published: item.published !== false,
  };
  const cover = asRemoteUrl(item.cover);
  if (cover) post.cover = cover;
  if (asFeatured(item.pinned)) post.pinned = true;
  const pinnedOrder = asNumber(item.pinned_order, 0);
  if (pinnedOrder !== 0) post.pinned_order = pinnedOrder;
  const createdAt = asString(item.createdAt);
  if (createdAt) post.createdAt = createdAt;
  const updatedAt = asString(item.updatedAt);
  if (updatedAt) post.updatedAt = updatedAt;
  return post;
};

/**
 * Применяет content.json (его пишет PHP-админка).
 * Всё содержимое заменяется данными из файла; альбомы-заготовки,
 * которых нет в файле, остаются пустыми.
 */
export function applyContent(raw: unknown): void {
  if (!raw || typeof raw !== "object") return;
  const data = raw as Record<string, unknown>;

  if (Array.isArray(data.albums)) {
    const incoming = data.albums
      .map((entry) => sanitizeAlbum(entry))
      .filter(Boolean) as Album[];
    const next: Album[] = incoming.map((album) => ({ ...album }));
    for (const skeleton of albums) {
      if (!next.some((album) => album.id === skeleton.id)) next.push(skeleton);
    }
    albums.splice(0, albums.length, ...next);
  }

  if (Array.isArray(data.videos)) {
    const next = data.videos
      .map((video) => sanitizeVideo(video))
      .filter(Boolean) as VideoItem[];
    videos.splice(0, videos.length, ...sortVideos(next));
  }

  if (Array.isArray(data.reviews)) {
    const next = data.reviews
      .map((review) => sanitizeReview(review))
      .filter(Boolean) as ReviewEntry[];
    reviews.splice(0, reviews.length, ...sortReviews(next));
  }

  if (Array.isArray(data.sources)) {
    const next = data.sources
      .map((source) => sanitizeSource(source))
      .filter(Boolean) as ReviewSource[];
    if (next.length > 0) reviewSources.splice(0, reviewSources.length, ...next);
  }

  if (Array.isArray(data.posts)) {
    const next = data.posts
      .map((post) => sanitizePost(post))
      .filter(Boolean) as NewsPost[];
    posts.splice(0, posts.length, ...sortPosts(next));
  }
}

/* ------------------------------------------------------------------ */
/*  Категории новостей (data/categories.json)                           */
/* ------------------------------------------------------------------ */

const ALL_CATEGORY: Category = { id: "all", label: "Все" };

const asCategories = (value: unknown): Category[] => {
  const list: Category[] = [];
  const seen = new Set<string>();
  for (const entry of Array.isArray(value) ? value : []) {
    if (!entry || typeof entry !== "object") continue;
    const item = entry as Record<string, unknown>;
    const id = asString(item.id).trim().toLowerCase();
    const label = asString(item.label).trim();
    if (!/^[a-z0-9][a-z0-9-]{0,39}$/.test(id) || id === "all" || !label || seen.has(id)) continue;
    seen.add(id);
    list.push({ id, label });
  }
  return list;
};

/** Применяет data/categories.json → news_categories: кнопки-фильтры ленты новостей. */
export function applyNewsCategories(raw: unknown): void {
  if (!raw || typeof raw !== "object") return;
  const data = raw as Record<string, unknown>;
  if (!Array.isArray(data.news_categories)) return;
  const list = asCategories(data.news_categories);
  newsCategories.splice(0, newsCategories.length, ALL_CATEGORY, ...list);
}

/**
 * Стартовый набор фильтров для старых categories.json без ключа album_filters.
 * Совпадает с categories_registry_defaults() в PHP (миграция при обновлении сайта).
 */
const DEFAULT_ALBUM_FILTERS: Category[] = [
  { id: "mama-i-malysh", label: "мама и малыш" },
  { id: "mini-sad", label: "мини-сад" },
  { id: "fortepiano", label: "фортепиано" },
];

/**
 * Применяет data/categories.json → album_filters: кнопки-фильтры над списком альбомов.
 * Это единственный источник кнопок: теги альбомов (album.tags) на них не влияют.
 * Если ключа album_filters нет (старый файл) — подставляется стартовый набор.
 */
export function applyAlbumFilters(raw: unknown): void {
  if (!raw || typeof raw !== "object") return;
  const data = raw as Record<string, unknown>;
  if (!Array.isArray(data.album_filters)) {
    albumFilters.splice(0, albumFilters.length, ALL_CATEGORY, ...DEFAULT_ALBUM_FILTERS);
    return;
  }
  const list = asCategories(data.album_filters);
  albumFilters.splice(0, albumFilters.length, ALL_CATEGORY, ...list);
}

/**
 * Применяет реестр data/categories.json целиком: фильтры альбомов, категории новостей
 * и (если ключ есть) категории магазина.
 */
export function applyCategories(raw: unknown): void {
  if (!raw || typeof raw !== "object") return;
  const data = raw as Record<string, unknown>;
  applyNewsCategories(data);
  applyAlbumFilters(data);
  if (Array.isArray(data.shop_categories)) {
    const list = asCategories(data.shop_categories);
    shopCategories.splice(0, shopCategories.length, ...list);
  }
}

/* ------------------------------------------------------------------ */
/*  Магазин (data/shop.json)                                            */
/* ------------------------------------------------------------------ */

const sanitizeProduct = (raw: unknown): ShopProduct | null => {
  if (!raw || typeof raw !== "object") return null;
  const item = raw as Record<string, unknown>;
  const id = asString(item.id).trim().toLowerCase();
  const title = asString(item.title).trim();
  if (!id || !title || item.published === false) return null;
  const photos = (Array.isArray(item.photos) ? item.photos : [])
    .map((photo) => asRemoteUrl(typeof photo === "string" ? photo : (photo as Record<string, unknown>)?.src))
    .filter(Boolean) as string[];
  const video = asRemoteUrl(item.video);
  const product: ShopProduct = {
    id,
    title,
    description: asString(item.description),
    price: asNumber(item.price, 0),
    photos: Array.from(new Set(photos)),
  };
  const oldPrice = asNumber(item.old_price, 0);
  if (oldPrice > 0 && oldPrice > product.price) product.oldPrice = oldPrice;
  const category = asString(item.category).trim().toLowerCase();
  if (category) product.category = category;
  if (video) product.video = video;
  if (item.published !== false) product.published = true;
  const createdAt = asString(item.createdAt);
  if (createdAt) product.createdAt = createdAt;
  return product;
};

/** Применяет data/shop.json: { categories: [{ id, label }], products: [...] }. */
export function applyShop(raw: unknown): void {
  if (!raw || typeof raw !== "object") return;
  const data = raw as Record<string, unknown>;
  if (Array.isArray(data.categories)) {
    const list = asCategories(data.categories);
    shopCategories.splice(0, shopCategories.length, ...list);
  }
  if (Array.isArray(data.products)) {
    const list = data.products.map(sanitizeProduct).filter(Boolean) as ShopProduct[];
    products.splice(0, products.length, ...list);
  }
}

/* ------------------------------------------------------------------ */
/*  Соцсети и контакты (api/social.php → private/config/social.php)     */
/* ------------------------------------------------------------------ */

const asPhoneHref = (phone: string): string => {
  const digits = phone.replace(/[^\d+]/g, "");
  return digits ? `tel:${digits}` : "";
};

/** Применяет ответ api/social.php: { telegram_url, telegram_bot_url, vk_url, instagram_url, phone, email, site_url }. */
export function applySocial(raw: unknown): void {
  if (!raw || typeof raw !== "object") return;
  const data = raw as Record<string, unknown>;
  const url = (key: string) => {
    const value = asString(data[key]).trim();
    return /^(https?:\/\/|\/)/i.test(value) ? value : "";
  };
  const phone = asString(data.phone).trim();
  const email = asString(data.email).trim();
  const siteUrl = asString(data.site_url).trim().replace(/\/+$/, "");
  socials.telegramUrl = url("telegram_url") || socials.telegramUrl;
  socials.telegramBotUrl = url("telegram_bot_url") || socials.telegramBotUrl;
  socials.vkUrl = url("vk_url") || socials.vkUrl;
  socials.instagramUrl = url("instagram_url") || socials.instagramUrl;
  if (phone) {
    socials.phone = phone;
    socials.phoneHref = asPhoneHref(phone) || socials.phoneHref;
  }
  if (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) socials.email = email;
  if (/^https?:\/\//i.test(siteUrl)) socials.siteUrl = siteUrl;
}

/* ------------------------------------------------------------------ */
/*  Гидратация: content.json + categories.json + shop.json + social     */
/* ------------------------------------------------------------------ */

const fetchJson = async (relative: string): Promise<unknown | null> => {
  try {
    const base = document.baseURI.split("#")[0];
    const url = new URL(relative, base);
    url.searchParams.set("ts", String(Date.now()));
    const controller = new AbortController();
    const timer = window.setTimeout(() => controller.abort(), 4000);
    const response = await fetch(url.toString(), { cache: "no-store", signal: controller.signal });
    window.clearTimeout(timer);
    if (!response.ok) return null;
    const text = await response.text();
    if (!text.trim().startsWith("{")) return null;
    return JSON.parse(text) as unknown;
  } catch {
    return null;
  }
};

/**
 * Загружает данные сайта до первого рендера: /data/content.json (его пишет админка),
 * /data/categories.json (фильтры альбомов, категории новостей и магазина),
 * /data/shop.json и /api/social.php (настройки соцсетей).
 * Если файла нет или он некорректный — сайт остаётся на пустых заготовках.
 */
export async function hydrateContent(): Promise<void> {
  if (typeof window === "undefined" || typeof fetch !== "function") return;

  const [content, categories, shop, social] = await Promise.all([
    fetchJson("data/content.json"),
    fetchJson("data/categories.json"),
    fetchJson("data/shop.json"),
    fetchJson("api/social.php"),
  ]);

  if (content) applyContent(content);
  // shop.json даёт товары и (для старых файлов) категории; затем categories.json
  // уточняет категории магазина, фильтры альбомов и категории новостей.
  if (shop) applyShop(shop);
  if (categories) applyCategories(categories);
  if (social) applySocial(social);
}
