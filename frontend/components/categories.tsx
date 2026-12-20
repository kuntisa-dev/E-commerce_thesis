import { useState } from "react";
import {
  Armchair,
  Backpack,
  BookOpen,
  Check,
  Ellipsis,
  LaptopMinimal,
  LayoutGrid,
  Package,
  Shirt,
  Volleyball,
} from "lucide-react";
import { Modal } from "./ui/shared";

// Positions in the shared 8-icon sprite. New categories use the parcel.
const artwork = [
  ["", LayoutGrid],
  ["Electronics", LaptopMinimal],
  ["Books", BookOpen],
  ["Bags", Backpack],
  ["Furniture", Armchair],
  ["Sports", Volleyball],
  ["Clothing", Shirt],
] as const;

export function Categories({
  names,
  selected,
  choose,
  useLineIcons,
}: {
  names: string[];
  selected: string;
  choose: (category: string) => void;
  useLineIcons: boolean;
}) {
  const [expanded, setExpanded] = useState(false);
  const overflow = names.length > 7;
  const shortcuts = overflow ? names.slice(0, 6) : names;
  function tile(name: string) {
    const active = selected === name;
    const index = artwork.findIndex(([category]) => category === name);
    const Icon = artwork[index]?.[1] ?? Package;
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
        {useLineIcons ? (
          <Icon
            className="category-icon"
            size={26}
            strokeWidth={1.65}
            aria-hidden="true"
          />
        ) : (
          <span
            aria-hidden="true"
            className="category-art"
            style={{
              backgroundPosition:
                (index === -1 ? 100 : (index * 100) / 7) + "% center",
            }}
          />
        )}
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
