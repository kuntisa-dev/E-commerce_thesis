import { useState } from "react";
import { Send } from "lucide-react";
import { http, useAction, type Chat } from "@/lib/api";
import { Button } from "./ui/button";

export function ChatForm({
  chat,
  listing,
  openChat,
}: {
  chat?: number;
  listing?: number;
  openChat?: (id: number) => void;
}) {
  const [body, setBody] = useState("");
  const send = useAction(
    async () =>
      (
        await http.post<Chat>(
          chat
            ? "/conversations/" + chat + "/messages"
            : "/listings/" + listing + "/conversations",
          { body: body.trim() },
        )
      ).data,
    (result) => {
      setBody("");
      if (!chat) openChat?.(result.id);
    },
    ["/conversations"],
  );
  return (
    <form
      className="composer"
      onSubmit={(e) => {
        e.preventDefault();
        if (body.trim() && !send.isPending) send.mutate();
      }}
    >
      <input
        aria-label="Message"
        placeholder="Write a message…"
        autoFocus={!!listing}
        value={body}
        onChange={(e) => setBody(e.target.value)}
        disabled={send.isPending}
        maxLength={3000}
        required
      />
      <Button
        aria-label="Send message"
        size="icon"
        disabled={!body.trim() || send.isPending}
      >
        <Send size={19} />
      </Button>
    </form>
  );
}
