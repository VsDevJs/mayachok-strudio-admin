/**
 * Хеш-роутинг сайта «Маячок»: отдельные страницы прайса, правил, новостей,
 * магазина и отписки от рассылки. Чистые функции — используются App.tsx и тестами.
 */

export type Route = "home" | "price" | "rules" | "news" | "shop" | "unsubscribe";

/** Хеш без ведущих «#» и «/». */
export const readHash = (): string => {
  if (typeof window === "undefined") return "";
  return window.location.hash.replace(/^#\/?/, "");
};

/** #price, #rules, #news, #shop и #unsubscribe открывают отдельные страницы; остальное — якоря главной. */
export const readRoute = (rawHash: string): Route => {
  const hash = rawHash.trim().toLowerCase();
  if (hash === "price") return "price";
  if (hash === "rules") return "rules";
  // Новости: #news — лента, #news/<id> — конкретная публикация (старый вариант #news-<id> тоже поддерживается).
  if (hash === "news" || hash.startsWith("news/") || hash.startsWith("news-")) return "news";
  // Магазин: #shop — каталог, #shop?id=<id> — карточка товара (открывает «Приобрести»).
  if (hash === "shop" || hash.startsWith("shop?") || hash.startsWith("shop/")) return "shop";
  // Отписка из письма: #unsubscribe?email=...
  if (hash === "unsubscribe" || hash.startsWith("unsubscribe?") || hash.startsWith("unsubscribe/")) return "unsubscribe";
  return "home";
};

export const safeDecode = (value: string): string => {
  try {
    return decodeURIComponent(value);
  } catch {
    return value;
  }
};

/** Идентификатор новости из хеша вида news/<id> или news-<id>. */
export const readNewsPostId = (hash: string): string | null => {
  const match = /^news[/-](.+)$/i.exec(hash.trim());
  if (!match) return null;
  const postId = safeDecode(match[1]).replace(/\/+$/, "");
  return postId === "" ? null : postId;
};

/** Параметр из строки вида «shop?id=...» / «unsubscribe?email=...». */
const readQueryParam = (hash: string, key: string): string | null => {
  const raw = hash.trim();
  const queryIndex = raw.indexOf("?");
  if (queryIndex === -1) return null;
  try {
    const params = new URLSearchParams(raw.slice(queryIndex + 1));
    const value = params.get(key);
    return value === null || value.trim() === "" ? null : value.trim();
  } catch {
    return null;
  }
};

/** Идентификатор товара из хеша: #shop?id=<id> (или короткий вариант #shop/<id>). */
export const readShopProductId = (hash: string): string | null => {
  const fromQuery = readQueryParam(hash, "id");
  if (fromQuery !== null) return safeDecode(fromQuery);
  const pretty = /^shop\/([^/?#]+)\/*$/i.exec(hash.trim());
  return pretty ? safeDecode(pretty[1]) : null;
};

/** Email из хеша отписки: #unsubscribe?email=<email>. */
export const readUnsubscribeEmail = (hash: string): string | null => {
  const raw = /^unsubscribe\/([^?#]+)\/*$/i.exec(hash.trim());
  const fromQuery = readQueryParam(hash, "email");
  return fromQuery !== null ? fromQuery : raw ? safeDecode(raw[1]) : null;
};
