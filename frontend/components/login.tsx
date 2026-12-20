import { useMutation, type UseQueryResult } from "@tanstack/react-query";
import {
  ArrowLeft,
  BriefcaseBusiness,
  ChevronRight,
  GraduationCap,
  School,
  ShieldCheck,
} from "lucide-react";
import Link from "next/link";
import { CampusArt } from "./campus-art";
import { errorText, type Session } from "@/lib/api";
import { Brand, State } from "./ui/shared";
import { Button } from "./ui/button";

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
    <>
      <header className="top">
        <div className="shell top-in">
          <Brand />
          <Link href="/" className="text-link">
            <ArrowLeft size={17} />
            Back
          </Link>
        </div>
      </header>
      <main className="shell login" id="main">
        <div className="login-copy">
          <h1 className="page-title">
            Sign in to <em>Phsar Norton</em>
          </h1>
          {session.isPending || session.isError ? (
            <State query={session} />
          ) : session.data.demo ? (
            <>
              <p>
                Choose a fictional account for the local demo. You won’t need a
                university password.
              </p>
              <div className="grid gap-3">
                {accounts.map(([role, label, name, Icon]) => (
                  <button
                    key={role}
                    className="role-option"
                    disabled={signIn.isPending}
                    onClick={() => signIn.mutate(role)}
                  >
                    <span className="avatar">
                      <Icon size={21} />
                    </span>
                    <span className="text-left">
                      {label}
                      <span className="block text-sm text-muted font-normal">
                        {name}
                      </span>
                    </span>
                    <ChevronRight className="ml-auto" size={20} />
                  </button>
                ))}
              </div>
              {signIn.isError && (
                <div role="alert" className="error mt-4">
                  {errorText(signIn.error)}
                </div>
              )}
              {signIn.isPending && (
                <div role="status" className="mt-4">
                  Signing in…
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
        </div>
        <div className="login-campus campus-sky">
          <div className="text-center">
            <p className="university-kh" lang="km">
              សាកលវិទ្យាល័យន័រតុន
            </p>
            <p className="campus-label">Norton University</p>
          </div>
          <CampusArt />
        </div>
      </main>
    </>
  );
}
