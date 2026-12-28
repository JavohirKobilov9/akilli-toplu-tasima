"use client";

import { useCallback, useEffect, useState } from "react";
import { fetchMediaUrl } from "../../lib/api";
import { answerResolution, deleteComplaint, errorText, getComplaint, isClosed, MemberComplaint } from "../../lib/memberApi";
import SupportButton from "./support-button";
import { formatPlate } from "../../lib/plate";
import RatingCard from "./rating-card";
import Messages from "../yonetim/messages";
import Timeline from "../yonetim/timeline";
import panel from "../yonetim/admin-panel.module.css";
import styles from "./member.module.css";
import Comments from "./comments";
import { lineLabel, statusClass, when } from "./format";

export default function ComplaintDetail({ token, userId, id, onBack, onDeleted, onRead, onError }: {
  token: string;
  userId: number;
  id: number;
  onBack: () => void;
  onDeleted: () => void;
  onRead: () => void;
  onError: (error: unknown) => boolean;
}) {
  const [complaint, setComplaint] = useState<MemberComplaint | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);
  const [media, setMedia] = useState<string | null>(null);
  const [comment, setComment] = useState("");
  const [busy, setBusy] = useState(false);
  const [chat, setChat] = useState(false);
  // Durum değişince geçmiş yeniden yüklenir.
  const [version, setVersion] = useState(0);

  const load = useCallback(async () => {
    setError(null);
    try {
      setComplaint(await getComplaint(token, id));
    } catch (e) {
      if (!onError(e)) {
        const missing = (e as { status?: number }).status === 404;
        setError(missing ? "Bu şikayet artık mevcut değil." : errorText(e, "Şikayet alınamadı."));
      }
    }
  }, [token, id, onError]);

  useEffect(() => { void load(); }, [load]);
  useEffect(() => () => { if (media) URL.revokeObjectURL(media); }, [media]);

  async function run(action: () => Promise<unknown>, fallback: string, after: () => void) {
    setBusy(true); setActionError(null);
    try {
      await action();
      after();
    } catch (e) {
      if (!onError(e)) setActionError(errorText(e, fallback));
    } finally {
      setBusy(false);
    }
  }

  const back = <button type="button" className={panel.ghost} onClick={onBack}>← Listeye dön</button>;
  if (error) return <div>{back}<div className={panel.error} role="alert" style={{ marginTop: 12 }}>{error}</div></div>;
  if (!complaint) return <div>{back}<p className={panel.muted} role="status">Yükleniyor…</p></div>;

  const own = complaint.user_id === userId;
  const waiting = own && complaint.status === "Çözüldü" && complaint.resolution_state === "pending";
  const answer = (value: "yes" | "no") =>
    run(() => answerResolution(token, id, value, value === "no" ? comment.trim() : undefined),
      "Yanıt gönderilemedi.",
      () => { setComment(""); setVersion((v) => v + 1); void load(); });

  return (
    <div className={styles.detail}>
      {back}
      <article className={styles.card}>
        <span className={styles.itemTop}>
          <h2>{complaint.title}</h2>
          <span className={`${panel.status} ${panel[statusClass(complaint.status)]}`}>{complaint.status}</span>
        </span>
        <small className={panel.muted}>
          {[complaint.user_display_name, complaint.category, when(complaint.created_at)].filter(Boolean).join(" · ")}
        </small>
        {!own && complaint.rating_score != null && (
          <span className={styles.score}>★ {complaint.rating_score}/5 · şikayet sahibinin çözüm puanı</span>
        )}
        <p>{complaint.description}</p>
        <p className={panel.muted}>Hat: {lineLabel(complaint)} · Durak: {complaint.stop?.name ?? "Durak bilgisi yok"}{complaint.vehicle_plate ? ` · Plaka: ${formatPlate(complaint.vehicle_plate)}` : ""}</p>
        {!own && complaint.status !== "Reddedildi" && !isClosed(complaint) ? (
          <SupportButton token={token} complaintId={id}
            initial={{ support_count: complaint.support_count ?? 0, supported_by_me: complaint.supported_by_me ?? false }} />
        ) : (complaint.support_count ?? 0) > 0 && (
          <p className={panel.muted}>{complaint.support_count} kişi bu sorunu yaşadığını bildirdi.</p>
        )}
        {complaint.moderator_reply && (
          <div className={panel.reply}>
            <h3>{complaint.status === "Reddedildi" ? "Ret gerekçesi" : "Resmi yanıt"}</h3>
            <span>{complaint.moderator_reply}</span>
          </div>
        )}
        {/* Ek dosyayı yalnızca şikayet sahibi (ve personel) açabilir; sunucu da bunu zorunlu tutar. */}
        {own && complaint.media_path && (
          media
            ? <div className={panel.media}>
                {complaint.media_type === "video"
                  ? <video src={media} controls />
                  // eslint-disable-next-line @next/next/no-img-element
                  : <img src={media} alt="Şikayet eki" />}
              </div>
            : <button type="button" className={panel.ghost} disabled={busy}
                onClick={() => run(async () => setMedia(await fetchMediaUrl(token, id)), "Dosya açılamadı.", () => {})}>
                {complaint.media_type === "video" ? "Videoyu aç" : "Fotoğrafı aç"}
              </button>
        )}
        {actionError && <div className={panel.error} role="alert">{actionError}</div>}
        {own && (
          <div className={styles.actions}>
            <button type="button" className={panel.primary} onClick={() => { setChat(!chat); onRead(); }}>
              {chat ? "Mesajları gizle" : "Mesajlar"}
            </button>
            <button type="button" className={styles.danger} disabled={busy}
              onClick={() => {
                if (window.confirm("Bu şikayeti silmek istediğinizden emin misiniz?")) {
                  void run(() => deleteComplaint(token, id), "Şikayet silinemedi.", onDeleted);
                }
              }}>
              Şikayeti sil
            </button>
          </div>
        )}
      </article>

      {waiting && (
        <section className={styles.resolution}>
          <h3>Çözüm bildirildi — sorun çözüldü mü?</h3>
          {complaint.resolution_note && <p>Belediye notu: {complaint.resolution_note}</p>}
          <small>Yanıt vermezsen şikayet 7 gün sonra kendiliğinden kapanır.</small>
          <textarea value={comment} onChange={(e) => setComment(e.target.value)} maxLength={500} rows={2}
            placeholder="Sorun devam ediyorsa kısaca yaz (isteğe bağlı)" aria-label="Sorun devam ediyorsa açıklama" />
          <div className={styles.actions}>
            <button type="button" className={panel.primary} disabled={busy} onClick={() => void answer("yes")}>Evet, çözüldü</button>
            <button type="button" className={panel.ghost} disabled={busy} onClick={() => void answer("no")}>Hayır, devam ediyor</button>
          </div>
        </section>
      )}

      {own && isClosed(complaint) && <RatingCard token={token} complaintId={id} />}

      {own && chat && <section className={styles.card}><Messages token={token} complaintId={id} showSummary member /></section>}
      <section className={styles.card}><Timeline key={version} token={token} complaintId={id} /></section>
      <Comments token={token} userId={userId} complaintId={id} onError={onError} closed={isClosed(complaint)} />
    </div>
  );
}
