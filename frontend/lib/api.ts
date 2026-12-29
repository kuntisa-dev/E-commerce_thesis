import axios from "axios";
import {
  type InfiniteData,
  type QueryClient,
  useInfiniteQuery,
  useQuery,
  useMutation,
  useQueryClient,
} from "@tanstack/react-query";
import { toast } from "sonner";

export type User = {
  id: number;
  name: string;
  role: string;
  department: string;
};
export type Poster = User & {
  major: string | null;
  study_year: number | null;
};
export type Member = Poster & { panel_access: boolean };

export function campusRole(role: string) {
  if (role === "student") return "Student" as const;
  if (role === "lecturer") return "Lecturer" as const;
  if (role === "staff") return "Staff" as const;
  return "Member" as const;
}

export function posterProfile(person: Poster) {
  const role = campusRole(person.role);
  if (role === "Student") {
    return {
      role,
      detail: [
        person.study_year ? "Year " + person.study_year : "",
        person.major?.trim(),
      ]
        .filter(Boolean)
        .join(" · "),
    } as const;
  }
  return { role, detail: person.department?.trim() } as const;
}

export type Session = {
  user: Member | null;
  demo: boolean;
  category_suggestions: boolean;
};
export type Listing = {
  id: number;
  title: string;
  description: string;
  type: "sale" | "donation";
  category: string;
  study_area?: string;
  study_areas?: string[];
  target_year?: number | null;
  study_area_manual?: boolean;
  condition: string;
  price: string | number | null;
  currency: string | null;
  quantity: number | null;
  available_quantity: number | null;
  location: string;
  collection_times: string | null;
  instructions: string | null;
  photos: string[];
  owner: Poster;
  blocked_by_me?: boolean;
  saved: boolean;
  created_at: string;
  status: string;
  moderation_status: "visible" | "removed";
  can_appeal: boolean;
};
export type Pickup = {
  location: string;
  collection_times: string;
  deadline_at: string;
};
export type RequestItem = {
  id: number;
  listing: Listing;
  requester: User;
  location: string | null;
  collection_times: string | null;
  deadline_at: string | null;
  pause_reason: string | null;
  proposal: Pickup | null;
  can_propose: boolean;
  can_accept: boolean;
  status: string;
  created_at: string;
};
export type MajorChoice = {
  name: string;
  aliases: string[];
  available: boolean;
};
export type Options = {
  study_areas?: Record<string, string[]>;
  profile_area?: string | null;
  area_limit?: number;
  major_directory?: MajorChoice[];
  categories: string[];
  majors: string[];
  study_years: number[];
  locations: string[];
  location_instructions?: Record<string, string>;
  category_ids: Record<string, number>;
};
export type Chat = {
  id: number;
  listing_id: number;
  title: string;
  other: User;
  other_online: boolean | null;
  last_message: string;
  status: string;
  blocked_by_me: boolean;
  can_message: boolean;
  updated_at: string;
};
export type Attachment = {
  type: "photo" | "text";
  name: string;
  size: number;
};
export type Message = {
  id: number;
  sender_id: number;
  body: string;
  voice_ms?: number | null;
  attachment?: Attachment | null;
  voice_peaks?: number[] | null;
  created_at: string;
};
export type Notice = {
  id: number;
  body: string;
  read_at: string | null;
  created_at: string;
  action: "mine" | "requests" | null;
  conversation_id: number | null;
  listing_id: number | null;
};

export const server =
  process.env.NEXT_PUBLIC_API_URL || "http://127.0.0.1:8000";
export const http = axios.create({
  baseURL: server + "/api",
  headers: { Accept: "application/json" },
  withCredentials: true,
  withXSRFToken: true,
  timeout: 20000,
});
export async function csrf() {
  await http.get(server + "/sanctum/csrf-cookie");
}
export function errorText(e: unknown) {
  if (axios.isAxiosError(e)) {
    if (e.response?.status === 429)
      return e.response.data?.message === "Too Many Attempts."
        ? "Too many requests. Wait a minute and try again."
        : String(
            e.response.data?.message || "Too many requests. Try again shortly.",
          );
    if (e.response?.status === 419)
      return "Session expired. Refresh this page and try again.";
    if (!e.response || e.response.status >= 500)
      return "Cannot reach the marketplace. Check your connection and try again.";
    return String(e.response.data.message || "This action is unavailable.");
  }
  return "Something went wrong. Please try again.";
}
export function useResource<T>(url: string, enabled = true, refresh = 0) {
  return useQuery<T>({
    queryKey: ["market", url],
    queryFn: async ({ signal }) => (await http.get<T>(url, { signal })).data,
    enabled,
    refetchInterval: refresh || false,
  });
}
// Every filter set has an independent cache. Refreshes re-read its pages in order.
export function usePagedResource<T extends { id: number }>(
  url: string,
  refresh: number,
  reverse = false,
) {
  const result = useInfiniteQuery({
    queryKey: ["market", "pages", url],
    initialPageParam: 1,
    queryFn: async ({ pageParam, signal }) => {
      const response = await http.get<T[]>(url, {
        params: pageParam === 1 ? undefined : { page: pageParam },
        signal,
      });
      return {
        rows: response.data,
        more: response.headers["x-has-more"] === "1",
      };
    },
    getNextPageParam: (last, _pages, number) =>
      last.more ? number + 1 : undefined,
    // Keep background traffic bounded when the member has expanded many pages.
    refetchInterval: (query) =>
      refresh ? refresh * (query.state.data?.pages.length ?? 1) : false,
    select: ({ pages }) => {
      // A new post can shift the boundary between two requests.
      const seen = new Set<number>();
      const unique = pages.map((page) =>
        page.rows.filter((item) => {
          if (seen.has(item.id)) return false;
          seen.add(item.id);
          return true;
        }),
      );
      return (reverse ? unique.reverse() : unique).flat();
    },
  });
  return result;
}

// Avoid replaying every expanded feed on a private activity event or chat send.
export function refreshActivity(
  client: QueryClient,
  paths = ["/notifications", "/requests", "/conversations", "/listings/"],
) {
  return client.invalidateQueries(
    {
      queryKey: ["market"],
      predicate: ({ queryKey }) =>
        paths.some((path) => String(queryKey.at(-1)).startsWith(path)),
    },
    { cancelRefetch: false },
  );
}

type ListingPages = InfiniteData<{ rows: Listing[]; more: boolean }>;

export function useFavorite(item: Listing) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: () =>
      http.request({
        method: item.saved ? "DELETE" : "POST",
        url: "/listings/" + item.id + "/favorite",
      }),
    onSuccess: async () => {
      // A save changes neither the order nor membership of a regular results page.
      const saved = !item.saved;
      const feeds = client
        .getQueryCache()
        .findAll({ queryKey: ["market", "pages"] });
      const detail = ["market", "/listings/" + item.id];
      await client.cancelQueries({ queryKey: detail });
      client.setQueryData<Listing>(
        detail,
        (current) => current && { ...current, saved },
      );
      for (const { queryKey } of feeds) {
        const url = String(queryKey[2]);
        if (!url.startsWith("/listings?")) continue;
        if (new URLSearchParams(url.split("?")[1]).get("scope") === "saved") {
          // Only this view can gain or lose a row. Re-evaluate its page boundaries.
          void client.invalidateQueries({ queryKey, exact: true });
          continue;
        }
        const cached = client.getQueryData<ListingPages>(queryKey);
        if (
          !cached?.pages.some((page) =>
            page.rows.some((row) => row.id === item.id),
          )
        )
          continue;
        await client.cancelQueries({ queryKey, exact: true });
        client.setQueryData<ListingPages>(
          queryKey,
          (current) =>
            current && {
              ...current,
              pages: current.pages.map((page) => ({
                ...page,
                rows: page.rows.map((row) =>
                  row.id === item.id ? { ...row, saved } : row,
                ),
              })),
            },
        );
      }
    },
    onError: (e) => toast.error(errorText(e)),
  });
}

export function useAction<T = void, Result = unknown>(
  action: (values: T) => Promise<Result>,
  onSuccess?: (result: Result) => void,
  refreshPaths?: string[],
) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: action,
    onSuccess: async (result) => {
      if (refreshPaths) await refreshActivity(client, refreshPaths);
      else await client.invalidateQueries({ queryKey: ["market"] });
      onSuccess?.(result);
    },
    onError: (e) => toast.error(errorText(e)),
  });
}
export function price(item: Listing) {
  if (item.type === "donation") return "Free";
  const amount = Number(item.price).toLocaleString("en-US", {
    maximumFractionDigits: 2,
  });
  return item.currency === "USD" ? "$" + amount : amount + " ៛";
}
export function stamp(value: string) {
  return new Date(value).toLocaleString("en-US", {
    timeZone: "Asia/Phnom_Penh",
    month: "short",
    day: "numeric",
    hour: "numeric",
    minute: "2-digit",
  });
}
