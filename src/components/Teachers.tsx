import { teachers } from "@/data/teachers";
import Reveal from "./Reveal";

// Статичные фото педагогов — элемент дизайна сайта (не контент админки).
const teacherPhotos: Record<string, string> = {
  anna: "/img/teachers/anastasiya.jpg",
  natalya: "/img/teachers/natalya.jpg",
};

export default function Teachers() {
  return (
    <section className="section teachers" id="teachers" aria-labelledby="teachers-title">
      <div className="container">
        <Reveal className="section-head">
          <p className="eyebrow">Наши педагоги</p>
          <h2 className="section-title" id="teachers-title">
            Люди, которые создают «Маячок»
          </h2>
          <p className="section-lead">
            В студии работают педагоги, которые любят детей и своё дело. Каждый из них — часть
            большой команды, где ребёнка слышат, поддерживают и бережно ведут за руку к новым
            умениям.
          </p>
        </Reveal>

        <div className="teachers-grid">
          {teachers.map((teacher, index) => (
            <Reveal key={teacher.id} delay={index * 110}>
              <article className="teacher-card">
                <div className="teacher-card__photo">
                  <img
                    src={teacherPhotos[teacher.id] ?? ""}
                    alt={`${teacher.name} — ${teacher.role} в детской студии «Маячок», Новокосино`}
                    width={900}
                    height={1200}
                    loading="lazy"
                    decoding="async"
                  />
                </div>
                <div className="teacher-card__body">
                  <h3 className="teacher-card__name">{teacher.name}</h3>
                  <p className="teacher-card__role">{teacher.role}</p>
                  <p className="teacher-card__lead">{teacher.lead}</p>
                  <div className="teacher-card__text">
                    {teacher.text.map((paragraph) => (
                      <p key={paragraph}>{paragraph}</p>
                    ))}
                  </div>
                  {teacher.activities && (
                    <div className="teacher-card__activities">
                      <h4>Чем занимаюсь</h4>
                      <ul>
                        {teacher.activities.map((activity) => (
                          <li key={activity}>{activity}</li>
                        ))}
                      </ul>
                    </div>
                  )}
                  <p className="teacher-card__quote">«{teacher.quote}»</p>
                </div>
              </article>
            </Reveal>
          ))}
        </div>
      </div>

      <div className="wave" aria-hidden="true">
        <svg viewBox="0 0 1440 64" preserveAspectRatio="none" focusable="false">
          <path
            fill="#fbf5ea"
            d="M0 46c160-34 314 6 472 4 178-2 300-38 470-30 172 8 302 38 498 12v32H0z"
          />
        </svg>
      </div>
    </section>
  );
}
