import { useEffect, useState } from "react";
import {
  ArrowDown,
  Baby,
  CalendarDays,
  Clock,
  Heart,
  ScrollText,
  Send,
  Sparkles,
  Sprout,
} from "lucide-react";
import { site } from "@/data";

type HeroSlide =
  | { id: string; type: "photo"; src: string; alt: string }
  | { id: string; type: "offer"; alt: string };

// Слайды первого экрана. Фото лежат в public/img/hero; первый слайд — векторный оффер.
// Чтобы заменить фото, обновите src и alt. Порядок объектов совпадает с точками-переключателями.
const slides: HeroSlide[] = [
  {
    id: "trial-offer",
    type: "offer",
    alt: "Первое занятие бесплатное. Ждём вас в детской студии «Маячок».",
  },
  {
    id: "group",
    type: "photo",
    src: "/img/hero/hero-1.jpg",
    alt: "Педагог и дети на занятии в детской студии «Маячок» в Новокосино, Москва",
  },
  {
    id: "mama",
    type: "photo",
    src: "/img/hero/hero-2.jpg",
    alt: "Мама и малыш играют с деревянными кубиками в детской студии «Маячок» в Новокосино",
  },
];

/** Через сколько секунд меняется фото или промо-слайд. */
const SLIDE_INTERVAL = 4500;

const facts = [
  { icon: Heart, label: "Бережное отношение" },
  { icon: Sparkles, label: "Развивающие и музыкальные занятия с 2 лет" },
  { icon: Baby, label: "Мама и малыш" },
  { icon: Clock, label: "Занятия по 45 минут" },
  { icon: Sprout, label: "Мини-сад" },
  { icon: CalendarDays, label: "Дни рождения, фотосессии и праздники по договорённости" },
];

export default function Hero() {
  const [active, setActive] = useState(0);
  const [paused, setPaused] = useState(false);

  useEffect(() => {
    const reduceMotion =
      typeof window.matchMedia === "function" &&
      window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    if (reduceMotion || paused) return;

    const timer = window.setInterval(() => {
      setActive((index) => (index + 1) % slides.length);
    }, SLIDE_INTERVAL);

    return () => window.clearInterval(timer);
  }, [paused]);

  return (
    <section className="hero" id="top" aria-labelledby="hero-title">
      <div className="container hero__grid">
        <div className="hero__content">
          <p className="eyebrow hero__eyebrow">Студия творчества и развития детей «Маячок»</p>
          <h1 className="hero__title" id="hero-title">
            Маленькие шаги к большим{" "}
            <span className="hero__accent">
              открытиям
              <svg
                className="hero__underline"
                viewBox="0 0 300 16"
                preserveAspectRatio="none"
                aria-hidden="true"
                focusable="false"
              >
                <path
                  d="M4 11C58 3 120 3 172 8c50 5 86 2 124-4"
                  fill="none"
                  stroke="currentColor"
                  strokeWidth="5"
                  strokeLinecap="round"
                />
              </svg>
            </span>
          </h1>

          <div className="hero__actions">
            <a className="btn btn--ghost" href="#about">
              <ArrowDown size={18} aria-hidden="true" />
              Больше о Маячке
            </a>
            <a
              className="btn btn--primary"
              href={site.telegramBot}
              target="_blank"
              rel="noopener noreferrer"
            >
              <Send size={18} aria-hidden="true" />
              Записаться
            </a>
            <a className="btn btn--ghost" href="#rules">
              <ScrollText size={18} aria-hidden="true" />
              Правила
            </a>
          </div>

          <ul className="hero__facts">
            {facts.map(({ icon: Icon, label }) => (
              <li key={label}>
                <Icon size={17} aria-hidden="true" />
                {label}
              </li>
            ))}
          </ul>
        </div>

        <div
          className="hero__media"
          onMouseEnter={() => setPaused(true)}
          onMouseLeave={() => setPaused(false)}
        >
          <div
            className="hero__slides"
            role="group"
            aria-roledescription="карусель"
            aria-label="Фотографии занятий в «Маячке»"
          >
            {slides.map((slide, index) => (
              <figure
                key={slide.id}
                className={`hero__slide${index === active ? " is-active" : ""}`}
                aria-hidden={index !== active}
              >
                {slide.type === "photo" ? (
                  <img
                    src={slide.src}
                    alt={index === active ? slide.alt : ""}
                    width={1100}
                    height={1375}
                    loading={slide.id === "group" ? "eager" : "lazy"}
                    fetchPriority={slide.id === "group" ? "high" : "low"}
                    decoding="async"
                  />
                ) : (
                  <div className="hero__offer" role="img" aria-label={slide.alt}>
                    <p className="hero__offer-eyebrow">В «Маячке»</p>
                    <p className="hero__offer-title">
                      Первое занятие
                      <strong>бесплатное!</strong>
                    </p>
                    <svg
                      className="hero__offer-underline"
                      viewBox="0 0 360 20"
                      preserveAspectRatio="none"
                      aria-hidden="true"
                    >
                      <path
                        d="M5 13C78 4 134 5 190 12s108 4 165-5"
                        fill="none"
                        stroke="currentColor"
                        strokeWidth="6"
                        strokeLinecap="round"
                      />
                    </svg>
                    <p className="hero__offer-note">Ждём вас в студии</p>
                  </div>
                )}
              </figure>
            ))}

            <div className="hero__dots" role="group" aria-label="Выбор фотографии">
              {slides.map((slide, index) => (
                <button
                  key={slide.id}
                  type="button"
                  aria-pressed={index === active}
                  aria-label={`Фото ${index + 1} из ${slides.length}`}
                  className={`hero__dot${index === active ? " is-active" : ""}`}
                  onClick={() => setActive(index)}
                />
              ))}
            </div>
          </div>
        </div>
      </div>
    </section>
  );
}
