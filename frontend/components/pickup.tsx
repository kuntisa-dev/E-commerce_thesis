import { useState } from "react";
import { CalendarClock, Clock, MapPin } from "lucide-react";
import {
  stamp,
  useResource,
  type RequestItem,
  type Options,
  type Pickup,
} from "@/lib/api";
import { Modal, State } from "./ui/shared";
import { Button } from "./ui/button";
import { Select } from "./browse";

export function PickupSummary({ request }: { request: RequestItem }) {
  const paused = request.status === "paused";
  if (!paused && request.status !== "approved") return null;
  const pickup = paused ? request.proposal : request;
  return (
    <div className="pickup mt-3">
      {paused && (
        <p className="font-bold text-amber-900">
          {request.pause_reason || "Pickup paused."} One copy remains reserved.
        </p>
      )}
      {paused && pickup && <strong>Proposed pickup</strong>}
      {pickup && (
        <>
          <p>
            <MapPin size={16} />
            {pickup.location}
          </p>
          <p>
            <Clock size={16} />
            {pickup.collection_times}
          </p>
          {pickup.deadline_at && (
            <p>
              <CalendarClock size={16} />
              <time dateTime={pickup.deadline_at}>
                Collect by {stamp(pickup.deadline_at)} · Cambodia time
              </time>
            </p>
          )}
          {!paused && request.listing.instructions && (
            <p>{request.listing.instructions}</p>
          )}
        </>
      )}
    </div>
  );
}

// Cambodia uses UTC+07 year-round. A datetime-local control otherwise
// interprets the wall clock in the browser's time zone.
function cambodiaInput(hoursAhead: number) {
  return new Date(Date.now() + (hoursAhead + 7) * 3600000)
    .toISOString()
    .slice(0, 16);
}
export type PickupChange =
  | { action: "accept"; proposal: Pickup }
  | { action: "approve"; deadline_at: string }
  | ({ action: "propose" } & Pickup);
export function PickupForm({
  request,
  pending,
  submit,
  close,
}: {
  request: RequestItem;
  pending: boolean;
  submit: (value: PickupChange) => void;
  close: () => void;
}) {
  const proposal = request.status === "paused";
  const options = useResource<Options>("/options", proposal);
  const [room, setRoom] = useState("");
  const [deadline] = useState(() => cambodiaInput(72));
  const [min] = useState(() => cambodiaInput(0));
  return (
    <Modal
      title={proposal ? "Propose a pickup" : "Approve request"}
      close={close}
    >
      <form
        className="space-y-4"
        onSubmit={(event) => {
          event.preventDefault();
          const data = new FormData(event.currentTarget);
          const deadline_at = new Date(
            data.get("deadline") + "+07:00",
          ).toISOString();
          submit(
            proposal
              ? {
                  action: "propose",
                  location: String(data.get("location")),
                  collection_times: String(data.get("collection_times")),
                  deadline_at,
                }
              : { action: "approve", deadline_at },
          );
        }}
      >
        <p className="wrap-anywhere">
          One copy of <strong>{request.listing.title}</strong> for{" "}
          {request.requester.name}
        </p>
        {proposal ? (
          options.data ? (
            <>
              <p className="text-sm text-muted">
                The deadline stays paused until {request.requester.name} accepts
                this plan.
              </p>
              <Select
                name="location"
                label="Pickup location"
                options={options.data.locations}
                value={options.data.locations.includes(room) ? room : ""}
                onChange={setRoom}
              />
              {room &&
                Object.hasOwn(
                  options.data.location_instructions ?? {},
                  room,
                ) && (
                  <p className="text-sm text-muted wrap-anywhere">
                    {options.data.location_instructions?.[room]}
                  </p>
                )}
              <label className="field">
                Collection times
                <input
                  name="collection_times"
                  required
                  maxLength={255}
                  defaultValue={
                    request.collection_times ??
                    request.listing.collection_times ??
                    ""
                  }
                />
              </label>
            </>
          ) : (
            <State query={options} />
          )
        ) : (
          <div className="pickup">
            <p>
              <MapPin size={16} />
              {request.listing.location}
            </p>
            <p>
              <Clock size={16} />
              {request.listing.collection_times}
            </p>
          </div>
        )}
        <label className="field">
          Pickup deadline · Cambodia time
          <input
            required
            type="datetime-local"
            name="deadline"
            defaultValue={deadline}
            min={min}
          />
        </label>
        <Button
          disabled={pending || (proposal && !options.data?.locations.length)}
        >
          {proposal ? "Send proposal" : "Confirm pickup"}
        </Button>
      </form>
    </Modal>
  );
}
