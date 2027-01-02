// Üye (vatandaş) istekleri. Mobil uygulama ile aynı uçlar, alan adları ve kurallar.
import { ApiError, apiRequest as request, MapComplaint, User } from "./api";
import { Period, periodQuery } from "./period";

// Mobildeki şikayet formunun kategorileriyle birebir aynı olmalıdır (lib/screens/sikayet_olustur.dart).
export const CATEGORIES = [
  "Sefer Gecikmesi",
  "Araç Temizliği",
  "Şoför Davranışı",
  "Durak Sorunu",
  "Yoğunluk",
  "Güzergah Sorunu",
  "Diğer",
] as const;

export type MemberComplaint = {
  id: number;
  user_id: number | null;
  title: string;
  category: string;
  vehicle_plate?: string | null;
  description: string;
  status: string;
  created_at: string;
  latitude: string | number | null;
  longitude: string | number | null;
  line: { id: number; code: string; name: string } | null;
  stop: { id: number; name: string } | null;
  media_path: string | null;
  media_type: string | null;
  // Yalnızca topluluk listesi ve ayrıntı yanıtında gelir.
  user_display_name?: string;
  moderator_reply: string | null;
  resolution_note: string | null;
  resolution_state: string | null;
  // Yalnızca "Çözülenler" sekmesinde gelir.
  resolved_on?: string | null;
  resolution_days?: number | null;
  // "Ben de yaşıyorum" desteği (liste ve ayrıntıda gelir).
  support_count?: number;
  rating_score?: number | null;
  supported_by_me?: boolean;
};

export type CommunityTab = "current" | "resolved";
export type CommunityPeriod = Period;
export type CommunitySummary = { resolved_last_30_days: number; average_resolution_days: number | null };

// Çözümü kapanmış (onay beklemeyen) şikayet yalnızca okunur.
export const isClosed = (c: Pick<MemberComplaint, "status" | "resolution_state">) =>
  c.status === "Çözüldü" && c.resolution_state !== "pending";

export type Comment = {
  id: number;
  comment: string;
  user: { id: number | null; name: string };
  like_count: number;
  dislike_count: number;
  my_reaction: "like" | "dislike" | null;
  created_at: string;
};

export type Stop = { id: number; name: string };

type Pin = {
  id: number;
  category: string;
  latitude: string | number;
  longitude: string | number;
  line_code: string | null;
};

// Girişsiz de çalışan tek şikayet ucu: yalnızca pin çizmeye yetecek alanlar döner.
// period verilirse pinler şikayetin yazıldığı zamana göre süzülür.
export const getMapPins = (period: Period = "all") =>
  request<{ data: Pin[] }>(period === "all" ? "/map/complaints" : `/map/complaints?${periodQuery(period)}`, null).then((r): MapComplaint[] =>
    r.data.map((p) => ({
      id: p.id,
      category: p.category,
      latitude: p.latitude,
      longitude: p.longitude,
      line: p.line_code ? { code: p.line_code } : null,
    })),
  );

type AuthResult = { token: string; user: User };

export const memberLogin = (identifier: string, password: string) =>
  request<AuthResult>("/login", null, {
    method: "POST",
    body: JSON.stringify({ identifier, password, client: "site" }),
  });

export const memberRegister = (data: { name: string; email?: string; phone?: string; password: string }) =>
  request<AuthResult>("/register", null, { method: "POST", body: JSON.stringify({ ...data, client: "site" }) });

export const getCommunity = (token: string, tab: CommunityTab = "current", period: CommunityPeriod = "all") =>
  request<{ data: MemberComplaint[]; summary?: CommunitySummary }>(
    `/complaints?tab=${tab}${period === "all" ? "&period=all" : `&${periodQuery(period)}`}`, token,
  );

export const getMyComplaints = (token: string) =>
  request<{ data: MemberComplaint[] }>("/my-complaints", token).then((r) => r.data);

export const getComplaint = (token: string, id: number) =>
  request<{ data: MemberComplaint }>(`/complaints/${id}`, token).then((r) => r.data);

export const getLineStops = (lineId: number) =>
  request<{ data: Stop[] }>(`/lines/${lineId}/stops`, null).then((r) => r.data);

export const createComplaint = (token: string, form: FormData) =>
  request<{ data: { id: number } }>("/complaints", token, { method: "POST", body: form }).then((r) => r.data);

export const deleteComplaint = (token: string, id: number) =>
  request(`/complaints/${id}`, token, { method: "DELETE" });

export const answerResolution = (token: string, id: number, answer: "yes" | "no", comment?: string) =>
  request(`/complaints/${id}/resolution`, token, {
    method: "POST",
    body: JSON.stringify({ answer, ...(comment ? { comment } : {}) }),
  });

export const getComments = (token: string, id: number) =>
  request<{ data: Comment[] }>(`/complaints/${id}/comments`, token).then((r) => r.data);

export const addComment = (token: string, id: number, comment: string) =>
  request(`/complaints/${id}/comments`, token, { method: "POST", body: JSON.stringify({ comment }) });

export const reactToComment = (token: string, commentId: number, reaction: "like" | "dislike") =>
  request(`/comments/${commentId}/reaction`, token, { method: "POST", body: JSON.stringify({ reaction }) });

export const deleteComment = (token: string, commentId: number) =>
  request(`/comments/${commentId}`, token, { method: "DELETE" });

// Oturum süresi dolduysa çağıran ekran giriş sayfasına döner.
export const isExpired = (error: unknown) => error instanceof ApiError && error.status === 401;
export const errorText = (error: unknown, fallback: string) => (error instanceof ApiError ? error.message : fallback);

export type AppNotification = {
  id: number;
  complaint_id: number | null;
  title: string;
  message: string;
  status: string | null;
  read_at: string | null;
  created_at: string;
};

// Mobildeki bildirim listesiyle aynı uç: sayfa başına 30 kayıt ve okunmamış sayısı.
export const getNotifications = (token: string, page = 1) =>
  request<{ unread_count: number; data: { data: AppNotification[]; next_page_url: string | null } }>(
    `/notifications?page=${page}`, token,
  ).then((r) => ({ items: r.data.data, hasMore: r.data.next_page_url !== null, unread: r.unread_count }));

export const markNotificationRead = (token: string, id: number) =>
  request(`/notifications/${id}/read`, token, { method: "PATCH" });

// Formda aynı hat/kategorideki açık şikayetler: kullanıcı yenisini yazmak yerine destekleyebilir.
export type SimilarComplaint = {
  id: number;
  title: string;
  description: string;
  status: string;
  created_at: string;
  stop_name: string | null;
  same_stop: boolean;
  distance_m: number | null;
  support_count: number;
  supported_by_me: boolean;
  near: boolean;
};

export type SupportState = { support_count: number; supported_by_me: boolean };

export const getSimilar = (
  token: string,
  q: { lineId: string; category: string; stopId?: string; latitude?: number; longitude?: number },
) => {
  const p = new URLSearchParams({ line_id: q.lineId, category: q.category });
  if (q.stopId) p.set("stop_id", q.stopId);
  if (q.latitude !== undefined && q.longitude !== undefined) {
    p.set("latitude", String(q.latitude));
    p.set("longitude", String(q.longitude));
  }
  return request<{ data: SimilarComplaint[] }>(`/complaints/similar?${p}`, token).then((r) => r.data);
};

export const setSupport = (token: string, id: number, on: boolean) =>
  request<{ data: SupportState }>(`/complaints/${id}/support`, token, { method: on ? "POST" : "DELETE" }).then((r) => r.data);

export const suggestCategory = (token: string, text: string) =>
  request<{ data: { category: string | null; keyword: string | null } }>("/complaints/suggest-category", token, {
    method: "POST",
    body: JSON.stringify({ text }),
  }).then((r) => r.data);
