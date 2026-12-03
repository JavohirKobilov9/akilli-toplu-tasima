"use client";

import { useCallback, useEffect, useState } from "react";
import { ApiError, Complaint, Conversation, getConversations } from "../../lib/api";
import Messages from "./messages";
import styles from "./admin-panel.module.css";

const when = (iso: string | null) =>
  iso ? new Date(iso).toLocaleString("tr-TR", { day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" }) : "";

// Mesaj kutusu: konuşma listesi ve seçilen konuşmanın sohbeti. Liste kendiliğinden yenilenir.
export default function Conversations({ token, onUnread, candidates }: {
  token: string;
  onUnread: (n: number) => void;
  // "Yeni mesaj" için seçilebilecek şikayetler (yalnızca hesabı olan kullanıcılarınkiler).
  candidates: Complaint[];
}) {
  const [items, setItems] = useState<Conversation[]>([]);
  const [selected, setSelected] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [loaded, setLoaded] = useState(false);

  const load = useCallback(async () => {
    try {
      const list = await getConversations(token);
      setItems(list);
      onUnread(list.reduce((n, c) => n + c.unread, 0));
      setError(null);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : "Mesajlar alınamadı.");
    } finally {
      setLoaded(true);
    }
  }, [token, onUnread]);

  useEffect(() => {
    void load();
    const t = setInterval(() => { if (document.visibilityState === "visible") void load(); }, 10000);
    return () => clearInterval(t);
  }, [load]);

  return (
    <section className={styles.inbox}>
      <div className={styles.inboxList}>
        {error && <div className={styles.error} role="alert">{error}</div>}
        {candidates.length > 0 && (
          <select className={styles.quick} value="" aria-label="Yeni mesaj için kullanıcı şikayeti seç"
            onChange={(e) => setSelected(Number(e.target.value) || null)}>
            <option value="">✎ Yeni mesaj: kullanıcı ve şikayet seç…</option>
            {candidates.map((c) => (
              <option key={c.id} value={c.id}>
                {c.user_name} · {c.line ? `${c.line.code} · ` : ""}{c.title}
              </option>
            ))}
          </select>
        )}
        {loaded && candidates.length === 0 && (
          <p className={styles.muted}>Mesaj yazılabilecek (hesabı olan kullanıcıya ait) şikayet yok.</p>
        )}
        {!loaded && <p className={styles.muted}>Yükleniyor…</p>}
        {loaded && items.length === 0 && <p className={styles.muted}>Henüz mesajlaşma yok.</p>}
        {items.map((c) => (
          <button key={c.complaint_id} className={`${styles.convo} ${selected === c.complaint_id ? styles.convoActive : ""}`}
            onClick={() => setSelected(c.complaint_id)}>
            <span className={styles.convoTop}>
              <strong>{c.title}</strong>
              <small>{when(c.last_at)}</small>
            </span>
            <span className={styles.convoBody}>
              {c.last_sender_role === "staff" ? "Sen: " : ""}{c.last_body}
            </span>
            {c.unread > 0 && <b className={styles.unread}>{c.unread}</b>}
          </button>
        ))}
      </div>
      <div className={styles.inboxChat}>
        {selected
          ? <Messages key={selected} token={token} complaintId={selected} showSummary />
          : <p className={styles.muted}>Sohbet etmek için soldan bir konuşma ya da yeni mesaj için şikayet seç.</p>}
      </div>
    </section>
  );
}
