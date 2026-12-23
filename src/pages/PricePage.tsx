import type { ReactNode } from "react";
import {
  CalendarDays,
  Clock,
  Download,
  Heart,
  Music4,
  PartyPopper,
  Phone,
  Puzzle,
  Send,
  Sparkles,
  Sprout,
} from "lucide-react";
import { price, site, type PriceItem } from "@/data";
import Reveal from "@/components/Reveal";

const icons: Record<PriceItem["icon"], ReactNode> = {
  heart: <Heart size={24} aria-hidden="true" />,
  sprout: <Sprout size={24} aria-hidden="true" />,
  music: <Music4 size={24} aria-hidden="true" />,
  puzzle: <Puzzle size={24} aria-hidden="true" />,
  party: <PartyPopper size={24} aria-hidden="true" />,
};

const PDF_HREF = "/price-mayachok.pdf";

export default function PricePage() {
  return (
    <main id="main" tabIndex={-1} className="price-page">
      <section className="price-hero" aria-labelledby="price-title">
        <div className="container">
          <nav className="crumbs" aria-label="Хлебные крошки">
            <a href="#top">Главная</a>
            <span aria-hidden="true">/</span>
            <span aria-current="page">Прайс-лист</span>
          </nav>

          <div className="price-hero__grid">
            <div>
              <p className="eyebrow" style={{ marginTop: "clamp(22px, 3vw, 38px)" }}>
                Прайс-лист
              </p>
              <h1 className="price-hero__title" id="price-title">
                {price.title}
              </h1>
              <p className="price-hero__lead">{price.lead}</p>

              <div className="hero__actions">
                <a className="btn btn--primary" href={PDF_HREF} download="price-mayachok.pdf">
                  <Download size={18} aria-hidden="true" />
                  Скачать PDF
                </a>
                <a
                  className="btn btn--ghost"
                  href={site.telegramBot}
                  target="_blank"
                  rel="noopener noreferrer"
                >
                  <Send size={18} aria-hidden="true" />
                  Записаться
                </a>
              </div>
              <p className="price-trial-note">
                <Sparkles size={17} aria-hidden="true" />
                Первое занятие бесплатное
              </p>
              <p className="price-rules-note">
                Пожалуйста, ознакомьтесь с{" "}
                <a href="#rules">«Правилами посещения и условиями абонемента»</a>
              </p>
            </div>

            <aside className="price-aside" aria-label="О PDF-файле">
              <p className="price-aside__label">PDF · {price.items.length} программ</p>
              <p className="price-aside__text">
                Весь прайс-лист — в одном файле: удобно сохранить, распечатать или показать
                близким.
              </p>
              <ul>
                {price.items.map((item) => (
                  <li key={item.id}>
                    {icons[item.icon]}
                    {item.title}
                  </li>
                ))}
              </ul>
            </aside>
          </div>
        </div>
      </section>

      <section className="price-list" aria-label="Стоимость занятий">
        <div className="container">
          <div className="price-grid">
            {/* Карточки и цены читаются из src/data/price.json. oldValue выводится зачёркнутым. */}
            {price.items.map((item, index) => (
              <Reveal key={item.id} delay={(index % 2) * 90}>
                <article className="price-card">
                  <div className="price-card__head">
                    <span className="price-card__icon">{icons[item.icon]}</span>
                    <div>
                      <h2 className="price-card__title">{item.title}</h2>
                      <p className="price-card__desc">{item.description}</p>
                    </div>
                  </div>

                  {item.groups.map((group, groupIndex) => (
                    <div className="price-group" key={group.title ?? groupIndex}>
                      {group.title && <p className="price-group__title">{group.title}</p>}

                      {group.schedule.length > 0 && (
                        <ul className="price-schedule">
                          <li>
                            <CalendarDays size={17} aria-hidden="true" />
                            <span>
                              {group.schedule.map((line) => (
                                <span key={line}>{line}</span>
                              ))}
                            </span>
                          </li>
                        </ul>
                      )}

                      <ul className="price-rows">
                        {group.prices.map((row) => (
                          <li key={row.label}>
                            <span>{row.label}</span>
                            <span className="price-values">
                              {row.oldValue && (
                                <span className="price-old-value" aria-label={`Обычная цена ${row.oldValue}`}>
                                  {row.oldValue}
                                </span>
                              )}
                              <span className="price-value">{row.value}</span>
                            </span>
                          </li>
                        ))}
                      </ul>

                      {group.duration && (
                        <p className="price-duration">
                          <Clock size={16} aria-hidden="true" />
                          Продолжительность: {group.duration}
                        </p>
                      )}
                    </div>
                  ))}
                </article>
              </Reveal>
            ))}
          </div>

          <Reveal>
            <div className="price-cta">
              <div>
                <p className="eyebrow">Как записаться</p>
                <h2 className="section-title price-cta__title">
                  Остались вопросы? Давайте знакомиться
                </h2>
                <p className="price-cta__text">
                  Напишите нам в Telegram или позвоните — вместе подберём удобное для вас решение
                  и занятие для ребёнка.
                </p>
              </div>
              <div className="price-cta__actions">
                <a
                  className="btn btn--primary"
                  href={site.telegramBot}
                  target="_blank"
                  rel="noopener noreferrer"
                >
                  <Send size={18} aria-hidden="true" />
                  Записаться в Telegram
                </a>
                <a className="btn btn--ghost" href={site.phoneHref}>
                  <Phone size={17} aria-hidden="true" />
                  {site.phone}
                </a>
              </div>
            </div>

            <p className="price-note">
              Цены и расписание актуальны на момент публикации и могут меняться — уточняйте у
              администратора. Продолжительность занятий — 45 минут, если не указано иное.
              Пожалуйста, ознакомьтесь с{" "}
              <a href="#rules">«Правилами посещения и условиями абонемента»</a>.
            </p>
          </Reveal>
        </div>
      </section>
    </main>
  );
}
