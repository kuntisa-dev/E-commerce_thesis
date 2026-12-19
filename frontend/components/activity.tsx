import { useEffect, useRef, useState } from "react";
import {
  ArrowLeft,
  ArrowUpRight,
  MapPin,
  Flag,
  Ban,
  CircleCheck,
} from "lucide-react";
import { toast } from "sonner";
import {
  type Chat,
  type Message,
  type RequestItem,
  type User,
  http,
  stamp,
  useAction,
  useResource,
} from "@/lib/api";
import { State, Avatar, Modal } from "./ui/shared";
import { PickupForm, PickupSummary, type PickupChange } from "./pickup";
import { Report } from "./listing-detail";
import { Photo } from "./browse";
import { Button } from "./ui/button";
import { ChatForm } from "./chat-form";

type ActivityProps = { user: User; openItem: (item: number) => void };
export function Requests({ user, openItem }: ActivityProps) {
  const [release, setRelease] = useState<RequestItem>();
  const [pickup, setPickup] = useState<number>();
  const query = useResource<RequestItem[]>("/requests", true, 15000);
  const current = query.data?.find(
    (r) => r.id === pickup && (r.status === "pending" || r.can_propose),
  );
  const change = useAction(
    ({
      id,
      ...payload
    }: { id: number } & (
      PickupChange | { action: "decline" | "cancel" | "collect" }
    )) => http.patch("/requests/" + id, payload),
    () => {
      setRelease(undefined);
      setPickup(undefined);
      toast.success("Request updated");
    },
  );
  if (!query.data?.length)
    return (
      <State
        query={query}
        empty="Donation requests you send and receive will appear here."
      />
    );
  return (
    <div className="space-y-4">
      {query.data.map((request) => {
        const { id, listing, requester, status, proposal } = request;
        const donor = listing.owner.id === user.id;
        const pending = status === "pending";
        const approved = status === "approved";
        const paused = status === "paused";
        const open =
          listing.moderation_status === "visible" &&
          ["available", "reserved"].includes(listing.status);
        const action = (name: "decline" | "collect" | "cancel") => () =>
          change.mutate({ id, action: name });
        return (
          <article className="request" key={id}>
            <button
              disabled={!donor && listing.moderation_status === "removed"}
              aria-label={"View " + listing.title}
              className="request-photo"
              onClick={() => openItem(listing.id)}
            >
              <Photo title={listing.title} src={listing.photos[0]} />
            </button>
            <div className="flex-1 space-y-1 min-w-0">
              <span className="text-sm text-muted">
                {donor ? "From " + requester.name : "To " + listing.owner.name}{" "}
                · {stamp(request.created_at)}
              </span>
              <h2 className="font-bold text-xl tracking-tight wrap-anywhere">
                <button
                  disabled={!donor && listing.moderation_status === "removed"}
                  className="text-left enabled:hover:underline"
                  onClick={() => openItem(listing.id)}
                >
                  {listing.title}
                </button>
              </h2>
              <div className="flex gap-2 items-center text-sm text-muted wrap-anywhere">
                <MapPin size={16} />
                {paused ? "Previous pickup · " : ""}
                {request.location ?? listing.location} ·{" "}
                {listing.available_quantity} available
              </div>
            </div>
            <PickupSummary request={request} />
            <div className="request-actions flex flex-wrap gap-2 items-center">
              <span className="badge">
                {status[0].toUpperCase() + status.slice(1)}
              </span>
              {donor && open && pending && (
                <>
                  <Button
                    disabled={change.isPending || !listing.available_quantity}
                    onClick={() => setPickup(id)}
                  >
                    Approve
                  </Button>
                  <Button
                    variant="outline"
                    disabled={change.isPending}
                    onClick={action("decline")}
                  >
                    Decline
                  </Button>
                </>
              )}
              {donor && open && approved && (
                <Button disabled={change.isPending} onClick={action("collect")}>
                  Mark collected
                </Button>
              )}
              {paused && request.can_propose && (
                <Button
                  disabled={change.isPending}
                  onClick={() => setPickup(id)}
                >
                  Propose pickup
                </Button>
              )}
              {paused && request.can_accept && proposal && (
                <Button
                  disabled={change.isPending}
                  onClick={() =>
                    change.mutate({ id, action: "accept", proposal })
                  }
                >
                  Accept pickup
                </Button>
              )}
              {donor && (approved || paused) && (
                <Button
                  variant="outline"
                  disabled={change.isPending}
                  onClick={() => setRelease(request)}
                >
                  Release copy
                </Button>
              )}
              {!donor && (approved || pending || paused) && (
                <Button
                  variant="outline"
                  disabled={change.isPending}
                  onClick={action("cancel")}
                >
                  Cancel request
                </Button>
              )}
            </div>
          </article>
        );
      })}
      {current && (
        <PickupForm
          request={current}
          close={() => setPickup(undefined)}
          pending={change.isPending}
          submit={(payload) => change.mutate({ id: current.id, ...payload })}
        />
      )}
      {release && (
        <Modal title="Release this copy?" close={() => setRelease(undefined)}>
          <p>
            This cancels the reservation for {release.requester.name} and makes
            one copy of {release.listing.title} available again.
          </p>
          <div className="mt-5 flex flex-wrap gap-2">
            <Button
              variant="destructive"
              disabled={change.isPending}
              onClick={() =>
                change.mutate({ id: release.id, action: "cancel" })
              }
            >
              Confirm release
            </Button>
            <Button variant="ghost" onClick={() => setRelease(undefined)}>
              Keep reservation
            </Button>
          </div>
        </Modal>
      )}
    </div>
  );
}
type InboxProps = ActivityProps & {
  selected?: number;
  openChat: (id?: number) => void;
};
export function Messages(props: InboxProps) {
  const chats = useResource<Chat[]>("/conversations", true, 15000);
  if (!chats.data?.length)
    return (
      <State
        query={chats}
        empty="Message a seller or donor to start a conversation."
      />
    );
  return <Inbox {...props} chats={chats.data} />;
}
function Inbox({
  user,
  selected,
  openChat,
  openItem,
  chats,
}: InboxProps & { chats: Chat[] }) {
  // Realtime updates reorder the sidebar without changing the open thread.
  const [initialChat] = useState(chats[0].id);
  const active = chats.find((c) => c.id === (selected ?? initialChat));
  return (
    <div className={"inbox " + (selected ? "selected" : "")}>
      <aside aria-label="Conversations">
        {chats.map((c) => (
          <button
            key={c.id}
            onClick={() => openChat(c.id)}
            aria-pressed={active?.id === c.id}
          >
            <Avatar name={c.other.name} />
            <span className="min-w-0">
              <strong>{c.other.name}</strong>
              <span className="truncate block text-sm font-semibold">
                {c.title}
              </span>
              <span className="truncate block text-muted text-sm">
                {c.last_message}
              </span>
            </span>
          </button>
        ))}
      </aside>
      {active ? (
        <Thread
          key={active.id}
          user={user}
          chat={active}
          back={() => openChat()}
          openItem={openItem}
        />
      ) : (
        <div className="p-8">
          <p>This conversation is unavailable.</p>
          <Button className="mt-5" onClick={() => openChat()}>
            All messages
          </Button>
        </div>
      )}
    </div>
  );
}
function Thread({
  chat,
  user,
  openItem,
  back,
}: ActivityProps & { chat: Chat; back: () => void }) {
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
  const history = useResource<Message[]>(
    "/conversations/" + chat.id + "/messages",
    true,
    12000,
  );
  const scroll = useRef<HTMLDivElement>(null);
  useEffect(() => {
    if (scroll.current) scroll.current.scrollTop = scroll.current.scrollHeight;
  }, [history.data?.length]);
  return (
    <section className="thread">
      <div className="flex items-center gap-2">
        <Button
          size="icon"
          variant="ghost"
          className="sm:hidden"
          onClick={back}
          aria-label="Back to conversations"
        >
          <ArrowLeft size={18} />
        </Button>
        <Avatar name={chat.other.name} />
        <div className="min-w-0">
          <h2 className="font-bold">{chat.other.name}</h2>
          <button
            onClick={() => openItem(chat.listing_id)}
            className="flex items-center gap-1 text-sm text-forest hover:underline text-left w-full"
          >
            <span className="truncate">{chat.title}</span>
            <ArrowUpRight size={14} />
          </button>
        </div>
        <Button
          aria-label="Report member"
          title="Report member"
          className="ml-auto shrink-0"
          size="icon"
          variant="ghost"
          onClick={() => setReport(true)}
        >
          <Flag size={18} />
        </Button>
        {report && <Report person={chat.other} back={() => setReport(false)} />}
      </div>
      <div className="flex items-center justify-between gap-1 flex-wrap mt-1 mb-1 border-b border-line pb-2">
        <span className="badge">{chat.status}</span>
        <Button
          size="sm"
          variant="ghost"
          onClick={() => block.mutate()}
          disabled={block.isPending}
        >
          {chat.blocked_by_me ? <CircleCheck size={16} /> : <Ban size={16} />}
          {chat.blocked_by_me ? "Unblock member" : "Block member"}
        </Button>
      </div>
      <div
        className="history"
        ref={scroll}
        role="log"
        aria-label="Message history"
      >
        {history.data?.length ? (
          history.data.map((m) => (
            <div
              className={m.sender_id === user.id ? "outgoing" : ""}
              key={m.id}
            >
              <p>{m.body}</p>
              <time className="text-xs text-muted" dateTime={m.created_at}>
                {stamp(m.created_at)}
              </time>
            </div>
          ))
        ) : (
          <State query={history} empty="No messages yet." />
        )}
      </div>
      {chat.can_message ? (
        <ChatForm chat={chat.id} />
      ) : (
        <p
          role="status"
          className="text-sm text-muted pt-3 border-t border-line"
        >
          {chat.blocked_by_me
            ? "You blocked this member."
            : "Messaging is unavailable."}{" "}
          You can still read and report this conversation.
        </p>
      )}
    </section>
  );
}
