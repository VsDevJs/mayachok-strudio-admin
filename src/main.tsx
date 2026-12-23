import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "./index.css";
import App from "./App";
import { hydrateContent } from "./data/content";

// Сначала подгружаем content.json (его сохраняет админка), затем рисуем сайт.
// Если файла нет, hydrateContent() завершится сразу и останутся данные из сборки.
hydrateContent().finally(() => {
  createRoot(document.getElementById("root")!).render(
    <StrictMode>
      <App />
    </StrictMode>
  );
});
