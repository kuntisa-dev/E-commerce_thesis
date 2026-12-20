import { useEffect, useState } from "react";
import { HandHeart, ImagePlus, Tag } from "lucide-react";
import axios from "axios";
import { toast } from "sonner";
import {
  type Listing,
  type Options,
  http,
  useResource,
  useAction,
  errorText,
} from "@/lib/api";
import { CategorySuggestion } from "./category-suggestion";
import { Button } from "./ui/button";
import { Modal, State } from "./ui/shared";
import { conditions, Photo, Select } from "./browse";

import { AreaSelection } from "./study-areas";

export function ListingForm({
  listing,
  suggestions,
  close,
  published,
}: {
  listing: Listing | null;
  suggestions: boolean;
  close: () => void;
  published: () => void;
}) {
  const [title, setTitle] = useState(listing?.title ?? "");
  const [description, setDescription] = useState(listing?.description ?? "");
  const [room, setRoom] = useState(listing?.location ?? "");
  const [category, setCategory] = useState(listing?.category ?? "");
  const [type, setType] = useState(listing?.type || "sale");
  const [files, setFiles] = useState<File[]>([]);
  const [previews, setPreviews] = useState<string[]>([]);
  const [fileError, setFileError] = useState("");
  const options = useResource<Options>("/options");
  useEffect(() => {
    const urls = files.map((file) => URL.createObjectURL(file));
    // Object URLs belong to this selection and are released on unmount.
    const handle = requestAnimationFrame(() => setPreviews(urls));
    return () => {
      cancelAnimationFrame(handle);
      urls.forEach((url) => URL.revokeObjectURL(url));
    };
  }, [files]);
  const save = useAction(
    async (body: FormData) => {
      if (listing) body.set("_method", "PATCH");
      if (!files.length) body.delete("photos[]");
      return http.post("/listings" + (listing ? "/" + listing.id : ""), body);
    },
    () => {
      toast.success(listing ? "Changes saved" : "Listing published");
      if (listing) close();
      else published();
    },
  );
  const errors = axios.isAxiosError(save.error)
    ? save.error.response?.data?.errors
    : null;
  const photos = previews.length ? previews : listing?.photos || [];
  return (
    <Modal wide close={close} title={listing ? "Edit listing" : "Post an item"}>
      {!options.data ? (
        <State query={options} />
      ) : (
        <form
          className="post-form"
          onSubmit={(e) => {
            e.preventDefault();
            if (!fileError) save.mutate(new FormData(e.currentTarget));
          }}
        >
          <input name="type" type="hidden" value={type} />
          {!listing && (
            <div className="post-type">
              <Button
                type="button"
                aria-pressed={type === "sale"}
                variant={type === "sale" ? "default" : "outline"}
                onClick={() => setType("sale")}
              >
                <Tag size={17} />
                Sell
              </Button>
              <Button
                type="button"
                aria-pressed={type === "donation"}
                variant={type === "donation" ? "default" : "outline"}
                onClick={() => setType("donation")}
              >
                <HandHeart size={18} />
                Donate
              </Button>
            </div>
          )}
          <div className="flex flex-wrap items-center gap-3">
            {photos.map((src) => (
              <div key={src} className="thumb">
                <Photo title="Listing preview" src={src} />
              </div>
            ))}
            <label className="file-input">
              <ImagePlus size={22} />
              {photos.length ? "Replace photos" : "Add photos"}
              <input
                name="photos[]"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                multiple
                onChange={(e) => {
                  const selected = Array.from(e.target.files || []);
                  const invalid =
                    selected.length > 5 ||
                    selected.some(
                      (f) =>
                        f.size > 5 * 1024 * 1024 ||
                        !["image/jpeg", "image/png", "image/webp"].includes(
                          f.type,
                        ),
                    );
                  setFileError(
                    invalid
                      ? "Choose up to five JPG, PNG, or WebP images, each 5 MB or smaller."
                      : "",
                  );
                  if (invalid) e.target.value = "";
                  setFiles(invalid ? [] : selected);
                }}
              />
            </label>
            {(files.length > 0 || fileError) && (
              <Button
                type="button"
                size="sm"
                variant="ghost"
                onClick={(e) => {
                  const input =
                    e.currentTarget.form?.querySelector<HTMLInputElement>(
                      "input[type=file]",
                    );
                  if (input) input.value = "";
                  setFileError("");
                  setFiles([]);
                }}
              >
                Clear selection
              </Button>
            )}
            <span className="text-sm text-muted">
              Up to 5 photos · 5 MB each
            </span>
          </div>
          {fileError && (
            <p className="error" role="alert">
              {fileError}
            </p>
          )}
          <label className="field">
            Title
            <input
              name="title"
              value={title}
              onChange={(event) => setTitle(event.target.value)}
              maxLength={120}
              required
              placeholder="What are you listing?"
            />
          </label>
          {suggestions && (
            <CategorySuggestion
              title={title}
              listingId={listing?.id}
              options={options.data}
              choose={setCategory}
            />
          )}
          <div className="grid sm:grid-cols-2 gap-4">
            <Select
              name="category"
              label="Category"
              options={options.data.categories}
              value={options.data.categories.includes(category) ? category : ""}
              onChange={setCategory}
            />
            <Select
              name="condition"
              label="Condition"
              options={conditions}
              initial={listing?.condition}
            />
          </div>
          <label className="field">
            Description
            <textarea
              name="description"
              placeholder="Describe the item, including any wear or defects."
              rows={3}
              required
              maxLength={4000}
              value={description}
              onChange={(e) => setDescription(e.target.value)}
            />
          </label>
          {options.data.study_areas && (
            <>
              <AreaSelection
                title={title}
                description={description}
                category={category}
                options={options.data}
                listing={listing}
              />
              <label className="field">
                Course year (optional)
                <select
                  name="target_year"
                  defaultValue={listing?.target_year ?? ""}
                >
                  <option value="">Any year</option>
                  {[1, 2, 3, 4, 5, 6, 7, 8].map((year) => (
                    <option value={year} key={year}>
                      Year {year}
                    </option>
                  ))}
                </select>
              </label>
            </>
          )}
          <div className="grid sm:grid-cols-2 gap-4">
            {type === "sale" ? (
              <div className="grid grid-cols-[1fr_100px] gap-2">
                <label className="field">
                  Price
                  <input
                    type="number"
                    name="price"
                    min="0.01"
                    step="0.01"
                    placeholder="0.00"
                    required
                    defaultValue={listing?.price ?? ""}
                  />
                </label>
                <Select
                  name="currency"
                  label="Currency"
                  options={["USD", "KHR"]}
                  initial={listing?.currency || "USD"}
                />
              </div>
            ) : (
              <label className="field">
                Total quantity
                <input
                  name="quantity"
                  type="number"
                  step="1"
                  min="1"
                  max="100000"
                  defaultValue={listing?.quantity ?? 1}
                  required
                />
              </label>
            )}
            <Select
              name="location"
              label="Pickup location"
              options={options.data.locations}
              value={options.data.locations.includes(room) ? room : ""}
              onChange={setRoom}
            />
          </div>
          {listing &&
            room === listing.location &&
            !options.data.locations.includes(room) && (
              <p className="text-sm text-muted" role="status">
                {room} is unavailable. Choose another pickup location before
                saving.
              </p>
            )}
          {room &&
            Object.hasOwn(options.data.location_instructions ?? {}, room) && (
              <p className="text-sm text-muted wrap-anywhere">
                {options.data.location_instructions?.[room]}
              </p>
            )}
          {type === "donation" && (
            <>
              <label className="field">
                Collection times
                <input
                  name="collection_times"
                  maxLength={255}
                  placeholder="Weekdays, 11 am to 1 pm"
                  required
                  defaultValue={listing?.collection_times ?? ""}
                />
              </label>
              <label className="field">
                Pickup instructions
                <textarea
                  name="instructions"
                  maxLength={2000}
                  placeholder="Only approved members will see these details."
                  required
                  defaultValue={listing?.instructions ?? ""}
                />
              </label>
            </>
          )}
          {save.isError && (
            <div role="alert" className="error">
              {errors
                ? Object.values<string[]>(errors).flat().join(" ")
                : errorText(save.error)}
            </div>
          )}
          <div className="dialog-actions">
            <Button type="button" variant="ghost" onClick={close}>
              Cancel
            </Button>
            <Button disabled={save.isPending || !!fileError}>
              {save.isPending
                ? "Saving…"
                : listing
                  ? "Save changes"
                  : "Publish listing"}
            </Button>
          </div>
        </form>
      )}
    </Modal>
  );
}
