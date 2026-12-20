import Image from "next/image";
import { ArrowLeft, ArrowRight, MapPin, Pause, Play } from "lucide-react";
import {
  useEffect,
  useRef,
  useState,
  useSyncExternalStore,
  type ReactNode,
} from "react";
import aerial from "@/public/norton/aerial.jpg";
import campus from "@/public/norton/building.jpg";
import library from "@/public/norton/library.jpg";
import exhibition from "@/public/norton/exhibition.webp";
import "./campus-gallery.css";

const photos = [
  {
    src: aerial,
    alt: "Aerial view of Norton University’s Chroy Changvar campus",
    caption: "Chroy Changvar campus",
  },
  {
    src: campus,
    alt: "Norton University’s Chroy Changvar building under a blue sky",
    caption: "Campus exterior",
  },
  {
    src: library,
    alt: "Students studying together at tables in Norton University’s library",
    caption: "University library",
  },
  {
    src: exhibition,
    alt: "Norton students presenting architectural models at the 2023 exhibition",
    caption: "Student exhibition · 2023",
  },
];

const reducedMotion = "(prefers-reduced-motion: reduce)";

function watchMotionPreference(update: () => void) {
  const media = window.matchMedia(reducedMotion);
  media.addEventListener("change", update);
  return () => media.removeEventListener("change", update);
}

function allowVideo() {
  const { connection } = navigator as Navigator & {
    connection?: { saveData?: boolean };
  };
  return !connection?.saveData && !window.matchMedia(reducedMotion).matches;
}

function useAerialVideo(active: boolean) {
  const video = useRef<HTMLVideoElement>(null);
  const [paused, setPaused] = useState(false);
  const [failed, setFailed] = useState(false);
  const allowed = useSyncExternalStore(
    watchMotionPreference,
    allowVideo,
    () => false,
  );
  const showVideo = active && allowed && !failed;

  useEffect(() => {
    const node = video.current;
    if (!node || !showVideo || paused) return;
    let visible = false;
    const updatePlayback = () => {
      if (!visible || document.hidden) {
        node.pause();
        return;
      }
      node.play().catch((error) => {
        // Navigating away while play() is pending also cancels playback.
        if (error.name !== "AbortError") setFailed(true);
      });
    };
    const observer = new IntersectionObserver(([entry]) => {
      visible = entry.isIntersecting;
      updatePlayback();
    });
    observer.observe(node);
    document.addEventListener("visibilitychange", updatePlayback);
    return () => {
      observer.disconnect();
      document.removeEventListener("visibilitychange", updatePlayback);
      node.pause();
    };
  }, [showVideo, paused]);

  return { video, showVideo, paused, setPaused, setFailed };
}

export function CampusGallery({
  children,
  layout,
}: {
  children: ReactNode;
  layout: "login" | "welcome";
}) {
  const isLogin = layout === "login";
  const [current, setCurrent] = useState(0);
  const photo = photos[current];
  const isAerial = photo.src === aerial;
  const { video, showVideo, paused, setPaused, setFailed } =
    useAerialVideo(isAerial);
  function changePhoto(direction: number) {
    setCurrent((index) => (index + direction + photos.length) % photos.length);
  }

  return (
    <>
      <div className={isAerial ? "campus-media aerial" : "campus-media"}>
        <Image
          key={photo.src.src}
          src={photo.src}
          alt={photo.alt}
          fill
          sizes={
            isLogin
              ? "(max-width: 767px) 100vw, 50vw"
              : isAerial
                ? "(max-width: 767px) 100vw, (max-width: 1382px) 55vw, 760px"
                : "(max-width: 767px) 100vw, 68vw"
          }
          placeholder="blur"
          preload={current === 0}
        />
        {showVideo && (
          <video
            ref={video}
            src="/norton/aerial.mp4"
            aria-hidden="true"
            muted
            loop
            playsInline
            preload="none"
            onPlaying={(event) => {
              event.currentTarget.dataset.ready = "true";
            }}
            onError={() => setFailed(true)}
          />
        )}
      </div>
      <div className={isLogin ? "login-overlay" : "shell hero-inner"}>
        {children}
        {showVideo && (
          <button
            className="aerial-toggle"
            aria-label={paused ? "Resume aerial view" : "Pause aerial view"}
            onClick={() => setPaused(!paused)}
          >
            {paused ? (
              <Play size={18} aria-hidden="true" />
            ) : (
              <Pause size={18} aria-hidden="true" />
            )}
          </button>
        )}
        <div
          className="gallery-controls"
          role="group"
          aria-label="Campus views"
        >
          <div className="gallery-caption" role="status" aria-atomic="true">
            <MapPin size={17} aria-hidden="true" />
            {photo.caption}
            <span className="sr-only">
              View {current + 1} of {photos.length}
            </span>
          </div>
          <button aria-label="Previous photo" onClick={() => changePhoto(-1)}>
            <ArrowLeft size={19} aria-hidden="true" />
          </button>
          <button aria-label="Next photo" onClick={() => changePhoto(1)}>
            <ArrowRight size={19} aria-hidden="true" />
          </button>
        </div>
      </div>
    </>
  );
}
