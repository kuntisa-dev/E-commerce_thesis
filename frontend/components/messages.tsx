import {
  type ReactNode,
  useEffect,
  useLayoutEffect,
  useRef,
  useState,
} from "react";
import {
  ArrowDown,
  ArrowLeft,
  ArrowRight,
  ArrowUpRight,
  Ban,
  Flag,
  LockKeyhole,
  MessagesSquare,
  Package,
  Search,
  Tag,
  X,
} from "lucide-react";
import { toast } from "sonner";
import {
  type Chat,
  type Listing,
  type Message,
  type User,
  campusRole,
  http,
  price,
  useAction,
  usePagedResource,
  useResource,
} from "@/lib/api";
import { Avatar, State } from "./ui/shared";
import { Button } from "./ui/button";
import { LoadMore } from "./activity";
import { Report } from "./listing-detail";
import { Photo } from "./browse";
import { RoleBadge } from "./poster-card";
import { ChatForm } from "./chat-form";
import { ChatAttachment } from "./chat-attachment";
import { VoicePlayer, pauseVoice } from "./voice-player";
import "./messages.css";

type InboxProps = {
  user: User;
  selected?: number;
  openChat: (id?: number) => void;
  openItem: (id: number) => void;
  browse: () => void;
};

const zone = "Asia/Phnom_Penh";
const day = new Intl.DateTimeFormat("en-US", {
  timeZone: zone,
  month: "short",
  day: "numeric",
  year: "numeric",
});
const shortDate = new Intl.DateTimeFormat("en-US", {
  timeZone: zone,
  month: "short",
  day: "numeric",
});
const clock = new Intl.DateTimeFormat("en-US", {
  timeZone: zone,
  hour: "numeric",
  minute: "2-digit",
});
function dayLabel(date: string) {
  const now = Date.now();
  if (date === day.format(now)) return "Today";
  if (date === day.format(now - 86400000)) return "Yesterday";
  return date;
}

export function Messages(props: InboxProps) {
  const chats = usePagedResource<Chat>("/conversations", 15000);
  if (!chats.data?.length)
    return (
      <section className="inbox-empty">
        {chats.data && !chats.error && (
          <div className="chat-art" aria-hidden="true" />
        )}
        <h1>{chats.data ? "Your inbox is empty" : "Messages"}</h1>
        {!chats.data || chats.error ? (
          <State query={chats} />
        ) : (
          <>
            <p>
              Message a seller or donor from a listing to arrange a campus
              pickup.
            </p>
            <Button onClick={props.browse}>
              Browse listings <ArrowRight size={18} aria-hidden="true" />
            </Button>
          </>
        )}
      </section>
    );
  return (
    <Inbox
      {...props}
      chats={chats.data}
      more={<LoadMore query={chats} items="conversations" />}
    />
  );
}

function Presence({ online }: { online: Chat["other_online"] }) {
  if (online == null) return null;
  return (
    <span className="chat-presence" data-online={online}>
      {online ? "Online" : "Offline"}
    </span>
  );
}

type RowsProps = { activeId: number; openChat: InboxProps["openChat"] };
function ConversationRows({
  chats,
  activeId,
  openChat,
}: RowsProps & { chats: Chat[] }) {
  const today = day.format(Date.now());
  return chats.map((c) => {
    const updated = new Date(c.updated_at);
    return (
      <button
        key={c.id}
        className="chat-row"
        data-role={campusRole(c.other.role)}
        onClick={() => openChat(c.id)}
        aria-pressed={activeId === c.id}
      >
        <span className="chat-avatar">
          <Avatar name={c.other.name} />
          <Presence online={c.other_online} />
        </span>
        <span className="chat-preview">
          <span className="chat-row-name">
            <strong className="truncate">{c.other.name}</strong>
            <time
              dateTime={c.updated_at}
              title={day.format(updated) + " · " + clock.format(updated)}
            >
              {day.format(updated) === today
                ? clock.format(updated)
                : shortDate.format(updated)}
            </time>
          </span>
          <span className="chat-subject">
            <Tag size={13} aria-hidden="true" />
            <span className="truncate">{c.title}</span>
          </span>
          <span className="chat-snippet truncate">{c.last_message}</span>
        </span>
      </button>
    );
  });
}

function Matches({ term, ...props }: RowsProps & { term: string }) {
  const matches = usePagedResource<Chat>(
    "/conversations?" + new URLSearchParams({ q: term }),
    15000,
  );
  return matches.data?.length ? (
    <>
      <ConversationRows {...props} chats={matches.data} />
      <LoadMore query={matches} items="conversations" />
    </>
  ) : (
    <State query={matches} empty="No conversations match this name or item." />
  );
}

function Inbox({
  user,
  selected,
  openChat,
  openItem,
  chats,
  more,
}: InboxProps & { chats: Chat[]; more: ReactNode }) {
  // A reorder or inbox search must never replace the active thread.
  const [initialChat] = useState(chats[0].id);
  const id = selected ?? initialChat;
  const listed = chats.find((c) => c.id === id);
  const linked = useResource<Chat[]>(
    "/conversations?conversation_id=" + id,
    !listed,
    15000,
  );
  const [previous, setPrevious] = useState(listed);
  if (listed && previous !== listed) setPrevious(listed);
  const active =
    listed ??
    linked.data?.find((c) => c.id === id) ??
    (linked.isPending && previous?.id === id ? previous : undefined);
  const sidebar = active && !listed ? [active, ...chats] : chats;
  const [search, setSearch] = useState("");
  const [term, setTerm] = useState("");
  const field = useRef<HTMLInputElement>(null);
  const inbox = useRef<HTMLDivElement>(null);
  // Some phone keyboards shrink the visual viewport without changing 100dvh.
  useLayoutEffect(() => {
    const viewport = window.visualViewport;
    const panel = inbox.current;
    if (!viewport || !panel) return;
    const fit = () => {
      if (viewport.scale !== 1) return;
      panel.style.setProperty("--visible-height", viewport.height + "px");
      panel.style.setProperty("--visible-top", viewport.offsetTop + "px");
    };
    fit();
    viewport.addEventListener("resize", fit);
    viewport.addEventListener("scroll", fit);
    return () => {
      viewport.removeEventListener("resize", fit);
      viewport.removeEventListener("scroll", fit);
    };
  }, []);
  // These drafts live only while this member's inbox is mounted.
  const [drafts] = useState(() => new Map<number, string>());
  useEffect(() => {
    const handle = setTimeout(() => setTerm(search.trim()), 250);
    return () => clearTimeout(handle);
  }, [search]);
  const rows = { activeId: id, openChat };
  return (
    <div className={"inbox " + (selected ? "selected" : "")} ref={inbox}>
      <aside aria-label="Conversations">
        <div className="inbox-head">
          <h1>
            <MessagesSquare size={24} aria-hidden="true" />
            Messages
          </h1>
          <div className="conversation-search">
            <Search size={18} aria-hidden="true" />
            <input
              type="search"
              ref={field}
              placeholder="Search by name or item"
              aria-label="Search conversations"
              maxLength={120}
              value={search}
              onChange={(e) => setSearch(e.target.value)}
            />
            {search && (
              <button
                aria-label="Clear conversation search"
                onClick={() => {
                  setSearch("");
                  setTerm("");
                  field.current?.focus();
                }}
              >
                <X size={17} />
              </button>
            )}
          </div>
        </div>
        <div className="conversation-list" key={term}>
          {term ? (
            <Matches {...rows} term={term} />
          ) : (
            <>
              <ConversationRows {...rows} chats={sidebar} />
              {more}
            </>
          )}
        </div>
      </aside>
      {active ? (
        <Thread
          key={active.id}
          user={user}
          chat={active}
          drafts={drafts}
          selected={!!selected}
          back={() => openChat()}
          openItem={openItem}
        />
      ) : (
        <div className="p-8">
          {linked.isPending || linked.isError ? (
            <State query={linked} />
          ) : (
            <p>This conversation is unavailable.</p>
          )}
          <Button className="mt-5" onClick={() => openChat()}>
            All messages
          </Button>
        </div>
      )}
    </div>
  );
}

function ChatListing({
  chat,
  openItem,
}: {
  chat: Chat;
  openItem: InboxProps["openItem"];
}) {
  const visible = !["removed", "withdrawn"].includes(chat.status);
  const listing = useResource<Listing>("/listings/" + chat.listing_id, visible);
  const item = visible && !listing.isError ? listing.data : undefined;
  const src = item?.photos[0];
  return (
    <button
      className="chat-listing"
      disabled={!visible || listing.isError}
      onClick={() => openItem(chat.listing_id)}
    >
      <span className="listing-miniature">
        {src ? <Photo key={src} src={src} title="" /> : <Package size={22} />}
      </span>
      <span className="chat-listing-info">
        <strong className="truncate">{chat.title}</strong>
        <span>
          {item && <b>{price(item)}</b>}
          <span data-status={chat.status}>{chat.status}</span>
        </span>
      </span>
      {visible && !listing.isError && (
        <span className="listing-link">
          View listing <ArrowUpRight size={16} aria-hidden="true" />
        </span>
      )}
    </button>
  );
}

function Thread({
  chat,
  user,
  openItem,
  back,
  selected,
  drafts,
}: Pick<InboxProps, "user" | "openItem"> & {
  chat: Chat;
  back: () => void;
  selected: boolean;
  drafts: Map<number, string>;
}) {
  const [report, setReport] = useState(false);
  const block = useAction(
    () =>
      http.request({
        url: "/blocks/" + chat.other.id,
        method: chat.blocked_by_me ? "DELETE" : "PUT",
      }),
    () =>
      toast.success(chat.blocked_by_me ? "Member unblocked" : "Member blocked"),
  );
  const blockLabel = chat.blocked_by_me ? "Unblock member" : "Block member";
  return (
    <section
      className="thread"
      aria-label={"Conversation with " + chat.other.name}
    >
      <div className="thread-head" data-role={campusRole(chat.other.role)}>
        <Button
          size="icon"
          variant="ghost"
          className="thread-back"
          onClick={() => {
            pauseVoice();
            back();
          }}
          aria-label="Back to conversations"
        >
          <ArrowLeft size={20} />
        </Button>
        <Avatar name={chat.other.name} />
        <div className="chat-person">
          <div className="chat-identity">
            <h2 className="truncate">{chat.other.name}</h2>
            <Presence online={chat.other_online} />
          </div>
          <div className="truncate">
            <RoleBadge role={campusRole(chat.other.role)} />
            {chat.other.department && " · " + chat.other.department}
          </div>
        </div>
        <Button
          variant="ghost"
          size="icon"
          aria-label="Report member"
          title="Report member"
          onClick={() => setReport(true)}
        >
          <Flag size={18} />
        </Button>
        {!chat.blocked_by_me && (
          <Button
            variant="ghost"
            size="icon"
            aria-label={blockLabel}
            title={blockLabel}
            onClick={() => block.mutate()}
            disabled={block.isPending}
          >
            <Ban size={18} />
          </Button>
        )}
        {report && <Report person={chat.other} back={() => setReport(false)} />}
      </div>
      <ChatListing chat={chat} openItem={openItem} />
      <History chat={chat} user={user} selected={selected} />
      {chat.can_message ? (
        <ChatForm key={String(selected)} chat={chat.id} drafts={drafts} />
      ) : (
        <p role="status" className="thread-closed">
          <LockKeyhole size={18} aria-hidden="true" />
          <span>
            {chat.blocked_by_me
              ? "You blocked this member."
              : "Messaging is unavailable."}{" "}
            You can still read and report this conversation.
          </span>
          {chat.blocked_by_me && (
            <Button
              variant="outline"
              size="sm"
              aria-label={blockLabel}
              onClick={() => block.mutate()}
              disabled={block.isPending}
            >
              Unblock
            </Button>
          )}
        </p>
      )}
    </section>
  );
}

function History({
  chat,
  user,
  selected,
}: {
  chat: Chat;
  user: User;
  selected: boolean;
}) {
  const history = usePagedResource<Message>(
    "/conversations/" + chat.id + "/messages",
    12000,
    true,
  );
  const scroll = useRef<HTMLDivElement>(null);
  const previousHeight = useRef(0);
  const follow = useRef(true);
  const [away, setAway] = useState(false);
  const oldest = history.data?.[0]?.id;
  const newest = history.data?.at(-1);
  const mine = newest?.sender_id === user.id;
  function latest() {
    const log = scroll.current;
    if (log) log.scrollTop = log.scrollHeight;
  }
  useLayoutEffect(() => {
    follow.current = true;
    latest();
    const log = scroll.current!;
    const observer = new ResizeObserver(() => {
      if (follow.current) latest();
    });
    observer.observe(log);
    return () => observer.disconnect();
  }, [selected]);
  useLayoutEffect(() => {
    if (follow.current || mine) latest();
  }, [newest?.id, mine]);
  useLayoutEffect(() => {
    const log = scroll.current;
    if (log && previousHeight.current && !history.isFetchingNextPage) {
      log.scrollTop += log.scrollHeight - previousHeight.current;
      previousHeight.current = 0;
    }
  }, [oldest, history.isFetchingNextPage]);
  return (
    <div className="history-panel">
      <div
        className="history"
        ref={scroll}
        role="log"
        aria-label="Message history"
        tabIndex={0}
        onScroll={(event) => {
          const log = event.currentTarget;
          follow.current =
            log.scrollHeight - log.scrollTop - log.clientHeight < 42;
          setAway(!follow.current);
        }}
      >
        <LoadMore
          query={history}
          items="messages"
          beforeLoad={() => {
            previousHeight.current = scroll.current?.scrollHeight ?? 0;
          }}
        />
        {history.data?.length ? (
          history.data.map((m, i, rows) => {
            const date = new Date(m.created_at);
            const label = day.format(date);
            const divider =
              !i || day.format(new Date(rows[i - 1].created_at)) !== label;
            return (
              <div key={m.id}>
                {divider && (
                  <div className="message-date">
                    <span>{dayLabel(label)}</span>
                  </div>
                )}
                <div
                  role="group"
                  aria-label={m.sender_id === user.id ? "You" : chat.other.name}
                  className={
                    "message-row " +
                    (m.sender_id === user.id ? "outgoing" : "incoming")
                  }
                >
                  {m.attachment ? (
                    <ChatAttachment
                      chat={chat.id}
                      message={m.id}
                      file={m.attachment}
                    />
                  ) : m.voice_ms && m.voice_peaks ? (
                    <VoicePlayer
                      source={
                        "/conversations/" +
                        chat.id +
                        "/messages/" +
                        m.id +
                        "/voice"
                      }
                      milliseconds={m.voice_ms}
                      peaks={m.voice_peaks}
                    />
                  ) : (
                    <p>{m.body}</p>
                  )}
                  <time
                    dateTime={m.created_at}
                    title={label + " · " + clock.format(date)}
                  >
                    {clock.format(date)}
                  </time>
                </div>
              </div>
            );
          })
        ) : (
          <State query={history} empty="No messages yet." />
        )}
      </div>
      {away && (
        <button
          className="jump-latest"
          aria-label="Jump to latest message"
          title="Jump to latest message"
          onClick={latest}
        >
          <ArrowDown size={19} />
        </button>
      )}
    </div>
  );
}
