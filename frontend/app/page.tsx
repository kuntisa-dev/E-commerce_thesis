"use client";
import { useState, useEffect } from "react";
import {
  QueryClient,
  QueryClientProvider,
  useQuery,
  useQueryClient,
} from "@tanstack/react-query";
import { MotionConfig } from "motion/react";
import { Toaster } from "sonner";
import dynamic from "next/dynamic";
import { http, csrf, type Session, type User } from "@/lib/api";
import Welcome from "@/components/welcome";

const Market = dynamic(() => import("@/components/market"), {
  loading: () => (
    <p className="p-12 text-center" role="status">
      Opening marketplace…
    </p>
  ),
});
// A change of member (including a sign-in in another tab) always gets an empty private cache.
function MemberSession({
  user,
  logout,
}: {
  user: User;
  logout: () => Promise<void>;
}) {
  const [privateCache] = useState(
    () =>
      new QueryClient({
        defaultOptions: { queries: { retry: false, staleTime: 8000 } },
      }),
  );
  return (
    <QueryClientProvider client={privateCache}>
      <Market user={user} logout={logout} />
    </QueryClientProvider>
  );
}
function App() {
  const cache = useQueryClient();
  const session = useQuery<Session>({
    queryKey: ["session"],
    queryFn: async ({ signal }) =>
      (await http.get<Session>("/session", { signal })).data,
    refetchInterval: 30000,
  });
  useEffect(() => {
    const refresh = () => {
      void cache.invalidateQueries({ queryKey: ["session"] });
    };
    const listener = http.interceptors.response.use(undefined, (error) => {
      if (
        [401, 403, 419].includes(error.response?.status) &&
        error.config?.url !== "/session"
      )
        refresh();
      return Promise.reject(error);
    });
    window.addEventListener("storage", refresh);
    return () => {
      http.interceptors.response.eject(listener);
      window.removeEventListener("storage", refresh);
    };
  }, [cache]);
  async function changeUser(role?: string) {
    await csrf();
    const result = await http.post(role ? "/demo-login" : "/logout", { role });
    await cache.cancelQueries({ queryKey: ["session"] });
    cache.setQueryData(["session"], {
      user: role ? result.data : null,
      demo: true,
    });
    window.history.replaceState(null, "", "/");
    window.scrollTo(0, 0);
    try {
      localStorage.setItem("phsar-session", String(Date.now()));
    } catch {}
  }
  const user = session.data?.user;
  if (user && !session.isError)
    return (
      <MemberSession key={user.id} user={user} logout={() => changeUser()} />
    );
  return <Welcome session={session} login={changeUser} />;
}
export default function Page() {
  const [client] = useState(
    () =>
      new QueryClient({
        defaultOptions: { queries: { retry: false, staleTime: 8000 } },
      }),
  );
  return (
    <QueryClientProvider client={client}>
      <MotionConfig reducedMotion="user">
        <App />
        <Toaster position="bottom-center" richColors />
      </MotionConfig>
    </QueryClientProvider>
  );
}
