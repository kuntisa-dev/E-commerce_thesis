import { useState } from "react";
import {
  BookOpen,
  BriefcaseBusiness,
  Building2,
  Check,
  DraftingCompass,
  Ellipsis,
  GraduationCap,
  HeartPulse,
  Languages,
  LaptopMinimal,
  LayoutGrid,
  Package,
  Palette,
  Pill,
  Scale,
  Zap,
  type LucideIcon,
} from "lucide-react";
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

const subjects: Record<string, [LucideIcon, string]> = {
  "": [LayoutGrid, "#2058c2"],
  "IT & Software": [LaptopMinimal, "#245acc"],
  Electrical: [Zap, "#b65c04"],
  Architecture: [DraftingCompass, "#007b75"],
  Law: [Scale, "#7243af"],
  Pharmacy: [Pill, "#b52b5e"],
  Business: [BriefcaseBusiness, "#137444"],
  "Civil Engineering": [Building2, "#9a531e"],
  "Health Sciences": [HeartPulse, "#b33345"],
  Design: [Palette, "#944d9a"],
  Languages: [Languages, "#316997"],
  General: [Package, "#425778"],
};

function AreaIcon({ name }: { name: string }) {
  const [Icon, color] = Object.hasOwn(subjects, name)
    ? subjects[name]
    : ([BookOpen, "#425778"] as const);
  return (
    <span className="area-art" style={{ color }}>
      <Icon aria-hidden="true" size={25} />
    </span>
  );
}

export function Categories({
  names,
  selected,
  choose,
  areas,
  area,
  chooseArea,
}: {
  names: string[];
  selected: string;
  choose: (category: string) => void;
  areas: string[];
  area: string;
  chooseArea: (area: string) => void;
}) {
  const [expanded, setExpanded] = useState(false);
  const [bySubject, setBySubject] = useState(!!area || !selected);
  const studies = !!areas.length && bySubject;
  const choices = studies ? areas : names;
  const current = studies ? area : selected;
  const label = studies ? "study areas" : "categories";
  const overflow = choices.length > 7;
  const shortcuts = overflow ? choices.slice(0, 6) : choices;
  function tile(name: string) {
    const active = current === name;
    const index = artwork.indexOf(name);
    return (
      <button
        key={name}
        type="button"
        aria-pressed={active}
        aria-label={name || "All " + label}
        onClick={() => {
          const pick = studies ? chooseArea : choose;
          pick(active ? "" : name);
          setExpanded(false);
        }}
      >
        {studies ? (
          <AreaIcon name={name} />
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
      {areas.length > 0 && (
        <div className="category-mode" role="group" aria-label="Browse by">
          <button
            type="button"
            aria-pressed={studies}
            onClick={() => setBySubject(true)}
          >
            <GraduationCap size={19} aria-hidden="true" />
            Study areas
          </button>
          <button
            type="button"
            aria-pressed={!studies}
            onClick={() => setBySubject(false)}
          >
            <Package size={18} aria-hidden="true" />
            Item types
          </button>
        </div>
      )}
      <div
        className="categories"
        role="group"
        aria-label={studies ? "Browse by study area" : "Browse by category"}
      >
        {tile("")}
        {shortcuts.map(tile)}
        {overflow && (
          <button
            type="button"
            aria-label={"More " + label}
            aria-haspopup="dialog"
            aria-expanded={expanded}
            data-selected={!!current && !shortcuts.includes(current)}
            onClick={() => setExpanded(true)}
          >
            <Ellipsis size={32} aria-hidden="true" />
            More
          </button>
        )}
      </div>
      {expanded && (
        <Modal title={"All " + label} close={() => setExpanded(false)}>
          <div className="categories">
            {tile("")}
            {choices.map(tile)}
          </div>
        </Modal>
      )}
    </>
  );
}
