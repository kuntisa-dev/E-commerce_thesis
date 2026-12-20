import { useEffect, useRef, useState } from "react";
import {
  Check,
  Search,
  SlidersHorizontal,
  MapPin,
  Heart,
  ChevronDown,
  X,
  ImageOff,
  ArrowDownWideNarrow,
  LayoutGrid,
  List,
  ArrowRight,
  Images,
  Tag,
  Gift,
  Layers,
} from "lucide-react";
import Image from "next/image";
import { useSearchParams } from "next/navigation";
import {
  browseQueryString,
  readBrowseQuery,
  sortLabels,
} from "@/lib/browse-query";
import { MajorPicker } from "./major-picker";
import { listingAreas } from "./study-areas";
import { Categories, type DiscoveryMode } from "./categories";
import { PosterCard } from "./poster-card";
import {
  type Listing,
  type Member,
  type Options,
  price,
  useFavorite,
  useResource,
  usePagedResource,
} from "@/lib/api";
import { Modal, State } from "./ui/shared";
import { Button } from "./ui/button";

const listingTypes = [
  ["", "All items", Layers],
  ["sale", "For sale", Tag],
  ["donation", "Free", Gift],
] as const;

type View = "grid" | "list";
const viewOptions = [
  ["grid", LayoutGrid],
  ["list", List],
] as const;
const viewKey = "phsar-norton:listing-view";

function preferredView(): View {
  try {
    return localStorage.getItem(viewKey) === "list" ? "list" : "grid";
  } catch {
    return "grid";
  }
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
    <div className="grid place-items-center size-full bg-tint text-primary">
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
      data-just-saved={save.isSuccess && item.saved}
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
  study_area: "",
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
          className="filter-form space-y-4"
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
          {options.data.study_areas && (
            <Select
              name="study_area"
              label="Study area"
              empty="All study areas"
              options={Object.keys(options.data.study_areas)}
              initial={value.study_area}
            />
          )}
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
              Seller’s major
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
          <div className="dialog-actions">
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
  user,
  scope,
  openItem,
}: {
  user: Member;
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
  const [menu, setMenu] = useState<DiscoveryMode>(
    filters.category && !filters.study_area ? "types" : "areas",
  );
  const personalized = sort === "for_you";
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
  const [view, setView] = useState(preferredView);
  const results = useRef<HTMLDivElement>(null);
  const search = useRef<HTMLInputElement>(null);
  function chooseView(next: View) {
    setView(next);
    try {
      localStorage.setItem(viewKey, next);
    } catch {
      // The layout still changes if persistent storage is disabled.
    }
  }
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
  const filtered = !!(count || type || term);
  const heading = term
    ? "Search results"
    : filters.category ||
      filters.study_area ||
      (filtered
        ? "Results"
        : personalized
          ? "For You"
          : sort === "newest"
            ? "Latest listings"
            : "All listings");
  const reset = (order = sort) => {
    setFilters(clear, order);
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
          <>
            <Image
              src="/norton/building.jpg"
              width={790}
              height={539}
              alt=""
              unoptimized
              loading="eager"
              className="market-campus"
            />
            <div>
              <p className="campus-label">Norton University</p>
              <h1 className="page-title">Campus Marketplace</h1>
            </div>
          </>
        )}
        <form
          role="search"
          className="search-input"
          onSubmit={(e) => {
            e.preventDefault();
            if (!query.trim()) {
              search.current?.focus();
              return;
            }
            setTerm(query.trim());
            results.current?.focus({ preventScroll: true });
            results.current?.scrollIntoView({ block: "start" });
          }}
        >
          <input
            type="search"
            ref={search}
            maxLength={120}
            value={query}
            placeholder="Search listings"
            aria-label="Search listings"
            onChange={(e) => setQuery(e.target.value)}
          />
          {query && (
            <button
              type="button"
              className="clear-search"
              aria-label="Clear search"
              onClick={() => {
                setQuery("");
                setTerm("");
                search.current?.focus();
              }}
            >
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
          <button type="submit" aria-label="Search" className="run-search">
            <Search size={19} aria-hidden="true" />
            <span>Search</span>
          </button>
        </form>
      </div>
      {options.data ? (
        <Categories
          mode={personalized ? "for_you" : menu}
          marketplace={scope === "browse"}
          profileArea={options.data.profile_area}
          year={user.study_year}
          switchMode={(next) => {
            if (next === "for_you" || next === "all") {
              setMenu("all");
              reset(next === "for_you" ? "for_you" : "newest");
            } else {
              setMenu(next);
              if (personalized) setFilters(filters, "newest");
            }
          }}
          names={options.data.categories}
          areas={Object.keys(options.data.study_areas ?? {})}
          area={filters.study_area}
          chooseArea={(study_area) => setFilters({ ...filters, study_area })}
          selected={filters.category}
          choose={(category) => setFilters({ ...filters, category })}
        />
      ) : (
        <State query={options} />
      )}
      <div
        className="tools"
        ref={results}
        tabIndex={-1}
        role="region"
        aria-label="Listing controls"
      >
        <div className="results-summary" role="status" aria-atomic="true">
          <h2 title={heading}>{heading}</h2>
          {listings.data && (
            <span>
              {listings.data.length}
              {listings.hasNextPage ? "+" : ""}
              <span className="sr-only">
                {listings.data.length === 1 && !listings.hasNextPage
                  ? " listing"
                  : " listings"}
              </span>
            </span>
          )}
        </div>
        <div className="listing-types" role="group" aria-label="Listing type">
          {listingTypes.map(([value, label, Icon]) => (
            <Button
              key={value}
              variant="ghost"
              aria-pressed={type === value}
              onClick={() => setType(value)}
            >
              <Icon size={18} aria-hidden="true" />
              {value === "" && scope === "browse" && options.data?.study_areas
                ? "All offers"
                : label}
            </Button>
          ))}
        </div>
        <div className="browse-controls">
          <Button
            className="filters-toggle"
            aria-haspopup="dialog"
            aria-expanded={show}
            title="Filters"
            variant={count ? "secondary" : "outline"}
            onClick={() => setShow(true)}
          >
            <SlidersHorizontal size={18} aria-hidden="true" />
            <span className="sr-only min-[561px]:not-sr-only">Filters</span>
            {count > 0 && (
              <span className="filter-count">
                {count}
                <span className="sr-only"> active</span>
              </span>
            )}
          </Button>
          <label className="sort">
            <ArrowDownWideNarrow size={18} aria-hidden="true" />
            <select
              aria-label="Sort listings"
              value={sort}
              onChange={(e) => setFilters(filters, e.target.value)}
            >
              {Object.entries(sortLabels)
                .filter(([key]) => key !== "for_you" || scope === "browse")
                .map(([key, label]) => (
                  <option key={key} value={key}>
                    {label}
                  </option>
                ))}
            </select>
            <ChevronDown size={15} aria-hidden="true" />
          </label>
        </div>
        <div role="group" aria-label="Listing layout" className="view-switch">
          {viewOptions.map(([mode, Icon]) => (
            <button
              key={mode}
              type="button"
              aria-label={mode === "grid" ? "Grid view" : "List view"}
              title={mode === "grid" ? "Grid view" : "List view"}
              aria-pressed={view === mode}
              onClick={() => chooseView(mode)}
            >
              <Icon size={19} aria-hidden="true" />
            </button>
          ))}
        </div>
      </div>
      {count > 0 && (
        <div className="active-filters">
          {Object.entries(filters).map(
            ([key, v]) =>
              v && (
                <Button
                  key={key}
                  className="max-w-full rounded-lg py-1.5 text-left [overflow-wrap:anywhere]"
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
                  {key === "study_area" ? "Area · " : ""}
                  {key === "major" && options.data?.study_areas
                    ? "Seller · "
                    : ""}
                  {v} <X size={14} />
                </Button>
              ),
          )}
          <button
            type="button"
            onClick={() => reset()}
            className="reset-filters"
          >
            Clear all
          </button>
        </div>
      )}
      {listings.data?.length ? (
        <>
          <section className="listings" data-view={view} aria-label="Listings">
            {listings.data.map((item) => (
              <article key={item.id} className="listing-card">
                <PosterCard person={item.owner} />
                <div className="photo">
                  <Photo src={item.photos[0]} title={item.title} />
                  {item.photos.length > 1 && (
                    <span className="photo-count">
                      <Images size={14} aria-hidden="true" />
                      {item.photos.length}
                    </span>
                  )}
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
                </div>
                <div className="card-desc">
                  <div className="card-title">
                    <h3>
                      <button
                        className="full-hit"
                        onClick={() => openItem(item.id)}
                      >
                        {item.title}
                      </button>
                    </h3>
                    <strong className="price" data-type={item.type}>
                      {price(item)}
                    </strong>
                  </div>
                  <div className="card-meta">
                    <span>{item.category}</span>
                    <span>{item.condition}</span>
                    <div className="listing-areas">
                      {listingAreas(item)
                        .filter((area) => area !== "General")
                        .map((area) => (
                          <span
                            key={area}
                            className="card-area"
                            data-match={
                              personalized &&
                              area === options.data?.profile_area
                            }
                          >
                            {personalized &&
                              area === options.data?.profile_area && (
                                <Check
                                  size={13}
                                  aria-label="Matches your study area"
                                />
                              )}
                            {area}
                          </span>
                        ))}
                      {item.target_year && (
                        <span
                          className="card-area"
                          data-match={
                            personalized && item.target_year === user.study_year
                          }
                        >
                          {personalized &&
                            item.target_year === user.study_year && (
                              <Check size={13} aria-label="Matches your year" />
                            )}
                          Year {item.target_year}
                        </span>
                      )}
                    </div>
                  </div>
                  <div className="card-footer">
                    <div className="card-pickup">
                      <MapPin size={15} aria-hidden="true" />
                      <span>{item.location}</span>
                      {item.type === "donation" &&
                        item.status === "available" &&
                        item.moderation_status === "visible" && (
                          <span> · {item.available_quantity} left</span>
                        )}
                    </div>
                    <span className="card-view" aria-hidden="true">
                      View <ArrowRight size={16} />
                    </span>
                  </div>
                </div>
              </article>
            ))}
          </section>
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
              filtered
                ? "No items match these filters."
                : scope === "saved"
                  ? "Tap the heart on a listing to save it here."
                  : scope === "mine"
                    ? "Your sale and donation posts will appear here."
                    : "No listings are available yet."
            }
          />
          {!listings.isPending && filtered && (
            <Button onClick={() => reset()} variant="outline">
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
