import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { Swiper, SwiperSlide } from "swiper/react";
import { A11y, Keyboard, Navigation, Pagination } from "swiper/modules";
import "swiper/css";
import "swiper/css/navigation";
import "swiper/css/pagination";
import { Fancybox } from "@fancyapps/ui/dist/fancybox/";
import "@fancyapps/ui/dist/fancybox/fancybox.css";
import { Camera, Copy, Phone, Send, ShoppingBag } from "lucide-react";
import { products, shopCategories, socials, type ShopProduct } from "@/data/content";
import { readShopProductId } from "@/utils/routing";
import Modal from "@/components/Modal";

const priceFormatter = new Intl.NumberFormat("ru-RU", { maximumFractionDigits: 2 });
const formatPrice = (value: number) => `${priceFormatter.format(value)} ₽`;

/** Подсказка, которая показывается после обрезанного «…» описания в карточке товара. */
const CARD_MORE_HINT = "Для покупки нажмите «Подробнее»";

type Slide = { key: string; type: "photo" | "video"; src: string };

/** HTML описания → обычный текст: в карточке текст обрезается по строкам, разметка там не нужна. */
const descriptionToText = (html: string): string => {
  if (!html) return "";
  const text = html
    .replace(/<script[\s\S]*?<\/script>/gi, " ")
    .replace(/<style[\s\S]*?<\/style>/gi, " ")
    .replace(/<br\s*\/?>/gi, " ")
    .replace(/<\/(p|div|li|h[1-6]|blockquote)>/gi, " ")
    .replace(/<[^>]+>/g, " ")
    .replace(/&nbsp;/gi, " ")
    .replace(/&laquo;/gi, "«")
    .replace(/&raquo;/gi, "»")
    .replace(/&mdash;/gi, "—")
    .replace(/&ndash;/gi, "–")
    .replace(/&hellip;/gi, "…")
    .replace(/&quot;/gi, '"')
    .replace(/&#39;|&apos;/gi, "'")
    .replace(/&lt;/gi, "<")
    .replace(/&gt;/gi, ">")
    .replace(/&amp;/gi, "&");
  return text.replace(/\s+/g, " ").trim();
};

/** Слайды карусели товара: сначала все фото, затем видео (если оно есть). */
const buildSlides = (product: ShopProduct): Slide[] => {
  const list: Slide[] = (product.photos ?? []).map((src, index) => ({
    key: `${product.id}-photo-${index}`,
    type: "photo",
    src,
  }));
  if (product.video) list.push({ key: `${product.id}-video`, type: "video", src: product.video });
  return list;
};

/* ------------------------------------------------------------------ */
/*  Карточка товара                                                     */
/* ------------------------------------------------------------------ */

function ProductCard({ product, onBuy }: { product: ShopProduct; onBuy: () => void }) {
  const slides = useMemo(() => buildSlides(product), [product]);
  const descriptionText = useMemo(() => descriptionToText(product.description), [product.description]);
  const textRef = useRef<HTMLParagraphElement>(null);
  const [isClamped, setIsClamped] = useState(false);

  // Показываем подсказку «Для покупки нажмите «Подробнее»», только если описание реально обрезано.
  useEffect(() => {
    const element = textRef.current;
    if (!element) {
      setIsClamped(false);
      return;
    }
    const measure = () => {
      // scrollHeight остаётся полной высотой текста даже при -webkit-line-clamp.
      setIsClamped(element.scrollHeight > element.clientHeight + 2);
    };
    measure();
    const timer = window.setTimeout(measure, 300);
    window.addEventListener("resize", measure);
    let observer: ResizeObserver | undefined;
    if (typeof ResizeObserver !== "undefined") {
      observer = new ResizeObserver(measure);
      observer.observe(element);
    }
    return () => {
      window.clearTimeout(timer);
      window.removeEventListener("resize", measure);
      observer?.disconnect();
    };
  }, [descriptionText]);

  return (
    <article className="shop-card" id={`product-${product.id}`}>
      <div className="shop-card__media">
        {slides.length > 0 ? (
          <Swiper
            className="shop-swiper"
            modules={[Navigation, Pagination, Keyboard, A11y]}
            navigation
            keyboard={{ enabled: true }}
            pagination={{ clickable: true }}
            speed={450}
            spaceBetween={0}
            slidesPerView={1}
            grabCursor
            a11y={{
              enabled: true,
              containerMessage: `Фото и видео товара «${product.title}»`,
              containerRoleDescriptionMessage: "карусель фото и видео",
              itemRoleDescriptionMessage: "слайд",
            }}
          >
            {slides.map((slide) =>
              slide.type === "video" ? (
                <SwiperSlide key={slide.key}>
                  <div className="shop-slide shop-slide--video">
                    <video
                      controls
                      playsInline
                      preload="metadata"
                      poster={product.photos[0] || undefined}
                      title={product.title}
                    >
                      <source src={slide.src} type="video/mp4" />
                      Ваш браузер не поддерживает встроенное видео. <a href={slide.src}>Открыть ролик</a>.
                    </video>
                  </div>
                </SwiperSlide>
              ) : (
                <SwiperSlide key={slide.key}>
                  {/* Клик по фото открывает окно «Приобрести» (а не просмотр фото крупно). */}
                  <button
                    type="button"
                    className="shop-slide shop-slide--photo"
                    onClick={onBuy}
                    aria-label={`Подробнее о товаре «${product.title}»`}
                  >
                    <img src={slide.src} alt={`${product.title} — фото`} loading="lazy" decoding="async" />
                  </button>
                </SwiperSlide>
              )
            )}
          </Swiper>
        ) : (
          <div className="shop-card__noimg">
            <ShoppingBag size={34} aria-hidden="true" />
            <span>Фото скоро появятся</span>
          </div>
        )}
      </div>

      <div className="shop-card__body">
        <h3 className="shop-card__title">{product.title}</h3>
        {descriptionText !== "" && (
          <div className="shop-card__desc">
            <p className="shop-card__text" ref={textRef}>
              {descriptionText}
            </p>
            {isClamped && <p className="shop-card__hint">{CARD_MORE_HINT}</p>}
          </div>
        )}
        <div className="shop-card__footer">
          <p className="shop-card__prices">
            {product.oldPrice ? (
              <>
                <s className="shop-card__old" aria-label={`Старая цена ${formatPrice(product.oldPrice)}`}>
                  {formatPrice(product.oldPrice)}
                </s>
                <span className="shop-card__price">{formatPrice(product.price)}</span>
              </>
            ) : (
              <span className="shop-card__price">{formatPrice(product.price)}</span>
            )}
          </p>
          <button
            type="button"
            className="btn btn--primary btn--sm shop-card__buy"
            onClick={onBuy}
            aria-label={`Подробнее о товаре «${product.title}»`}
          >
            Подробнее
          </button>
        </div>
      </div>
    </article>
  );
}

/* ------------------------------------------------------------------ */
/*  Модальное окно «Приобрести»                                          */
/* ------------------------------------------------------------------ */

function BuyModal({ product, onClose }: { product: ShopProduct | null; onClose: () => void }) {
  const [copied, setCopied] = useState<"idle" | "copied" | "error">("idle");
  const galleryRef = useRef<HTMLDivElement>(null);
  const productId = product?.id ?? "";
  const photos = product?.photos ?? [];
  const photosKey = photos.join("|");
  const slides = useMemo(() => (product ? buildSlides(product) : []), [product]);
  const photoIndexBySrc = useMemo(() => {
    const map = new Map<string, number>();
    photos.forEach((src, index) => map.set(src, index));
    return map;
  }, [photos]);

  useEffect(() => {
    setCopied("idle");
  }, [productId]);

  // Просмотр фото крупно доступен из окна «Приобрести»: привязываем Fancybox к галерее окна.
  useEffect(() => {
    const root = galleryRef.current;
    if (!root || photos.length === 0 || productId === "") return;
    const group = `shop-buy-${productId}`;
    const selector = `[data-fancybox="${group}"]`;
    // Hash: false — Fancybox не трогает адресную строку: она используется для роутинга сайта.
    Fancybox.bind(root, selector, { Carousel: { infinite: false }, Hash: false });
    return () => Fancybox.unbind(root, selector);
  }, [productId, photosKey, photos.length]);

  // Esc и клик по фону сначала закрывают открытый поверх просмотр фото, и только потом — окно.
  const handleClose = useCallback(() => {
    if (typeof document !== "undefined" && document.querySelector(".fancybox__container")) {
      return;
    }
    onClose();
  }, [onClose]);

  if (!product) return null;

  const titleId = `buy-modal-title-${product.id}`;
  const link = `${window.location.origin}${window.location.pathname}#shop?id=${encodeURIComponent(product.id)}`;
  const hasDescription = descriptionToText(product.description) !== "";

  const copyLink = async () => {
    try {
      if (navigator.clipboard?.writeText) {
        await navigator.clipboard.writeText(link);
      } else {
        const field = document.createElement("textarea");
        field.value = link;
        field.setAttribute("readonly", "true");
        field.style.position = "fixed";
        field.style.opacity = "0";
        document.body.appendChild(field);
        field.select();
        const ok = document.execCommand("copy");
        document.body.removeChild(field);
        if (!ok) throw new Error("copy failed");
      }
      setCopied("copied");
      window.setTimeout(() => setCopied("idle"), 4000);
    } catch {
      setCopied("error");
    }
  };

  return (
    <Modal open onClose={handleClose} labelledBy={titleId} size="lg" className="buy-modal-dialog">
      <div className="buy-modal">
        <p className="eyebrow">Магазин · О товаре</p>
        <h2 className="modal__title" id={titleId}>
          {product.title}
        </h2>
        <p className="buy-modal__price">
          {product.oldPrice ? <s>{formatPrice(product.oldPrice)}</s> : null}
          <span>{formatPrice(product.price)}</span>
        </p>

        {slides.length > 0 && (
          <div className="buy-modal__gallery" ref={galleryRef}>
            <Swiper
              className="shop-swiper buy-modal__swiper"
              modules={[Navigation, Pagination, Keyboard, A11y]}
              navigation
              keyboard={{ enabled: true }}
              pagination={{ clickable: true }}
              speed={450}
              spaceBetween={0}
              slidesPerView={1}
              grabCursor
              a11y={{
                enabled: true,
                containerMessage: `Фото и видео товара «${product.title}»`,
                containerRoleDescriptionMessage: "карусель фото и видео",
                itemRoleDescriptionMessage: "слайд",
              }}
            >
              {slides.map((slide) => {
                if (slide.type === "video") {
                  return (
                    <SwiperSlide key={slide.key}>
                      <div className="buy-slide buy-slide--video">
                        <video
                          controls
                          playsInline
                          preload="metadata"
                          poster={product.photos[0] || undefined}
                          title={product.title}
                        >
                          <source src={slide.src} type="video/mp4" />
                          Ваш браузер не поддерживает встроенное видео. <a href={slide.src}>Открыть ролик</a>.
                        </video>
                      </div>
                    </SwiperSlide>
                  );
                }
                const number = (photoIndexBySrc.get(slide.src) ?? 0) + 1;
                return (
                  <SwiperSlide key={slide.key}>
                    <a
                      className="buy-slide buy-slide--photo"
                      href={slide.src}
                      data-fancybox={`shop-buy-${product.id}`}
                      data-caption={`${product.title} — фото ${number}`}
                      aria-label={`Открыть фото товара «${product.title}» крупно`}
                    >
                      <img src={slide.src} alt={`${product.title} — фото ${number}`} loading="lazy" decoding="async" />
                    </a>
                  </SwiperSlide>
                );
              })}
            </Swiper>
          </div>
        )}

        {hasDescription && (
          <div className="buy-modal__text" dangerouslySetInnerHTML={{ __html: product.description }} />
        )}
        <p className="buy-modal__lead">
          Для приобретения данного товара свяжитесь с нами любым удобным способом:
        </p>
        <div className="buy-modal__contacts">
          <a
            className="btn btn--primary btn--sm"
            href={socials.telegramBotUrl || socials.telegramUrl}
            target="_blank"
            rel="noopener noreferrer"
          >
            <Send size={16} aria-hidden="true" />
            Telegram
          </a>
          <a
            className="btn btn--ghost btn--sm"
            href={socials.vkUrl}
            target="_blank"
            rel="noopener noreferrer"
          >
            <span className="buy-vk" aria-hidden="true">
              VK
            </span>
            ВКонтакте
          </a>
          <a
            className="btn btn--ghost btn--sm"
            href={socials.instagramUrl}
            target="_blank"
            rel="noopener noreferrer"
          >
            <Camera size={16} aria-hidden="true" />
            Instagram
          </a>
          <a className="btn btn--ghost btn--sm" href={socials.phoneHref}>
            <Phone size={16} aria-hidden="true" />
            Позвонить
          </a>
        </div>
        <div className="buy-modal__copy">
          <button type="button" className="btn btn--ghost btn--sm" onClick={copyLink}>
            <Copy size={16} aria-hidden="true" />
            Скопировать ссылку на товар
          </button>
          <span
            className={`buy-modal__copied${copied === "error" ? " is-error" : ""}`}
            role="status"
            aria-live="polite"
          >
            {copied === "copied"
              ? "Ссылка скопирована!"
              : copied === "error"
                ? "Не удалось скопировать — скопируйте адрес из строки браузера."
                : ""}
          </span>
          <code className="buy-modal__link">{link}</code>
        </div>
      </div>
    </Modal>
  );
}

/* ------------------------------------------------------------------ */
/*  Страница «Магазин»                                                   */
/* ------------------------------------------------------------------ */

export default function ShopPage({
  hash,
  onHashChange,
}: {
  hash: string;
  /** Синхронизирует hash в App (и адресную строку) при открытии/закрытии окна товара. */
  onHashChange?: (hash: string) => void;
}) {
  const total = products.length;
  const [category, setCategory] = useState("all");
  const [buyId, setBuyId] = useState<string | null>(() => readShopProductId(hash));
  const categories = useMemo(() => [{ id: "all", label: "Все" }, ...shopCategories], []);
  const filtered = useMemo(
    () => products.filter((product) => category === "all" || product.category === category),
    [category]
  );
  const activeProduct = useMemo(
    () => (buyId ? products.find((product) => product.id === buyId) ?? null : null),
    [buyId]
  );

  // Глубокая ссылка #shop?id=... открывает окно «Приобрести» для товара.
  useEffect(() => {
    setBuyId(readShopProductId(hash));
  }, [hash]);

  // Если категорию удалили в админке — возвращаем фильтр «Все».
  useEffect(() => {
    if (category !== "all" && !shopCategories.some((item) => item.id === category)) {
      setCategory("all");
    }
  }, [category]);

  const openBuy = useCallback(
    (product: ShopProduct) => {
      setBuyId(product.id);
      onHashChange?.(`shop?id=${encodeURIComponent(product.id)}`);
    },
    [onHashChange]
  );

  const closeBuy = useCallback(() => {
    setBuyId(null);
    onHashChange?.("shop");
  }, [onHashChange]);

  return (
    <main id="main" tabIndex={-1} className="shop-page">
      <section className="shop-hero" aria-labelledby="shop-title">
        <div className="container">
          <nav className="crumbs" aria-label="Хлебные крошки">
            <a href="#top">Главная</a>
            <span aria-hidden="true">/</span>
            <span aria-current="page">Магазин</span>
          </nav>
          <p className="eyebrow">Магазин</p>
          <h1 className="shop-hero__title" id="shop-title">
            Магазин студии <span className="text-accent">«Маячок»</span>
          </h1>
          <p className="shop-hero__lead">
            Развивающие наборы, материалы для занятий и поделки, которые мы используем в студии.
            Цены и наличие уточняйте в сообщениях — мы всегда на связи.
          </p>
        </div>
      </section>

      <section className="shop-feed" aria-label="Товары">
        <div className="container">
          {total === 0 ? (
            <div className="shop-empty">
              <span className="shop-empty__icon" aria-hidden="true">
                <ShoppingBag size={28} />
              </span>
              <h2>Товары скоро появятся</h2>
              <p>
                Мы готовим для вас подборку развивающих наборов и материалов студии. Загляните чуть
                позже или напишите нам — расскажем, что уже можно приобрести.
              </p>
              <a
                className="btn btn--primary btn--sm"
                href={socials.telegramBotUrl || socials.telegramUrl}
                target="_blank"
                rel="noopener noreferrer"
              >
                <Send size={16} aria-hidden="true" />
                Написать в Telegram
              </a>
            </div>
          ) : (
            <>
              <div className="shop-topline">
                <div className="news-cats shop-cats-filter" role="group" aria-label="Категории товаров">
                  {categories.map((item) => {
                    const isActive = category === item.id;
                    return (
                      <button
                        key={item.id}
                        type="button"
                        className={`news-cat${isActive ? " is-active" : ""}`}
                        aria-pressed={isActive}
                        onClick={() => setCategory(item.id)}
                      >
                        {item.label}
                      </button>
                    );
                  })}
                </div>
                <p className="shop-count" role="status" aria-live="polite">
                  {category === "all" ? `Всего товаров: ${total}` : `Найдено: ${filtered.length} из ${total}`}
                </p>
              </div>

              {filtered.length === 0 ? (
                <div className="shop-empty shop-empty--small">
                  <h2>В этой категории пока пусто</h2>
                  <p>Выберите другую категорию — или напишите нам, подскажем, что есть в наличии.</p>
                  <button type="button" className="btn btn--ghost btn--sm" onClick={() => setCategory("all")}>
                    Показать все товары
                  </button>
                </div>
              ) : (
                <div className="shop-grid">
                  {filtered.map((product) => (
                    <ProductCard key={product.id} product={product} onBuy={() => openBuy(product)} />
                  ))}
                </div>
              )}
            </>
          )}
        </div>
      </section>

      <BuyModal product={activeProduct} onClose={closeBuy} />
    </main>
  );
}
