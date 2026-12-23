import { useCallback, useEffect, useRef, useState, type FormEvent } from "react";
import { Mail } from "lucide-react";
import Modal from "./Modal";

const DISMISS_KEY = "mayachok:subscribe-dismissed";
const SESSION_KEY = "mayachok:subscribe-shown";

type Result = { ok: boolean; status: string; message: string };

const isDismissed = (): boolean => {
  try {
    return window.localStorage.getItem(DISMISS_KEY) === "1";
  } catch {
    return false;
  }
};

/** Запоминаем закрытие окна, чтобы больше не показывать его на этом устройстве. */
const markDismissed = (): void => {
  try {
    window.localStorage.setItem(DISMISS_KEY, "1");
  } catch {
    /* приватный режим — просто не запоминаем */
  }
};

/** AJAX-подписка: POST на api/subscribe.php без перезагрузки страницы. */
async function subscribeRequest(name: string, email: string): Promise<Result> {
  try {
    const url = new URL("api/subscribe.php", document.baseURI.split("#")[0]).toString();
    const response = await fetch(url, {
      method: "POST",
      headers: { "Content-Type": "application/json", Accept: "application/json" },
      body: JSON.stringify({ action: "subscribe", name, email }),
    });
    const data = (await response.json()) as { ok?: boolean; status?: string; message?: string };
    if (data && typeof data.message === "string") {
      return { ok: Boolean(data.ok), status: data.status ?? (data.ok ? "added" : "error"), message: data.message };
    }
    return { ok: false, status: "error", message: "Не удалось оформить подписку. Попробуйте ещё раз чуть позже." };
  } catch {
    return { ok: false, status: "error", message: "Сервер подписки недоступен. Попробуйте ещё раз чуть позже." };
  }
}

/** Форма подписки: имя, email, кнопка «Подписаться». Используется в модальном и всплывающем окнах. */
export function SubscribeForm({ onSuccess }: { onSuccess?: () => void }) {
  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [status, setStatus] = useState<"idle" | "sending" | "success" | "exists" | "error">("idle");
  const [message, setMessage] = useState("");

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (status === "sending") return;
    setStatus("sending");
    setMessage("");
    const result = await subscribeRequest(name, email);
    if (result.ok) {
      setStatus(result.status === "exists" ? "exists" : "success");
      setMessage(result.message);
      markDismissed();
      if (result.status !== "exists") setEmail("");
      onSuccess?.();
    } else {
      setStatus("error");
      setMessage(result.message);
    }
  };

  return (
    <form className="subscribe-form" onSubmit={submit}>
      <label className="subscribe-field">
        <span>Имя</span>
        <input
          type="text"
          name="name"
          autoComplete="given-name"
          maxLength={80}
          placeholder="Как к вам обращаться"
          value={name}
          onChange={(event) => setName(event.target.value)}
        />
      </label>
      <label className="subscribe-field">
        <span>Email</span>
        <input
          type="email"
          name="email"
          autoComplete="email"
          required
          placeholder="anna@example.com"
          value={email}
          onChange={(event) => setEmail(event.target.value)}
        />
      </label>
      <button className="btn btn--primary subscribe-form__submit" type="submit" disabled={status === "sending"}>
        <Mail size={17} aria-hidden="true" />
        {status === "sending" ? "Подписываем…" : "Подписаться"}
      </button>
      <p className="subscribe-form__note">Мы не спамим. Отписка в 1 клик.</p>
      <p
        className={`subscribe-form__result${status === "error" ? " is-error" : ""}${status === "success" || status === "exists" ? " is-ok" : ""}`}
        role="status"
        aria-live="polite"
      >
        {message}
      </p>
    </form>
  );
}

type SubscribeModalProps = {
  open: boolean;
  onClose: () => void;
  variant?: "modal" | "popup";
};

/** Модальное окно подписки (кнопка в «Новостях» или всплывающее окно при скролле). */
export function SubscribeModal({ open, onClose, variant = "modal" }: SubscribeModalProps) {
  const titleId = "subscribe-modal-title";
  const handleSuccess = () => {
    if (variant === "popup") onClose();
  };
  return (
    <Modal open={open} onClose={onClose} labelledBy={titleId}>
      <div className={`subscribe-modal subscribe-modal--${variant}`}>
        <p className="eyebrow">Рассылка</p>
        <h2 className="modal__title" id={titleId}>
          {variant === "popup" ? "📬 Подпишитесь на новости!" : "📬 Подписаться на рассылку"}
        </h2>
        <p className="modal__lead">
          {variant === "popup"
            ? "Узнавайте первыми о занятиях, праздниках и скидках!"
            : "Будем присылать самое важное: анонсы занятий и праздников, новые фото и видео, новости студии. Не чаще пары раз в месяц."}
        </p>
        <SubscribeForm onSuccess={handleSuccess} />
      </div>
    </Modal>
  );
}

/**
 * Всплывающее окно подписки: появляется после 40% прокрутки страницы один раз за сессию.
 * Если посетитель закрыл его крестиком, запоминаем это в localStorage и больше не показываем.
 */
export function PromoPopup({ enabled = true }: { enabled?: boolean }) {
  const [open, setOpen] = useState(false);
  const shownRef = useRef(false);

  useEffect(() => {
    if (!enabled || isDismissed()) return;
    try {
      if (window.sessionStorage.getItem(SESSION_KEY) === "1") return;
    } catch {
      /* ignore */
    }

    let timer: number | undefined;
    const check = () => {
      if (shownRef.current) return;
      const scrollable = document.documentElement.scrollHeight - window.innerHeight;
      const progress = scrollable > 0 ? window.scrollY / scrollable : 0;
      if (progress >= 0.4) {
        shownRef.current = true;
        try {
          window.sessionStorage.setItem(SESSION_KEY, "1");
        } catch {
          /* ignore */
        }
        timer = window.setTimeout(() => setOpen(true), 350);
      }
    };

    const initial = window.setTimeout(check, 800);
    window.addEventListener("scroll", check, { passive: true });
    window.addEventListener("resize", check, { passive: true });
    return () => {
      window.clearTimeout(initial);
      if (timer) window.clearTimeout(timer);
      window.removeEventListener("scroll", check);
      window.removeEventListener("resize", check);
    };
  }, [enabled]);

  const close = useCallback(() => {
    setOpen(false);
    markDismissed();
  }, []);

  return <SubscribeModal open={open} onClose={close} variant="popup" />;
}
