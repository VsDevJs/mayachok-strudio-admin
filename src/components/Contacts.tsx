import type { ReactNode } from "react";
import { ArrowUpRight, Camera, Clock, Mail, MapPin, Navigation, Phone, Send } from "lucide-react";
import { site } from "@/data";
import Reveal from "./Reveal";

type ContactRow = {
  key: string;
  label: string;
  value: string;
  href: string;
  external: boolean;
  icon: ReactNode;
};

// Контактные данные берутся из src/data/site.json. Чтобы поменять телефон или адрес,
// исправьте сначала этот JSON, а не ссылки в JSX ниже.
const contacts: ContactRow[] = [
  {
    key: "phone",
    label: "Позвонить",
    value: site.phone,
    href: site.phoneHref,
    external: false,
    icon: <Phone size={18} aria-hidden="true" />,
  },
  {
    key: "telegram",
    label: "Telegram",
    value: "Наш канал — ответим быстро (бот в описании)",
    href: site.telegram,
    external: true,
    icon: <Send size={18} aria-hidden="true" />,
  },
  {
    key: "vk",
    label: "ВКонтакте",
    value: "Фото и новости студии",
    href: site.vk,
    external: true,
    icon: (
      <span className="contact-row__vk" aria-hidden="true">
        VK
      </span>
    ),
  },
  {
    key: "instagram",
    label: "Instagram",
    value: "Фото и новости студии",
    href: site.instagram,
    external: true,
    icon: <Camera size={18} aria-hidden="true" />,
  },
  {
    key: "email",
    label: "Почта",
    value: site.email,
    href: `mailto:${site.email}`,
    external: false,
    icon: <Mail size={18} aria-hidden="true" />,
  },
  {
    key: "address",
    label: "Адрес",
    value: `${site.addressShort} · ${site.metro}, ${site.walkFromMetro}`,
    href: site.mapLink,
    external: true,
    icon: <MapPin size={18} aria-hidden="true" />,
  },
  {
    key: "route-video",
    label: "Как пройти",
    value: "Как к нам пройти",
    href: "#kak-proyti",
    external: false,
    icon: <Navigation size={18} aria-hidden="true" />,
  },
];

export default function Contacts() {
  return (
    <section className="section contacts" id="contacts" aria-labelledby="contacts-title">
      <div className="container">
        <Reveal className="contacts__card">
          <div className="contacts__info">
            <p className="eyebrow">Контакты</p>
            <h2 className="section-title contacts__title" id="contacts-title">
              Будем рады встрече
            </h2>
            <p className="contacts__lead">
              Приходите знакомиться: покажем студию, расскажем о занятиях и подберём удобное время
              для первого визита.
            </p>

            <ul className="contact-list">
              {contacts.map((row) => (
                <li key={row.key}>
                  <a
                    className="contact-row"
                    href={row.href}
                    {...(row.external ? { target: "_blank", rel: "noopener noreferrer" } : {})}
                  >
                    <span className="contact-row__icon">{row.icon}</span>
                    <span className="contact-row__text">
                      <span className="contact-row__label">{row.label}</span>
                      <span className="contact-row__value">{row.value}</span>
                    </span>
                    <ArrowUpRight className="contact-row__arrow" size={18} aria-hidden="true" />
                  </a>
                </li>
              ))}
            </ul>

            <div className="contacts__hours">
              <h3>
                <Clock size={17} aria-hidden="true" />
                Мы работаем
              </h3>
              <ul>
                {site.hours.map((item) => (
                  <li key={item.days}>
                    <span>{item.days}</span>
                    <span>{item.time}</span>
                  </li>
                ))}
              </ul>
              <p className="contacts__hours-note">{site.hoursNote}</p>
            </div>
          </div>

          <div className="contacts__map">
            <iframe
              title="Детская студия «Маячок» на карте Яндекса"
              src={site.mapWidget}
              loading="lazy"
              allowFullScreen
              referrerPolicy="no-referrer-when-downgrade"
            />
            <div className="contacts__map-actions">
              <a
                className="contacts__map-link"
                href={site.directionsLink}
                target="_blank"
                rel="noopener noreferrer"
              >
                <Navigation size={15} aria-hidden="true" />
                Как пройти
                <ArrowUpRight size={15} aria-hidden="true" />
              </a>
              <a
                className="contacts__map-link"
                href={site.mapLink}
                target="_blank"
                rel="noopener noreferrer"
              >
                <MapPin size={15} aria-hidden="true" />
                Открыть в Яндекс.Картах
                <ArrowUpRight size={15} aria-hidden="true" />
              </a>
            </div>
          </div>
        </Reveal>
      </div>
    </section>
  );
}
