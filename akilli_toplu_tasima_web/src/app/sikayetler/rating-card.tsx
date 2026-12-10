"use client";

import { useEffect, useState } from "react";
import { ApiError } from "../../lib/api";
import { getRating, RatingState, saveRating } from "../../lib/ratingApi";
import panel from "../yonetim/admin-panel.module.css";
import styles from "./member.module.css";

const WORDS = ["", "Çok kötü", "Kötü", "Orta", "İyi", "Çok iyi"];

// Çözümü kapanan şikayette sahibine gösterilen "Çözümü değerlendir" kartı.
export default function RatingCard({ token, complaintId }: { token: string; complaintId: number }) {
  const [state, setState] = useState<RatingState | null>(null);
  const [editing, setEditing] = useState(false);
  const [score, setScore] = useState(0);
  const [comment, setComment] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    let cancelled = false;
    getRating(token, complaintId).then((s) => { if (!cancelled) setState(s); }).catch(() => undefined);
    return () => { cancelled = true; };
  }, [token, complaintId]);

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

  // Puan verildikten sonra kart küçülür.
  if (!showForm) {
    const given = state.rating!.score;
    return (
      <div className={styles.rated} role="status">
        <span>Puanın: <span className={styles.starOn}>{"★".repeat(given)}</span>{"☆".repeat(5 - given)}</span>
        <button type="button" className={panel.ghost}
          onClick={() => { setScore(given); setComment(state.rating!.comment ?? ""); setEditing(true); }}>
          Değiştir
        </button>
      </div>
    );
  }

  return (
    <form className={styles.rating} onSubmit={submit}>
      <strong>Çözümü nasıl buldun?</strong>
      <span role="radiogroup" aria-label="Puan">
        {[1, 2, 3, 4, 5].map((n) => (
          <button key={n} type="button" role="radio" aria-checked={score === n} aria-label={`${n} yıldız, ${WORDS[n]}`}
            className={`${styles.star} ${n <= score ? styles.starOn : ""}`} onClick={() => { setScore(n); setError(null); }}>
            ★
          </button>
        ))}
        {score > 0 && <small> {WORDS[score]}</small>}
      </span>
      {score > 0 && (
        <>
          <textarea value={comment} onChange={(e) => setComment(e.target.value)} maxLength={500} rows={2}
            placeholder="İstersen kısa bir yorum yaz (isteğe bağlı)" aria-label="Değerlendirme yorumu" />
          <small>Diğer kullanıcılar yalnızca yıldızı görür, yorumun gösterilmez.</small>
          {error && <div className={panel.error} role="alert">{error}</div>}
          <span className={styles.actions}>
            <button type="submit" className={panel.primary} disabled={busy}>{busy ? "Gönderiliyor…" : "Puanı gönder"}</button>
            {editing && <button type="button" className={panel.ghost} onClick={() => setEditing(false)}>Vazgeç</button>}
          </span>
        </>
      )}
    </form>
  );
}
