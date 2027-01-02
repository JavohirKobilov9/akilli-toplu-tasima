"use client";

import { useCallback, useEffect, useState } from "react";
import { getUnreadCounts, logout } from "../../lib/api";
import { getNotifications, isExpired } from "../../lib/memberApi";
import { hasStaffSession, isStaff, MemberSession, openStaffPanel, readSession, writeSession } from "../../lib/memberSession";
import LiveMap from "../components/live-map";
import AuthForms from "./auth-forms";
import ComplaintDetail from "./complaint-detail";
import ComplaintForm, { ComplaintDraft, takeDraft } from "./complaint-form";
import ComplaintList from "./complaint-list";
import MyAccount from "../yonetim/account";
import ScheduleView from "../sefer-saatleri/schedule-view";
import Inbox from "./inbox";
import Notifications from "./notifications";
import panel from "../yonetim/admin-panel.module.css";

type Tab = "community" | "mine" | "new" | "messages" | "notifications" | "map" | "schedule" | "account";

const TABS: [Tab, string][] = [
  ["community", "Topluluk"],
  ["mine", "Şikayetlerim"],
  ["new", "Şikayet oluştur"],
  ["messages", "Mesajlarım"],
  ["notifications", "Bildirimler"],
  ["map", "Harita"],
  ["schedule", "Sefer saatleri"],
  ["account", "Hesabım"],
];

// Üye alanı. Giriş yapılmadan hiçbir şikayet isteği gönderilmez; sunucu da ayrıca engeller.
export default function MemberApp() {
  const [ready, setReady] = useState(false);
  const [session, setSession] = useState<MemberSession | null>(null);
  const [register, setRegister] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);
  const [tab, setTab] = useState<Tab>("community");
  const [openId, setOpenId] = useState<number | null>(null);
  // Asistanın hazırladığı şikayet taslağı (varsa form bununla açılır).
  const [draft, setDraft] = useState<ComplaintDraft | null>(null);
  const [unread, setUnread] = useState<Record<number, number>>({});
  const [notificationCount, setNotificationCount] = useState(0);

  useEffect(() => {
    const params = new URLSearchParams(window.location.search);
    const id = Number(params.get("id"));
    if (Number.isInteger(id) && id > 0) setOpenId(id);
    setRegister(params.has("kayit"));
    if (params.has("yeni")) {
      setTab("new");
      setDraft(takeDraft());
      window.history.replaceState(null, "", "/sikayetler");
    }
    const existing = readSession();
    // Personel vatandaş sekmelerini hiç görmez.
    if (existing && isStaff(existing.user)) { openStaffPanel(existing); return; }
    if (!existing && hasStaffSession()) { window.location.replace("/yonetim"); return; }
    setSession(existing);
    setReady(true);
  }, []);

  const enter = useCallback((next: MemberSession) => {
    if (isStaff(next.user)) { openStaffPanel(next); return; }
    writeSession(next);
    setNotice(null);
    setSession(next);
  }, []);

  const leave = useCallback((message: string | null) => {
    writeSession(null);
    setSession(null);
    setRegister(false);
    setOpenId(null);
    setTab("community");
    setUnread({});
    setNotificationCount(0);
    setNotice(message);
  }, []);

  // Herhangi bir istek 401 dönerse oturum kapatılır.
  const onError = useCallback((error: unknown) => {
    if (!isExpired(error)) return false;
    leave("Oturumun sona erdi. Lütfen tekrar giriş yap.");
    return true;
  }, [leave]);

  const token = session?.token ?? null;
  const refreshUnread = useCallback(() => {
    if (!token) return;
    getUnreadCounts(token).then(setUnread).catch(onError);
  }, [token, onError]);

  const refreshNotifications = useCallback(() => {
    if (!token) return;
    getNotifications(token).then((r) => setNotificationCount(r.unread)).catch(onError);
  }, [token, onError]);

  // Mesaj ve bildirim rozetleri sayfa açıkken kendiliğinden yenilenir.
  useEffect(() => {
    const refresh = () => { refreshUnread(); refreshNotifications(); };
    refresh();
    const timer = setInterval(() => { if (document.visibilityState === "visible") refresh(); }, 15000);
    return () => clearInterval(timer);
  }, [refreshUnread, refreshNotifications]);

  const open = useCallback((id: number | null) => {
    setOpenId(id);
    window.history.replaceState(null, "", id ? `/sikayetler?id=${id}` : "/sikayetler");
    window.scrollTo({ top: 0 });
  }, []);

  if (!ready) return null;
  if (!session) {
    const reason = openId ? "Şikayetleri görebilmek için kayıt olmanız gerekiyor." : null;
    return <AuthForms initialRegister={register} notice={notice ?? reason} onLogin={enter} />;
  }

  const unreadTotal = Object.values(unread).reduce((a, b) => a + b, 0);
  const shared = { token: session.token, onError };

  return (
    <main className={panel.page}>
      <header className={panel.top}>
        <div>
          <span className={panel.kicker}>BARTIN BELEDİYESİ · AKILLI TAŞIT</span>
          <h1>Şikayetler</h1>
        </div>
        <div className={panel.who}>
          <a className={panel.ghost} href="/">Ana sayfa</a>
          <span>{session.user.name}</span>
          <button type="button" className={panel.ghost} onClick={() => { void logout(session.token); leave(null); }}>
            Çıkış
          </button>
        </div>
      </header>

      <nav className={panel.tabs} style={{ flexWrap: "wrap" }} aria-label="Şikayet bölümleri">
        {TABS.map(([key, label]) => (
          <button key={key} type="button" className={`${panel.tab} ${!openId && tab === key ? panel.tabActive : ""}`}
            onClick={() => { open(null); setTab(key); }}>
            {label}
            {key === "messages" && unreadTotal > 0 && <span className={panel.tabBadge}>{unreadTotal}</span>}
            {key === "notifications" && notificationCount > 0 && (
              <span className={panel.tabBadge}>{notificationCount > 99 ? "99+" : notificationCount}</span>
            )}
          </button>
        ))}
      </nav>

      {openId ? (
        <ComplaintDetail key={openId} {...shared} userId={session.user.id} id={openId}
          onBack={() => open(null)}
          onDeleted={() => { open(null); setTab("mine"); }}
          onRead={refreshUnread} />
      ) : tab === "new" ? (
        <ComplaintForm {...shared} draft={draft} onCreated={(id) => { setTab("mine"); open(id); }} />
      ) : tab === "messages" ? (
        <Inbox {...shared} onOpenComplaint={open} onRead={refreshUnread} />
      ) : tab === "notifications" ? (
        <Notifications {...shared} unreadCount={notificationCount} onOpenComplaint={open} onChanged={refreshNotifications} />
      ) : tab === "schedule" ? (
        <ScheduleView embedded />
      ) : tab === "account" ? (
        <MyAccount token={session.token} onAccountClosed={(message) => leave(message)}
          onNameChange={(name) => { const next = { ...session, user: { ...session.user, name } }; writeSession(next); setSession(next); }} />
      ) : tab === "map" ? (
        <LiveMap onOpen={open} />
      ) : (
        <ComplaintList key={tab} {...shared} mine={tab === "mine"} unread={unread} onOpen={open} />
      )}
    </main>
  );
}
