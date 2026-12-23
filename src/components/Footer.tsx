import { ArrowUpRight, Camera, Mail, Phone, Send } from "lucide-react";
import { site } from "@/data";
import { socials } from "@/data/content";
import Logo from "./Logo";

const footerNav = [
  { href: "#about", label: "О студии" },
  { href: "#teachers", label: "Педагоги" },
  { href: "#news", label: "Новости" },
  { href: "#shop", label: "Магазин" },
  { href: "#services", label: "Занятия и работы" },
  { href: "#price", label: "Прайс-лист" },
  { href: "#rules", label: "Правила" },
  { href: "#reviews", label: "Отзывы" },
  { href: "#contacts", label: "Контакты" },
];

export default function Footer() {
  const year = new Date().getFullYear();

  return (
    <footer className="site-footer">
      <div className="container">
        <div className="footer-grid">
          <div>
            <Logo />
            <p className="footer-about">
              Детская студия развития «Маячок» — место, где малышей ждут занятия, творчество, игры и
              новые открытия. Создано с любовью к детям.
            </p>
            <div className="socials">
              <a
                className="social-btn"
                href={socials.telegramUrl}
                target="_blank"
                rel="noopener noreferrer"
                aria-label="Маячок в Telegram"
              >
                <Send size={18} aria-hidden="true" />
              </a>
              <a
                className="social-btn"
                href={socials.vkUrl}
                target="_blank"
                rel="noopener noreferrer"
                aria-label="Маячок во ВКонтакте"
              >
                <span aria-hidden="true">VK</span>
              </a>
              <a
                className="social-btn"
                href={socials.instagramUrl}
                target="_blank"
                rel="noopener noreferrer"
                aria-label="Маячок в Instagram"
              >
                <Camera size={18} aria-hidden="true" />
              </a>
              <a className="social-btn" href={socials.phoneHref} aria-label={`Позвонить: ${socials.phone}`}>
                <Phone size={18} aria-hidden="true" />
              </a>
            </div>
          </div>

          <nav className="footer-col" aria-label="Навигация в подвале">
            <h3>Разделы</h3>
            <ul>
              {footerNav.map((item) => (
                <li key={item.href}>
                  <a href={item.href}>{item.label}</a>
                </li>
              ))}
            </ul>
          </nav>

          <div className="footer-col">
            <h3>Связаться</h3>
            <ul>
              <li>
                <a href={socials.phoneHref}>{socials.phone}</a>
              </li>
              <li>
                <a href={socials.telegramUrl} target="_blank" rel="noopener noreferrer">
                  Telegram {site.telegramLabel}
                </a>
              </li>
              <li>
                <a href={`mailto:${socials.email}`}>
                  <Mail size={13} aria-hidden="true" style={{ display: "inline", marginRight: 6 }} />
                  {socials.email}
                </a>
              </li>
              <li>
                <a href={site.mapLink} target="_blank" rel="noopener noreferrer">
                  {site.city}, {site.district}
                  <br />
                  {site.addressShort}
                </a>
              </li>
            </ul>
          </div>

          <div className="footer-col">
            <h3>Мы работаем</h3>
            <ul className="footer-hours">
              {site.hours.map((item) => (
                <li key={item.days}>
                  <span>{item.days}</span>
                  <span>{item.time}</span>
                </li>
              ))}
            </ul>
            <p className="footer-about" style={{ marginTop: 16 }}>
              {site.hoursNote}
              <br />
              {site.metro}, {site.walkFromMetro}
            </p>
          </div>
        </div>

        <div className="footer-bottom">
          <p>© {year} Детская студия развития «Маячок». Место, созданное с любовью к детям.</p>
          <a href="#price">
            Прайс-лист
            <ArrowUpRight size={14} aria-hidden="true" />
          </a>
        </div>
      </div>
    </footer>
  );
}
