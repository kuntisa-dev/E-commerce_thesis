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
  Sparkles,
  Store,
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

export type DiscoveryMode = "for_you" | "all" | "areas" | "types";

const modes = [
  ["for_you", "For You", Sparkles],
  ["all", "All items", Store],
  ["areas", "Study areas", GraduationCap],
  ["types", "Item types", Package],
] as const;

export function Categories({
  mode,
  switchMode,
  marketplace,
  profileArea,
  year,
  names,
  selected,
  choose,
  areas,
  area,
  chooseArea,
}: {
  mode: DiscoveryMode;
  switchMode: (mode: DiscoveryMode) => void;
  marketplace: boolean;
  profileArea?: string | null;
  year?: number | null;
  names: string[];
  selected: string;
  choose: (category: string) => void;
  areas: string[];
  area: string;
  chooseArea: (area: string) => void;
}) {
  const [expanded, setExpanded] = useState(false);
  const studies = !!areas.length && mode === "areas";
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
          {modes.map(
            ([key, text, Icon]) =>
              (marketplace || key === "areas" || key === "types") && (
                <button
                  key={key}
                  type="button"
                  aria-pressed={mode === key}
                  onClick={() => switchMode(key)}
                >
                  <Icon size={19} aria-hidden="true" />
                  {text}
                </button>
              ),
          )}
        </div>
      )}
      {mode === "for_you" && (
        <section className="recommendation-note" aria-label="Recommendations">
          <span className="recommendation-icon">
            <Sparkles size={22} aria-hidden="true" />
          </span>
          <div>
            <h2>
              {profileArea
                ? [profileArea, year && "Year " + year]
                    .filter(Boolean)
                    .join(" · ")
                : "Around campus"}
            </h2>
            <p>
              {profileArea
                ? "Matching items first, followed by other available listings."
                : "Latest available items from other campus members."}
            </p>
          </div>
        </section>
      )}
      {(mode === "areas" || mode === "types") && (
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
      )}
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
