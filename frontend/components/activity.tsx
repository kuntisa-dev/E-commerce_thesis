import { useEffect, useRef, useState } from "react";
import { ArrowLeft, ArrowUpRight, MapPin, Flag } from "lucide-react";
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
import { Report } from "./listing-detail";
import { Photo } from "./browse";
import { Button } from "./ui/button";
import { ChatForm } from "./chat-form";

type ActivityProps = { user: User; openItem: (item: number) => void };
export function Requests({ user, openItem }: ActivityProps) {
  const [release, setRelease] = useState<RequestItem>();
  const query = useResource<RequestItem[]>("/requests", true, 15000);
  const change = useAction(
    ({ id, action }: { id: number; action: string }) =>
      http.patch("/requests/" + id, { action }),
    () => {
      setRelease(undefined);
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
        const { id, listing, requester, status } = request;
        const donor = listing.owner.id === user.id;
        const pending = status === "pending";
        const approved = status === "approved";
        const open = ["available", "reserved"].includes(listing.status);
        const action = (name: string) => () =>
          change.mutate({ id, action: name });
        return (
          <article className="request" key={id}>
            <button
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
                  className="text-left hover:underline"
                  onClick={() => openItem(listing.id)}
                >
                  {listing.title}
                </button>
              </h2>
              <div className="flex gap-2 items-center text-sm text-muted">
                <MapPin size={16} />
                {listing.location} · {listing.available_quantity} available
              </div>
              {!donor && approved && (
                <p className="mt-3 wrap-anywhere">
                  {listing.collection_times} · {listing.instructions}
                </p>
              )}
            </div>
            <div className="flex flex-wrap gap-2 items-center">
              <span className="badge">
                {status[0].toUpperCase() + status.slice(1)}
              </span>
              {open &&
                (donor ? (
                  pending ? (
                    <>
                      <Button
                        disabled={
                          change.isPending || !listing.available_quantity
                        }
                        onClick={action("approve")}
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
                  ) : (
                    approved && (
                      <>
                        <Button
                          disabled={change.isPending}
                          onClick={action("collect")}
                        >
                          Mark collected
                        </Button>
                        <Button
                          variant="outline"
                          disabled={change.isPending}
                          onClick={() => setRelease(request)}
                        >
                          Release copy
                        </Button>
                      </>
                    )
                  )
                ) : (
                  (approved || pending) && (
                    <Button
                      variant="outline"
                      disabled={change.isPending}
                      onClick={action("cancel")}
                    >
                      Cancel request
                    </Button>
                  )
                ))}
            </div>
          </article>
        );
      })}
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
      <div className="flex items-center gap-2 border-b border-line pb-4">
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
            className="flex items-center gap-1 text-sm text-forest hover:underline text-left wrap-anywhere"
          >
            {chat.title}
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
      <ChatForm chat={chat.id} />
    </section>
  );
}
