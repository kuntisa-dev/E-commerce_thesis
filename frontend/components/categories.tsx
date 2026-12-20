import { useState } from "react";
import { Check, Ellipsis } from "lucide-react";
import { Modal } from "./ui/shared";

// Positions in the shared 8-icon sprite. New categories use the parcel.
const artwork = [
  "",
  "Electronics",
  "Books",
  "Bags",
  "Furniture",
  "Sports",
  "Clothing",
];

export function Categories({
  names,
  selected,
  choose,
}: {
  names: string[];
  selected: string;
  choose: (category: string) => void;
}) {
  const [expanded, setExpanded] = useState(false);
  const overflow = names.length > 7;
  const shortcuts = overflow ? names.slice(0, 6) : names;
  function tile(name: string) {
    const active = selected === name;
    const index = artwork.indexOf(name);
    return (
      <button
        key={name}
        type="button"
        aria-pressed={active}
        aria-label={name || "All categories"}
        onClick={() => {
          choose(active ? "" : name);
          setExpanded(false);
        }}
      >
        <span
          aria-hidden="true"
          className="category-art"
          style={{
            backgroundPosition:
              (index === -1 ? 100 : (index * 100) / 7) + "% center",
          }}
        />
        <span>{name || "All"}</span>
        {active && (
          <Check size={16} className="category-check" aria-hidden="true" />
        )}
      </button>
    );
  }
  return (
    <>
      <div className="categories" role="group" aria-label="Browse by category">
        {tile("")}
        {shortcuts.map(tile)}
        {overflow && (
          <button
            type="button"
            aria-label="More categories"
            aria-haspopup="dialog"
            aria-expanded={expanded}
            data-selected={!!selected && !shortcuts.includes(selected)}
            onClick={() => setExpanded(true)}
          >
            <Ellipsis size={32} aria-hidden="true" />
            More
          </button>
        )}
      </div>
      {expanded && (
        <Modal title="All categories" close={() => setExpanded(false)}>
          <div className="categories">
            {tile("")}
            {names.map(tile)}
          </div>
        </Modal>
      )}
    </>
  );
}
