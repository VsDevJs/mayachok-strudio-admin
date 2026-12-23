import { useCallback, useEffect, useState } from "react";
import { MailX, MailCheck, TriangleAlert, ArrowLeft } from "lucide-react";
import { readUnsubscribeEmail } from "@/utils/routing";

type State = "loading" | "done" | "notfound" | "error" | "invalid";

const MESSAGES: Record<State, string> = {
  loading: "Отписываем вас от рассылки…",
  done: "Вы отписаны от рассылки. Больше писем не будет.",
  notfound: "Этот адрес не найден среди подписчиков — возможно, вы уже отписались.",
  error: "Не удалось отписаться. Попробуйте ещё раз чуть позже.",
  invalid: "В ссылке не указан адрес электронной почты.",
};

/**
 * Страница отписки из письма: https://сайт/#unsubscribe?email=...
 * Без перезагрузки отправляет запрос в api/subscribe.php и показывает результат.
 */
export default function UnsubscribePage({ hash }: { hash: string }) {
  const email = readUnsubscribeEmail(hash);
  const [state, setState] = useState<State>("loading");
  const [message, setMessage] = useState<string>(MESSAGES.loading);

  const run = useCallback(async () => {
    if (!email) {
      setState("invalid");
      setMessage(MESSAGES.invalid);
      return;
    }
    setState("loading");
    setMessage(MESSAGES.loading);
    try {
      const url = new URL("api/subscribe.php", document.baseURI.split("#")[0]).toString();
      const response = await fetch(url, {
        method: "POST",
        headers: { "Content-Type": "application/json", Accept: "application/json" },
        body: JSON.stringify({ action: "unsubscribe", email }),
      });
      const data = (await response.json()) as { ok?: boolean; status?: string; message?: string };
      if (data.status === "unsubscribed") {
        setState("done");
        setMessage(data.message || MESSAGES.done);
      } else if (data.status === "not_found") {
        setState("notfound");
        setMessage(data.message || MESSAGES.notfound);
      } else {
        setState("error");
        setMessage(data.message || MESSAGES.error);
      }
    } catch {
      setState("error");
      setMessage("Сервер недоступен. Проверьте подключение и попробуйте ещё раз.");
    }
  }, [email]);

  useEffect(() => {
    void run();
  }, [run]);

  return (
    <main id="main" tabIndex={-1} className="unsubscribe-page">
      <section className="unsubscribe" aria-labelledby="unsubscribe-title">
        <div className="container">
          <nav className="crumbs" aria-label="Хлебные крошки">
            <a href="#top">Главная</a>
            <span aria-hidden="true">/</span>
            <span aria-current="page">Отписка от рассылки</span>
          </nav>

          <div className={`unsubscribe__card unsubscribe__card--${state}`} role="status" aria-live="polite">
            <span className="unsubscribe__icon" aria-hidden="true">
              {state === "done" ? (
                <MailCheck size={30} />
              ) : state === "loading" ? (
                <MailX size={30} />
              ) : (
                <TriangleAlert size={30} />
              )}
            </span>
            <p className="eyebrow">Рассылка</p>
            <h1 className="unsubscribe__title" id="unsubscribe-title">
              {state === "done"
                ? "Вы отписаны"
                : state === "loading"
                  ? "Отписка от рассылки"
                  : state === "notfound"
                    ? "Адрес не найден"
                    : state === "invalid"
                      ? "Некорректная ссылка"
                      : "Не получилось отписаться"}
            </h1>
            <p className="unsubscribe__text">{message}</p>
            {email && (
              <p className="unsubscribe__email">
                Адрес: <strong>{email}</strong>
              </p>
            )}

            <div className="unsubscribe__actions">
              {state === "error" && (
                <button type="button" className="btn btn--primary btn--sm" onClick={() => void run()}>
                  Попробовать ещё раз
                </button>
              )}
              <a className="btn btn--ghost btn--sm" href="#top">
                <ArrowLeft size={16} aria-hidden="true" />
                На главную
              </a>
            </div>

            {state === "done" && (
              <p className="unsubscribe__note">
                Если захотите снова получать новости, подписка всегда доступна на странице «Новости».
              </p>
            )}
          </div>
        </div>
      </section>
    </main>
  );
}
