"use client";

import { useCallback, useEffect, useMemo, useState } from "react";
import {
  AdminLine, ApiError, Complaint, STATUSES, Status, StaffMember, User, getStaff,
  fetchMediaUrl, getAdminComplaints, getAdminLines, getAdminSupportRequests, getUnreadCounts, login, logout, updateStatus,
} from "../../lib/api";
import ComplaintMap from "../components/complaint-map";
import PeriodSelect from "../components/period-select";
import { countText, Period, withinPeriod } from "../../lib/period";
import PasswordReset from "../components/password-reset";
import LineManager from "./line-manager";
import Messages from "./messages";
import Notes from "./notes";
import MyAccount from "./account";
import StaffManager from "./staff-manager";
import Conversations from "./conversations";
import PerformancePanel from "./performance";
import AssistantManager from "./assistant-manager";
import SupportRequests from "./support-requests";
import { formatPlate } from "../../lib/plate";
import AnalyticsPanel from "./analytics";
import Timeline from "./timeline";
import ReplyBox from "./reply-box";
import styles from "./admin-panel.module.css";

const TOKEN_KEY = "admin_token";
const USER_KEY = "admin_user";
const PAGE_SIZE = 15;

const lineLabel = (c: Complaint) => (c.line ? `${c.line.code} · ${c.line.name}` : "Hat yok");
const formatDate = (iso: string) =>
  new Date(iso).toLocaleString("tr-TR", { day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit" });

function countBy(items: Complaint[], key: (c: Complaint) => string) {
  const map = new Map<string, number>();
  items.forEach((c) => map.set(key(c), (map.get(key(c)) ?? 0) + 1));
  return [...map.entries()].sort((a, b) => b[1] - a[1]);
}

export default function AdminPanel() {
  const [token, setToken] = useState<string | null>(null);
  const [user, setUser] = useState<User | null>(null);
  const [ready, setReady] = useState(false);

  // Oturum sekme kapanınca silinsin diye sessionStorage kullanılır.
  useEffect(() => {
    try {
      const t = sessionStorage.getItem(TOKEN_KEY);
      const u = sessionStorage.getItem(USER_KEY);
      if (t && u) { setToken(t); setUser(JSON.parse(u)); }
    } catch { /* depolama kapalıysa giriş ekranı açılır */ }
    setReady(true);
  }, []);

  const signOut = useCallback(() => {
    if (token) void logout(token);
    try { sessionStorage.removeItem(TOKEN_KEY); sessionStorage.removeItem(USER_KEY); } catch { /* yoksay */ }
    setToken(null); setUser(null);
  }, [token]);

  if (!ready) return null;
  if (!token || !user) {
    return <LoginForm onLogin={(t, u) => {
      try { sessionStorage.setItem(TOKEN_KEY, t); sessionStorage.setItem(USER_KEY, JSON.stringify(u)); } catch { /* yoksay */ }
      setToken(t); setUser(u);
    }} />;
  }
  // Hesabım sekmesinde ad değişince üstteki ad da güncellenir.
  const renameUser = (name: string) => {
    const updated = { ...user, name };
    try { sessionStorage.setItem(USER_KEY, JSON.stringify(updated)); } catch { /* yoksay */ }
    setUser(updated);
  };
  return <Dashboard token={token} user={user} onSignOut={signOut} onNameChange={renameUser} />;
}

function LoginForm({ onLogin }: { onLogin: (token: string, user: User) => void }) {
  const [identifier, setIdentifier] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [reset, setReset] = useState<{ reason: string | null } | null>(null);
  const [done, setDone] = useState<string | null>(null);

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setBusy(true); setError(null); setDone(null);
    try {
      const { token, user } = await login(identifier.trim(), password);
      if (!["admin", "super_admin"].includes(user.role)) {
        await logout(token);
        setError("Bu panel yalnızca moderatör ve yöneticiler içindir.");
        return;
      }
      onLogin(token, user);
    } catch (err) {
      if (err instanceof ApiError && err.status === 423) {
        setPassword("");
        setReset({ reason: err.message });
      } else {
        setError(err instanceof ApiError ? err.message : "Giriş yapılamadı.");
      }
    } finally {
      setBusy(false);
    }
  }

  if (reset) {
    return (
      <PasswordReset initialIdentifier={identifier} notice={reset.reason}
        onCancel={() => setReset(null)}
        onDone={(value) => {
          setReset(null);
          setIdentifier(value);
          setPassword("");
          setError(null);
          setDone("Şifreniz başarıyla yenilendi. Yeni şifrenle giriş yapabilirsin.");
        }} />
    );
  }

  return (
    <main className={styles.loginWrap}>
      <form className={styles.loginCard} onSubmit={submit}>
        <span className={styles.kicker}>BARTIN BELEDİYESİ · AKILLI TAŞIT</span>
        <h1>Yönetim Paneli</h1>
        <p>Moderatör ya da başyönetici hesabınla giriş yap.</p>
        <label>E-posta veya telefon
          <input value={identifier} onChange={(e) => setIdentifier(e.target.value)} autoComplete="username" required />
        </label>
        <label>Şifre
          <input type="password" value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="current-password" required />
        </label>
        {done && <div className={styles.success} role="status">{done}</div>}
        {error && <div className={styles.error} role="alert">{error}</div>}
        <button type="submit" disabled={busy}>{busy ? "Giriş yapılıyor…" : "Giriş yap"}</button>
        <button type="button" className={styles.linkButton} onClick={() => { setError(null); setReset({ reason: null }); }}>
          Şifremi unuttum
        </button>
      </form>
    </main>
  );
}

function Dashboard({ token, user, onSignOut, onNameChange }: {
  token: string; user: User; onSignOut: () => void; onNameChange: (name: string) => void;
}) {
  const [items, setItems] = useState<Complaint[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [statusF, setStatusF] = useState("");
  const [lineF, setLineF] = useState("");
  const [categoryF, setCategoryF] = useState("");
  const [periodF, setPeriodF] = useState<Period>("all");
  const [urgentOnly, setUrgentOnly] = useState(false);
  // Çözüldü / Reddedildi seçilince açılan not penceresi.
  const [statusDialog, setStatusDialog] = useState<{ id: number; status: Status; title: string; text: string } | null>(null);
  const [mapPeriod, setMapPeriod] = useState<Period>("all");
  const [query, setQuery] = useState("");
  const [page, setPage] = useState(1);
  const [openId, setOpenId] = useState<number | null>(null);
  const [tab, setTab] = useState<"complaints" | "analytics" | "map" | "lines" | "messages" | "performance" | "assistant" | "requests" | "staff" | "account">("complaints");
  const [adminLines, setAdminLines] = useState<AdminLine[]>([]);
  const [unreadTotal, setUnreadTotal] = useState(0);
  // Cevap bekleyen asistan talepleri (sekmedeki rozet).
  const [openRequests, setOpenRequests] = useState(0);
  const [staff, setStaff] = useState<StaffMember[]>([]);
  // Moderatör varsayılan olarak yalnızca kendi hatlarını (ve sorumlusuz hatları) görür; başyönetici hepsini.
  const [mineOnly, setMineOnly] = useState(user.role !== "super_admin");

  // Okunmamış mesaj sayısı (sekmedeki rozet) birkaç on saniyede bir güncellenir.
  useEffect(() => {
    let cancelled = false;
    const poll = () => {
      getUnreadCounts(token)
        .then((m) => { if (!cancelled) setUnreadTotal(Object.values(m).reduce((a, b) => a + b, 0)); })
        .catch(() => undefined);
      // Bekleyen asistan talebi sayısı (sekme rozeti).
      getAdminSupportRequests(token)
        .then((r) => { if (!cancelled) setOpenRequests(r.filter((c) => c.status === "Beklemede" || c.status === "İnceleniyor").length); })
        .catch(() => undefined);
    };
    void poll();
    const t = setInterval(() => { if (document.visibilityState === "visible") void poll(); }, 15000);
    return () => { cancelled = true; clearInterval(t); };
  }, [token]);

  const load = useCallback(async () => {
    setLoading(true); setError(null);
    try {
      const [complaints, lineList] = await Promise.all([getAdminComplaints(token), getAdminLines(token)]);
      setItems(complaints);
      setAdminLines(lineList);
      getStaff(token).then(setStaff).catch(() => undefined);
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) { onSignOut(); return; }
      setError(err instanceof ApiError ? err.message : "Veriler alınamadı.");
    } finally {
      setLoading(false);
    }
  }, [token, onSignOut]);

  useEffect(() => { void load(); }, [load]);

  const lines = useMemo(() => [...new Set(items.map(lineLabel))].sort(), [items]);
  const categories = useMemo(() => [...new Set(items.map((c) => c.category))].sort(), [items]);

  const filtered = useMemo(() => {
    const q = query.trim().toLowerCase();
    // Plaka araması: "74 abc 123" yazımı saklanan "74ABC123" ile eşleşir.
    const plateQuery = q.replace(/[\s.\-_]+/g, "");
    return items.filter((c) =>
      (!statusF || c.status === statusF) &&
      (!mineOnly || c.responsible_id == null || c.responsible_id === user.id) &&
      (!lineF || lineLabel(c) === lineF) &&
      (!categoryF || c.category === categoryF) &&
      withinPeriod(c.created_at, periodF) &&
      (!urgentOnly || (c.urgent_reasons?.length ?? 0) > 0) &&
      (!q || `${c.title} ${c.description} ${c.user_name}`.toLowerCase().includes(q) || (plateQuery.length >= 2 && (c.vehicle_plate ?? "").toLowerCase().includes(plateQuery))));
  }, [items, statusF, lineF, categoryF, periodF, urgentOnly, query, mineOnly, user.id]);

  const mapItems = useMemo(() => items.filter((c) => withinPeriod(c.created_at, mapPeriod)), [items, mapPeriod]);

  const pageCount = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE));
  const current = Math.min(page, pageCount);
  const visible = filtered.slice((current - 1) * PAGE_SIZE, current * PAGE_SIZE);

  // Listeyi "Yükleniyor" göstermeden tazeler (yanıt, moderatör ve geçmiş güncellensin).
  const refresh = useCallback(async () => {
    try {
      setItems(await getAdminComplaints(token));
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) { onSignOut(); return; }
      setError(err instanceof ApiError ? err.message : "Veriler alınamadı.");
    }
  }, [token, onSignOut]);

  // Çözüldü için çözüm notu, Reddedildi için gerekçe zorunludur; ikisi de şikayet edene gösterilir.
  // Metin panelin kendi penceresinde istenir (tarayıcının prompt kutusu yerine).
  function changeStatus(id: number, status: Status) {
    if (status === "Çözüldü" || status === "Reddedildi") {
      const complaint = items.find((c) => c.id === id);
      setStatusDialog({
        id, status,
        title: complaint?.title ?? "",
        text: status === "Çözüldü" ? (complaint?.moderator_reply ?? "").slice(0, 500) : "",
      });
      return;
    }
    void applyStatus(id, status);
  }

  async function applyStatus(id: number, status: Status, note?: string, reply?: string) {
    const before = items;
    setError(null);
    setItems((list) => list.map((c) => (c.id === id ? { ...c, status } : c)));
    try {
      await updateStatus(token, id, status, note, reply);
      await refresh();
    } catch (err) {
      setItems(before);
      setError(err instanceof ApiError ? err.message : "Durum güncellenemedi.");
    }
  }

  const byCategory = countBy(items, (c) => c.category).slice(0, 7);
  const byLine = countBy(items, lineLabel).slice(0, 7);

  return (
    <div className={styles.page}>
      {statusDialog && (
        <StatusNoteDialog dialog={statusDialog} onChange={(text) => setStatusDialog({ ...statusDialog, text })}
          onCancel={() => setStatusDialog(null)}
          onSave={() => {
            const { id, status, text } = statusDialog;
            setStatusDialog(null);
            void (status === "Reddedildi" ? applyStatus(id, status, undefined, text.trim()) : applyStatus(id, status, text.trim()));
          }} />
      )}
      <header className={styles.top}>
        <div><span className={styles.kicker}>BARTIN BELEDİYESİ · AKILLI TAŞIT</span><h1>Yönetim Paneli</h1></div>
        <div className={styles.who}>
          <button className={styles.nameLink} onClick={() => setTab("account")} title="Hesap bilgilerim">
            {user.name} <small>({user.role === "super_admin" ? "Başyönetici" : "Moderatör"})</small>
          </button>
          <button className={styles.ghost} onClick={() => void load()}>Yenile</button>
          <button className={styles.ghost} onClick={onSignOut}>Çıkış</button>
        </div>
      </header>

      {error && <div className={styles.error} role="alert">{error}</div>}

      <div className={styles.tabs} role="tablist" aria-label="Bölümler">
        {([["complaints", "Şikayetler"], ["analytics", "Analiz"], ["messages", "Mesajlar"], ["requests", "Asistan Talepleri"], ["performance", "Puan ve Rozetler"], ["map", "Harita"], ["lines", "Hatlar"], ["assistant", "Asistan"], ["staff", "Moderatör Yönetimi"], ["account", "Hesabım"]] as const).filter(([id]) => (id !== "staff" && id !== "assistant") || user.role === "super_admin").map(([id, label]) => (
          <button key={id} role="tab" aria-selected={tab === id} className={`${styles.tab} ${tab === id ? styles.tabActive : ""}`} onClick={() => setTab(id)}>
            {label}{id === "messages" && unreadTotal > 0 && <span className={styles.tabBadge}>{unreadTotal}</span>}{id === "requests" && openRequests > 0 && <span className={styles.tabBadge}>{openRequests}</span>}
          </button>
        ))}
      </div>

      {tab === "messages" && (
        <Conversations token={token} onUnread={setUnreadTotal}
          // Moderatöre kendi hatlarındaki (ve sorumlusuz hatlardaki) şikayetler önerilir.
          candidates={items.filter((c) => c.can_message &&
            (user.role === "super_admin" || c.responsible_id == null || c.responsible_id === user.id))} />
      )}
      {tab === "requests" && <SupportRequests token={token} onOpenCount={setOpenRequests} />}
      {tab === "analytics" && <AnalyticsPanel token={token} />}
      {tab === "performance" && <PerformancePanel token={token} manager={user.role === "super_admin"} />}
      {tab === "assistant" && user.role === "super_admin" && <AssistantManager token={token} />}
      {tab === "account" && <MyAccount token={token} lines={adminLines} onNameChange={onNameChange} />}
      {tab === "staff" && user.role === "super_admin" && <StaffManager token={token} isManager onChanged={() => void load()} />}
      {tab === "map" && (<>
        <section className={styles.filters} aria-label="Harita filtresi">
          <PeriodSelect value={mapPeriod} onChange={setMapPeriod} label="Pinlerin zaman aralığı" />
        </section>
        <ComplaintMap complaints={mapItems} lines={adminLines} />
      </>)}
      {tab === "lines" && (
        <LineManager token={token} lines={adminLines} staff={staff} isManager={user.role === "super_admin"} onReload={() => void load()}
          onChange={(line) => setAdminLines((list) => list.map((l) => (l.id === line.id ? line : l)))} />
      )}

      {tab === "complaints" && (<>
      <section className={styles.stats} aria-label="Özet">
        <div className={styles.stat}><b>{items.length}</b><span>Toplam şikayet</span></div>
        {STATUSES.map((s) => (
          <div key={s} className={`${styles.stat} ${styles[`s${STATUSES.indexOf(s)}`]}`}>
            <b>{items.filter((c) => c.status === s).length}</b><span>{s}</span>
          </div>
        ))}
      </section>

      <section className={styles.charts}>
        <Bars title="Kategoriye göre" rows={byCategory} total={items.length} />
        <Bars title="Hatta göre (ilk 7)" rows={byLine} total={items.length} />
      </section>

      <section className={styles.filters} aria-label="Filtreler">
        <input placeholder="Ara: başlık, açıklama, kullanıcı" value={query} onChange={(e) => { setQuery(e.target.value); setPage(1); }} />
        <select value={mineOnly ? "mine" : "all"} onChange={(e) => { setMineOnly(e.target.value === "mine"); setPage(1); }} aria-label="Kapsam">
          <option value="mine">Hatlarım</option><option value="all">Tüm hatlar (kapsam)</option>
        </select>
        <select value={statusF} onChange={(e) => { setStatusF(e.target.value); setPage(1); }}>
          <option value="">Tüm durumlar</option>{STATUSES.map((s) => <option key={s}>{s}</option>)}
        </select>
        <select value={lineF} onChange={(e) => { setLineF(e.target.value); setPage(1); }}>
          <option value="">Tüm hatlar</option>{lines.map((l) => <option key={l}>{l}</option>)}
        </select>
        <select value={categoryF} onChange={(e) => { setCategoryF(e.target.value); setPage(1); }}>
          <option value="">Tüm kategoriler</option>{categories.map((c) => <option key={c}>{c}</option>)}
        </select>
        <PeriodSelect value={periodF} onChange={(p) => { setPeriodF(p); setPage(1); }} label="Şikayetin geldiği zaman" />
        <label className={styles.checkLabel}>
          <input type="checkbox" checked={urgentOnly} onChange={(e) => { setUrgentOnly(e.target.checked); setPage(1); }} />
          Yalnızca öncelikliler ({items.filter((c) => (c.urgent_reasons?.length ?? 0) > 0).length})
        </label>
      </section>
      {!loading && <p className={styles.resultCount} role="status">{countText(filtered.length, periodF)}</p>}

      <div className={styles.tableWrap}>
        <table>
          <thead><tr><th>#</th><th>Başlık</th><th>Kategori</th><th>Hat</th><th>Kullanıcı</th><th>Tarih</th><th>Durum</th></tr></thead>
          <tbody>
            {loading && <tr><td colSpan={7} className={styles.empty}>Yükleniyor…</td></tr>}
            {!loading && visible.length === 0 && <tr><td colSpan={7} className={styles.empty}>Bu filtrelerde şikayet yok.</td></tr>}
            {visible.map((c) => (
              <ComplaintRow key={c.id} c={c} token={token} isManager={user.role === "super_admin"} open={openId === c.id}
                onToggle={() => setOpenId(openId === c.id ? null : c.id)} onStatus={(s) => changeStatus(c.id, s)}
                onChanged={() => void refresh()} />
            ))}
          </tbody>
        </table>
      </div>

      <nav className={styles.pager} aria-label="Sayfalar">
        <button className={styles.ghost} disabled={current <= 1} onClick={() => setPage(current - 1)}>Önceki</button>
        <span>{current} / {pageCount} · {filtered.length} kayıt</span>
        <button className={styles.ghost} disabled={current >= pageCount} onClick={() => setPage(current + 1)}>Sonraki</button>
      </nav>
      </>)}
    </div>
  );
}

function Bars({ title, rows, total }: { title: string; rows: [string, number][]; total: number }) {
  return (
    <div className={styles.card}>
      <h2>{title}</h2>
      {rows.length === 0 && <p className={styles.muted}>Veri yok.</p>}
      {rows.map(([label, n]) => (
        <div key={label} className={styles.barRow}>
          <span title={label}>{label}</span>
          <div className={styles.bar}><i style={{ width: `${total ? (n / total) * 100 : 0}%` }} /></div>
          <b>{n}</b>
        </div>
      ))}
    </div>
  );
}

function ComplaintRow({ c, token, isManager, open, onToggle, onStatus, onChanged }: {
  c: Complaint; token: string; isManager: boolean; open: boolean; onToggle: () => void; onStatus: (s: Status) => void;
  onChanged: () => void;
}) {
  return (
    <>
      <tr className={styles.row} onClick={onToggle}>
        <td>{c.id}</td>
        <td>
          {c.title}
          {(c.urgent_reasons?.length ?? 0) > 0 && (
            <><br /><span className={styles.urgent} title={`Öncelik nedeni: ${c.urgent_reasons!.join(", ")}`}>
              ⚠ Öncelikli · {c.urgent_reasons!.join(", ")}
            </span></>
          )}
          {c.rating_score != null && <><br /><small className={styles.muted}>★ {c.rating_score}/5 çözüm puanı</small></>}
          {!!c.support_count && !(c.urgent_reasons ?? []).some((r) => r.includes("destekledi")) && (
            <><br /><small className={styles.muted}>{c.support_count} kişi destekledi</small></>
          )}
        </td>
        <td>{c.category}</td>
        <td>{lineLabel(c)}{c.responsible_name && <><br /><small className={styles.muted}>Sorumlu: {c.responsible_name}</small></>}</td>
        <td>{c.user_name}{c.is_guest ? " (misafir)" : ""}</td>
        <td>{formatDate(c.created_at)}</td>
        <td onClick={(e) => e.stopPropagation()}>
          <select className={`${styles.status} ${styles[`s${STATUSES.indexOf(c.status)}`]}`} value={c.status}
            onChange={(e) => onStatus(e.target.value as Status)} aria-label={`Şikayet ${c.id} durumu`}>
            {STATUSES.map((s) => <option key={s}>{s}</option>)}
          </select>
        </td>
      </tr>
      {open && <tr><td colSpan={7} className={styles.detail}><Detail c={c} token={token} isManager={isManager} onChanged={onChanged} /></td></tr>}
    </>
  );
}

function Detail({ c, token, isManager, onChanged }: {
  c: Complaint; token: string; isManager: boolean; onChanged: () => void;
}) {
  const [mediaUrl, setMediaUrl] = useState<string | null>(null);
  const [mediaError, setMediaError] = useState(false);

  useEffect(() => {
    if (!c.media_path) return;
    let url: string | null = null;
    let cancelled = false;
    fetchMediaUrl(token, c.id)
      .then((u) => { if (cancelled) URL.revokeObjectURL(u); else { url = u; setMediaUrl(u); } })
      .catch(() => setMediaError(true));
    return () => { cancelled = true; if (url) URL.revokeObjectURL(url); };
  }, [c.id, c.media_path, token]);

  const hasLocation = c.latitude != null && c.longitude != null;
  return (
    <div className={styles.detailGrid}>
      <div>
        <p>{c.description}</p>
        <dl>
          <dt>İlgilenen</dt><dd>{c.moderator_name ?? "Henüz kimse işlem yapmadı"}</dd>
          <dt>Son güncelleme</dt><dd>{formatDate(c.updated_at)}</dd>
          {c.stop && (<><dt>Durak</dt><dd>{c.stop.name}</dd></>)}
          {c.vehicle_plate && (<><dt>Araç plakası</dt><dd>{formatPlate(c.vehicle_plate)}</dd></>)}
          {c.resolution_note && (<><dt>Çözüm notu</dt><dd>{c.resolution_note}</dd></>)}
          {c.status === "Çözüldü" && c.resolution_state && (
            <><dt>Kullanıcı onayı</dt><dd>{{ pending: "Bekleniyor", confirmed: "Onayladı", auto_closed: "7 gün yanıt gelmedi, kapandı" }[c.resolution_state] ?? "-"}</dd></>
          )}
          {c.rating_score != null && (<><dt>Çözüm puanı</dt><dd>★ {c.rating_score}/5</dd></>)}
          {c.user_email && (<><dt>E-posta</dt><dd>{c.user_email}</dd></>)}
          {c.user_phone && (<><dt>Telefon</dt><dd>{c.user_phone}</dd></>)}
          {hasLocation && (<><dt>Konum</dt><dd>
            <a href={`https://www.openstreetmap.org/?mlat=${c.latitude}&mlon=${c.longitude}#map=17/${c.latitude}/${c.longitude}`} target="_blank" rel="noreferrer">
              Haritada aç ({Number(c.latitude).toFixed(5)}, {Number(c.longitude).toFixed(5)})
            </a></dd></>)}
        </dl>
        <ReplyBox key={c.moderator_reply ?? ""} token={token} complaintId={c.id} saved={c.moderator_reply} onSaved={onChanged} />
        {/* Şikayet güncellenince geçmiş yeniden yüklenir. */}
        <Timeline key={c.updated_at} token={token} complaintId={c.id} />
      </div>
      {c.media_path && (
        <div className={styles.media}>
          {mediaError && <p className={styles.muted}>Dosya yüklenemedi.</p>}
          {!mediaError && !mediaUrl && <p className={styles.muted}>Dosya yükleniyor…</p>}
          {mediaUrl && (c.media_type ?? "").includes("video")
            // eslint-disable-next-line jsx-a11y/media-has-caption
            ? <video src={mediaUrl} controls />
            // eslint-disable-next-line @next/next/no-img-element
            : mediaUrl && <img src={mediaUrl} alt={`Şikayet ${c.id} fotoğrafı`} />}
        </div>
      )}
      {/* Mesajlaşma: hesaplı kullanıcılar ve takip kodu verilen misafirler. */}
      {c.can_message
        ? <div className={styles.chatSlot}><Messages token={token} complaintId={c.id} /></div>
        : <p className={styles.muted}>Bu şikayet için mesajlaşma yapılamaz (eski misafir şikayeti).</p>}
      {/* Dahili notlar: yalnızca personel görür. */}
      <div className={styles.chatSlot}><Notes token={token} complaintId={c.id} isManager={isManager} /></div>
    </div>
  );
}

// Çözüm notu / ret gerekçesi penceresi. Metin şikayet edene gösterilir; en az 5 karakter.
function StatusNoteDialog({ dialog, onChange, onCancel, onSave }: {
  dialog: { status: Status; title: string; text: string };
  onChange: (text: string) => void;
  onCancel: () => void;
  onSave: () => void;
}) {
  const rejecting = dialog.status === "Reddedildi";
  const ok = dialog.text.trim().length >= 5;
  return (
    <div className={styles.modalBack} role="presentation" onClick={onCancel}>
      <form className={styles.modal} role="dialog" aria-modal="true" aria-labelledby="status-note-title"
        onClick={(e) => e.stopPropagation()}
        onKeyDown={(e) => { if (e.key === "Escape") onCancel(); }}
        onSubmit={(e) => { e.preventDefault(); if (ok) onSave(); }}>
        <h2 id="status-note-title">{rejecting ? "Şikayeti reddet" : "Şikayeti çözüldü olarak işaretle"}</h2>
        <p className={styles.muted}>{dialog.title}</p>
        <label>
          {rejecting ? "Ret gerekçesi" : "Çözüm notu"}
          <textarea autoFocus rows={4} maxLength={1000} value={dialog.text} onChange={(e) => onChange(e.target.value)}
            placeholder={rejecting ? "Neden reddedildiğini kısaca yazın…" : "Ne yapıldığını kısaca yazın…"} />
        </label>
        <small className={styles.muted}>
          {rejecting
            ? "Şikayet edene gösterilir."
            : "Şikayet edene gösterilir; kullanıcı çözümü onaylar ya da şikayeti yeniden açar."}
          {!ok && " En az 5 karakter."}
        </small>
        <div className={styles.modalActions}>
          <button type="button" className={styles.ghost} onClick={onCancel}>Vazgeç</button>
          <button type="submit" className={styles.primary} disabled={!ok}>{rejecting ? "Reddet" : "Çözüldü yap"}</button>
        </div>
      </form>
    </div>
  );
}
