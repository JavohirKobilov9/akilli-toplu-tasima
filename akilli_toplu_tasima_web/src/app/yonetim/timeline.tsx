"use client";

import { useEffect, useState } from "react";
import { getTimeline, TimelineEvent } from "../../lib/api";
import styles from "./admin-panel.module.css";

const when = (iso: string) =>
  new Date(iso).toLocaleString("tr-TR", { day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit" });

const dotColor = (status: string | null) =>
  status === "Çözüldü" ? "#2c8a6e" : status === "İnceleniyor" ? "#2465c7" : status === "Reddedildi" ? "#c62828" : "#ffb23f";

const label = (e: TimelineEvent) => ({
  created: "Şikayet oluşturuldu",
  resolution_confirmed: "Kullanıcı çözümü onayladı",
  resolution_rejected: "Kullanıcı: sorun devam ediyor",
  resolution_auto_closed: "7 gün yanıt gelmedi, şikayet kapandı",
  moderator_reply: "Resmi yanıt yazıldı",
} as Record<string, string>)[e.type] ?? `${e.from_status ?? "-"} → ${e.to_status ?? "-"}`;

// Notun ne olduğu olayın türüne göre adlandırılır.
const noteLabel = (e: TimelineEvent) => {
  if (e.type === "resolution_rejected") return "Açıklama: ";
  if (e.type === "moderator_reply") return "Yanıt: ";
  return e.to_status === "Reddedildi" ? "Ret gerekçesi: " : "Çözüm notu: ";
};

// Şikayet geçmişi: oluşturulma ve durum değişiklikleri.
export default function Timeline({ token, complaintId }: { token: string; complaintId: number }) {
  const [events, setEvents] = useState<TimelineEvent[] | null>(null);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    let cancelled = false;
    getTimeline(token, complaintId)
      .then((e) => { if (!cancelled) setEvents(e); })
      .catch(() => { if (!cancelled) setFailed(true); });
    return () => { cancelled = true; };
  }, [token, complaintId]);

  return (
    <div className={styles.timeline}>
      <h3>Şikayet geçmişi</h3>
      {failed && <p className={styles.muted}>Geçmiş alınamadı.</p>}
      {!failed && !events && <p className={styles.muted}>Yükleniyor…</p>}
      <ol>
        {events?.map((e, i) => (
          <li key={i}>
            <i style={{ background: dotColor(e.to_status) }} />
            <div>
              <strong>{label(e)}</strong>
              <small>{when(e.created_at)}{e.actor_name ? ` · ${e.actor_name}` : ""}</small>
              {e.note && <small>{noteLabel(e)}{e.note}</small>}
            </div>
          </li>
        ))}
      </ol>
    </div>
  );
}
