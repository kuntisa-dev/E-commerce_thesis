"use client";
import { useState, useEffect, useCallback } from "react";
import {
  QueryClient,
  QueryClientProvider,
  useQuery,
  useQueryClient,
} from "@tanstack/react-query";
import { MotionConfig } from "motion/react";
import { Toaster } from "sonner";
import dynamic from "next/dynamic";
import { useRouter } from "next/navigation";
import Login from "./login";
import { browseQueryString, readBrowseQuery } from "@/lib/browse-query";
import { http, csrf, type Session } from "@/lib/api";
import Welcome from "@/components/welcome";

const Market = dynamic(() => import("@/components/market"), {
  loading: () => (
    <p className="p-12 text-center" role="status">
      Opening marketplace…
    </p>
  ),
});
// A change of member (including a sign-in in another tab) always gets an empty private cache.
function MemberSession(props: React.ComponentProps<typeof Market>) {
  const [privateCache] = useState(
    () =>
      new QueryClient({
        defaultOptions: { queries: { retry: false, staleTime: 8000 } },
      }),
  );
  return (
    <QueryClientProvider client={privateCache}>
      <Market {...props} />
    </QueryClientProvider>
  );
}
type EntryProps = { page: "landing" | "login" | "home" };
function App({ page }: EntryProps) {
  const router = useRouter();
  const cache = useQueryClient();
  const session = useQuery<Session>({
    queryKey: ["session"],
    queryFn: async ({ signal }) =>
      (await http.get<Session>("/session", { signal })).data,
    refetchInterval: 30000,
  });
  const refresh = useCallback(async () => {
    await cache.invalidateQueries({ queryKey: ["session"] });
    return cache.getQueryData<Session>(["session"])?.user?.id;
  }, [cache]);
  useEffect(() => {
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
  }, [refresh]);
  async function changeUser(role?: string) {
    await csrf();
    const result = await http.post(role ? "/demo-login" : "/logout", { role });
    if (!role) window.history.replaceState(null, "", "/home");
    await cache.cancelQueries({ queryKey: ["session"] });
    cache.setQueryData(["session"], {
      user: role ? result.data : null,
      demo: session.data?.demo,
    });
    try {
      localStorage.setItem("phsar-session", String(Date.now()));
    } catch {}
  }
  const user = session.isError ? null : session.data?.user;
  useEffect(() => {
    if (session.isPending) return;
    const query = browseQueryString(
      readBrowseQuery(new URLSearchParams(location.search)),
    );
    if (user && page !== "home") router.replace("/home" + query);
    if (!user && page === "home") router.replace("/login" + query);
  }, [page, session.isPending, user, router]);
  if (page === "landing") return <Welcome />;
  if (page === "login" && !user)
    return <Login session={session} login={changeUser} />;
  if (page === "home" && user)
    return (
      <MemberSession
        key={user.id}
        user={user}
        suggestions={!!session.data?.category_suggestions}
        refreshSession={refresh}
        logout={() => changeUser()}
      />
    );
  return (
    <main id="main" className="p-12 text-center" role="status">
      Checking membership…
    </main>
  );
}
export default function MemberEntry(props: EntryProps) {
  const [client] = useState(
    () =>
      new QueryClient({
        defaultOptions: { queries: { retry: false, staleTime: 8000 } },
      }),
  );
  return (
    <QueryClientProvider client={client}>
      <MotionConfig reducedMotion="user">
        <App {...props} />
        <Toaster position="bottom-center" richColors />
      </MotionConfig>
    </QueryClientProvider>
  );
}
