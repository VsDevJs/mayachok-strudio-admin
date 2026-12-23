import { ArrowDown, Download } from "lucide-react";
import rulesData from "@/data/rules.json";
import { site } from "@/data";
import Reveal from "@/components/Reveal";

type RuleColor = "blue" | "green" | "red" | "orange" | "purple";

type Rule = {
  id: string;
  title: string;
  text: string;
  color: RuleColor;
};

const rules = rulesData.items as Rule[];
const PDF_HREF = "/rules-mayachok.pdf";

export default function RulesPage() {
  return (
    <main id="main" tabIndex={-1} className="rules-page">
      <div className="container rules-page__container">
        <div className="rules-page__top">
          <nav className="crumbs" aria-label="Хлебные крошки">
            <a href="#top">Главная</a>
            <span aria-hidden="true">/</span>
            <span aria-current="page">Правила посещения</span>
          </nav>
          <a className="btn btn--ghost btn--sm" href={PDF_HREF} download="rules-mayachok.pdf">
            <Download size={16} aria-hidden="true" />
            Скачать PDF
          </a>
        </div>

        <Reveal>
          <article className="rules-sheet" aria-labelledby="rules-title">
            <span className="rules-sheet__corner rules-sheet__corner--tl" aria-hidden="true" />
            <span className="rules-sheet__corner rules-sheet__corner--tr" aria-hidden="true" />
            <span className="rules-sheet__corner rules-sheet__corner--bl" aria-hidden="true" />
            <span className="rules-sheet__corner rules-sheet__corner--br" aria-hidden="true" />

            <img
              className="rules-sheet__logo"
              src="/img/logo.png"
              alt="Логотип детской студии «Маячок»"
              width={128}
              height={128}
              loading="eager"
              decoding="async"
            />
            <h1 className="rules-sheet__title" id="rules-title">
              {rulesData.title}
            </h1>
            <svg className="rules-sheet__underline" viewBox="0 0 260 16" aria-hidden="true">
              <path
                d="M5 10C64 3 121 4 160 9s68 4 95-2"
                fill="none"
                stroke="currentColor"
                strokeWidth="4"
                strokeLinecap="round"
              />
            </svg>

            <ol className="rules-list">
              {rules.map((rule, index) => (
                <li className={`rules-item rules-item--${rule.color}`} key={rule.id}>
                  <span className="rules-item__number" aria-hidden="true">
                    {index + 1}
                  </span>
                  <div>
                    <h2>{rule.title}</h2>
                    <p>{rule.text}</p>
                  </div>
                </li>
              ))}
            </ol>

            <p className="rules-sheet__thanks">{rulesData.thankYou}</p>
            <a className="rules-sheet__contact" href="#contacts">
              Остались вопросы? Напишите нам
              <ArrowDown size={15} aria-hidden="true" />
            </a>
          </article>
        </Reveal>

        <p className="rules-page__address">
          {site.address} · {site.phone}
        </p>
      </div>
    </main>
  );
}