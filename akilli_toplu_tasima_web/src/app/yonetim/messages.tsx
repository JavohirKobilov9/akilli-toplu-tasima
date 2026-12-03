"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { ApiError, ChatMessage, ChatSummary, getMessages, sendMessage } from "../../lib/api";
import ChatSummaryCard from "./chat-summary";
import RatingCard from "../sikayetler/rating-card";
import { QUICK_REPLIES } from "../../lib/quickReplies";
import styles from "./admin-panel.module.css";

const POLL_MS = 5000;

const time = (iso: string) =>
  new Date(iso).toLocaleString("tr-TR", { day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" });

// Şikayet sahibiyle yazışma: yeni mesajlar birkaç saniyede bir otomatik yenilenir.
export default function Messages({ token, complaintId, showSummary = false, member = false }: {
  token: string; complaintId: number; showSummary?: boolean;
  // true: şikayet sahibi (vatandaş) görünümü.
  member?: boolean;
}) {
  const [items, setItems] = useState<ChatMessage[]>([]);
  const [summary, setSummary] = useState<ChatSummary | null>(null);
  const [text, setText] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [loaded, setLoaded] = useState(false);
  const lastId = useRef(0);
  const box = useRef<HTMLDivElement>(null);

  const merge = useCallback((incoming: ChatMessage[]) => {
    if (incoming.length === 0) return;
    setItems((prev) => {
      const known = new Set(prev.map((m) => m.id));
      const next = [...prev, ...incoming.filter((m) => !known.has(m.id))].sort((a, b) => a.id - b.id);
      lastId.current = next[next.length - 1]?.id ?? 0;
      return next;
    });
  }, []);

  useEffect(() => {
    let cancelled = false;
    const load = async () => {
      try {
        const update = await getMessages(token, complaintId, lastId.current);
        if (!cancelled) {
          merge(update.data);
          if (update.complaint) setSummary(update.complaint);
          setError(null); setLoaded(true);
        }
      } catch (e) {
        if (!cancelled) { setError(e instanceof ApiError ? e.message : "Mesajlar alınamadı."); setLoaded(true); }
      }
    };
    void load();
    const timer = setInterval(() => { if (document.visibilityState === "visible") void load(); }, POLL_MS);
    return () => { cancelled = true; clearInterval(timer); };
  }, [token, complaintId, merge]);

  useEffect(() => {
    box.current?.scrollTo({ top: box.current.scrollHeight });
  }, [items.length]);

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    const body = text.trim();
    if (!body || busy) return;
    setBusy(true); setError(null);
    try {
      merge([await sendMessage(token, complaintId, body)]);
      setText("");
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Mesaj gönderilemedi.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className={styles.chat}>
      <h3>{member ? "Belediye ile mesajlaşma" : "Şikayet sahibiyle mesajlaşma"}</h3>
      {/* Mesaj listesinin dışında olduğu için kaydırınca yerinde kalır. */}
      {showSummary && summary && (
        <ChatSummaryCard complaint={summary} mediaHint={member ? "Şikayet ayrıntısından açılır" : undefined} />
      )}
      <div className={styles.chatBox} ref={box}>
        {!loaded && <p className={styles.muted}>Yükleniyor…</p>}
        {loaded && items.length === 0 && <p className={styles.muted}>Henüz mesaj yok. İlk mesajı sen yaz.</p>}
        {items.map((m) => (
          <div key={m.id} className={`${styles.bubble} ${m.is_mine ? styles.mine : styles.theirs}`}>
            {!m.is_mine && <strong>{m.sender_name}</strong>}
            <span>{m.body}</span>
            <small>{time(m.created_at)}{m.is_mine && (m.read_at ? " · okundu" : "")}</small>
          </div>
        ))}
      </div>
      {error && <div className={styles.error} role="alert">{error}</div>}
      {!member && <select
        className={styles.quick}
        value=""
        onChange={(e) => { if (e.target.value) setText((t) => (t.trim() ? `${t.trim()} ${e.target.value}` : e.target.value)); }}
        aria-label="Hazır cevap seç"
      >
        <option value="">Hazır cevap seç…</option>
        {QUICK_REPLIES.map((r) => <option key={r} value={r}>{r.length > 70 ? `${r.slice(0, 70)}…` : r}</option>)}
      </select>}
      <form className={styles.chatForm} onSubmit={submit}>
        <input value={text} onChange={(e) => setText(e.target.value)} placeholder="Mesajını yaz…" maxLength={1000} />
        <button type="submit" className={styles.primary} disabled={busy || !text.trim()}>Gönder</button>
      </form>
      {member && <RatingCard token={token} complaintId={complaintId} refreshKey={items.length} />}
    </div>
  );
}
