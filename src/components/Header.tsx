import { useEffect, useRef, useState } from "react";
import { ArrowUpRight, ChevronDown, Menu, X } from "lucide-react";
import { site } from "@/data";
import Logo from "./Logo";

export type HeaderPage = "home" | "price" | "rules" | "news" | "shop" | "unsubscribe";

type NavLink = { href: string; label: string; page?: HeaderPage };
type NavGroup = { id: string; label: string; items: NavLink[] };

// Итоговое меню из 5 пунктов:
// О студии ▾ (Педагоги, Отзывы) · Занятия ▾ (Направления, Прайс, Правила) · Новости · Магазин · Контакты.
const groups: NavGroup[] = [
  {
    id: "about",
    label: "О студии",
    items: [
      { href: "#teachers", label: "Педагоги" },
      { href: "#reviews", label: "Отзывы" },
    ],
  },
  {
    id: "classes",
    label: "Занятия",
    items: [
      { href: "#services", label: "Направления" },
      { href: "#price", label: "Прайс", page: "price" },
      { href: "#rules", label: "Правила", page: "rules" },
    ],
  },
];

const links: NavLink[] = [
  { href: "#news", label: "Новости", page: "news" },
  { href: "#shop", label: "Магазин", page: "shop" },
  { href: "#contacts", label: "Контакты" },
];

export default function Header({ page }: { page: HeaderPage }) {
  const [open, setOpen] = useState(false); // бургер-меню (мобильные)
  const [mobileGroup, setMobileGroup] = useState<string | null>(null);
  const [openGroup, setOpenGroup] = useState<string | null>(null); // выпадающее меню (десктоп)
  const [scrolled, setScrolled] = useState(false);
  const navRef = useRef<HTMLElement>(null);

  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 12);
    onScroll();
    window.addEventListener("scroll", onScroll, { passive: true });
    return () => window.removeEventListener("scroll", onScroll);
  }, []);

  // При смене страницы/маршрута закрываем все меню.
  useEffect(() => {
    setOpen(false);
    setMobileGroup(null);
    setOpenGroup(null);
  }, [page]);

  useEffect(() => {
    const onHashChange = () => {
      setOpen(false);
      setMobileGroup(null);
      setOpenGroup(null);
    };
    window.addEventListener("hashchange", onHashChange);
    return () => window.removeEventListener("hashchange", onHashChange);
  }, []);

  // Закрытие выпадающего меню по клику вне навигации и по Escape.
  useEffect(() => {
    if (openGroup === null) return;
    const onPointerDown = (event: PointerEvent) => {
      if (navRef.current && event.target instanceof Node && !navRef.current.contains(event.target)) {
        setOpenGroup(null);
      }
    };
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === "Escape") setOpenGroup(null);
    };
    document.addEventListener("pointerdown", onPointerDown);
    document.addEventListener("keydown", onKeyDown);
    return () => {
      document.removeEventListener("pointerdown", onPointerDown);
      document.removeEventListener("keydown", onKeyDown);
    };
  }, [openGroup]);

  useEffect(() => {
    if (!open) return;
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") setOpen(false);
    };
    document.addEventListener("keydown", onKey);
    const previous = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    return () => {
      document.removeEventListener("keydown", onKey);
      document.body.style.overflow = previous;
    };
  }, [open]);

  const closeMobile = () => {
    setOpen(false);
    setMobileGroup(null);
  };

  const isGroupActive = (group: NavGroup) =>
    group.items.some((item) => item.page !== undefined && item.page === page);

  return (
    <header className={`site-header${scrolled ? " is-scrolled" : ""}`}>
      <div className="container header-inner">
        <Logo onNavigate={closeMobile} />

        <nav className="main-nav" aria-label="Основная навигация" ref={navRef}>
          <ul>
            {groups.map((group) => {
              const expanded = openGroup === group.id;
              const active = isGroupActive(group);
              return (
                <li
                  key={group.id}
                  className={`main-nav__item main-nav__item--dropdown${expanded ? " is-open" : ""}${active ? " is-active" : ""}`}
                  onMouseEnter={() => setOpenGroup(group.id)}
                  onMouseLeave={() => setOpenGroup((current) => (current === group.id ? null : current))}
                >
                  <button
                    type="button"
                    className="main-nav__toggle"
                    aria-expanded={expanded}
                    aria-haspopup="true"
                    aria-controls={`nav-group-${group.id}`}
                    onClick={() => setOpenGroup((current) => (current === group.id ? null : group.id))}
                  >
                    {group.label}
                    <ChevronDown size={14} aria-hidden="true" />
                  </button>
                  <ul className="main-nav__dropdown" id={`nav-group-${group.id}`}>
                    {group.items.map((item) => (
                      <li key={item.href}>
                        <a
                          href={item.href}
                          aria-current={item.page !== undefined && item.page === page ? "page" : undefined}
                          onClick={() => setOpenGroup(null)}
                        >
                          {item.label}
                        </a>
                      </li>
                    ))}
                  </ul>
                </li>
              );
            })}
            {links.map((link) => (
              <li key={link.href} className="main-nav__item">
                <a
                  className="main-nav__link"
                  href={link.href}
                  aria-current={link.page !== undefined && link.page === page ? "page" : undefined}
                >
                  {link.label}
                </a>
              </li>
            ))}
          </ul>
        </nav>

        <div className="header-actions">
          <button
            type="button"
            className="menu-toggle"
            aria-label={open ? "Закрыть меню" : "Открыть меню"}
            aria-expanded={open}
            aria-controls="mobile-menu"
            onClick={() => setOpen((value) => !value)}
          >
            {open ? <X size={22} aria-hidden="true" /> : <Menu size={22} aria-hidden="true" />}
          </button>
        </div>
      </div>

      <div id="mobile-menu" className="mobile-menu" hidden={!open}>
        <div className="container">
          <ul className="mobile-nav">
            {groups.map((group) => {
              const expanded = mobileGroup === group.id;
              return (
                <li key={group.id} className={`mobile-group${expanded ? " is-open" : ""}`}>
                  <button
                    type="button"
                    className="mobile-link mobile-group__toggle"
                    aria-expanded={expanded}
                    aria-controls={`mobile-group-${group.id}`}
                    onClick={() => setMobileGroup((current) => (current === group.id ? null : group.id))}
                  >
                    <span className="mobile-group__label">
                      <span className="mobile-group__marker" aria-hidden="true">
                        ▸
                      </span>
                      {group.label}
                    </span>
                    <ChevronDown size={18} aria-hidden="true" className="mobile-group__chevron" />
                  </button>
                  <ul className="mobile-sublist" id={`mobile-group-${group.id}`} hidden={!expanded}>
                    {group.items.map((item) => (
                      <li key={item.href}>
                        <a
                          className="mobile-sublink"
                          href={item.href}
                          aria-current={item.page !== undefined && item.page === page ? "page" : undefined}
                          onClick={closeMobile}
                        >
                          {item.label}
                        </a>
                      </li>
                    ))}
                  </ul>
                </li>
              );
            })}
            {links.map((link) => (
              <li key={link.href}>
                <a
                  className="mobile-link"
                  href={link.href}
                  aria-current={link.page !== undefined && link.page === page ? "page" : undefined}
                  onClick={closeMobile}
                >
                  {link.label}
                  <ArrowUpRight size={16} aria-hidden="true" />
                </a>
              </li>
            ))}
          </ul>

          <p className="mobile-menu__note">
            {site.city}, {site.district}, {site.addressShort}
          </p>
        </div>
      </div>
    </header>
  );
}
