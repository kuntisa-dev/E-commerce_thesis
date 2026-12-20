import { useState } from "react";
import { ChevronDown, RotateCcw } from "lucide-react";
import type { Listing, Options } from "@/lib/api";

// Mirror StudyArea::suggest locally. Unpublished text stays in the form.
function suggestedAreas(
  title: string,
  description: string,
  category: string,
  options: Options,
) {
  const matches = new Set<string>();
  for (const text of [title, description]) {
    const words =
      " " + text.toLowerCase().replace(/[^\p{L}\p{M}\p{N}]+/gu, " ") + " ";
    for (const [area, keywords] of Object.entries(options.study_areas ?? {})) {
      if (
        keywords.some((word) =>
          words.includes(
            /\p{Script=Khmer}/u.test(word) ? word : " " + word + " ",
          ),
        )
      ) {
        matches.add(area);
      }
    }
  }
  return matches.size
    ? [...matches].slice(0, options.area_limit ?? 3)
    : [
        category === "Books" && options.profile_area
          ? options.profile_area
          : "General",
      ];
}

export function AreaSelection({
  title,
  description,
  category,
  options,
  listing,
}: {
  title: string;
  description: string;
  category: string;
  options: Options;
  listing: Listing | null;
}) {
  const [open, setOpen] = useState(false);
  const [manual, setManual] = useState<string[] | null>(
    listing?.study_area_manual ? listingAreas(listing) : null,
  );
  const limit = options.area_limit ?? 3;
  const selected =
    manual ?? suggestedAreas(title, description, category, options);
  function change(name: string, checked: boolean) {
    if (!checked) {
      const remaining = selected.filter((area) => area !== name);
      setManual(remaining.length ? remaining : ["General"]);
    } else if (name === "General") {
      setManual(["General"]);
    } else {
      setManual([...selected.filter((area) => area !== "General"), name]);
    }
  }
  return (
    <fieldset className="area-picker">
      <legend>Study areas</legend>
      {manual ? (
        manual.map((name) => (
          <input key={name} type="hidden" name="study_areas[]" value={name} />
        ))
      ) : (
        <input type="hidden" name="study_areas" value="" />
      )}
      <div className="area-preview">
        <div role="status" aria-atomic="true">
          <span>{manual ? "Your selection" : "Automatic"}</span>
          {selected.map((area) => (
            <strong className="card-area" key={area}>
              {area}
            </strong>
          ))}
        </div>
        <button
          type="button"
          onClick={() => setOpen(!open)}
          aria-expanded={open}
        >
          {open ? "Done" : "Edit areas"}{" "}
          <ChevronDown size={15} aria-hidden="true" />
        </button>
      </div>
      {open && (
        <>
          <p>Choose up to {limit} areas. General applies on its own.</p>
          <div className="area-choices">
            {Object.keys(options.study_areas ?? {}).map((name) => {
              const checked = selected.includes(name);
              return (
                <label key={name}>
                  <input
                    type="checkbox"
                    checked={checked}
                    disabled={
                      name === "General"
                        ? checked
                        : !checked && selected.length >= limit
                    }
                    onChange={(e) => change(name, e.target.checked)}
                  />
                  {name}
                </label>
              );
            })}
          </div>
        </>
      )}
      {manual && (
        <button
          type="button"
          onClick={() => {
            setManual(null);
            setOpen(false);
          }}
        >
          <RotateCcw aria-hidden="true" size={15} /> Use automatic
        </button>
      )}
    </fieldset>
  );
}

export function listingAreas(item: Listing) {
  return item.study_areas ?? (item.study_area ? [item.study_area] : []);
}
