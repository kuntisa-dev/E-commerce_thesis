import axios from "axios";
import { useQuery, useMutation, useQueryClient } from "@tanstack/react-query";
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

export function posterDetails(person: Poster) {
  if (person.role === "student") {
    return (
      [
        person.study_year ? "Year " + person.study_year : "",
        person.major?.trim(),
      ]
        .filter(Boolean)
        .join(" · ") || "Student"
    );
  }
  const role = person.role === "lecturer" ? "Lecturer" : "Staff";
  return [role, person.department].filter(Boolean).join(" · ");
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
  last_message: string;
  status: string;
  blocked_by_me: boolean;
  can_message: boolean;
  updated_at: string;
};
export type Message = {
  id: number;
  sender_id: number;
  body: string;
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
export function useAction<T = void, Result = unknown>(
  action: (values: T) => Promise<Result>,
  onSuccess?: (result: Result) => void,
) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: action,
    onSuccess: async (result) => {
      await client.invalidateQueries({ queryKey: ["market"] });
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
