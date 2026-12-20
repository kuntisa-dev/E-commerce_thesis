import { useState } from "react";
import { MapPin } from "lucide-react";
import { toast } from "sonner";
import {
  type RequestItem,
  type User,
  http,
  stamp,
  useAction,
  usePagedResource,
} from "@/lib/api";
import { State, Modal } from "./ui/shared";
import { PickupForm, PickupSummary, type PickupChange } from "./pickup";
import { Photo } from "./browse";
import { Button } from "./ui/button";

export function LoadMore({
  query,
  items,
  beforeLoad,
}: {
  query: Pick<
    ReturnType<typeof usePagedResource>,
    | "hasNextPage"
    | "isFetchingNextPage"
    | "isFetchNextPageError"
    | "fetchNextPage"
  >;
  items: "requests" | "notifications" | "conversations" | "messages";
  beforeLoad?: () => void;
}) {
  if (!query.hasNextPage) return null;
  return (
    <Button
      variant="outline"
      className="mx-auto my-3 flex max-w-full"
      aria-live="polite"
      disabled={query.isFetchingNextPage}
      onClick={() => {
        beforeLoad?.();
        void query.fetchNextPage();
      }}
    >
      {query.isFetchingNextPage
        ? "Loading…"
        : query.isFetchNextPageError
          ? "Retry loading " + items
          : items === "messages"
            ? "Load older messages"
            : "Load more " + items}
    </Button>
  );
}

type ActivityProps = { user: User; openItem: (item: number) => void };
export function Requests({ user, openItem }: ActivityProps) {
  const [release, setRelease] = useState<RequestItem>();
  const [pickup, setPickup] = useState<number>();
  const query = usePagedResource<RequestItem>("/requests", 15000);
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
      <LoadMore query={query} items="requests" />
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
