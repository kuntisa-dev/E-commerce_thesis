import Image from "next/image";
import { useEffect, useRef, useState } from "react";
import {
  Download,
  FileText,
  LoaderCircle,
  Paperclip,
  Send,
  X,
} from "lucide-react";
import { toast } from "sonner";
import { server, type Attachment } from "@/lib/api";
import { Button } from "./ui/button";
import { Modal } from "./ui/shared";

function fileSize(bytes: number) {
  return bytes < 1024 * 1024
    ? Math.max(1, Math.ceil(bytes / 1024)) + " KB"
    : (bytes / (1024 * 1024)).toFixed(1) + " MB";
}

export function AttachButton({
  disabled,
  select,
}: {
  disabled: boolean;
  select: (file: File) => void;
}) {
  const input = useRef<HTMLInputElement>(null);
  const formats = "JPEG, PNG or WebP up to 5 MB, or plain TXT up to 256 KB";
  return (
    <>
      <input
        hidden
        ref={input}
        type="file"
        accept=".jpg,.jpeg,.png,.webp,.txt"
        aria-label="Choose a photo or text file"
        onChange={(event) => {
          const file = event.target.files?.[0];
          event.target.value = "";
          if (!file) return;
          const text = /\.txt$/i.test(file.name);
          if (!text && !/\.(jpe?g|png|webp)$/i.test(file.name)) {
            toast.error("Choose a " + formats + ".");
          } else if (!file.size || file.size > (text ? 256 : 5120) * 1024) {
            toast.error("Choose a nonempty file. " + formats + ".");
          } else select(file);
        }}
      />
      <Button
        type="button"
        variant="ghost"
        size="icon"
        className="attach-button"
        aria-label="Attach photo or file"
        title={formats}
        disabled={disabled}
        onClick={() => input.current?.click()}
      >
        <Paperclip size={20} />
      </Button>
    </>
  );
}

export function AttachmentPreview({
  file,
  sending,
  remove,
  send,
}: {
  file: File;
  sending: boolean;
  remove: () => void;
  send: () => void;
}) {
  const image = useRef<HTMLImageElement>(null);
  useEffect(() => {
    if (!image.current) return;
    const url = URL.createObjectURL(file);
    image.current.src = url;
    return () => URL.revokeObjectURL(url);
  }, [file]);

  return (
    <div className="composer">
      <div
        className="compose-box file-preview"
        role="group"
        aria-label="Attachment preview"
      >
        <Button
          type="button"
          variant="ghost"
          size="icon"
          className="voice-discard"
          aria-label="Remove attachment"
          title="Remove attachment"
          disabled={sending}
          onClick={remove}
        >
          <X size={19} />
        </Button>
        {/\.(jpe?g|png|webp)$/i.test(file.name) ? (
          // This short-lived local preview is never sent through the image optimizer.
          // eslint-disable-next-line @next/next/no-img-element
          <img ref={image} alt="Photo preview" width={56} height={56} />
        ) : (
          <FileText size={24} aria-hidden="true" />
        )}
        <span className="file-description">
          <strong className="truncate">{file.name}</strong>
          <span>{fileSize(file.size)}</span>
        </span>
        <Button
          type="button"
          className="send-button"
          aria-label="Send attachment"
          disabled={sending}
          onClick={send}
        >
          {sending ? (
            <LoaderCircle className="animate-spin" size={18} />
          ) : (
            <Send size={18} />
          )}
          <span>Send</span>
        </Button>
      </div>
    </div>
  );
}

export function ChatAttachment({
  chat,
  message,
  file,
}: {
  chat: number;
  message: number;
  file: Attachment;
}) {
  const [open, setOpen] = useState(false);
  const url =
    server +
    "/api/conversations/" +
    chat +
    "/messages/" +
    message +
    "/attachment";
  const photo = file.type === "photo";
  return (
    <div className="chat-file">
      {photo && (
        <button
          className="chat-photo"
          aria-label="View photo"
          onClick={() => setOpen(true)}
        >
          <Image
            src={url}
            unoptimized
            fill
            alt={file.name}
            className="object-contain"
          />
        </button>
      )}
      <a
        className="file-download"
        href={url + "?download=1"}
        aria-label={"Download " + file.name}
      >
        {!photo && <FileText size={23} aria-hidden="true" />}
        <span className="file-description">
          <strong className="truncate">{file.name}</strong>
          <span>{fileSize(file.size)}</span>
        </span>
        <Download size={19} aria-hidden="true" />
      </a>
      {open && (
        <Modal title="Photo" close={() => setOpen(false)} wide>
          <div className="relative h-[70dvh]">
            <Image
              src={url}
              unoptimized
              fill
              alt={file.name}
              className="object-contain"
            />
          </div>
        </Modal>
      )}
    </div>
  );
}
