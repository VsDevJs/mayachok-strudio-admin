import { useEffect, useMemo, useRef, useState } from "react";
import { Swiper, SwiperSlide } from "swiper/react";
import { A11y, Keyboard, Pagination } from "swiper/modules";
import type { Swiper as SwiperInstance } from "swiper";
import "swiper/css";
import "swiper/css/pagination";
import { Fancybox } from "@fancyapps/ui/dist/fancybox/";
import "@fancyapps/ui/dist/fancybox/fancybox.css";
import { ArrowLeft, ArrowRight, ArrowUpRight, MessageCircle, Star } from "lucide-react";
import {
  reviewSources,
  reviews,
  type ReviewEntry,
  type ReviewSourceId,
} from "@/data/content";
import Reveal from "./Reveal";

const REVIEW_PREVIEW_LENGTH = 190;

const getReviewsPerPage = () => {
  if (typeof window === "undefined") return 6;
  if (window.innerWidth < 680) return 2;
  if (window.innerWidth < 1120) return 4;
  return 6;
};

const formatReviewDate = (date: string) => {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(date)) return date;
  const parsed = new Date(`${date}T12:00:00`);
  return new Intl.DateTimeFormat("ru-RU", {
    day: "numeric",
    month: "long",
    year: "numeric",
  }).format(parsed);
};

const splitIntoPages = (items: ReviewEntry[], pageSize: number) => {
  const pages: ReviewEntry[][] = [];
  for (let index = 0; index < items.length; index += pageSize) {
    pages.push(items.slice(index, index + pageSize));
  }
  return pages;
};

export default function Reviews() {
  const [sourceId, setSourceId] = useState<ReviewSourceId>(reviewSources[0].id);
  const [pageSize, setPageSize] = useState(getReviewsPerPage);
  const [canPrev, setCanPrev] = useState(false);
  const [canNext, setCanNext] = useState(false);
  const swiperRef = useRef<SwiperInstance | null>(null);

  const activeSource = reviewSources.find((source) => source.id === sourceId) ?? reviewSources[0];
  const sourceReviews = useMemo(
    () => reviews.filter((review) => review.source === sourceId),
    [sourceId]
  );
  const pages = useMemo(
    () => splitIntoPages(sourceReviews, pageSize),
    [sourceReviews, pageSize]
  );

  useEffect(() => {
    const resize = () => setPageSize(getReviewsPerPage());
    window.addEventListener("resize", resize, { passive: true });
    return () => window.removeEventListener("resize", resize);
  }, []);

  const updateNavigation = (swiper: SwiperInstance) => {
    setCanPrev(!swiper.isLocked && !swiper.isBeginning);
    setCanNext(!swiper.isLocked && !swiper.isEnd);
  };

  const selectSource = (id: ReviewSourceId) => {
    setSourceId(id);
    swiperRef.current = null;
    setCanPrev(false);
    setCanNext(false);
  };

  const refreshCarousel = () => {
    window.setTimeout(() => swiperRef.current?.updateAutoHeight(250), 0);
  };

  return (
    <section className="section reviews" id="reviews" aria-labelledby="reviews-title">
      <div className="container">
        <Reveal>
          <div className="section-head" style={{ marginBottom: 0, maxWidth: 820 }}>
            <p className="eyebrow">Отзывы</p>
            <h2 className="section-title" id="reviews-title">
              Отзывы о «Маячке»
            </h2>
            <p className="section-lead">
              Выберите площадку — Яндекс или Авито. Будем рады вашей обратной связи — мы всегда
              открыты к улучшениям!
            </p>
          </div>

          <div className="reviews__bar">
            <div className="reviews__tabs" role="group" aria-label="Площадка с отзывами">
              {reviewSources.map((source) => {
                const count = reviews.filter((review) => review.source === source.id).length;
                const active = source.id === sourceId;
                return (
                  <button
                    key={source.id}
                    type="button"
                    className={`reviews-tab${active ? " is-active" : ""}`}
                    aria-pressed={active}
                    onClick={() => selectSource(source.id)}
                  >
                    <span
                      className={`reviews-tab__dot reviews-tab__dot--${source.id}`}
                      aria-hidden="true"
                    />
                    {source.label}
                    <span className="reviews-tab__count">{count}</span>
                  </button>
                );
              })}
            </div>

            <div className="reviews__actions">
              {pages.length > 1 && (
                <div className="reviews__nav" role="group" aria-label="Листать отзывы">
                  <button
                    type="button"
                    className="reviews__nav-btn"
                    aria-label="Предыдущие отзывы"
                    disabled={!canPrev}
                    onClick={() => swiperRef.current?.slidePrev()}
                  >
                    <ArrowLeft size={19} aria-hidden="true" />
                  </button>
                  <button
                    type="button"
                    className="reviews__nav-btn"
                    aria-label="Следующие отзывы"
                    disabled={!canNext}
                    onClick={() => swiperRef.current?.slideNext()}
                  >
                    <ArrowRight size={19} aria-hidden="true" />
                  </button>
                </div>
              )}

              {activeSource.writeUrl ? (
                <a
                  className="reviews__leave"
                  href={activeSource.writeUrl}
                  target="_blank"
                  rel="noopener noreferrer"
                >
                  {activeSource.writeLabel}
                  <ArrowUpRight size={15} aria-hidden="true" />
                </a>
              ) : (
                <span className="reviews__write-note">Ссылка на Авито появится здесь</span>
              )}
            </div>
          </div>
        </Reveal>

        {sourceReviews.length > 0 ? (
          <Reveal className="reviews__panel" delay={80}>
            <Swiper
              key={`${sourceId}-${pageSize}`}
              className="reviews-swiper"
              modules={[Pagination, Keyboard, A11y]}
              keyboard={{ enabled: true }}
              pagination={{ clickable: true }}
              speed={550}
              spaceBetween={18}
              slidesPerView={1}
              autoHeight
              watchOverflow
              grabCursor
              onSwiper={(swiper) => {
                swiperRef.current = swiper;
                updateNavigation(swiper);
              }}
              onSlideChange={updateNavigation}
              onResize={updateNavigation}
              onUpdate={updateNavigation}
              a11y={{
                enabled: true,
                containerMessage: `Отзывы родителей: ${activeSource.label}`,
                containerRoleDescriptionMessage: "карусель отзывов в два ряда",
                itemRoleDescriptionMessage: "отзыв",
              }}
            >
              {pages.map((page, pageIndex) => (
                <SwiperSlide key={`${sourceId}-page-${pageIndex}`}>
                  <div className="reviews__grid">
                    {page.map((review) => (
                      <ReviewCard key={review.id} review={review} onTextToggle={refreshCarousel} />
                    ))}
                  </div>
                </SwiperSlide>
              ))}
            </Swiper>
          </Reveal>
        ) : (
          <Reveal className="reviews__panel" delay={80}>
            <div className="reviews-empty">
              <span className="reviews-empty__icon" aria-hidden="true">
                <MessageCircle size={25} />
              </span>
              <h3>{activeSource.emptyTitle}</h3>
              <p>{activeSource.emptyText}</p>
              {activeSource.writeUrl && (
                <a
                  className="btn btn--primary btn--sm"
                  href={activeSource.writeUrl}
                  target="_blank"
                  rel="noopener noreferrer"
                >
                  {activeSource.writeLabel}
                  <ArrowUpRight size={15} aria-hidden="true" />
                </a>
              )}
            </div>
          </Reveal>
        )}
      </div>
    </section>
  );
}

function ReviewCard({
  review,
  onTextToggle,
}: {
  review: ReviewEntry;
  onTextToggle: () => void;
}) {
  const [expanded, setExpanded] = useState(false);
  const photosRef = useRef<HTMLDivElement>(null);
  const photos = review.photos ?? [];
  const fancyboxGroup = `review-${review.id}`;
  const isLong = review.text.length > REVIEW_PREVIEW_LENGTH;
  const firstLetter = review.name.trim().charAt(0).toUpperCase();

  useEffect(() => {
    const root = photosRef.current;
    if (!root || photos.length === 0) return;
    const selector = `[data-fancybox="${fancyboxGroup}"]`;
    // Hash: false — адресная строка используется hash-роутингом сайта.
    Fancybox.bind(root, selector, { Carousel: { infinite: false }, Hash: false });
    return () => Fancybox.unbind(root, selector);
  }, [fancyboxGroup, photos.length]);

  const toggleText = () => {
    setExpanded((value) => !value);
    onTextToggle();
  };

  return (
    <article className={`review-card${expanded ? " is-expanded" : ""}`}>
      <header className="review-card__head">
        <span className={`review-card__avatar review-card__avatar--${review.source}`} aria-hidden="true">
          {firstLetter}
        </span>
        <div className="review-card__meta">
          <h3 className="review-card__author">{review.name}</h3>
          <div className="review-card__rating" aria-label={`Оценка: ${review.rating} из 5`}>
            {Array.from({ length: 5 }).map((_, index) => (
              <Star
                key={index}
                size={14}
                aria-hidden="true"
                className={index < review.rating ? "is-filled" : ""}
              />
            ))}
          </div>
          <time className="review-card__date">{formatReviewDate(review.date)}</time>
        </div>
      </header>

      <p className={`review-card__text${expanded ? " is-expanded" : ""}`}>
        {isLong && !expanded ? `${review.text.slice(0, REVIEW_PREVIEW_LENGTH).trimEnd()}…` : review.text}
      </p>

      {photos.length > 0 && (
        <div className="review-card__photos" ref={photosRef}>
          {photos.map((photo) => (
            <a
              key={photo.src}
              className="review-card__photo"
              href={photo.src}
              data-fancybox={fancyboxGroup}
              data-caption={photo.alt}
              aria-label={`Открыть фото крупно: ${photo.alt}`}
            >
              <img
                src={photo.src}
                alt={photo.alt}
                width={240}
                height={320}
                loading="lazy"
                decoding="async"
                onLoad={onTextToggle}
              />
            </a>
          ))}
        </div>
      )}

      {isLong && (
        <button type="button" className="review-card__toggle" onClick={toggleText}>
          {expanded ? "Свернуть" : "Читать полностью"}
        </button>
      )}
    </article>
  );
}