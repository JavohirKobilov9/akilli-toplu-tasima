// Laravel REST API istemcisi. Mobil uygulama ile aynı uçları kullanır.
const BASE = (process.env.NEXT_PUBLIC_API_BASE_URL ?? "http://127.0.0.1:8000/api").replace(/\/$/, "");

export const STATUSES = ["Beklemede", "İnceleniyor", "Çözüldü", "Reddedildi"] as const;
export type Status = (typeof STATUSES)[number];

export type User = { id: number; name: string; email: string | null; role: string };

export type Complaint = {
  id: number;
  title: string;
  category: string;
  vehicle_plate?: string | null;
  description: string;
  media_path: string | null;
  media_type: string | null;
  latitude: string | number | null;
  longitude: string | number | null;
  line: { id: number; code: string; name: string } | null;
  stop: { id: number; name: string } | null;
  status: Status;
  created_at: string;
  user_name: string;
  user_email: string | null;
  user_phone: string | null;
  is_guest: boolean;
  user_id: number | null;
  can_message: boolean;
  moderator_id: number | null;
  moderator_name: string | null;
  moderator_reply: string | null;
  updated_at: string;
  resolution_note: string | null;
  resolution_state: string | null;
  responsible_id: number | null;
  responsible_name: string | null;
  // "Ben de yaşıyorum" destek sayısı ve öncelik nedenleri (yalnızca açık şikayetlerde dolu).
  support_count?: number;
  rating_score?: number | null;
  urgent_reasons?: string[];
  // Asistandan "yetkili ile iletişime geç" ile açılan talep.
  is_support_request?: boolean;
};

export class ApiError extends Error {
  constructor(message: string, public status: number) {
    super(message);
  }
}

export async function apiRequest<T>(path: string, token: string | null, init: RequestInit = {}): Promise<T> {
  let res: Response;
  try {
    res = await fetch(`${BASE}${path}`, {
      ...init,
      headers: {
        Accept: "application/json",
        ...(init.body && !(init.body instanceof FormData) ? { "Content-Type": "application/json" } : {}),
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
      },
    });
  } catch {
    throw new ApiError("Sunucuya ulaşılamadı. API çalışıyor mu?", 0);
  }
  const body = await res.json().catch(() => ({}));
  if (!res.ok) {
    const firstError = body?.errors ? (Object.values(body.errors)[0] as string[])[0] : undefined;
    throw new ApiError(firstError ?? body?.message ?? `İstek başarısız (${res.status})`, res.status);
  }
  return body as T;
}

const request = apiRequest;

export const login = (identifier: string, password: string) =>
  request<{ token: string; user: User }>("/login", null, {
    method: "POST",
    // client: "web" → web girişi telefondaki oturumu kapatmaz.
    body: JSON.stringify({ identifier, password, client: "web" }),
  });

export const logout = (token: string) => request("/logout", token, { method: "POST" }).catch(() => undefined);

export const getAdminComplaints = (token: string) =>
  request<{ data: Complaint[] }>("/admin/complaints", token).then((r) => r.data);

// Asistandan gelen talepler (şikayet listesinde görünmez, ayrı sekmede yönetilir).
export const getAdminSupportRequests = (token: string) =>
  request<{ data: Complaint[] }>("/admin/complaints?support=1", token).then((r) => r.data);

export const updateStatus = (token: string, id: number, status: Status, resolutionNote?: string, reply?: string) =>
  request(`/complaints/${id}/status`, token, {
    method: "PATCH",
    body: JSON.stringify({
      status,
      ...(resolutionNote ? { resolution_note: resolutionNote } : {}),
      ...(reply ? { moderator_reply: reply } : {}),
    }),
  });

// Medya özel dosyadır; token ile çekilip geçici bir adrese çevrilir.
export async function fetchMediaUrl(token: string, id: number): Promise<string> {
  const res = await fetch(`${BASE}/complaints/${id}/media`, { headers: { Authorization: `Bearer ${token}` } });
  if (!res.ok) throw new ApiError("Dosya açılamadı.", res.status);
  return URL.createObjectURL(await res.blob());
}

// Haritada pin çizmek için gereken alanlar. Başlık ve durum yalnızca yönetim panelinde vardır;
// girişsiz pin ucu bunları göndermez.
export type MapComplaint = {
  id: number;
  title?: string;
  category: string;
  status?: string;
  latitude: string | number | null;
  longitude: string | number | null;
  line: { code: string } | null;
};

// Hat bilgisi herkese açıktır; giriş gerekmez.
export const getPublicLines = () =>
  request<{ data: AdminLine[] }>("/lines", null).then((r) => r.data);

export type AdminLine = {
  id: number;
  code: string;
  name: string;
  transport_type: string;
  start_point: string | null;
  end_point: string | null;
  is_active: boolean;
  // GeoJSON LineString: [boylam, enlem] çiftleri
  route_geometry: { type: string; coordinates: [number, number][] } | null;
  // Hattın sorumlu belediye personeli (yalnızca yönetici API'sinde gelir)
  responsible_user_id?: number | null;
  responsible?: { id: number; name: string } | null;
};

export const getAdminLines = (token: string) =>
  request<{ data: AdminLine[] }>("/admin/lines", token).then((r) => r.data);

export const updateLine = (
  token: string,
  id: number,
  data: Pick<AdminLine, "name" | "transport_type" | "start_point" | "end_point">,
) =>
  request<{ data: AdminLine }>(`/admin/lines/${id}`, token, { method: "PUT", body: JSON.stringify(data) }).then((r) => r.data);

export type ChatMessage = {
  id: number;
  body: string;
  sender_role: "user" | "staff";
  sender_name: string;
  is_mine: boolean;
  read_at: string | null;
  created_at: string;
};

// Şikayet eden ile personel arasındaki mesajlaşma. afterId verilirse yalnızca yeni mesajlar gelir.
export const getMessages = (token: string, complaintId: number, afterId = 0) =>
  request<{ data: ChatMessage[]; complaint?: ChatSummary }>(`/complaints/${complaintId}/messages?after_id=${afterId}`, token);

// Sohbetin üstünde sabit duran şikayet özeti.
export type ChatSummary = {
  id: number;
  title: string;
  category: string;
  status: string;
  description: string;
  created_at: string;
  line_code: string | null;
  line_name: string | null;
  stop_name: string | null;
  moderator_reply: string | null;
  media_type: string | null;
};

export const sendMessage = (token: string, complaintId: number, body: string) =>
  request<{ data: ChatMessage }>(`/complaints/${complaintId}/messages`, token, {
    method: "POST",
    body: JSON.stringify({ body }),
  }).then((r) => r.data);

export const getUnreadCounts = (token: string) =>
  request<{ data: { complaint_id: number; count: number }[] }>("/messages/unread", token).then((r) =>
    Object.fromEntries(r.data.map((x) => [x.complaint_id, x.count])) as Record<number, number>,
  );

export type Conversation = {
  complaint_id: number;
  title: string;
  status: string | null;
  is_guest: boolean;
  unread: number;
  last_body: string | null;
  last_sender_role: string | null;
  last_at: string | null;
};

// Mesajı olan şikayetlerin kutusu (en yeni mesaj üstte).
export const getConversations = (token: string) =>
  request<{ data: Conversation[] }>("/messages/conversations", token).then((r) => r.data);

export type TimelineEvent = {
  type: string;
  from_status: string | null;
  to_status: string | null;
  actor_name: string | null;
  // Çözüm notu ya da kullanıcının "çözülmedi" açıklaması
  note: string | null;
  created_at: string;
};

// Şikayet geçmişi (zaman çizelgesi); personel girişinde değiştiren kişinin adı da gelir.
export const getTimeline = (token: string, complaintId: number) =>
  request<{ data: TimelineEvent[] }>(`/complaints/${complaintId}/timeline`, token).then((r) => r.data);

export type StaffMember = { id: number; name: string; email: string | null; role: string; status: string };

export const getStaff = (token: string) =>
  request<{ data: StaffMember[] }>("/super-admin/admins", token).then((r) => r.data);

// Yalnızca Yönetici: bir hattın sorumlu personelini belirler (userId = null → sorumlusuz).
export const setLineResponsible = (token: string, lineId: number, userId: number | null) =>
  request<{ data: AdminLine }>(`/super-admin/lines/${lineId}/responsible`, token, {
    method: "PUT",
    body: JSON.stringify({ user_id: userId }),
  }).then((r) => r.data);

// Yalnızca Yönetici: hatları personele eşit bloklar halinde dağıtır.
export const distributeLines = (token: string) =>
  request<{ data: { user_id: number; name: string; lines: string[] }[] }>("/super-admin/lines/distribute-evenly", token, {
    method: "POST",
  }).then((r) => r.data);

export type InternalNote = {
  id: number;
  body: string;
  author_name: string;
  is_mine: boolean;
  created_at: string;
};

// Dahili notlar: yalnızca belediye personeli görür, şikayet edene gösterilmez.
export const getNotes = (token: string, complaintId: number) =>
  request<{ data: InternalNote[] }>(`/complaints/${complaintId}/notes`, token).then((r) => r.data);

export const addNote = (token: string, complaintId: number, body: string) =>
  request<{ data: InternalNote }>(`/complaints/${complaintId}/notes`, token, {
    method: "POST",
    body: JSON.stringify({ body }),
  }).then((r) => r.data);

export const deleteNote = (token: string, noteId: number) =>
  request(`/notes/${noteId}`, token, { method: "DELETE" });

export type Account = User & {
  phone: string | null;
  profile_photo_url?: string | null;
  created_at: string | null;
};

// Giriş yapan kişinin güncel hesap bilgileri.
export const getMe = (token: string) => request<{ user: Account }>("/me", token).then((r) => r.user);

// Profil bilgisi güncelleme (API yalnızca ad soyad değişikliğine izin verir).
export const updateProfileName = (token: string, name: string) =>
  request<{ user: Account }>("/profile", token, { method: "PATCH", body: JSON.stringify({ name }) }).then((r) => r.user);

// Yolcu: hesabı dondur (90 gün içinde girişte açılır) ya da kalıcı sil. İkisi de mevcut şifreyi ister.
export const freezeAccount = (token: string, password: string) =>
  request<{ message: string }>("/account/freeze", token, { method: "POST", body: JSON.stringify({ password }) });

export const deleteAccount = (token: string, password: string) =>
  request<{ message: string }>("/account", token, { method: "DELETE", body: JSON.stringify({ password }) });

export const changePassword = (token: string, current: string, password: string, confirmation: string) =>
  request<{ message: string }>("/change-password", token, {
    method: "POST",
    body: JSON.stringify({ current_password: current, password, password_confirmation: confirmation }),
  });

// Telefon bir giriş bilgisidir; değiştirmek için mevcut şifre gerekir.
export const updatePhone = (token: string, name: string, phone: string, currentPassword: string) =>
  request<{ user: Account }>("/profile", token, {
    method: "PATCH",
    body: JSON.stringify({ name, phone, current_password: currentPassword }),
  }).then((r) => r.user);

// E-posta değişikliği: yeni adrese 6 haneli kod gönderilir, kod doğrulanınca değişir.
export const requestEmailCode = (token: string, email: string, currentPassword: string) =>
  request<{ message: string }>("/profile/email/request-code", token, {
    method: "POST",
    body: JSON.stringify({ email, current_password: currentPassword }),
  });

export const confirmEmailCode = (token: string, code: string) =>
  request<{ message: string; user: Account }>("/profile/email/confirm", token, {
    method: "POST",
    body: JSON.stringify({ code }),
  });

export const uploadPhoto = (token: string, file: File) => {
  const form = new FormData();
  form.append("photo", file);
  return request<{ user: Account }>("/profile/photo", token, { method: "POST", body: form }).then((r) => r.user);
};

export const deletePhoto = (token: string) =>
  request<{ user: Account }>("/profile/photo", token, { method: "DELETE" }).then((r) => r.user);

// ---- Personel yönetimi ----
export const createStaff = (token: string, data: { name: string; email: string; password: string; password_confirmation: string }) =>
  request<{ data: StaffMember }>("/super-admin/admins", token, { method: "POST", body: JSON.stringify(data) });

export const updateStaff = (token: string, id: number, data: { name: string; email: string }) =>
  request(`/super-admin/admins/${id}`, token, { method: "PATCH", body: JSON.stringify(data) });

export const revokeStaff = (token: string, id: number) =>
  request(`/super-admin/admins/${id}/revoke`, token, { method: "PATCH" });

export type RegularUser = { id: number; name: string; email: string | null; role: string };

export const getRegularUsers = (token: string) =>
  request<{ data: RegularUser[] }>("/super-admin/users", token).then((r) => r.data);

export const promoteUser = (token: string, id: number) =>
  request(`/super-admin/users/${id}/promote`, token, { method: "PATCH" });

// Durumu değiştirmeden şikayet edene resmi yanıt yazar.
export const saveReply = (token: string, id: number, reply: string) =>
  request(`/complaints/${id}/reply`, token, { method: "PATCH", body: JSON.stringify({ moderator_reply: reply }) });

export const disableStaff = (token: string, id: number) =>
  request(`/super-admin/admins/${id}/disable`, token, { method: "PATCH" });

export const enableStaff = (token: string, id: number) =>
  request(`/super-admin/admins/${id}/enable`, token, { method: "PATCH" });

// Şifre sıfırlama (giriş gerektirmez). Mobil uygulama ile aynı uçlar.
export const requestResetCode = (identifier: string) =>
  request<{ message: string }>("/forgot-password/request-code", null, {
    method: "POST",
    body: JSON.stringify({ identifier }),
  });

export const resetPassword = (identifier: string, code: string, password: string, confirmation: string) =>
  request<{ message: string }>("/forgot-password/reset", null, {
    method: "POST",
    body: JSON.stringify({ identifier, code, password, password_confirmation: confirmation }),
  });
