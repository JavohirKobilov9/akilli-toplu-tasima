// Moderatör puanlama ve rozet istekleri.
import { apiRequest as request } from "./api";

export type RatingState = {
  can_rate: boolean;
  rating: { score: number; comment: string | null } | null;
  moderator: { name: string; badges: string[] } | null;
};

export type Badge = { key: string; name: string; description: string; earned: boolean; progress: string };

export type Performance = {
  rating_count: number;
  average: number | null;
  distribution: { score: number; count: number }[];
  confirmed_resolutions: number;
  average_first_reply_hours: number | null;
  badges: Badge[];
};

// Moderatörün gördüğü değerlendirmeler anonimdir (kim / hangi şikayet yok).
export type MyPerformance = Performance & {
  recent: { score: number; comment: string | null; rated_on: string }[];
};

// Başyönetici değerlendirmenin ayrıntısını görür.
export type DetailedRating = {
  complaint_id: number; complaint_title: string | null; user_name: string;
  score: number; comment: string | null; rated_at: string;
};

export type ModeratorOverview = Performance & { id: number; name: string; active: boolean; recent: DetailedRating[] };

export const getRating = (token: string, complaintId: number) =>
  request<{ data: RatingState }>(`/complaints/${complaintId}/rating`, token).then((r) => r.data);

export const saveRating = (token: string, complaintId: number, score: number, comment: string) =>
  request<{ data: RatingState }>(`/complaints/${complaintId}/rating`, token, {
    method: "POST",
    body: JSON.stringify({ score, ...(comment ? { comment } : {}) }),
  }).then((r) => r.data);

export const getMyPerformance = (token: string) =>
  request<{ data: MyPerformance }>("/moderator/performance", token).then((r) => r.data);

export const getModeratorOverview = (token: string) =>
  request<{ data: ModeratorOverview[] }>("/super-admin/moderator-performance", token).then((r) => r.data);
