"use client";

import { useState } from "react";
import { ApiError, saveReply } from "../../lib/api";
import styles from "./admin-panel.module.css";

// Resmi yanıt: şikayet eden bu metni görür (dahili notlardan farklıdır).
export default function ReplyBox({ token, complaintId, saved, onSaved }: {
  token: string; complaintId: number; saved: string | null; onSaved: () => void;
}) {
  const [text, setText] = useState(saved ?? "");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const value = text.trim();
  const unchanged = value === (saved ?? "");

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setBusy(true); setError(null);
    try {
      await saveReply(token, complaintId, value);
      onSaved();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Yanıt kaydedilemedi.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <form className={styles.reply} onSubmit={submit}>
      <h3>Resmi yanıt <span className={styles.replyBadge}>Kullanıcı görür</span></h3>
      <textarea value={text} onChange={(e) => setText(e.target.value)} rows={4} maxLength={1000}
        placeholder="Şikayet edene gösterilecek resmi yanıtı yaz…" aria-label="Resmi yanıt" />
      {error && <div className={styles.error} role="alert">{error}</div>}
      <div className={styles.replyFooter}>
        <small>{text.length}/1000{value.length > 0 && value.length < 5 ? " · en az 5 karakter" : ""}</small>
        <button type="submit" className={styles.primary} disabled={busy || unchanged || value.length < 5}>
          {busy ? "Kaydediliyor…" : saved ? "Yanıtı güncelle" : "Yanıtı gönder"}
        </button>
      </div>
    </form>
  );
}
