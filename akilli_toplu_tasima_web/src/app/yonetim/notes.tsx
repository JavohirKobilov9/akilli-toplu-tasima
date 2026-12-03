"use client";

import { useEffect, useState } from "react";
import { ApiError, InternalNote, addNote, deleteNote, getNotes } from "../../lib/api";
import styles from "./admin-panel.module.css";

const when = (iso: string) =>
  new Date(iso).toLocaleString("tr-TR", { day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" });

// Dahili notlar: yalnızca personel görür; şikayet edene ve misafire hiçbir zaman gösterilmez.
export default function Notes({ token, complaintId, isManager }: { token: string; complaintId: number; isManager: boolean }) {
  const [notes, setNotes] = useState<InternalNote[] | null>(null);
  const [text, setText] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    let cancelled = false;
    getNotes(token, complaintId)
      .then((n) => { if (!cancelled) setNotes(n); })
      .catch((e) => { if (!cancelled) { setNotes([]); setError(e instanceof ApiError ? e.message : "Notlar alınamadı."); } });
    return () => { cancelled = true; };
  }, [token, complaintId]);

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    const body = text.trim();
    if (!body || busy) return;
    setBusy(true); setError(null);
    try {
      const note = await addNote(token, complaintId, body);
      setNotes((list) => [...(list ?? []), note]);
      setText("");
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Not eklenemedi.");
    } finally {
      setBusy(false);
    }
  }

  async function remove(note: InternalNote) {
    try {
      await deleteNote(token, note.id);
      setNotes((list) => (list ?? []).filter((n) => n.id !== note.id));
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Not silinemedi.");
    }
  }

  return (
    <div className={styles.notes}>
      <h3>Dahili notlar <span className={styles.notesBadge}>Kullanıcı görmez</span></h3>
      {!notes && <p className={styles.muted}>Yükleniyor…</p>}
      {notes?.length === 0 && <p className={styles.muted}>Henüz not yok. Ekibin için bir not bırak.</p>}
      {notes?.map((n) => (
        <div key={n.id} className={styles.noteRow}>
          <div>
            <div>{n.body}</div>
            <small>{n.author_name} · {when(n.created_at)}</small>
          </div>
          {(n.is_mine || isManager) && <button className={styles.ghost} onClick={() => void remove(n)}>Sil</button>}
        </div>
      ))}
      {error && <div className={styles.error} role="alert">{error}</div>}
      <form className={styles.chatForm} onSubmit={submit}>
        <input value={text} onChange={(e) => setText(e.target.value)} placeholder="Not yaz (kullanıcıya gitmez)…" maxLength={1000} />
        <button type="submit" className={styles.primary} disabled={busy || !text.trim()}>Ekle</button>
      </form>
    </div>
  );
}
