import { useState } from "react";
import { useMutation } from "@tanstack/react-query";
import { Tags } from "lucide-react";
import { http, type Options } from "@/lib/api";
import { Button } from "./ui/button";

type Suggestion = { category: string; category_id: number };
type Props = {
  title: string;
  listingId?: number;
  options: Options;
  choose: (value: string) => void;
};

// The title is only a starting point. No description, contact or pickup
// fields are copied into this request. Laravel checks the text again.
const sensitive =
  /[@:/\\#]|\p{Cf}|(?:\p{N}[\s().+-]*){5}|\b(?:phone|whatsapp|telegram|facebook|email|contact|norton\s*id|student\s*id|nu[\s-]*\d+|demo-\w+|pick\s*up|meet\s*at)\b|(?:\w+\.)+(?:com|org|edu|net|kh)\b|ទូរស័ព្ទ|តេឡេក្រាម/iu;

export function CategorySuggestion({
  title,
  listingId,
  options,
  choose,
}: Props) {
  const [text, setText] = useState<string | null>(null);
  const suggestion = useMutation({
    mutationFn: async (reviewed: string) =>
      (
        await http.post<Suggestion>(
          "/category-suggestion",
          { text: reviewed, listing_id: listingId },
          { timeout: 5000 },
        )
      ).data,
  });
  if (text === null)
    return (
      <div>
        <Button
          type="button"
          variant="secondary"
          size="sm"
          onClick={() => setText(title.trim())}
        >
          <Tags size={16} />
          Suggest category
        </Button>
      </div>
    );
  const unsafe = sensitive.test(text);
  const result = suggestion.data;
  const valid =
    result &&
    options.categories.includes(result.category) &&
    Number.isInteger(result.category_id) &&
    options.category_ids[result.category] === result.category_id;
  const dismiss = () => {
    suggestion.reset();
    setText(null);
  };
  return (
    <div className="rounded-2xl bg-tint p-4 space-y-3">
      <label className="field">
        Text to review
        <textarea
          value={text}
          rows={2}
          maxLength={300}
          disabled={suggestion.isPending}
          aria-describedby="privacy-note"
          onChange={(event) => {
            setText(event.target.value);
            suggestion.reset();
          }}
        />
      </label>
      <p className="text-sm" id="privacy-note">
        The local demo checks only this text. Leave out IDs, contact details and
        pickup instructions.
      </p>
      {unsafe && (
        <p className="error" role="alert">
          Remove personal details and pickup information first.
        </p>
      )}
      {(suggestion.isError || (suggestion.isSuccess && !valid)) && (
        <p className="error" role="alert">
          Suggestion unavailable. Try again or choose a category below.
        </p>
      )}
      <div className="flex flex-wrap gap-2">
        {valid ? (
          <Button
            type="button"
            onClick={() => {
              choose(result.category);
              dismiss();
            }}
          >
            Use {result.category}
          </Button>
        ) : (
          <Button
            type="button"
            disabled={!text.trim() || unsafe || suggestion.isPending}
            onClick={() => suggestion.mutate(text.trim())}
          >
            {suggestion.isPending ? "Checking…" : "Get suggestion"}
          </Button>
        )}
        <Button type="button" variant="ghost" onClick={dismiss}>
          Dismiss
        </Button>
      </div>
    </div>
  );
}
