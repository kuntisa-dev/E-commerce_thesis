import Link from "next/link";
import * as Dialog from "@radix-ui/react-dialog";
import { LoaderCircle, X, PackageOpen, RotateCw } from "lucide-react";
import { Button } from "./button";
import { useRef, type ReactNode } from "react";
import { errorText } from "@/lib/api";

export function Brand({ home }: { home?: () => void }) {
  return (
    <Link
      className="brand"
      href={home ? "#browse" : "/"}
      onClick={
        home
          ? (e) => {
              e.preventDefault();
              home();
            }
          : undefined
      }
    >
      <svg
        aria-hidden="true"
        width="42"
        height="46"
        viewBox="0 0 46 50"
        fill="none"
      >
        <path
          d="M14 18V12a9 9 0 1 1 18 0v6"
          stroke="currentColor"
          strokeWidth="3.8"
        />
        <path
          d="M4 17a5 5 0 0 1 5-5h28a5 5 0 0 1 5 5l2 23c.3 4-2 7-7 7H9c-5 0-7.3-3-7-7z"
          fill="currentColor"
        />
        <path d="M10 22q7 0 12 4v13q-5-4-12-4z" fill="white" />
        <path d="M36 22q-7 0-12 4v13q5-4 12-4z" fill="#ffce53" />
      </svg>
      <span>
        Phsar <span>Norton</span>
      </span>
    </Link>
  );
}
export function Modal({
  title,
  children,
  close,
  wide = false,
}: {
  title: string;
  children: ReactNode;
  close: () => void;
  wide?: boolean;
}) {
  const opener = useRef(
    typeof document === "undefined" ? null : document.activeElement,
  );
  return (
    <Dialog.Root
      open
      onOpenChange={(open) => {
        if (!open) close();
      }}
    >
      <Dialog.Portal>
        <Dialog.Overlay className="scrim" />
        <Dialog.Content
          aria-describedby={undefined}
          className={"modal " + (wide ? "wide" : "")}
          onCloseAutoFocus={(event) => {
            const element = opener.current;
            if (element instanceof HTMLElement && element.isConnected) {
              event.preventDefault();
              element.focus();
            }
          }}
        >
          <header className="flex items-center justify-between gap-3 mb-5">
            <Dialog.Title className="text-2xl font-extrabold tracking-tight">
              {title}
            </Dialog.Title>
            <Dialog.Close asChild>
              <Button
                variant="ghost"
                size="icon"
                className="shrink-0"
                aria-label="Close"
              >
                <X size={21} />
              </Button>
            </Dialog.Close>
          </header>
          {children}
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
export function State({
  query,
  empty,
}: {
  query: { error: unknown; isPending: boolean; refetch: () => unknown };
  empty?: string;
}) {
  return (
    <div
      className="flex flex-col gap-3 items-center py-12 text-muted text-center"
      role="status"
    >
      {query.isPending ? (
        <>
          <LoaderCircle className="animate-spin" />
          Loading…
        </>
      ) : query.error ? (
        <>
          {errorText(query.error)}
          <Button variant="outline" onClick={() => query.refetch()}>
            <RotateCw size={16} />
            Try again
          </Button>
        </>
      ) : (
        <>
          <PackageOpen size={32} />
          {empty}
        </>
      )}
    </div>
  );
}
export function initials(name: string) {
  return name
    .split(" ")
    .map((n) => n[0])
    .slice(0, 2)
    .join("");
}
export function Avatar({ name }: { name: string }) {
  return (
    <span aria-hidden="true" className="avatar">
      {initials(name)}
    </span>
  );
}
