"use client";

import { useEffect, useState } from "react";
import { ApiError } from "../../lib/api";
import { getRating, RatingState, saveRating } from "../../lib/ratingApi";
import panel from "../yonetim/admin-panel.module.css";
import styles from "./member.module.css";

const WORDS = ["", "Çok kötü", "Kötü", "Orta", "İyi", "Çok iyi"];

// Sohbetin altındaki "Moderatörü değerlendir" kartı. Karşılıklı mesajlaşma yoksa görünmez.
export default function RatingCard({ token, complaintId, refreshKey }: {
  token: string; complaintId: number; refreshKey: number;
}) {
  const [state, setState] = useState<RatingState | null>(null);
  const [editing, setEditing] = useState(false);
  const [score, setScore] = useState(0);
  const [comment, setComment] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  // Yeni mesaj gelince puanlama hakkı yeniden sorulur.
  useEffect(() => {
    let cancelled = false;
    getRating(token, complaintId).then((s) => { if (!cancelled) setState(s); }).catch(() => undefined);
    return () => { cancelled = true; };
  }, [token, complaintId, refreshKey]);

  if (!state?.can_rate) return null;
  const showForm = !state.rating || editing;

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    if (score < 1) return setError("Bir puan seçin.");
    setBusy(true); setError(null);
    try {
      setState(await saveRating(token, complaintId, score, comment.trim()));
      setEditing(false);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Puan kaydedilemedi.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <form className={styles.rating} onSubmit={submit}>
      <strong>{state.moderator?.name ?? "Moderatör"} ile görüşmen nasıldı?</strong>
      {state.moderator && state.moderator.badges.length > 0 && (
        <span className={styles.badgeRow}>
          {state.moderator.badges.map((b) => <span key={b} className={styles.badge}>🏅 {b}</span>)}
        </span>
      )}
      {showForm ? (
        <>
          <span role="radiogroup" aria-label="Puan">
            {[1, 2, 3, 4, 5].map((n) => (
              <button key={n} type="button" role="radio" aria-checked={score === n} aria-label={`${n} yıldız, ${WORDS[n]}`}
                className={`${styles.star} ${n <= score ? styles.starOn : ""}`} onClick={() => { setScore(n); setError(null); }}>
                ★
              </button>
            ))}
            {score > 0 && <small> {WORDS[score]}</small>}
          </span>
          <textarea value={comment} onChange={(e) => setComment(e.target.value)} maxLength={500} rows={2}
            placeholder="İstersen kısa bir yorum yaz (isteğe bağlı)" aria-label="Değerlendirme yorumu" />
          {error && <div className={panel.error} role="alert">{error}</div>}
          <span className={styles.actions}>
            <button type="submit" className={panel.primary} disabled={busy}>{busy ? "Gönderiliyor…" : "Puanı gönder"}</button>
            {editing && <button type="button" className={panel.ghost} onClick={() => setEditing(false)}>Vazgeç</button>}
          </span>
        </>
      ) : (
        <span className={styles.actions} role="status">
          <span>Puanın: <span className={styles.starOn}>{"★".repeat(state.rating!.score)}</span>{"☆".repeat(5 - state.rating!.score)}. Teşekkürler!</span>
          <button type="button" className={panel.ghost}
            onClick={() => { setScore(state.rating!.score); setComment(state.rating!.comment ?? ""); setEditing(true); }}>
            Değiştir
          </button>
        </span>
      )}
    </form>
  );
}
