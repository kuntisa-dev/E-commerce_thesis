import { useLayoutEffect, useRef, useState } from "react";
import * as Dropdown from "@radix-ui/react-dropdown-menu";
import { LoaderCircle, Mic, Send, Square, Trash2, Zap } from "lucide-react";
import { http, useAction, type Chat } from "@/lib/api";
import { Button } from "./ui/button";
import { AttachButton, AttachmentPreview } from "./chat-attachment";
import { useVoiceRecorder } from "@/lib/voice";
import { pauseVoice, VoicePlayer, voiceTime, Waveform } from "./voice-player";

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
  const [attachment, setAttachment] = useState<File>();
  const {
    state: voice,
    start,
    stop,
    discard,
    panel: recorderRef,
  } = useVoiceRecorder();
  const recording = !!voice;
  const field = useRef<HTMLTextAreaElement>(null);
  function update(text: string) {
    setBody(text);
    if (chat && drafts) {
      if (text) drafts.set(chat, text);
      else drafts.delete(chat);
    }
  }
  useLayoutEffect(() => {
    const input = field.current;
    if (!input) return;
    const resize = () => {
      input.style.height = "auto";
      input.style.height = input.scrollHeight + "px";
    };
    resize();
    window.addEventListener("resize", resize);
    return () => window.removeEventListener("resize", resize);
  }, [body, recording, attachment]);
  const send = useAction(
    async (content: string | Blob) => {
      const url = chat
        ? "/conversations/" + chat + "/messages"
        : "/listings/" + listing + "/conversations";
      if (typeof content === "string") {
        return {
          result: (await http.post<Chat>(url, { body: content.trim() })).data,
          kind: "text",
        };
      }
      const data = new FormData();
      const kind = content instanceof File ? "attachment" : "voice";
      if (content instanceof File) data.append("attachment", content);
      else data.append("voice", content, "voice.wav");
      return { result: (await http.post<Chat>(url, data)).data, kind };
    },
    ({ result, kind }) => {
      // A send might finish after switching away and starting another draft.
      if (kind === "attachment") setAttachment(undefined);
      else if (kind === "voice") discard();
      else if (!chat || !drafts || drafts.get(chat) === body) update("");
      if (!chat) openChat?.(result.id);
    },
    ["/conversations"],
  );
  if (attachment) {
    return (
      <AttachmentPreview
        file={attachment}
        sending={send.isPending}
        remove={() => setAttachment(undefined)}
        send={() => send.mutate(attachment)}
      />
    );
  }
  if (voice) {
    return (
      <div className="composer">
        <div
          ref={recorderRef}
          className="compose-box voice-controls"
          role="group"
          aria-label="Voice recorder"
        >
          <Button
            type="button"
            size="icon"
            variant="ghost"
            className="voice-discard"
            disabled={send.isPending}
            aria-label="Discard recording"
            title="Discard recording"
            onClick={discard}
          >
            <Trash2 size={19} />
          </Button>
          {voice.phase === "permission" ? (
            <span className="voice-status" role="status">
              <LoaderCircle className="animate-spin" size={16} /> Waiting for
              microphone…
            </span>
          ) : voice.phase === "recording" ? (
            <>
              <span className="voice-status" role="status">
                <span className="rec-dot" />
                Recording
              </span>
              <Waveform peaks={voice.peaks} />
              <span className="voice-time">
                {voiceTime(voice.milliseconds)}
              </span>
              <Button
                type="button"
                className="voice-stop"
                aria-label="Stop recording"
                title="Stop recording"
                onClick={stop}
              >
                <Square size={15} fill="currentColor" /> <span>Stop</span>
              </Button>
            </>
          ) : (
            <>
              <VoicePlayer
                source={voice.clip.file}
                milliseconds={voice.clip.milliseconds}
                peaks={voice.clip.peaks}
              />
              <Button
                type="button"
                className="send-button"
                aria-label="Send voice message"
                title="Send voice message"
                disabled={send.isPending}
                onClick={() => {
                  pauseVoice();
                  send.mutate(voice.clip.file);
                }}
              >
                {send.isPending ? (
                  <LoaderCircle className="animate-spin" size={18} />
                ) : (
                  <Send size={18} />
                )}
                <span>Send</span>
              </Button>
            </>
          )}
        </div>
      </div>
    );
  }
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
        <AttachButton disabled={send.isPending} select={setAttachment} />
        {input}
        {body.length >= 2800 && (
          <span className="message-limit">{3000 - body.length}</span>
        )}
        <Button
          type="button"
          aria-label="Record voice message"
          title="Record voice message (up to 1 minute)"
          size="icon"
          variant="ghost"
          className="voice-mic"
          disabled={send.isPending}
          onClick={() => {
            pauseVoice();
            void start();
          }}
        >
          <Mic size={21} />
        </Button>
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
