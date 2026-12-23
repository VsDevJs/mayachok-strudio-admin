import { ArrowDown, Sparkles } from "lucide-react";
import Reveal from "./Reveal";

const whyItems = [
  {
    title: "Педагоги и руководители — одни и те же люди",
    text: "Мы сами проводим занятия и развиваем студию, поэтому лично заинтересованы в качестве каждого занятия.",
  },
  {
    title: "Прямая связь без лишней бюрократии",
    text: "Можно напрямую задать вопросы педагогам, обсудить занятия и особенности ребёнка.",
  },
  {
    title: "Внимание к каждому ребёнку",
    text: "Мы стараемся учитывать возраст, интересы и темп каждого маленького ученика.",
  },
  {
    title: "Постоянно развиваемся",
    text: "Прислушиваемся к родителям, подбираем новые материалы и улучшаем занятия.",
  },
  {
    title: "Уютная атмосфера",
    text: "Нам важно, чтобы детям и родителям было спокойно, комфортно и радостно приходить в студию 💛",
  },
];

export default function About() {
  return (
    <section className="section about" id="about" aria-labelledby="about-title">
      <div className="container about__grid">
        <Reveal className="about__text">
          <p className="eyebrow">О студии</p>
          <h2 className="section-title" id="about-title">
            Знакомьтесь, наша детская студия <span className="text-accent">«Маячок»</span>!
          </h2>
          <a className="about__services-link about__studio-link" href="#studio-photos">
            <span>
              <strong>Фото нашей студии</strong>
              <span>Загляните в пространство «Маячка»</span>
            </span>
            <ArrowDown size={19} aria-hidden="true" />
          </a>

          <p>
            Место, где маленьких гостей ждут интересные занятия, творчество, игры и новые открытия.
          </p>
          <p>
            Мы вложили в создание нашей студии много сил, времени и, конечно, души. Всё здесь мы
            делали своими руками — от первых задумок до уютных уголков, которые постепенно
            наполняются жизнью.
          </p>
          <p>
            Нам очень хотелось создать пространство, в котором детям будет тепло, комфортно и
            интересно.
          </p>
          <p>
            И теперь мы с большой радостью и волнением ждём вас на наших занятиях! ✨
          </p>
          <a className="about__services-link" href="#services">
            <span>
              <strong>Какие услуги мы предоставляем?</strong>
              <span>Смотрите в разделе «Занятия» ниже</span>
            </span>
            <ArrowDown size={19} aria-hidden="true" />
          </a>
          <p>Добро пожаловать в «Маячок» — место, созданное с любовью к детям 🧸</p>
        </Reveal>

        <Reveal className="about__media" delay={120}>
          <div className="about__photo">
            <img
              src="/img/about/mayachok-room.jpg"
              alt="Интерьер детской студии развития «Маячок» в Новокосино, Москва: фортепиано, детская мебель и пространство для творчества"
              width={896}
              height={1600}
              loading="lazy"
              decoding="async"
            />
          </div>
          <p className="about__tag">
            <Sparkles size={18} aria-hidden="true" />
            Всё сделано своими руками
          </p>
        </Reveal>
      </div>

      <div className="container">
        <Reveal className="about-why">
          <h2 className="section-title about-why__title" id="about-why-title">
            Почему студия <span className="text-accent">«Маячок»</span>, почему мы?
          </h2>
          <ul className="about-why__list">
            {whyItems.map((item) => (
              <li className="about-why__item" key={item.title}>
                <h3>{item.title}</h3>
                <p>{item.text}</p>
              </li>
            ))}
          </ul>
        </Reveal>
      </div>
    </section>
  );
}
