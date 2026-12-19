import { useEffect, useState, type ReactNode } from "react";
import {
  Search,
  SlidersHorizontal,
  MapPin,
  Heart,
  ChevronDown,
  X,
  ImageOff,
  ArrowDownUp,
  LayoutGrid,
  Monitor,
  BookOpen,
  Backpack,
  Shirt,
  Armchair,
  Bike,
  Tag,
} from "lucide-react";
import Image from "next/image";
import { useSearchParams } from "next/navigation";
import {
  browseQueryString,
  readBrowseQuery,
  sortLabels,
} from "@/lib/browse-query";
import { MajorPicker } from "./major-picker";
import { motion } from "motion/react";
import {
  type Listing,
  type Options,
  price,
  posterDetails,
  useFavorite,
  useResource,
  usePagedResource,
} from "@/lib/api";
import { Avatar, Modal, State } from "./ui/shared";
import { Button } from "./ui/button";

const categoryIcons = new Map<string, ReactNode>(
  Object.entries({
    Electronics: <Monitor size={14} aria-hidden="true" />,
    Books: <BookOpen size={14} aria-hidden="true" />,
    Bags: <Backpack size={14} aria-hidden="true" />,
    Clothing: <Shirt size={14} aria-hidden="true" />,
    Furniture: <Armchair size={14} aria-hidden="true" />,
    Sports: <Bike size={14} aria-hidden="true" />,
  }),
);

function CategoryLabel({ name }: { name: string }) {
  return (
    <span className="photo-category">
      {categoryIcons.get(name) ?? <Tag aria-hidden="true" size={14} />}
      <span>{name}</span>
    </span>
  );
}

export function Photo({ src, title }: { src?: string; title: string }) {
  const [failed, setFailed] = useState(false);
  // Keep the session cookie on the direct media request. Never let a public image optimizer cache member photos.
  return src && !failed ? (
    <Image
      alt={title}
      src={src}
      fill
      unoptimized
      className="object-cover"
      onError={() => setFailed(true)}
    />
  ) : (
    <div className="grid place-items-center size-full bg-mint text-forest">
      <ImageOff size={30} />
    </div>
  );
}
export function Save({ item }: { item: Listing }) {
  const save = useFavorite(item);
  return (
    <Button
      variant="ghost"
      size="icon"
      aria-pressed={item.saved}
      aria-label={(item.saved ? "Unsave " : "Save ") + item.title}
      onClick={() => save.mutate()}
      disabled={save.isPending}
      className="save"
    >
      <Heart
        strokeWidth={2}
        size={20}
        fill={item.saved ? "currentColor" : "none"}
      />
    </Button>
  );
}
export function Select({
  name,
  label,
  options,
  initial,
  empty,
  value,
  onChange,
}: {
  name: string;
  label: string;
  options: string[];
  initial?: string;
  empty?: string;
  value?: string;
  onChange?: (value: string) => void;
}) {
  return (
    <label className="field">
      {label}
      <select
        name={name}
        defaultValue={value === undefined ? initial || "" : undefined}
        value={value}
        onChange={
          onChange ? (event) => onChange(event.target.value) : undefined
        }
        required={!empty}
      >
        <option value="" disabled={!empty}>
          {empty || "Choose " + label.toLowerCase()}
        </option>
        {options.map((s) => (
          <option key={s}>{s}</option>
        ))}
      </select>
    </label>
  );
}
export const conditions = ["New", "Like new", "Good", "Fair"];
const clear = {
  category: "",
  location: "",
  condition: "",
  major: "",
  study_year: "",
  min_price: "",
  max_price: "",
};
type Filters = typeof clear;
function FilterDialog({
  value,
  apply,
  close,
}: {
  value: Filters;
  apply: (f: Filters) => void;
  close: () => void;
}) {
  const options = useResource<Options>("/options");
  const [invalid, setInvalid] = useState(false);
  const [major, setMajor] = useState(value.major);
  return (
    <Modal title="Filters" close={close}>
      {!options.data ? (
        <State query={options} />
      ) : (
        <form
          className="space-y-4"
          onSubmit={(e) => {
            e.preventDefault();
            const f = Object.fromEntries(
              new FormData(e.currentTarget),
            ) as Filters;
            if (f.max_price && Number(f.min_price) > Number(f.max_price)) {
              setInvalid(true);
              return;
            }
            apply(f);
          }}
        >
          <Select
            name="category"
            label="Category"
            empty="All categories"
            options={options.data.categories}
            initial={value.category}
          />
          <div className="grid grid-cols-[1fr_1.35fr] gap-3">
            <label className="field">
              Study year
              <select name="study_year" defaultValue={value.study_year}>
                <option value="">All years</option>
                {options.data.study_years?.map((year) => (
                  <option key={year} value={year}>
                    Year {year}
                  </option>
                ))}
              </select>
            </label>
            <div className="field">
              Major
              <input type="hidden" name="major" value={major} />
              <MajorPicker
                options={options.data}
                value={major}
                onChange={setMajor}
              />
            </div>
          </div>
          <Select
            name="location"
            label="Pickup location"
            empty="All locations"
            options={options.data.locations}
            initial={value.location}
          />
          <Select
            name="condition"
            label="Condition"
            empty="Any condition"
            options={conditions}
            initial={value.condition}
          />
          <div className="grid grid-cols-2 gap-3">
            <label className="field">
              Min price
              <input
                name="min_price"
                type="number"
                min="0"
                step=".01"
                placeholder="0"
                defaultValue={value.min_price}
              />
            </label>
            <label className="field">
              Max price
              <input
                name="max_price"
                type="number"
                min="0"
                step=".01"
                placeholder="Any"
                defaultValue={value.max_price}
              />
            </label>
          </div>
          <p className="text-sm text-muted">
            Prices use the amount listed in USD or KHR, without currency
            conversion.
          </p>
          {invalid && (
            <p className="error" role="alert">
              Maximum price must be at least the minimum price.
            </p>
          )}
          <div className="flex justify-between">
            <Button type="button" variant="ghost" onClick={() => apply(clear)}>
              Reset
            </Button>
            <Button>Apply filters</Button>
          </div>
        </form>
      )}
    </Modal>
  );
}
export function Browse({
  scope,
  openItem,
}: {
  scope: "browse" | "mine" | "saved";
  openItem: (id: number) => void;
}) {
  const options = useResource<Options>("/options", true, 30000);
  const [query, setQuery] = useState("");
  const [term, setTerm] = useState("");
  const [type, setType] = useState("");
  const searchParams = useSearchParams();
  const [local, setLocal] = useState({ ...clear, sort: "newest" });
  const { sort, ...filters } =
    scope === "browse" ? { ...local, ...readBrowseQuery(searchParams) } : local;
  function setFilters(next: Filters, order = sort) {
    const selected = { ...next, sort: order };
    setLocal(selected);
    if (scope === "browse") {
      window.history.replaceState(
        null,
        "",
        location.pathname + browseQueryString(selected) + location.hash,
      );
    }
  }
  const [show, setShow] = useState(false);
  const count = Object.values(filters).filter(Boolean).length;
  useEffect(() => {
    const handle = setTimeout(() => setTerm(query.trim()), 240);
    return () => clearTimeout(handle);
  }, [query]);
  const params = new URLSearchParams({ sort });
  for (const [name, value] of Object.entries({
    ...filters,
    type,
    q: term,
    scope: scope === "browse" ? "" : scope,
  }))
    if (value) params.set(name, value);
  const listings = usePagedResource<Listing>("/listings?" + params, 30000);
  const reset = () => {
    setFilters(clear);
    setType("");
    setQuery("");
    setTerm("");
  };
  return (
    <>
      <div
        className={
          "search-heading " + (scope === "browse" ? "browse-heading" : "")
        }
      >
        {scope === "browse" && (
          <h1 className="page-title">
            Campus <em>marketplace</em>
          </h1>
        )}
        <div className="search-input">
          <Search size={21} />
          <input
            type="search"
            maxLength={120}
            value={query}
            placeholder="Search listings"
            aria-label="Search listings"
            onChange={(e) => setQuery(e.target.value)}
          />
          {query && (
            <button aria-label="Clear search" onClick={() => setQuery("")}>
              <X size={19} />
            </button>
          )}
          {options.data && (
            <MajorPicker
              inline
              options={options.data}
              value={filters.major}
              onChange={(major) => setFilters({ ...filters, major })}
            />
          )}
        </div>
      </div>
      <div className="tools">
        <div className="pills">
          {[
            ["", "All items"],
            ["sale", "For sale"],
            ["donation", "Free"],
          ].map(([value, label]) => (
            <Button
              key={value}
              variant={type === value ? "default" : "ghost"}
              aria-pressed={type === value}
              onClick={() => setType(value)}
            >
              {label}
            </Button>
          ))}
        </div>
        <div className="browse-controls">
          <label className="sort category-picker">
            <LayoutGrid aria-hidden="true" size={16} />
            <select
              aria-label="Browse by category"
              value={filters.category}
              onChange={(event) =>
                setFilters({ ...filters, category: event.target.value })
              }
            >
              <option value="">All categories</option>
              {options.data?.categories.map((category) => (
                <option key={category}>{category}</option>
              ))}
            </select>
            <ChevronDown aria-hidden="true" size={15} />
          </label>
          <Button
            className="filters-toggle"
            aria-label={count ? "Filters (" + count + ")" : "Filters"}
            variant={count ? "secondary" : "outline"}
            onClick={() => setShow(true)}
          >
            <SlidersHorizontal size={17} />
            <span>Filters{count ? " (" + count + ")" : ""}</span>
          </Button>
          <label className="sort">
            <ArrowDownUp size={16} />
            <select
              aria-label="Sort listings"
              value={sort}
              onChange={(e) => setFilters(filters, e.target.value)}
            >
              {Object.entries(sortLabels).map(([key, label]) => (
                <option key={key} value={key}>
                  {label}
                </option>
              ))}
            </select>
            <ChevronDown size={15} />
          </label>
        </div>
      </div>
      {count > 0 && (
        <div className="flex flex-wrap gap-2 pb-5">
          {Object.entries(filters).map(
            ([key, v]) =>
              v && (
                <Button
                  key={key}
                  className="max-w-full py-1.5 [overflow-wrap:anywhere]"
                  variant="secondary"
                  size="sm"
                  onClick={() => setFilters({ ...filters, [key]: "" })}
                >
                  {key === "min_price"
                    ? "Min "
                    : key === "max_price"
                      ? "Max "
                      : ""}
                  {key === "study_year" ? "Year " : ""}
                  {v} <X size={14} />
                </Button>
              ),
          )}
        </div>
      )}
      {listings.data?.length ? (
        <>
          <motion.section
            className="listings"
            aria-label="Listings"
            initial={{ opacity: 0 }}
            animate={{ opacity: 1 }}
            transition={{ duration: 0.18 }}
          >
            {listings.data.map((item) => (
              <article key={item.id} className="listing-card">
                <div className="photo">
                  <Photo src={item.photos[0]} title={item.title} />
                  <CategoryLabel name={item.category} />
                </div>
                <div className="card-desc">
                  <div className="flex justify-between gap-2 items-center">
                    <strong className="price">{price(item)}</strong>
                    <span className="text-xs text-muted font-semibold">
                      {item.condition}
                    </span>
                  </div>
                  <h2>
                    <button
                      className="full-hit"
                      onClick={() => openItem(item.id)}
                    >
                      {item.title}
                    </button>
                  </h2>
                  <div className="card-pickup">
                    <MapPin size={15} />
                    {item.location}
                    {item.type === "donation" &&
                      item.status === "available" &&
                      item.moderation_status === "visible" && (
                        <span> · {item.available_quantity} left</span>
                      )}
                  </div>
                </div>
                <div className={"card-poster poster-" + item.owner.role}>
                  <Avatar name={item.owner.name} />
                  <div>
                    <strong>
                      <span className="sr-only">Posted by </span>
                      {item.owner.name}
                    </strong>
                    <span>{posterDetails(item.owner)}</span>
                  </div>
                </div>
                {(item.status !== "available" ||
                  item.moderation_status === "removed") && (
                  <span className="badge status">
                    {item.moderation_status === "removed"
                      ? "Removed"
                      : item.status}
                  </span>
                )}
                {item.moderation_status === "visible" &&
                  ["available", "reserved"].includes(item.status) && (
                    <Save item={item} />
                  )}
              </article>
            ))}
          </motion.section>
          {listings.hasNextPage && (
            <div className="mt-8 text-center">
              <Button
                variant="outline"
                disabled={listings.isFetchingNextPage}
                onClick={() => listings.fetchNextPage()}
              >
                {listings.isFetchingNextPage
                  ? "Loading…"
                  : listings.isFetchNextPageError
                    ? "Retry loading listings"
                    : "Load more listings"}
                <ChevronDown size={16} aria-hidden="true" />
              </Button>
            </div>
          )}
        </>
      ) : (
        <div className="text-center">
          <State
            query={listings}
            empty={
              count || type || term
                ? "No items match these filters."
                : scope === "saved"
                  ? "Tap the heart on a listing to save it here."
                  : scope === "mine"
                    ? "Your sale and donation posts will appear here."
                    : "No listings are available yet."
            }
          />
          {!listings.isPending && !!(count || type || term) && (
            <Button onClick={reset} variant="outline">
              Clear search and filters
            </Button>
          )}
        </div>
      )}
      {show && (
        <FilterDialog
          close={() => setShow(false)}
          value={filters}
          apply={(next) => {
            setFilters(next);
            setShow(false);
          }}
        />
      )}
    </>
  );
}
