import About from "@/components/About";
import Contacts from "@/components/Contacts";
import Hero from "@/components/Hero";
import Reviews from "@/components/Reviews";
import Services from "@/components/Services";
import Teachers from "@/components/Teachers";

export default function HomePage() {
  return (
    <main id="main" tabIndex={-1}>
      <Hero />
      <About />
      <Teachers />
      <Services />
      <Reviews />
      <Contacts />
    </main>
  );
}
