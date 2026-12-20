import { listingAreas } from "./study-areas";
import { useState, useLayoutEffect, useRef } from "react";
import {
  Flag,
  Maximize2,
  ZoomIn,
  ZoomOut,
  ChevronLeft,
  ChevronRight,
  HandHeart,
  MapPin,
  MessageCircle,
  Pencil,
  Clock,
  CheckCircle2,
} from "lucide-react";
import { toast } from "sonner";
import {
  type Listing,
  type Chat,
  type User,
  type RequestItem,
  http,
  price,
  useAction,
  useResource,
  stamp,
} from "@/lib/api";
import { Modal, State } from "./ui/shared";
import { PosterCard } from "./poster-card";
import { Button } from "./ui/button";
import { Photo, Save } from "./browse";
import { PickupSummary } from "./pickup";
import { ChatForm } from "./chat-form";

type Details = {
  fromChat?: boolean;
  id: number;
  user: User;
  edit: (item: Listing) => void;
  requests: () => void;
  openChat: (id: number) => void;
  close: () => void;
};
export function ListingDetail({
  fromChat,
  id,
  user,
  edit,
  requests,
  openChat,
  close,
}: Details) {
  const query = useResource<Listing>("/listings/" + id, true, 15000);
  const item = query.data;
  const [appealing, setAppealing] = useState(false);
  const [report, setReport] = useState(false);
  const [message, setMessage] = useState(false);
  const [confirm, setConfirm] = useState(false);
  const own = item?.owner.id === user.id;
  const donation = item?.type === "donation";
  const threads = useResource<Chat[]>(
    "/conversations?listing_id=" + id,
    !!item && !own && !fromChat,
    15000,
  );
  const contact = threads.data?.find(
    (c) => c.other.id === item?.owner.id && c.listing_id === id,
  );
  const incoming = useResource<RequestItem[]>(
    "/requests?listing_id=" + id + "&open=1",
    donation && !own,
    10000,
  );
  const active = incoming.data?.find(
    (r) =>
      r.listing.id === id &&
      r.requester.id === user.id &&
      ["pending", "approved", "paused"].includes(r.status),
  );
  const path = "/listings/" + id;
  const appeal = useAction(
    (reason: string) => http.post(path + "/appeal", { reason }),
    () => {
      setAppealing(false);
      toast.success("Review requested");
    },
  );
  const withdraw = useAction(
    () => http.delete(path),
    () => {
      close();
      toast.success("Listing withdrawn");
    },
  );
  const status = useAction(
    (status: string) => http.patch(path + "/status", { status }),
    () => toast.success("Availability updated"),
  );
  const request = useAction(
    () => http.post(path + "/requests"),
    () => toast.success("Request sent to the donor"),
  );
  const cancel = useAction(
    () => http.patch("/requests/" + active?.id, { action: "cancel" }),
    () => toast.success("Request cancelled"),
  );
  if (!item || query.isError)
    return (
      <Modal title="Listing details" close={close}>
        <State query={query} />
      </Modal>
    );
  if (report)
    return (
      <Report person={item.owner} item={item} back={() => setReport(false)} />
    );
  const removed = item.moderation_status === "removed";
  const open = !removed && ["available", "reserved"].includes(item.status);
  if (appealing && item.can_appeal)
    return (
      <Modal title="Request a review" close={() => setAppealing(false)}>
        <form
          className="space-y-4"
          onSubmit={(event) => {
            event.preventDefault();
            appeal.mutate(
              String(new FormData(event.currentTarget).get("reason")).trim(),
            );
          }}
        >
          <p className="wrap-anywhere">
            Explain why you think the removal of <strong>{item.title}</strong>{" "}
            was a mistake.
          </p>
          <label className="field">
            Reason
            <textarea required name="reason" rows={4} maxLength={2000} />
          </label>
          <Button disabled={appeal.isPending}>Submit appeal</Button>
        </form>
      </Modal>
    );
  return (
    <Modal wide title={item.title} close={close}>
      <div className="details-grid">
        <div>
          <div className="detail-poster">
            <PosterCard person={item.owner} />
            {!own && (
              <Button variant="ghost" size="sm" onClick={() => setReport(true)}>
                <Flag size={15} />
                Report
              </Button>
            )}
          </div>
          <ProductPhotos item={item} canSave={open} />
        </div>
        <div className="detail-info space-y-4">
          <div className="flex items-center gap-3 flex-wrap">
            <strong className="price text-3xl" data-type={item.type}>
              {price(item)}
            </strong>
            {removed && (
              <span className="badge bg-amber-100 text-amber-900">Removed</span>
            )}
            <span className="badge">
              {donation && open
                ? item.available_quantity + " available"
                : item.status}
            </span>
          </div>
          <div className="detail-meta">
            <span>{item.category}</span>
            {listingAreas(item).map((area) => (
              <span key={area}>{area}</span>
            ))}
            {item.target_year && <span>Year {item.target_year}</span>}
            <span>{item.condition}</span>
            <time dateTime={item.created_at}>{stamp(item.created_at)}</time>
          </div>
          {(!active || active.status === "pending") && (
            <div className="pickup">
              <h3>Campus pickup</h3>
              <p>
                <MapPin size={17} />
                {item.location}
              </p>
              {donation && (
                <p>
                  <Clock size={17} />
                  {item.collection_times}
                </p>
              )}
              {item.instructions && (
                <p>
                  <CheckCircle2 size={17} />
                  {item.instructions}
                </p>
              )}
            </div>
          )}
          {own ? (
            <div className="space-y-3">
              {removed && (
                <>
                  <p>This listing is hidden from the marketplace.</p>
                  {item.can_appeal && (
                    <Button onClick={() => setAppealing(true)}>
                      Request review
                    </Button>
                  )}
                </>
              )}
              {donation ? (
                <Button
                  variant={removed ? "outline" : "default"}
                  onClick={requests}
                >
                  View requests
                </Button>
              ) : (
                open && (
                  <label className="field">
                    Availability
                    <select
                      disabled={status.isPending}
                      value={item.status}
                      onChange={(e) => status.mutate(e.target.value)}
                    >
                      <option value="available">Available</option>
                      <option value="reserved">Reserved</option>
                      <option value="sold">Sold</option>
                    </select>
                  </label>
                )
              )}
              {open && (
                <Button
                  variant="outline"
                  className="w-full"
                  onClick={() => edit(item)}
                >
                  <Pencil size={17} />
                  Edit listing
                </Button>
              )}
              {open &&
                (confirm ? (
                  <div className="space-y-2">
                    <p className="text-sm">
                      Remove this post and cancel any active requests?
                    </p>
                    <Button
                      variant="destructive"
                      disabled={withdraw.isPending}
                      onClick={() => withdraw.mutate()}
                    >
                      Confirm withdrawal
                    </Button>
                    <Button variant="ghost" onClick={() => setConfirm(false)}>
                      Keep
                    </Button>
                  </div>
                ) : (
                  <Button
                    variant="ghost"
                    className="text-red-800 w-full"
                    onClick={() => setConfirm(true)}
                  >
                    Withdraw listing
                  </Button>
                ))}
            </div>
          ) : (
            open && (
              <>
                {donation &&
                  (active ? (
                    <>
                      <div className="flex flex-wrap gap-1 items-center">
                        <strong className="text-primary">
                          Request {active.status}
                        </strong>
                        <Button
                          variant="ghost"
                          size="sm"
                          disabled={cancel.isPending}
                          onClick={() => cancel.mutate()}
                        >
                          Cancel request
                        </Button>
                      </div>
                      <PickupSummary request={active} />
                      {active.status === "paused" && (
                        <Button variant="secondary" onClick={requests}>
                          View pickup options
                        </Button>
                      )}
                    </>
                  ) : incoming.isError ? (
                    <State query={incoming} />
                  ) : (
                    <Button
                      className="w-full"
                      disabled={
                        request.isPending ||
                        !item.available_quantity ||
                        !incoming.data
                      }
                      onClick={() => request.mutate()}
                    >
                      <HandHeart size={18} />
                      {item.available_quantity
                        ? "Request item"
                        : "All copies reserved"}
                    </Button>
                  ))}
                {fromChat ? (
                  <Button
                    className="w-full"
                    variant={donation ? "outline" : "default"}
                    onClick={close}
                  >
                    <MessageCircle size={18} /> Back to chat
                  </Button>
                ) : contact && !contact.can_message ? (
                  <Button
                    variant="outline"
                    className="w-full"
                    onClick={() => openChat(contact.id)}
                  >
                    View conversation
                  </Button>
                ) : item.blocked_by_me ? (
                  <p role="status">You blocked this member.</p>
                ) : !threads.data && threads.isError ? (
                  <State query={threads} />
                ) : message ? (
                  <ChatForm listing={id} openChat={openChat} />
                ) : (
                  <Button
                    variant={donation ? "outline" : "default"}
                    className="w-full"
                    disabled={!threads.data}
                    onClick={() => setMessage(true)}
                  >
                    <MessageCircle size={18} />
                    Message {donation ? "donor" : "seller"}
                  </Button>
                )}
              </>
            )
          )}
          <div className="detail-description">
            <h3>Description</h3>
            <p className="wrap-anywhere whitespace-pre-wrap">
              {item.description}
            </p>
          </div>
        </div>
      </div>
    </Modal>
  );
}

function ProductPhotos({ item, canSave }: { item: Listing; canSave: boolean }) {
  const [index, setIndex] = useState(0);
  const [enlarged, setEnlarged] = useState(false);
  const [zoom, setZoom] = useState(false);
  const frame = useRef<HTMLDivElement>(null);
  const count = item.photos.length;
  const current = index < count ? index : 0;
  const shown = item.photos[current];
  const move = (delta: number) => {
    setZoom(false);
    setIndex((current + count + delta) % count);
  };
  useLayoutEffect(() => {
    const box = frame.current;
    if (!box || !zoom) return;
    box.scrollLeft = (box.scrollWidth - box.clientWidth) / 2;
    box.scrollTop = (box.scrollHeight - box.clientHeight) / 2;
  }, [zoom]);
  return (
    <div
      className="product-photos"
      onKeyDown={(e) => {
        if (!enlarged || count < 2 || e.target === frame.current) return;
        if (e.key === "ArrowRight") move(1);
        if (e.key === "ArrowLeft") move(-1);
      }}
    >
      <div className="photo detail-photo">
        <Photo key={shown} src={shown} title={item.title} />
        {shown && (
          <button
            className="enlarge-photo"
            aria-label="Enlarge photo"
            onClick={() => setEnlarged(true)}
          >
            <Maximize2 size={19} aria-hidden="true" />
          </button>
        )}
        {canSave && <Save item={item} />}
      </div>
      {count > 1 && (
        <div className="flex flex-wrap gap-2 mt-3">
          {item.photos.map((src, i) => (
            <button
              className="thumb"
              key={src}
              aria-pressed={current === i}
              aria-label={"View photo " + (i + 1)}
              onClick={() => setIndex(i)}
            >
              <Photo title={"View photo " + (i + 1)} src={src} />
            </button>
          ))}
        </div>
      )}
      {enlarged && shown && (
        <Modal
          title="Product photos"
          wide
          close={() => {
            setEnlarged(false);
            setZoom(false);
          }}
        >
          <div
            className="enlarged-photo"
            ref={frame}
            data-zoom={zoom}
            tabIndex={zoom ? 0 : undefined}
            role="region"
            aria-label="Photo preview"
          >
            <div className="photo">
              <Photo key={shown} src={shown} title={item.title} />
            </div>
          </div>
          <div className="photo-controls">
            <Button variant="secondary" onClick={() => setZoom(!zoom)}>
              {zoom ? <ZoomOut size={18} /> : <ZoomIn size={18} />}
              {zoom ? "Fit photo" : "Zoom in"}
            </Button>
            {count > 1 && (
              <>
                <Button
                  size="icon"
                  variant="outline"
                  aria-label="Previous photo"
                  onClick={() => move(-1)}
                >
                  <ChevronLeft size={20} />
                </Button>
                <span role="status">
                  {current + 1} / {count}
                </span>
                <Button
                  size="icon"
                  variant="outline"
                  aria-label="Next photo"
                  onClick={() => move(1)}
                >
                  <ChevronRight size={20} />
                </Button>
              </>
            )}
          </div>
        </Modal>
      )}
    </div>
  );
}

export function Report({
  item,
  person,
  back,
}: {
  person: User;
  item?: Listing;
  back: () => void;
}) {
  const report = useAction(
    (form: FormData) => {
      const target_type = form.get("target");
      return http.post("/reports", {
        target_type,
        target_id: item && target_type === "listing" ? item.id : person.id,
        reason: form.get("reason"),
        details: form.get("details") || undefined,
      });
    },
    () => {
      toast.success("Report sent to the moderators");
      back();
    },
  );
  return (
    <Modal title="Report a concern" close={back}>
      <form
        className="space-y-5"
        onSubmit={(e) => {
          e.preventDefault();
          report.mutate(new FormData(e.currentTarget));
        }}
      >
        <label className="field">
          What are you reporting?
          <select name="target">
            {item && <option value="listing">Listing · {item.title}</option>}
            <option value="user">Account · {person.name}</option>
          </select>
        </label>
        <label className="field">
          Reason
          <textarea
            name="reason"
            required
            maxLength={2000}
            rows={2}
            placeholder="Describe what happened for the moderators."
          />
        </label>
        <label className="field">
          Additional details (optional)
          <textarea
            name="details"
            rows={3}
            maxLength={4000}
            placeholder="Add any context that could help the reviewer."
          />
        </label>
        <p className="text-sm text-muted">
          Moderators see what you submit here. Chat history stays private.
        </p>
        <Button disabled={report.isPending}>Submit report</Button>
      </form>
    </Modal>
  );
}
