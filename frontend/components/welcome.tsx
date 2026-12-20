import Image from "next/image";
import {
  ArrowLeft,
  ArrowRight,
  ArrowUpRight,
  ChevronDown,
  GraduationCap,
  HandHeart,
  MapPin,
  MessagesSquare,
  Play,
  ShoppingBag,
  UserRound,
  Menu,
  X,
} from "lucide-react";
import { useState } from "react";
import Link from "next/link";
import { Brand, Modal } from "./ui/shared";
import { Button } from "./ui/button";
import campus from "@/public/norton/building.jpg";
import library from "@/public/norton/library.jpg";
import exhibition from "@/public/norton/exhibition.webp";
import "./welcome.css";

const photos = [
  {
    src: campus,
    alt: "Norton University’s Chroy Changvar building under a blue sky",
    caption: "Chroy Changvar campus",
  },
  {
    src: library,
    alt: "Students studying together at tables in Norton University’s library",
    caption: "University library",
  },
  {
    src: exhibition,
    alt: "Norton students presenting architectural models at the 2023 exhibition",
    caption: "Student exhibition · 2023",
  },
];
const filmId = "jGwdi4lNcvo";

function CampusHero() {
  const [current, setCurrent] = useState(0);
  const [watching, setWatching] = useState(false);
  const photo = photos[current];
  function changePhoto(direction: number) {
    setCurrent((index) => (index + direction + photos.length) % photos.length);
  }

  return (
    <section className="hero" aria-labelledby="welcome-heading">
      <div className="hero-photo">
        <Image
          key={photo.src.src}
          src={photo.src}
          alt={photo.alt}
          fill
          sizes="(max-width: 767px) 100vw, 68vw"
          placeholder="blur"
          preload={current === 0}
        />
      </div>
      <div className="shell hero-inner">
        <div className="hero-copy">
          <div className="campus-label">
            <GraduationCap size={22} aria-hidden="true" /> Norton University
          </div>
          <h1 id="welcome-heading">
            Your campus
            <br />
            <em>marketplace.</em>
          </h1>
          <p>
            Buy, sell, and share books, tech, and everyday essentials with
            Norton students, lecturers, and staff.
          </p>
          <div className="hero-actions">
            <Button asChild size="lg">
              <Link href="/login">
                Get started <ArrowRight size={20} aria-hidden="true" />
              </Link>
            </Button>
            <button className="watch-film" onClick={() => setWatching(true)}>
              <span>
                <Play size={16} fill="currentColor" aria-hidden="true" />
              </span>
              Watch campus film
            </button>
          </div>
        </div>
        <div
          className="gallery-controls"
          role="group"
          aria-label="Campus photos"
        >
          <div className="gallery-caption" role="status" aria-atomic="true">
            <MapPin size={17} aria-hidden="true" />
            {photo.caption}
            <span className="sr-only">
              Photo {current + 1} of {photos.length}
            </span>
          </div>
          <button aria-label="Previous photo" onClick={() => changePhoto(-1)}>
            <ArrowLeft size={19} aria-hidden="true" />
          </button>
          <button aria-label="Next photo" onClick={() => changePhoto(1)}>
            <ArrowRight size={19} aria-hidden="true" />
          </button>
        </div>
      </div>
      {watching && (
        <Modal title="Norton University" close={() => setWatching(false)} wide>
          <div className="campus-film">
            <iframe
              title="Happy Birthday Norton University! (2022)"
              src={`https://www.youtube-nocookie.com/embed/${filmId}?autoplay=1&playsinline=1&rel=0`}
              allow="autoplay; encrypted-media; picture-in-picture; fullscreen"
              referrerPolicy="strict-origin-when-cross-origin"
              allowFullScreen
            />
            <div className="film-credit">
              <span>University anniversary film · 2022</span>
              <a
                className="text-link"
                href={`https://www.youtube.com/watch?v=${filmId}`}
                target="_blank"
                rel="noopener noreferrer"
              >
                Open on YouTube <ArrowUpRight size={16} aria-hidden="true" />
              </a>
            </div>
          </div>
        </Modal>
      )}
    </section>
  );
}

const steps = [
  [
    UserRound,
    "Sign in",
    "Use your Norton University account to join the campus community.",
  ],
  [
    ShoppingBag,
    "Browse or post",
    "Find what you need, list an item for sale, or give it away for free.",
  ],
  [
    MessagesSquare,
    "Chat and meet",
    "Message each other, agree on the details, and meet on campus.",
  ],
] as const;
const questions = [
  [
    "Who can use Phsar Norton?",
    "Verified students, lecturers and staff at Norton University can buy, sell, donate and request items with one account. Only signed-in members can view listings and photos.",
  ],
  [
    "How do donations work?",
    "Request one copy of a free item. When the donor approves, you’ll see the pickup instructions in Requests. If your plans change, cancel your request so another member can collect it.",
  ],
  [
    "How do I pay for an item?",
    "Agree on a price in the listing chat. Meet on campus, inspect the item and pay the seller directly. Phsar Norton doesn’t collect payments or arrange delivery.",
  ],
  [
    "What if something looks wrong?",
    "Open the listing and select Report. Choose the listing or the member, explain what happened and send it to the moderators.",
  ],
];
export default function Welcome() {
  const [mobile, setMobile] = useState(false);
  return (
    <div className="welcome" id="home">
      <header className="top">
        <div className="shell top-in">
          <Brand />
          <nav
            aria-label="Main"
            className={mobile ? "landing-nav expanded" : "landing-nav"}
            onClick={() => setMobile(false)}
          >
            <a href="#how">How it works</a>
            <a href="#community">Community guidelines</a>
            <a href="#faq">FAQ</a>
          </nav>
          <div className="flex gap-2 items-center">
            <Button asChild className="signin">
              <Link href="/login">
                Sign in <ArrowUpRight size={18} />
              </Link>
            </Button>
            <Button
              size="icon"
              variant="ghost"
              aria-expanded={mobile}
              aria-label="Navigation"
              onClick={() => setMobile(!mobile)}
              className="md:hidden"
            >
              {mobile ? <X /> : <Menu />}
            </Button>
          </div>
        </div>
      </header>
      <main id="main">
        <CampusHero />
        <section className="how" id="how">
          <div className="shell">
            <h2>
              How it works
              <svg viewBox="0 0 38 36" aria-hidden="true">
                <path
                  d="M6 15 11 2M16 21l14-12M20 30l15-1"
                  stroke="currentColor"
                  strokeWidth="4"
                  strokeLinecap="round"
                />
              </svg>
            </h2>
            <ol>
              {steps.map(([Icon, title, copy], index) => (
                <li key={title}>
                  <span className="step-icon">
                    <Icon size={33} strokeWidth={1.9} />
                    <span>{index + 1}</span>
                  </span>
                  <h3>{title}</h3>
                  <p>{copy}</p>
                  {index !== 2 && (
                    <svg
                      className="trail"
                      viewBox="0 0 128 46"
                      fill="none"
                      aria-hidden="true"
                    >
                      <path d="M4 34Q51 -16 119 25" strokeDasharray="6 7" />
                      <path d="M104 29L121 26L114 11" />
                    </svg>
                  )}
                </li>
              ))}
            </ol>
          </div>
        </section>
        <section className="shell info-grid">
          <div id="community">
            <HandHeart
              size={40}
              strokeWidth={1.7}
              className="text-primary mb-5"
            />
            <h2>Community guidelines</h2>
            <p>
              Describe items honestly, agree on pickup times in chat, and meet
              in a busy campus spot. Let the other person know if your plans
              change.
            </p>
            <p>
              Keep your university password and payment details private. Report
              suspicious listings or accounts to the moderators.
            </p>
          </div>
          <div id="faq">
            <h2>Frequently asked questions</h2>
            {questions.map(([q, a]) => (
              <details key={q}>
                <summary>
                  {q}
                  <ChevronDown size={20} />
                </summary>
                <p>{a}</p>
              </details>
            ))}
          </div>
        </section>
      </main>
      <footer className="shell flex flex-wrap justify-between items-center gap-4 py-8 border-t border-line">
        <Brand />
        <a
          className="photo-credit"
          href="https://www.norton-u.com/about/library-facility"
          target="_blank"
          rel="noopener noreferrer"
        >
          Photography by Norton University{" "}
          <ArrowUpRight size={15} aria-hidden="true" />
        </a>
        <a href="#home" className="text-link">
          Back to top ↑
        </a>
      </footer>
    </div>
  );
}
