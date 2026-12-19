import Image from "next/image";
import {
  ArrowRight,
  ArrowUpRight,
  BriefcaseBusiness,
  ChevronDown,
  ChevronRight,
  GraduationCap,
  HandHeart,
  MessagesSquare,
  School,
  ShieldCheck,
  ShoppingBag,
  UserRound,
  Menu,
  X,
} from "lucide-react";
import { useState } from "react";
import type { UseQueryResult } from "@tanstack/react-query";
import { useMutation } from "@tanstack/react-query";
import { type Session, errorText } from "@/lib/api";
import { Brand, Modal, State } from "./ui/shared";
import { Button } from "./ui/button";

const roles = [
  ["student", "Student", GraduationCap],
  ["lecturer", "Lecturer", School],
  ["staff", "Staff", BriefcaseBusiness],
  ["admin", "Administrator", ShieldCheck],
] as const;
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
export default function Welcome({
  login,
  session,
}: {
  login: (role: string) => Promise<void>;
  session: UseQueryResult<Session>;
}) {
  const [open, setOpen] = useState(false);
  const [mobile, setMobile] = useState(false);
  const signIn = useMutation({ mutationFn: login });
  const start = () => {
    signIn.reset();
    setOpen(true);
    setMobile(false);
  };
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
            <Button onClick={start} className="signin">
              Sign in <ArrowUpRight size={18} />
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
        <section className="shell hero">
          <div className="hero-copy">
            <div className="kicker">
              <GraduationCap size={21} strokeWidth={2} /> Norton University
            </div>
            <h1>
              Your campus
              <br />
              <em>
                marketplace.
                <svg
                  aria-hidden="true"
                  viewBox="0 0 340 20"
                  preserveAspectRatio="none"
                >
                  <path
                    fill="currentColor"
                    d="M1 15Q94 -4 239 4Q286 5 338 14L339 17Q218 8 155 11T5 19Z"
                  />
                  <path
                    d="M45 17Q92 9 237 11L265 14Q170 11 45 19Z"
                    fill="currentColor"
                  />
                </svg>
              </em>
            </h1>
            <p>
              Buy, sell, and give away everyday essentials with fellow students,
              lecturers, and staff at Norton University.
            </p>
            <div className="hero-actions">
              <Button onClick={start} size="lg">
                Get started <ArrowRight size={20} />
              </Button>
              <a className="text-link" href="#how">
                How it works <ChevronDown size={18} />
              </a>
            </div>
          </div>
          <Image
            className="campus"
            src="/campus.webp"
            alt="Two students exchanging textbooks on campus"
            width={1536}
            height={1024}
            sizes="(max-width: 760px) 95vw, (max-width:1320px) 54vw, 710px"
            priority
          />
        </section>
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
              className="text-forest mb-5"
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
        <a href="#home" className="text-link">
          Back to top ↑
        </a>
      </footer>
      {open && (
        <Modal title="Sign in to Phsar Norton" close={() => setOpen(false)}>
          {session.isPending || session.isError ? (
            <State query={session} />
          ) : session.data?.demo ? (
            <div className="space-y-3">
              <p className="text-muted mb-5">
                Choose a demo account to explore the local marketplace. No
                university password is needed.
              </p>
              {roles.map(([role, label, Icon]) => (
                <button
                  aria-label={label}
                  key={role}
                  className="role-option"
                  disabled={signIn.isPending}
                  onClick={() => signIn.mutate(role)}
                >
                  <span className="avatar">
                    <Icon size={20} />
                  </span>
                  {label}
                  <ChevronRight className="ml-auto" size={19} />
                </button>
              ))}
              {signIn.isError && (
                <p className="error" role="alert">
                  {errorText(signIn.error)}
                </p>
              )}
              {signIn.isPending && <p role="status">Signing in…</p>}
            </div>
          ) : (
            <p>
              University sign-in isn’t connected yet. Please check back later.
            </p>
          )}
        </Modal>
      )}
    </div>
  );
}
