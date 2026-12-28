"use client";

import { useCallback, useEffect, useState } from "react";
import { ApiError, Complaint, getAdminSupportRequests, updateStatus } from "../../lib/api";
import Messages from "./messages";
import styles from "./admin-panel.module.css";

const PREFIX = "Asistan talebi: ";
export const isOpen = (c: Complaint) => c.status === "Beklemede" || c.status === "İnceleniyor";

// "3 sa 20 dk", "2 gün 4 sa" gibi bekleme süresi.
export function waitingText(iso: string, now = Date.now()): string {
  const minutes = Math.max(0, Math.floor((now - new Date(iso).getTime()) / 60000));
  if (minutes < 60) return `${minutes} dk`;
  const hours = Math.floor(minutes / 60);
  if (hours < 24) return `${hours} sa ${minutes % 60} dk`;
  return `${Math.floor(hours / 24)} gün ${hours % 24} sa`;
}

// Açık talepler önce, en uzun bekleyen en üstte; kapananlar sonra, yeniden eskiye.
export function sortRequests(list: Complaint[]): Complaint[] {
  const time = (c: Complaint) => new Date(c.created_at).getTime();
  return [...list].sort((a, b) =>
    Number(isOpen(b)) - Number(isOpen(a)) || (isOpen(a) ? time(a) - time(b) : time(b) - time(a)));
}

// Asistandan "yetkili ile iletişime geç" ile gelen talepler: cevap bekleyen kişiler.
export default function SupportRequests({ token, onOpenCount }: { token: string; onOpenCount: (n: number) => void }) {
  const [items, setItems] = useState<Complaint[] | null>(null);
  const [selected, setSelected] = useState<number | null>(null);
  const [note, setNote] = useState("Talebiniz yanıtlanmıştır. İlginiz için teşekkür ederiz.");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const load = useCallback(async () => {
    try {
      const list = await getAdminSupportRequests(token);
      setItems(list);
      onOpenCount(list.filter(isOpen).length);
      setError(null);
    } catch (e) {
      setItems((l) => l ?? []);
      setError(e instanceof ApiError ? e.message : "Talepler alınamadı.");
    }
  }, [token, onOpenCount]);

  useEffect(() => {
    void load();
    const t = setInterval(() => { if (document.visibilityState === "visible") void load(); }, 15000);
    return () => clearInterval(t);
  }, [load]);

  const current = items?.find((c) => c.id === selected) ?? null;

  async function close() {
    if (!current || note.trim().length < 3) return;
    setBusy(true); setError(null);
    try {
      await updateStatus(token, current.id, "Çözüldü", note.trim());
      await load();
    } catch (e) {
      setError(e instanceof ApiError ? e.message : "Talep kapatılamadı.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className={styles.inbox}>
      <div className={styles.inboxList}>
        {error && <div className={styles.error} role="alert">{error}</div>}
        {items === null && <p className={styles.muted}>Yükleniyor…</p>}
        {items?.length === 0 && <p className={styles.muted}>Asistandan gelen talep yok.</p>}
        {sortRequests(items ?? []).map((c) => (
          <button key={c.id} className={`${styles.convo} ${selected === c.id ? styles.convoActive : ""}`} onClick={() => setSelected(c.id)}>
            <span className={styles.convoTop}>
              <strong>{c.title.startsWith(PREFIX) ? c.title.slice(PREFIX.length) : c.title}</strong>
              <small>{isOpen(c) ? `${waitingText(c.created_at)} bekliyor` : "Kapandı"}</small>
            </span>
            <span className={styles.convoBody}>{c.user_name}{c.line ? ` · ${c.line.code}` : ""} · {c.status}</span>
          </button>
        ))}
      </div>
      <div className={styles.inboxChat}>
        {current ? (
          <>
            <Messages key={current.id} token={token} complaintId={current.id} showSummary />
            {isOpen(current) && (
              <div className={styles.stack} style={{ marginTop: 12 }}>
                <label>Kapanış notu (kullanıcıya gösterilir)
                  <input value={note} maxLength={500} onChange={(e) => setNote(e.target.value)} />
                </label>
                <div><button type="button" className={styles.primary} disabled={busy || note.trim().length < 3} onClick={() => void close()}>Talebi kapat</button></div>
              </div>
            )}
          </>
        ) : <p className={styles.muted}>Cevap yazmak için soldan bir talep seç. En uzun bekleyen en üstte.</p>}
      </div>
    </section>
  );
}
