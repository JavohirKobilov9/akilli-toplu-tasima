"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { getSimilar, SimilarComplaint } from "../../lib/memberApi";
import SupportButton from "./support-button";
import styles from "./member.module.css";

// Formda hat ve kategori seçilince aynı sorunu bildiren açık şikayetler gösterilir.
export default function SimilarComplaints({ token, lineId, category, stopId, position }: {
  token: string;
  lineId: string;
  category: string;
  stopId: string;
  position: { latitude: number; longitude: number } | null;
}) {
  const [items, setItems] = useState<SimilarComplaint[]>([]);
  const lat = position?.latitude;
  const lng = position?.longitude;

  useEffect(() => {
    if (!lineId || !category) { setItems([]); return; }
    let cancelled = false;
    const t = setTimeout(() => {
      getSimilar(token, { lineId, category, stopId: stopId || undefined, latitude: lat, longitude: lng })
        .then((d) => { if (!cancelled) setItems(d); })
        .catch(() => { if (!cancelled) setItems([]); });
    }, 300);
    return () => { cancelled = true; clearTimeout(t); };
  }, [token, lineId, category, stopId, lat, lng]);

  if (items.length === 0) return null;

  const where = (s: SimilarComplaint) =>
    s.same_stop ? "Aynı durak" : s.distance_m !== null && s.distance_m <= 1000 ? `${s.distance_m} m uzakta` : s.stop_name ?? null;

  return (
    <section className={styles.similar} aria-label="Benzer şikayetler">
      <strong>Bu sorun daha önce bildirilmiş olabilir</strong>
      <p>Aynı hat ve kategoride açık şikayetler var. Sizinki de aynıysa yenisini yazmak yerine destekleyebilirsiniz; destek sayısı arttıkça şikayet personel panelinde öne çıkar.</p>
      <ul>
        {items.map((s) => (
          <li key={s.id}>
            <div>
              <Link href={`/sikayetler?id=${s.id}`} target="_blank">{s.title}</Link>
              <small>
                {[where(s), s.status, new Date(s.created_at).toLocaleDateString("tr-TR")].filter(Boolean).join(" · ")}
              </small>
              <p>{s.description}</p>
            </div>
            <SupportButton token={token} complaintId={s.id}
              initial={{ support_count: s.support_count, supported_by_me: s.supported_by_me }} />
          </li>
        ))}
      </ul>
    </section>
  );
}
