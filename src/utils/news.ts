import type { NewsPost } from "@/data/content";

/**
 * Фильтры ленты новостей: полнотекстовый поиск и диапазон дат.
 * Чистые функции без DOM — используются страницей «Новости» и тестами.
 */

export type NewsFilter = {
  query: string;
  dateFrom: string;
  dateTo: string;
  /** id категории из data/categories.json; «all» — без фильтра. */
  category: string;
};

export const EMPTY_NEWS_FILTER: NewsFilter = { query: "", dateFrom: "", dateTo: "", category: "all" };

const ISO_DATE = /^\d{4}-\d{2}-\d{2}$/;

const NAMED_ENTITIES: Record<string, string> = {
  nbsp: " ",
  amp: "&",
  lt: "<",
  gt: ">",
  quot: '"',
  apos: "'",
  laquo: "«",
  raquo: "»",
  mdash: "—",
  ndash: "–",
  hellip: "…",
  copy: "©",
  reg: "®",
  trade: "™",
  bull: "•",
  middot: "·",
};

/** Русские формы множественного числа: 1 новость, 2 новости, 5 новостей. */
export const pluralRu = (count: number, forms: readonly [string, string, string]): string => {
  const mod10 = count % 10;
  const mod100 = count % 100;
  if (mod10 === 1 && mod100 !== 11) return forms[0];
  if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) return forms[1];
  return forms[2];
};

/** Нижний регистр, ё → е, без знаков препинания — для поиска. */
export const normalizeNewsText = (value: string): string =>
  value
    .toLowerCase()
    .replace(/ё/g, "е")
    .replace(/[^\p{L}\p{N}]+/gu, " ")
    .replace(/\s+/g, " ")
    .trim();

/** Декодирует HTML-сущности (в том числе числовые). */
export const decodeHtmlEntities = (value: string): string =>
  value.replace(/&(#x[0-9a-f]+|#\d+|[a-z]+);/gi, (_full, entity: string) => {
    if (entity[0] === "#") {
      const isHex = entity[1]?.toLowerCase() === "x";
      const code = Number.parseInt(isHex ? entity.slice(2) : entity.slice(1), isHex ? 16 : 10);
      if (Number.isFinite(code) && code > 0 && code <= 0x10ffff) {
        try {
          return String.fromCodePoint(code);
        } catch {
          return " ";
        }
      }
      return " ";
    }
    return NAMED_ENTITIES[entity.toLowerCase()] ?? " ";
  });

/** HTML из редактора → обычный текст для поиска. */
export const htmlToPlainText = (html: string): string =>
  decodeHtmlEntities(
    html
      .replace(/<script[\s\S]*?<\/script>/gi, " ")
      .replace(/<style[\s\S]*?<\/style>/gi, " ")
      .replace(/<(br|\/p|\/h[1-6]|\/li|\/blockquote)[^>]*>/gi, " ")
      .replace(/<[^>]+>/g, " ")
  )
    .replace(/\s+/g, " ")
    .trim();

const isoFromParts = (year: number, month: number, day: number): string | null => {
  if (year < 1900 || year > 2200 || month < 1 || month > 12 || day < 1 || day > 31) return null;
  const date = new Date(Date.UTC(year, month - 1, day));
  if (
    date.getUTCFullYear() !== year ||
    date.getUTCMonth() + 1 !== month ||
    date.getUTCDate() !== day
  ) {
    return null;
  }
  return `${String(year).padStart(4, "0")}-${String(month).padStart(2, "0")}-${String(day).padStart(2, "0")}`;
};

export type DateQuery = { isDateQuery: boolean; iso: string | null };

/**
 * Если запрос — дата (15.12.2026, 15/12/2026 или 2026-12-15), ищем ровно этот день.
 * Для несуществующих дат (31.02.2026) возвращается isDateQuery: true, iso: null.
 */
export const parseDateQuery = (query: string): DateQuery => {
  const value = query.trim();
  if (value === "") return { isDateQuery: false, iso: null };

  const iso = /^(\d{4})-(\d{1,2})-(\d{1,2})$/.exec(value);
  if (iso) {
    return {
      isDateQuery: true,
      iso: isoFromParts(Number(iso[1]), Number(iso[2]), Number(iso[3])),
    };
  }

  const ru = /^(\d{1,2})[./](\d{1,2})[./](\d{4})$/.exec(value);
  if (ru) {
    return {
      isDateQuery: true,
      iso: isoFromParts(Number(ru[3]), Number(ru[2]), Number(ru[1])),
    };
  }

  return { isDateQuery: false, iso: null };
};

export const isNewsFilterActive = (filter: NewsFilter): boolean =>
  (filter.category ?? "all") !== "all" ||
  filter.query.trim() !== "" ||
  ISO_DATE.test(filter.dateFrom) ||
  ISO_DATE.test(filter.dateTo);

/** Диапазон задан наоборот: «с» позже, чем «по». */
export const isDateRangeReversed = (filter: NewsFilter): boolean =>
  ISO_DATE.test(filter.dateFrom) && ISO_DATE.test(filter.dateTo) && filter.dateFrom > filter.dateTo;

/** Текст поста для поиска: заголовок, очищенный текст и подписи к медиа. */
const postHaystack = (post: NewsPost): string =>
  normalizeNewsText(
    [post.title, htmlToPlainText(post.text), ...(post.media ?? []).map((item) => item.caption ?? "")].join(
      " "
    )
  );

/**
 * Фильтрует посты (порядок сохраняется): диапазон дат включительно,
 * затем поиск по словам (каждое слово должно встретиться) или по точной дате.
 */
export const filterNewsPosts = (list: NewsPost[], filter: NewsFilter): NewsPost[] => {
  const from = ISO_DATE.test(filter.dateFrom) ? filter.dateFrom : "";
  const to = ISO_DATE.test(filter.dateTo) ? filter.dateTo : "";
  const dateQuery = parseDateQuery(filter.query);
  const tokens = dateQuery.isDateQuery
    ? []
    : normalizeNewsText(filter.query).split(" ").filter(Boolean);

  const category = (filter.category ?? "all").trim();

  return list.filter((post) => {
    if (category !== "" && category !== "all" && !(post.categories ?? []).includes(category)) return false;
    if (from !== "" && post.date < from) return false;
    if (to !== "" && post.date > to) return false;

    if (dateQuery.isDateQuery) {
      if (dateQuery.iso === null || post.date !== dateQuery.iso) return false;
    }

    if (tokens.length === 0) return true;

    const haystack = postHaystack(post);
    return tokens.every((token) => haystack.includes(token));
  });
};
