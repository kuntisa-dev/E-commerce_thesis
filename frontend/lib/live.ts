import { useEffect } from "react";
import { useQueryClient } from "@tanstack/react-query";
import { http, refreshActivity } from "./api";

export function useLiveUpdates(
  member: number,
  refreshSession: () => Promise<number | undefined>,
) {
  const cache = useQueryClient();
  useEffect(() => {
    const key = process.env.NEXT_PUBLIC_REVERB_APP_KEY;
    if (!key) return;
    let disposed = false;
    let cleanup = () => {};
    Promise.all([import("laravel-echo"), import("pusher-js")]).then(
      ([{ default: Echo }, { default: Pusher }]) => {
        if (disposed) return;
        const echo = new Echo({
          broadcaster: "reverb",
          Pusher,
          key,
          wsHost: process.env.NEXT_PUBLIC_REVERB_HOST || "127.0.0.1",
          wsPort: Number(process.env.NEXT_PUBLIC_REVERB_PORT || 8080),
          forceTLS: location.protocol === "https:",
          enabledTransports: ["ws", "wss"],
          authorizer: (channel) => ({
            authorize: (socketId, done) => {
              http
                .post("/broadcasting/auth", {
                  socket_id: socketId,
                  channel_name: channel.name,
                })
                .then((r) => done(null, r.data))
                .catch((e) => done(e, null));
            },
          }),
        });
        let pending: ReturnType<typeof setTimeout> | undefined;
        echo
          .private("members." + member)
          .subscribed(async () => {
            // A fresh subscription may follow a gap in the event stream.
            if ((await refreshSession()) === member && !disposed)
              await cache.invalidateQueries({ queryKey: ["market"] });
          })
          .listen(".activity", () => {
            if (pending) return;
            pending = setTimeout(() => {
              pending = undefined;
              if (!disposed) void refreshActivity(cache);
            }, 1000);
          });
        cleanup = () => {
          clearTimeout(pending);
          echo.disconnect();
        };
      },
    );
    return () => {
      disposed = true;
      cleanup();
    };
  }, [member, cache, refreshSession]);
}
