import { useEffect, useRef, useState } from "react";
import { LoaderCircle, Pause, Play } from "lucide-react";
import { toast } from "sonner";
import { http } from "@/lib/api";
import { Button } from "./ui/button";

export function voiceTime(ms: number) {
  const seconds = Math.floor(ms / 1000);
  return Math.floor(seconds / 60) + ":" + String(seconds % 60).padStart(2, "0");
}

export function Waveform({
  peaks,
  progress = 1,
}: {
  peaks: number[];
  progress?: number;
}) {
  return (
    <span className="voice-wave" aria-hidden="true">
      {peaks.map((height, index) => (
        <span
          key={index}
          style={{
            height: Math.max(3, height * 0.32),
            opacity: index < progress * peaks.length ? 1 : 0.45,
          }}
        />
      ))}
    </span>
  );
}

// Only the most recent playback request can start sound, even on a slow connection.
let current: HTMLAudioElement | null = null;
export function pauseVoice() {
  current?.pause();
  current = null;
}

type Props = {
  source: Blob | string;
  milliseconds: number;
  peaks: number[];
};

export function VoicePlayer({ source, milliseconds, peaks }: Props) {
  const player = useRef<HTMLAudioElement>(null);
  const download = useRef<AbortController | null>(null);
  const [playing, setPlaying] = useState(false);
  const [loading, setLoading] = useState(false);
  const [position, setPosition] = useState(0);
  const name = typeof source === "string" ? "voice message" : "preview";
  const action = (playing ? "Pause " : "Play ") + name;

  useEffect(() => {
    const audio = player.current!;
    return () => {
      download.current?.abort();
      if (current === audio) pauseVoice();
      if (audio.src) URL.revokeObjectURL(audio.src);
    };
  }, [source]);

  async function toggle() {
    const audio = player.current!;
    if (!audio.paused) return audio.pause();
    pauseVoice();
    current = audio;
    const controller = new AbortController();
    download.current = controller;
    try {
      if (!audio.src) {
        setLoading(true);
        const file =
          typeof source === "string"
            ? (
                await http.get<Blob>(source, {
                  responseType: "blob",
                  signal: controller.signal,
                })
              ).data
            : source;
        if (controller.signal.aborted) return;
        audio.src = URL.createObjectURL(file);
        audio.currentTime = position / 1000;
      }
      if (current === audio) await audio.play();
    } catch {
      if (current === audio && !controller.signal.aborted) {
        toast.error("Couldn’t play this recording. Try again.");
        if (audio.src) URL.revokeObjectURL(audio.src);
        audio.removeAttribute("src");
      }
    } finally {
      if (!controller.signal.aborted) setLoading(false);
    }
  }

  return (
    <div className="voice-player" role="group" aria-label={name}>
      <audio
        ref={player}
        preload="none"
        onPlaying={() => setPlaying(true)}
        onPause={() => setPlaying(false)}
        onEnded={() => setPosition(0)}
        onTimeUpdate={(e) =>
          setPosition(
            e.currentTarget.ended
              ? 0
              : Math.round(1000 * e.currentTarget.currentTime),
          )
        }
      />
      <Button
        type="button"
        variant="ghost"
        size="icon"
        className="voice-play"
        onClick={toggle}
        aria-label={action}
        title={action}
        disabled={loading}
      >
        {loading ? (
          <LoaderCircle className="animate-spin" size={18} />
        ) : playing ? (
          <Pause size={17} fill="currentColor" />
        ) : (
          <Play size={17} fill="currentColor" />
        )}
      </Button>
      <div className="voice-seek">
        <Waveform peaks={peaks} progress={position / milliseconds} />
        <input
          type="range"
          aria-label={"Seek " + name}
          min={0}
          max={milliseconds}
          step={100}
          aria-valuetext={
            voiceTime(position) +
            " of " +
            voiceTime(Math.ceil(milliseconds / 1000) * 1000)
          }
          value={position}
          disabled={loading}
          onChange={(event) => {
            const next = event.target.valueAsNumber;
            if (player.current?.src) player.current.currentTime = next / 1000;
            setPosition(next);
          }}
        />
      </div>
      <span className="voice-time">
        {voiceTime(
          playing || position
            ? position
            : Math.ceil(milliseconds / 1000) * 1000,
        )}
      </span>
    </div>
  );
}
