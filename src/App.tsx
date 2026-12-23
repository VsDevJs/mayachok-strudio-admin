import { useCallback, useEffect, useRef, useState } from "react";
import Footer from "@/components/Footer";
import Header from "@/components/Header";
import ScrollTopButton from "@/components/ScrollTopButton";
import { PromoPopup } from "@/components/Subscribe";
import HomePage from "@/pages/HomePage";
import NewsPage from "@/pages/NewsPage";
import PricePage from "@/pages/PricePage";
import RulesPage from "@/pages/RulesPage";
import ShopPage from "@/pages/ShopPage";
import UnsubscribePage from "@/pages/UnsubscribePage";
import { readHash, readNewsPostId, readRoute, safeDecode, type Route } from "@/utils/routing";

const HOME_TITLE = "Маячок — детская студия развития в Новокосино";
const PAGE_TITLES: Record<Exclude<Route, "home">, string> = {
  price: "Прайс-лист — детская студия «Маячок»",
  rules: "Правила посещения — детская студия «Маячок»",
  news: "Новости — детская студия «Маячок»",
  shop: "Магазин — детская студия «Маячок»",
  unsubscribe: "Отписка от рассылки — детская студия «Маячок»",
};

export default function App() {
  const [route, setRoute] = useState<Route>(() => readRoute(readHash()));
  const [hash, setHash] = useState<string>(readHash);
  const previousRoute = useRef<Route>(route);

  useEffect(() => {
    const onHashChange = () => {
      const next = readHash();
      setHash(next);
      setRoute(readRoute(next));
    };
    window.addEventListener("hashchange", onHashChange);
    return () => window.removeEventListener("hashchange", onHashChange);
  }, []);

  /**
   * Программная смена hash без перезагрузки (окно товара в магазине).
   * Держим состояние hash в App синхронным с адресной строкой: history.replaceState
   * сам событие hashchange не вызывает, а без синхронизации повторный переход
   * по той же ссылке мог не сработать.
   */
  const applyHash = useCallback((nextHash: string) => {
    const clean = nextHash.replace(/^#\/?/, "");
    try {
      window.history.replaceState(
        window.history.state,
        "",
        `${window.location.pathname}${window.location.search}${clean ? `#${clean}` : ""}`
      );
    } catch {
      /* ignore */
    }
    setHash(clean);
    setRoute(readRoute(clean));
  }, []);

  useEffect(() => {
    document.title = route === "home" ? HOME_TITLE : PAGE_TITLES[route];

    // Маршрут сменился (а не только hash внутри страницы) — нужно ли прокручивать страницу.
    const routeChanged = previousRoute.current !== route;
    previousRoute.current = route;

    const id = safeDecode(hash).trim();

    // Страница новостей: #news — к началу ленты, #news/<id> — к конкретной публикации.
    if (route === "news") {
      const postId = readNewsPostId(id);
      if (postId === null) {
        window.scrollTo(0, 0);
        return;
      }
      const timer = window.setTimeout(() => {
        const target = document.getElementById(`post-${postId}`);
        if (target) {
          target.scrollIntoView({ behavior: "smooth", block: "start" });
        } else {
          window.scrollTo(0, 0);
        }
      }, 140);
      return () => window.clearTimeout(timer);
    }

    // Магазин и отписка: #shop?id=… открывает окно товара на самой странице магазина.
    // При смене только hash (открытие/закрытие окна) страницу не прокручиваем.
    if (route === "shop" || route === "unsubscribe") {
      if (routeChanged) window.scrollTo(0, 0);
      return;
    }

    if (route === "price" || route === "rules") {
      window.scrollTo(0, 0);
      return;
    }

    // Главная: пустой hash — начало страницы. Но только при смене маршрута:
    // закрытие просмотра фото (Fancybox) возвращает пустой hash и не должно уводить страницу наверх.
    if (!id) {
      if (routeChanged) window.scrollTo(0, 0);
      return;
    }
    if (id === "top") {
      window.scrollTo(0, 0);
      return;
    }

    // Переход с другой страницы (или из глубины сайта) к якорю: даём React отрисовать разметку.
    const timer = window.setTimeout(() => {
      // Эти ссылки открывают отфильтрованный раздел «Занятия и работы» вместо обычного HTML-якоря.
      const targetId = id === "studio-photos" || id === "kak-proyti" ? "services" : id;
      document.getElementById(targetId)?.scrollIntoView({ behavior: "smooth", block: "start" });
    }, 110);

    return () => window.clearTimeout(timer);
  }, [route, hash]);

  return (
    <>
      <a className="skip-link" href="#main">
        Перейти к содержанию
      </a>
      <Header page={route} />
      {route === "price" ? (
        <PricePage />
      ) : route === "rules" ? (
        <RulesPage />
      ) : route === "news" ? (
        <NewsPage />
      ) : route === "shop" ? (
        <ShopPage hash={hash} onHashChange={applyHash} />
      ) : route === "unsubscribe" ? (
        <UnsubscribePage hash={hash} />
      ) : (
        <HomePage />
      )}
      <Footer />
      <ScrollTopButton />
      <PromoPopup enabled={route !== "unsubscribe"} />
    </>
  );
}
