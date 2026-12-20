import { useState, useEffect } from "react";
import { useMutation } from "@tanstack/react-query";
import * as Dropdown from "@radix-ui/react-dropdown-menu";
import {
  Bell,
  Heart,
  HandHeart,
  LogOut,
  MessagesSquare,
  Plus,
  ShieldCheck,
  Store,
  Tags,
  ArrowUpRight,
  ChevronDown,
} from "lucide-react";
import { toast } from "sonner";
import {
  type Listing,
  type Member,
  type Notice,
  http,
  server,
  useAction,
  usePagedResource,
  errorText,
  stamp,
  posterDetails,
  posterProfile,
} from "@/lib/api";
import { useLiveUpdates } from "@/lib/live";
import { Brand, Avatar, Modal, State, initials } from "./ui/shared";
import { Button } from "./ui/button";
import { Browse } from "./browse";
import { ListingDetail } from "./listing-detail";
import { ListingForm } from "./listing-form";
import { Requests, LoadMore } from "./activity";
import { Messages } from "./messages";
import "./market.css";
import "./catalog.css";
import "./employees.css";

const pages = [
  ["browse", "Browse", Store],
  ["saved", "Saved", Heart],
  ["requests", "Requests", HandHeart],
  ["messages", "Messages", MessagesSquare],
  ["mine", "My listings", Tags],
] as const;
type Page = (typeof pages)[number][0];
function parseHash() {
  const [slug, id] = location.hash.slice(1).split("/");
  const page = pages.find(([key]) => key === slug)?.[0] || "browse";
  return { page, id: Number(id) || undefined };
}
export default function Market({
  user,
  logout,
  suggestions,
  refreshSession,
}: {
  user: Member;
  suggestions: boolean;
  refreshSession: () => Promise<number | undefined>;
  logout: () => Promise<void>;
}) {
  const [{ page, id }, setRoute] = useState(parseHash);
  const [editing, setEditing] = useState<Listing | "post" | "donate-books">();
  const { role, detail } = posterProfile(user);
  const employee =
    role === "Lecturer" || role === "Staff"
      ? { name: user.name, role, department: detail }
      : undefined;
  const [preview, setPreview] = useState<number>();
  const [alerts, setAlerts] = useState(false);
  const notices = usePagedResource<Notice>("/notifications", 25000);
  const unread = notices.data?.filter((n) => !n.read_at).length || 0;
  const unreadLabel =
    notices.hasNextPage && unread === notices.data?.length
      ? "at least " + unread
      : unread;
  const read = useAction(() => http.post("/notifications/read"), undefined, [
    "/notifications",
  ]);
  const signOut = useMutation({
    mutationFn: logout,
    onError: (e) => toast.error(errorText(e)),
  });
  useLiveUpdates(user.id, refreshSession);
  useEffect(() => {
    function route() {
      setRoute(parseHash());
      setPreview(undefined);
      setAlerts(false);
      setEditing(undefined);
      if (!location.hash.includes("/")) window.scrollTo(0, 0);
    }
    window.addEventListener("hashchange", route);
    return () => window.removeEventListener("hashchange", route);
  }, []);
  function go(next: Page, detail?: number) {
    setAlerts(false);
    setEditing(undefined);
    setPreview(undefined);
    location.hash = next + (detail ? "/" + detail : "");
    setRoute({ page: next, id: detail });
  }
  const select = (item: number) => go(page, item);
  const listingId = page === "messages" ? preview : id;
  const active = pages.find(([slug]) => slug === page)!;
  return (
    <div className="market" data-employee={employee?.role}>
      <header className="market-bar">
        <div className="shell market-top">
          <Brand home={() => go("browse")} />
          <nav className="market-nav" aria-label="Marketplace">
            {pages.map(([slug, name, Icon]) => (
              <button
                key={slug}
                onClick={() => go(slug)}
                aria-current={page === slug ? "page" : undefined}
              >
                <Icon size={19} />
                {name}
              </button>
            ))}
          </nav>
          <div className="flex items-center gap-1 sm:gap-3">
            <Button
              aria-label="Post item"
              onClick={() => setEditing("post")}
              className="post"
            >
              <Plus size={20} />
              <span>Post item</span>
            </Button>
            <Button
              size="icon"
              variant="ghost"
              className="relative"
              aria-label={"Notifications, " + unreadLabel + " unread"}
              onClick={() => setAlerts(true)}
            >
              <Bell size={21} />
              {unread > 0 && <span className="dot" />}
            </Button>
            <Dropdown.Root>
              <Dropdown.Trigger
                aria-label={
                  employee
                    ? `${initials(user.name)}, ${user.name}, ${role}, Account menu`
                    : `${initials(user.name)}, Account menu for ${user.name}`
                }
                className={
                  employee
                    ? "employee-account"
                    : "rounded-full size-11 grid place-items-center"
                }
              >
                <Avatar name={user.name} />
                {employee && (
                  <>
                    {" "}
                    <span className="employee-caption">
                      <strong className="truncate">{user.name}</strong> {role}
                    </span>
                    <ChevronDown size={16} aria-hidden="true" />
                  </>
                )}
              </Dropdown.Trigger>
              <Dropdown.Portal>
                <Dropdown.Content
                  className="account"
                  data-employee={employee?.role}
                  sideOffset={8}
                  align="end"
                >
                  <div className="px-3 pt-2 pb-4">
                    <strong>{user.name}</strong>
                    <div className="text-sm wrap-anywhere text-muted">
                      {posterDetails(user)}
                    </div>
                  </div>
                  {user.panel_access && (
                    <Dropdown.Item asChild>
                      <a
                        href={server + "/admin"}
                        target="_blank"
                        rel="noreferrer"
                      >
                        <ShieldCheck size={18} />
                        Management System <ArrowUpRight size={16} />
                      </a>
                    </Dropdown.Item>
                  )}
                  <Dropdown.Item
                    disabled={signOut.isPending}
                    onSelect={() => signOut.mutate()}
                  >
                    <LogOut size={18} />
                    Sign out
                  </Dropdown.Item>
                </Dropdown.Content>
              </Dropdown.Portal>
            </Dropdown.Root>
          </div>
        </div>
      </header>
      <main
        className={
          page === "messages" ? "marketplace messaging" : "marketplace"
        }
        id="main"
      >
        {page !== "browse" && page !== "messages" && (
          <h1 className="page-title mb-7">{active[1]}</h1>
        )}
        {page === "messages" ? (
          <Messages
            user={user}
            selected={id}
            openChat={(n) => go("messages", n)}
            openItem={setPreview}
            browse={() => go("browse")}
          />
        ) : page === "requests" ? (
          <Requests user={user} openItem={select} />
        ) : (
          <Browse
            key={page}
            scope={page}
            openItem={select}
            employee={employee}
            donateBooks={() => setEditing("donate-books")}
          />
        )}
      </main>
      {editing !== undefined ? (
        <ListingForm
          listing={typeof editing === "string" ? null : editing}
          donateBooks={editing === "donate-books"}
          suggestions={suggestions}
          close={() => setEditing(undefined)}
          published={() => go("mine")}
        />
      ) : (
        listingId && (
          <ListingDetail
            key={listingId}
            id={listingId}
            fromChat={page === "messages"}
            user={user}
            edit={setEditing}
            openChat={(n) => go("messages", n)}
            requests={() => go("requests")}
            close={() =>
              page === "messages" ? setPreview(undefined) : go(page)
            }
          />
        )
      )}
      {alerts && (
        <Modal title="Notifications" close={() => setAlerts(false)}>
          {unread > 0 && (
            <Button
              variant="secondary"
              className="mb-3"
              size="sm"
              disabled={read.isPending}
              onClick={() => read.mutate()}
            >
              Mark all as read
            </Button>
          )}
          {notices.data?.length ? (
            notices.data.map((note) => {
              const content = (
                <>
                  <span className={!note.read_at ? "font-bold" : ""}>
                    {note.body}
                  </span>
                  <span className="block text-muted text-sm mt-1">
                    {stamp(note.created_at)}
                  </span>
                </>
              );
              if (!note.conversation_id && !note.action)
                return (
                  <div key={note.id} className="notice">
                    {content}
                  </div>
                );
              return (
                <button
                  key={note.id}
                  className="notice"
                  onClick={() => {
                    if (note.conversation_id)
                      go("messages", note.conversation_id);
                    else if (note.action === "mine")
                      go("mine", note.listing_id ?? undefined);
                    else go("requests");
                  }}
                >
                  {content}
                </button>
              );
            })
          ) : (
            <State query={notices} empty="You’re all caught up." />
          )}
          <LoadMore query={notices} items="notifications" />
        </Modal>
      )}
    </div>
  );
}
