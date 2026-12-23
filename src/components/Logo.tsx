import { site } from "@/data";

type LogoProps = {
  onNavigate?: () => void;
};

export default function Logo({ onNavigate }: LogoProps) {
  return (
    <a
      className="brand"
      href="#top"
      aria-label={`${site.name} — на главную`}
      onClick={onNavigate}
    >
      <span className="brand__mark">
        <img src="/img/logo.png" alt="" width={108} height={108} />
      </span>
      <span className="brand__text">
        <span className="brand__name">МАЯЧОК</span>
        <span className="brand__tag">{site.tagline}</span>
      </span>
    </a>
  );
}
