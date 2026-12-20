import { useId, useRef, useState } from "react";
import { Check, ChevronDown, GraduationCap, Search, X } from "lucide-react";
import type { MajorChoice, Options } from "@/lib/api";
import { Modal } from "./ui/shared";
import { Button } from "./ui/button";

const allMajors: MajorChoice = { name: "", aliases: [], available: true };

function normalize(text: string) {
  return text
    .normalize("NFC")
    .toLowerCase()
    .replace(/[\u200b\u200c\u200d]/g, "")
    .replace(/[^\p{L}\p{M}\p{N}]+/gu, " ")
    .trim();
}

function findMajors(options: Options, text: string) {
  const choices =
    options.major_directory ??
    (options.majors ?? []).map((name) => ({
      name,
      aliases: [],
      available: true,
    }));
  const query = normalize(text);
  if (!query) return [allMajors, ...choices];
  // "CS" should select Computer Science even if Electronics has more listings.
  const shortcut = choices.find(({ aliases }) =>
    aliases.some(
      (alias) =>
        /^[A-Z]{2,5}$/.test(alias) &&
        normalize(alias) === query.replaceAll(" ", ""),
    ),
  );
  if (shortcut) return [shortcut];
  const tokens = query.split(" ");
  return choices
    .map((choice) => {
      const labels = [choice.name, ...choice.aliases].map(normalize);
      const exact = labels.some((label) => label === query);
      const matches = tokens.every((token) =>
        labels.some((label) => label.includes(token)),
      );
      return { choice, exact, matches };
    })
    .filter((result) => result.matches)
    .sort(
      (a, b) =>
        Number(b.choice.available) - Number(a.choice.available) ||
        Number(b.exact) - Number(a.exact),
    )
    .map((result) => result.choice);
}

type Props = {
  options: Options;
  value: string;
  onChange: (value: string) => void;
};

function MajorSearch({
  options,
  value,
  onChange,
  close,
}: Props & { close: () => void }) {
  const [text, setText] = useState("");
  const [cursor, setCursor] = useState(0);
  const list = useId();
  const input = useRef<HTMLInputElement>(null);
  const results = findMajors(options, text);
  const index = Math.min(cursor, results.length - 1);
  function highlight(next: number) {
    if (!results.length) return;
    const position = (next + results.length) % results.length;
    setCursor(position);
    document
      .getElementById(list + "-" + position)
      ?.scrollIntoView({ block: "nearest" });
  }
  function search(query: string) {
    setCursor(0);
    setText(query);
    document.getElementById(list)?.scrollTo(0, 0);
  }
  return (
    <Modal title="Choose a major" close={close}>
      <p className="text-muted text-sm mb-3">
        Filter by the student who posted the item. Use Study areas to find
        supplies for a subject.
      </p>
      <div className="major-search">
        <Search size={19} aria-hidden="true" />
        <input
          ref={input}
          autoFocus
          role="combobox"
          aria-label="Search majors"
          aria-autocomplete="list"
          aria-controls={list}
          aria-expanded="true"
          aria-activedescendant={index >= 0 ? list + "-" + index : undefined}
          autoComplete="off"
          placeholder="Name or shortcut, e.g. CS"
          value={text}
          onChange={(e) => search(e.target.value)}
          onKeyDown={(e) => {
            if (e.nativeEvent.isComposing) return;
            if (e.key === "ArrowDown" || e.key === "ArrowUp") {
              e.preventDefault();
              highlight(index + (e.key === "ArrowDown" ? 1 : -1));
            } else if (e.key === "Enter") {
              e.preventDefault();
              if (results[index]) onChange(results[index].name);
            }
          }}
        />
        {text && (
          <button
            type="button"
            aria-label="Clear major search"
            onClick={() => {
              search("");
              input.current?.focus();
            }}
          >
            <X size={18} />
          </button>
        )}
      </div>
      <div className="major-list" role="listbox" aria-label="Majors" id={list}>
        {results.map(({ name, aliases, available }, i) => {
          const code = aliases.find((alias) => /^[A-Z]{2,5}$/.test(alias));
          const heading =
            name &&
            (i === 0 ||
              !results[i - 1].name ||
              available !== results[i - 1].available);
          return (
            <div role="presentation" key={name}>
              {heading && (
                <div className="major-group" role="presentation">
                  {available ? "With listings" : "No listings yet"}
                </div>
              )}
              <div
                id={list + "-" + i}
                role="option"
                aria-selected={value === name}
                className={"major-result" + (i === index ? " highlighted" : "")}
                onMouseDown={(e) => e.preventDefault()}
                onClick={() => onChange(name)}
              >
                <span>{name || "All majors"}</span>
                {code && <small>{code}</small>}
                {value === name && <Check aria-hidden="true" size={18} />}
              </div>
            </div>
          );
        })}
      </div>
      {!results.length && (
        <div className="py-7 text-center" role="status">
          <strong>No matching majors</strong>
          <p className="text-sm text-muted mt-1 mb-3">
            Try fewer letters or a different spelling.
          </p>
          <Button
            type="button"
            variant="secondary"
            onClick={() => {
              search("");
              input.current?.focus();
            }}
          >
            Show all majors
          </Button>
        </div>
      )}
    </Modal>
  );
}

export function MajorPicker({
  options,
  value,
  onChange,
  inline = false,
}: Props & { inline?: boolean }) {
  const [open, setOpen] = useState(false);
  return (
    <>
      <button
        type="button"
        className={inline ? "major-trigger" : "major-field"}
        aria-haspopup="dialog"
        aria-expanded={open}
        aria-label={
          (inline ? "Filter by major, " : "Choose major, ") +
          (value || "All majors")
        }
        title={value || "All majors"}
        onClick={() => setOpen(true)}
      >
        {inline && <GraduationCap aria-hidden="true" size={19} />}
        <span>{value || "All majors"}</span>
        <ChevronDown size={15} aria-hidden="true" />
      </button>
      {open && (
        <MajorSearch
          options={options}
          value={value}
          onChange={(next) => {
            onChange(next);
            setOpen(false);
          }}
          close={() => setOpen(false)}
        />
      )}
    </>
  );
}
