"use client";

import { useCallback, useEffect, useState } from "react";
import { addComment, Comment, deleteComment, errorText, getComments, reactToComment } from "../../lib/memberApi";
import panel from "../yonetim/admin-panel.module.css";
import styles from "./member.module.css";
import { when } from "./format";

// closed: çözümü kapanmış şikayet; yorumlar okunur ama yeni yorum ve oy alınmaz.
export default function Comments({ token, userId, complaintId, onError, closed = false }: {
  token: string; userId: number; complaintId: number; onError: (error: unknown) => boolean; closed?: boolean;
}) {
  const [items, setItems] = useState<Comment[] | null>(null);
  const [text, setText] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const load = useCallback(async () => {
    try {
      setItems(await getComments(token, complaintId));
    } catch (e) {
      if (!onError(e)) setError(errorText(e, "Yorumlar alınamadı."));
    }
  }, [token, complaintId, onError]);

  useEffect(() => { void load(); }, [load]);

  async function run(action: () => Promise<unknown>, fallback: string) {
    setBusy(true); setError(null);
    try {
      await action();
      await load();
      return true;
    } catch (e) {
      if (!onError(e)) setError(errorText(e, fallback));
      return false;
    } finally {
      setBusy(false);
    }
  }

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    const value = text.trim();
    if (!value) return setError("Lütfen bir yorum yazın.");
    if (await run(() => addComment(token, complaintId, value), "Yorum gönderilemedi.")) setText("");
  }

  return (
    <section className={styles.card}>
      <h3>Yorumlar</h3>
      {error && <div className={panel.error} role="alert">{error}</div>}
      {!items && !error && <p className={panel.muted}>Yükleniyor…</p>}
      {items?.length === 0 && <p className={panel.muted}>Henüz yorum yok.</p>}
      {items?.map((c) => (
        <div key={c.id} className={styles.comment}>
          <strong>{c.user.name}</strong> <small>{when(c.created_at)}</small>
          <p>{c.comment}</p>
          <div className={styles.actions}>
            {(["like", "dislike"] as const).map((r) => (
              <button key={r} type="button" disabled={busy || closed} aria-pressed={c.my_reaction === r}
                className={`${styles.react} ${c.my_reaction === r ? styles.reactOn : ""}`}
                onClick={() => void run(() => reactToComment(token, c.id, r), "Oy işlemi başarısız.")}>
                {r === "like" ? `👍 ${c.like_count}` : `👎 ${c.dislike_count}`}
              </button>
            ))}
            {c.user.id === userId && (
              <button type="button" className={styles.react} disabled={busy}
                onClick={() => {
                  if (window.confirm("Bu yorumu silmek istediğinizden emin misiniz?")) {
                    void run(() => deleteComment(token, c.id), "Yorum silinemedi.");
                  }
                }}>
                Sil
              </button>
            )}
          </div>
        </div>
      ))}
      {closed ? (
        <p className={styles.closedNote}>Bu şikayet çözüldüğü için yeni yorum ve oy alınmıyor.</p>
      ) : (
        <form className={panel.chatForm} onSubmit={submit}>
          <input value={text} onChange={(e) => setText(e.target.value)} maxLength={1000} placeholder="Yorum yaz…" aria-label="Yorum" />
          <button type="submit" className={panel.primary} disabled={busy}>Gönder</button>
        </form>
      )}
    </section>
  );
}
