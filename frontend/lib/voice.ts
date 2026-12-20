import { useEffect, useEffectEvent, useRef, useState } from "react";
import { toast } from "sonner";

type Clip = { file: Blob; milliseconds: number; peaks: number[] };
type Capture =
  | { phase: "permission" }
  | { phase: "recording"; milliseconds: number; peaks: number[] }
  | { phase: "preview"; clip: Clip };

const maxPackets = 600; // one minute in 100 ms packets
function clip(packets: Int16Array[]): Clip {
  const bytes = packets.length * 3200;
  const buffer = new ArrayBuffer(44 + bytes);
  const data = new DataView(buffer);
  const write = (offset: number, text: string) =>
    new Uint8Array(buffer, offset, text.length).set(
      new TextEncoder().encode(text),
    );
  write(0, "RIFF");
  data.setUint32(4, 36 + bytes, true);
  write(8, "WAVEfmt ");
  data.setUint32(16, 16, true);
  data.setUint16(20, 1, true);
  data.setUint16(22, 1, true);
  data.setUint32(24, 16000, true);
  data.setUint32(28, 32000, true);
  data.setUint16(32, 2, true);
  data.setUint16(34, 16, true);
  write(36, "data");
  data.setUint32(40, bytes, true);
  const peaks = Array<number>(40).fill(0);
  let i = 0;
  for (const packet of packets) {
    for (const sample of packet) {
      const bar = Math.floor((i * 40) / (bytes / 2));
      peaks[bar] = Math.max(peaks[bar], Math.abs(sample));
      data.setInt16(44 + 2 * i++, sample, true);
    }
  }
  return {
    file: new Blob([buffer], { type: "audio/wav" }),
    milliseconds: packets.length * 100,
    peaks: peaks.map((peak) => 100 * Math.sqrt(peak / 32768)),
  };
}

export function useVoiceRecorder() {
  const [state, setState] = useState<Capture>();
  const session = useRef<AbortController | null>(null);
  const packets = useRef<Int16Array[]>([]);
  const panel = useRef<HTMLDivElement>(null);

  useEffect(() => () => session.current?.abort(), []);

  function discard() {
    session.current?.abort();
    session.current = null;
    packets.current = [];
    setState(undefined);
  }

  function stop() {
    const audio = packets.current;
    discard();
    if (audio.length < 3) {
      toast.error("Recording too short. Try speaking for at least a second.");
      return;
    }
    setState({ phase: "preview", clip: clip(audio) });
  }

  function interrupt() {
    if (!session.current || session.current.signal.aborted) return;
    if (packets.current.length >= 3) stop();
    else discard();
  }

  const hide = useEffectEvent(interrupt);
  const capturing =
    state?.phase === "permission" || state?.phase === "recording";
  useEffect(() => {
    const controls = panel.current;
    if (!capturing || !controls) return;
    // A modal or a responsive layout change can hide the controls while
    // keeping the chat mounted. Stop capturing before the user moves on.
    const observer = new IntersectionObserver(([entry]) => {
      if (!entry.isIntersecting) hide();
    });
    observer.observe(controls);
    const onFocus = (event: FocusEvent) => {
      const dialog =
        event.target instanceof Element &&
        event.target.closest('[role="dialog"]');
      if (dialog && !dialog.contains(controls)) hide();
    };
    document.addEventListener("focusin", onFocus);
    return () => {
      document.removeEventListener("focusin", onFocus);
      observer.disconnect();
    };
  }, [capturing]);

  async function start() {
    if (session.current) return;
    if (
      !navigator.mediaDevices?.getUserMedia ||
      !window.AudioWorkletNode ||
      !window.AudioContext
    ) {
      toast.error(
        "Voice recording needs a supported browser on HTTPS or localhost.",
      );
      return;
    }
    const controller = new AbortController();
    session.current = controller;
    const { signal } = controller;
    setState({ phase: "permission" });
    const interrupted = () => {
      if (!signal.aborted) interrupt();
    };
    document.addEventListener(
      "visibilitychange",
      () => {
        if (document.hidden) interrupted();
      },
      { signal },
    );
    window.addEventListener("pagehide", interrupted, { signal });
    try {
      const context = new AudioContext();
      signal.addEventListener("abort", () => void context.close());
      const mic = navigator.mediaDevices
        .getUserMedia({ audio: { channelCount: 1 } })
        .then((stream) => {
          const release = () =>
            stream.getTracks().forEach((track) => track.stop());
          if (signal.aborted) release();
          else signal.addEventListener("abort", release);
          return stream;
        });
      const [stream] = await Promise.all([
        mic,
        context.resume(),
        context.audioWorklet.addModule("/voice-recorder.js"),
      ]);
      if (signal.aborted) return;
      const node = new AudioWorkletNode(context, "voice-recorder", {
        channelCountMode: "explicit",
        channelCount: 1,
      });
      const levels = Array<number>(40).fill(0);
      setState({ phase: "recording", milliseconds: 0, peaks: [...levels] });
      node.port.onmessage = ({ data }: MessageEvent<Int16Array>) => {
        if (signal.aborted) return;
        packets.current.push(data);
        const count = packets.current.length;
        if (count >= maxPackets) return stop();
        let peak = 0;
        for (const sample of data) peak = Math.max(peak, Math.abs(sample));
        levels.shift();
        levels.push(100 * Math.sqrt(peak / 32768));
        setState({
          phase: "recording",
          milliseconds: count * 100,
          peaks: [...levels],
        });
      };
      node.onprocessorerror = interrupted;
      stream
        .getAudioTracks()[0]
        .addEventListener("ended", interrupted, { signal });
      // The processor leaves the output silent, so the microphone never echoes.
      context
        .createMediaStreamSource(stream)
        .connect(node)
        .connect(context.destination);
      const timer = window.setTimeout(interrupted, 60000);
      signal.addEventListener("abort", () => {
        window.clearTimeout(timer);
        node.port.close();
        node.disconnect();
      });
    } catch (error) {
      if (signal.aborted) return;
      discard();
      toast.error(
        error instanceof DOMException && error.name === "NotAllowedError"
          ? "Allow microphone access in your browser to record a voice message."
          : "Couldn’t start recording. Check your microphone and try again.",
      );
    }
  }

  return { state, start, stop, discard, panel };
}
