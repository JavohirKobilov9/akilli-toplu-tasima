// Web sitesi üye oturumu. Yönetim panelinden (admin_token) ayrı tutulur.
// Panelde olduğu gibi sekme kapanınca silinir (sessionStorage).
import type { User } from "./api";

const TOKEN_KEY = "member_token";
const USER_KEY = "member_user";

export type MemberSession = { token: string; user: User };

export function readSession(): MemberSession | null {
  try {
    const token = sessionStorage.getItem(TOKEN_KEY);
    const user = sessionStorage.getItem(USER_KEY);
    return token && user ? { token, user: JSON.parse(user) as User } : null;
  } catch {
    return null;
  }
}

export function writeSession(session: MemberSession | null) {
  try {
    if (session) {
      sessionStorage.setItem(TOKEN_KEY, session.token);
      sessionStorage.setItem(USER_KEY, JSON.stringify(session.user));
    } else {
      sessionStorage.removeItem(TOKEN_KEY);
      sessionStorage.removeItem(USER_KEY);
    }
  } catch {
    /* depolama kapalıysa oturum yalnızca açık sayfada tutulur */
  }
}

// ---- Personel ----
// Moderatör ve başyönetici vatandaş sayfasını kullanmaz; yönetim paneline gider.
export const isStaff = (user: User) => user.role === "admin" || user.role === "super_admin";

// Yönetim panelinin beklediği anahtarlar (bkz. app/yonetim/admin-panel.tsx).
export function openStaffPanel(session: MemberSession) {
  try {
    sessionStorage.setItem("admin_token", session.token);
    sessionStorage.setItem("admin_user", JSON.stringify(session.user));
  } catch {
    /* depolama kapalıysa panelde yeniden giriş istenir */
  }
  writeSession(null);
  window.location.replace("/yonetim");
}

export function hasStaffSession(): boolean {
  try {
    return sessionStorage.getItem("admin_token") !== null;
  } catch {
    return false;
  }
}
