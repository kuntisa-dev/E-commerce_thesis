import { useLayoutEffect, useRef, useState } from "react";
import * as Dropdown from "@radix-ui/react-dropdown-menu";
import { LoaderCircle, Send, Zap } from "lucide-react";
import { http, useAction, type Chat } from "@/lib/api";
import { Button } from "./ui/button";

const replies = [
  "What time works for you?",
  "Where should we meet on campus?",
  "I’m on my way.",
  "Thank you!",
];

export function ChatForm({
  chat,
  listing,
  openChat,
  drafts,
}: {
  chat?: number;
  listing?: number;
  openChat?: (id: number) => void;
  drafts?: Map<number, string>;
}) {
  const [body, setBody] = useState(() => (chat && drafts?.get(chat)) || "");
  const field = useRef<HTMLTextAreaElement>(null);
  function update(text: string) {
    setBody(text);
    if (chat && drafts) {
      if (text) drafts.set(chat, text);
      else drafts.delete(chat);
    }
  }
  useLayoutEffect(() => {
    const input = field.current!;
    function resize() {
      input.style.height = "auto";
      input.style.height = input.scrollHeight + "px";
    }
    resize();
    window.addEventListener("resize", resize);
    return () => window.removeEventListener("resize", resize);
  }, [body]);
  const send = useAction(
    async (text: string) =>
      (
        await http.post<Chat>(
          chat
            ? "/conversations/" + chat + "/messages"
            : "/listings/" + listing + "/conversations",
          { body: text.trim() },
        )
      ).data,
    (result) => {
      // A send might finish after switching away and starting another draft.
      if (!chat || !drafts || drafts.get(chat) === body) update("");
      if (!chat) openChat?.(result.id);
    },
    ["/conversations"],
  );
  const input = (
    <textarea
      ref={field}
      rows={1}
      aria-label="Message"
      placeholder="Write a message…"
      enterKeyHint="send"
      autoFocus={!!listing}
      value={body}
      onChange={(e) => update(e.target.value)}
      onKeyDown={(e) => {
        if (
          e.key !== "Enter" ||
          e.shiftKey ||
          e.ctrlKey ||
          e.metaKey ||
          e.altKey
        )
          return;
        if (e.nativeEvent.isComposing || e.keyCode === 229) return;
        e.preventDefault();
        if (e.repeat) return;
        e.currentTarget.form?.requestSubmit();
      }}
      readOnly={send.isPending}
      maxLength={3000}
      required
    />
  );
  return (
    <form
      className="composer"
      onSubmit={(e) => {
        e.preventDefault();
        if (body.trim() && !send.isPending) {
          field.current?.focus();
          send.mutate(body);
        }
      }}
    >
      <div className="compose-box">
        {chat && (
          <Dropdown.Root>
            <Dropdown.Trigger
              aria-label="Quick replies"
              title="Quick replies"
              className="replies-button"
              disabled={send.isPending}
            >
              <Zap size={19} />
            </Dropdown.Trigger>
            <Dropdown.Portal>
              <Dropdown.Content
                className="account quick-replies"
                side="top"
                align="start"
                sideOffset={12}
                onCloseAutoFocus={(e) => {
                  e.preventDefault();
                  field.current?.focus();
                }}
              >
                <Dropdown.Label>Quick replies</Dropdown.Label>
                {replies.map((reply) => (
                  <Dropdown.Item
                    key={reply}
                    disabled={body.length + reply.length + 1 > 3000}
                    onSelect={() =>
                      update((body ? body.trimEnd() + " " : "") + reply)
                    }
                  >
                    {reply}
                  </Dropdown.Item>
                ))}
              </Dropdown.Content>
            </Dropdown.Portal>
          </Dropdown.Root>
        )}
        {input}
        {body.length >= 2800 && (
          <span className="message-limit">{3000 - body.length}</span>
        )}
        <Button
          aria-label="Send message"
          aria-keyshortcuts="Enter"
          className="send-button"
          disabled={!body.trim() || send.isPending}
        >
          {send.isPending ? (
            <LoaderCircle size={18} className="animate-spin" />
          ) : (
            <Send size={18} />
          )}
          <span>Send</span>
        </Button>
      </div>
    </form>
  );
}
