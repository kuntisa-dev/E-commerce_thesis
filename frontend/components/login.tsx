import { useMutation, type UseQueryResult } from "@tanstack/react-query";
import {
  ArrowLeft,
  ArrowRight,
  BriefcaseBusiness,
  GraduationCap,
  LoaderCircle,
  LockKeyhole,
  MapPin,
  School,
  ShieldCheck,
} from "lucide-react";
import Image from "next/image";
import Link from "next/link";
import campus from "@/public/norton/norton-campus.jpg";
import { errorText, type Session } from "@/lib/api";
import { Brand, State } from "./ui/shared";
import { Button } from "./ui/button";
import "./login.css";

const accounts = [
  ["student", "Student", "Dara Sok", GraduationCap],
  ["lecturer", "Lecturer", "Sopheak Lim", School],
  ["staff", "Staff", "Malis Chan", BriefcaseBusiness],
  ["admin", "Administrator", "Rina Kim", ShieldCheck],
] as const;

export default function Login({
  login,
  session,
}: {
  login: (role: string) => Promise<void>;
  session: UseQueryResult<Session>;
}) {
  const signIn = useMutation({ mutationFn: login });
  return (
    <div className="login">
      <Image
        className="login-background"
        src={campus}
        alt=""
        fill
        sizes="max(100vw, 150vh)"
        preload
      />
      <aside className="login-university" aria-label="Norton University campus">
        <p className="campus-label">Norton University</p>
        <p className="university-kh" lang="km">
          សាកលវិទ្យាល័យន័រតុន
        </p>
        <p className="login-location">
          <MapPin size={18} aria-hidden="true" />
          Chroy Changvar campus
        </p>
      </aside>
      <main className="login-card" id="main" aria-busy={session.isPending}>
        <header className="login-header">
          <Brand />
          <Link href="/" className="text-link">
            <ArrowLeft size={17} aria-hidden="true" />
            Back
          </Link>
        </header>
        {!session.isPending && (
          <h1 className="page-title">
            Welcome <em>back</em>
            <svg viewBox="0 0 38 36" aria-hidden="true">
              <path
                d="M6 15 11 2M16 21l14-12M20 30l15-1"
                stroke="currentColor"
                strokeWidth="4"
                strokeLinecap="round"
              />
            </svg>
          </h1>
        )}
        {session.isPending || session.isError ? (
          <State query={session} />
        ) : session.data.demo ? (
          <>
            <p>Choose a demo account to sign in.</p>
            <div className="login-accounts">
              {accounts.map(([role, label, name, Icon]) => {
                const signingIn = signIn.isPending && signIn.variables === role;
                return (
                  <button
                    key={role}
                    className="role-option"
                    data-role={role}
                    disabled={signIn.isPending}
                    aria-busy={signingIn}
                    onClick={() => signIn.mutate(role)}
                  >
                    <span className="role-icon">
                      <Icon size={23} aria-hidden="true" />
                    </span>
                    <span>
                      {label}
                      <span className="role-name">{name}</span>
                    </span>
                    {signingIn ? (
                      <LoaderCircle
                        className="animate-spin"
                        size={20}
                        aria-hidden="true"
                      />
                    ) : (
                      <ArrowRight size={20} aria-hidden="true" />
                    )}
                  </button>
                );
              })}
            </div>
            {signIn.isError ? (
              <div role="alert" className="error mt-4">
                {errorText(signIn.error)}
              </div>
            ) : (
              <div className="login-note" role="status">
                {signIn.isPending ? (
                  "Signing in…"
                ) : (
                  <>
                    <LockKeyhole size={15} aria-hidden="true" />
                    No university password needed.
                  </>
                )}
              </div>
            )}
          </>
        ) : (
          <>
            <p>University sign-in is unavailable. Please try again later.</p>
            <Button
              disabled={session.isFetching}
              onClick={() => session.refetch()}
            >
              Try again
            </Button>
          </>
        )}
      </main>
      <small className="login-credit">
        <a
          href="https://www.flickr.com/photos/fossasia/15789493167/"
          target="_blank"
          rel="noopener noreferrer"
        >
          Photo by FOSSASIA Team
        </a>
        {" · "}
        <a
          href="https://creativecommons.org/licenses/by/2.0/"
          target="_blank"
          rel="license noopener noreferrer"
        >
          CC BY 2.0
        </a>
      </small>
    </div>
  );
}
