"use client";

import { useState } from "react";
import { ChatSummary } from "../../lib/api";
import { lineColor } from "../../lib/lineColors";
import styles from "./admin-panel.module.css";

const day = (iso: string) =>
  new Date(iso).toLocaleDateString("tr-TR", { day: "2-digit", month: "2-digit", year: "numeric" });

const statusClass: Record<string, string> = { "Beklemede": "s0", "İnceleniyor": "s1", "Çözüldü": "s2", "Reddedildi": "s3" };

// Sohbetin üstünde sabit duran şikayet kartı: hangi olay hakkında yazışıldığı hep görünür.
export default function ChatSummaryCard({ complaint, mediaHint = "Şikayetler sekmesinden açılır" }: {
  complaint: ChatSummary; mediaHint?: string;
}) {
  const [open, setOpen] = useState(false);
  const line = [complaint.line_code, complaint.line_name].filter(Boolean).join(" · ") || "Hat bilgisi yok";

  return (
    <div className={styles.chatSummary} style={{ borderLeftColor: lineColor(complaint.line_code) }}>
      <button type="button" className={styles.chatSummaryHead} onClick={() => setOpen(!open)} aria-expanded={open}>
        <span className={styles.chatSummaryTop}>
          <span><i style={{ background: lineColor(complaint.line_code) }} />{line}</span>
          <span className={`${styles.status} ${styles[statusClass[complaint.status] ?? "s0"]}`}>{complaint.status}</span>
        </span>
        <strong>{complaint.title}</strong>
        <small>{complaint.category} · {day(complaint.created_at)} · {open ? "Ayrıntıları gizle ▲" : "Ayrıntıları göster ▼"}</small>
      </button>
      {open && (
        <dl className={styles.chatSummaryBody}>
          <dt>Şikayet No</dt><dd>#{complaint.id}</dd>
          {complaint.stop_name && (<><dt>Durak</dt><dd>{complaint.stop_name}</dd></>)}
          <dt>Açıklama</dt><dd>{complaint.description}</dd>
          {complaint.moderator_reply && (
            <><dt>{complaint.status === "Reddedildi" ? "Ret gerekçesi" : "Resmi yanıt"}</dt><dd>{complaint.moderator_reply}</dd></>
          )}
          {complaint.media_type && (<><dt>Ek</dt><dd>{complaint.media_type === "video" ? "Video var" : "Fotoğraf var"} ({mediaHint})</dd></>)}
        </dl>
      )}
    </div>
  );
}
