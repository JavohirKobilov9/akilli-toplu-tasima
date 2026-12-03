"use client";

import { useCallback, useEffect, useState } from "react";
import { AppNotification, errorText, getNotifications, markNotificationRead } from "../../lib/memberApi";
import panel from "../yonetim/admin-panel.module.css";
import styles from "./member.module.css";
import { when } from "./format";

// Mobildeki "Bildirimler" ekranı: okunmamışlar vurgulu; tıklayınca okundu olur ve şikayet açılır.
export default function Notifications({ token, unreadCount, onOpenComplaint, onChanged, onError }: {
  token: string;
  unreadCount: number;
  onOpenComplaint: (id: number) => void;
  onChanged: () => void;
  onError: (error: unknown) => boolean;
}) {
  const [items, setItems] = useState<AppNotification[]>([]);
  const [page, setPage] = useState(0);
  const [hasMore, setHasMore] = useState(false);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);

  const load = useCallback(async (target: number) => {
    setLoading(true); setError(null);
    try {
      const result = await getNotifications(token, target);
      setItems((previous) => {
        if (target === 1) return result.items;
        const known = new Set(previous.map((n) => n.id));
        return [...previous, ...result.items.filter((n) => !known.has(n.id))];
      });
      setPage(target);
      setHasMore(result.hasMore);
      onChanged();
    } catch (e) {
      if (!onError(e)) setError(errorText(e, "Bildirimler yüklenemedi. Yeniden deneyin."));
    } finally {
      setLoading(false);
    }
  }, [token, onChanged, onError]);

  // Açılışta ve yeni bildirim geldiğinde (okunmamış sayısı değişince) liste yenilenir.
  useEffect(() => { void load(1); }, [load, unreadCount]);

  async function open(item: AppNotification) {
    setMessage(null);
    try {
      if (!item.read_at) {
        await markNotificationRead(token, item.id);
        setItems((previous) => previous.map((n) => (n.id === item.id ? { ...n, read_at: new Date().toISOString() } : n)));
        onChanged();
      }
      if (item.complaint_id) onOpenComplaint(item.complaint_id);
      else setMessage("Bu şikayet artık mevcut değil.");
    } catch (e) {
      if (!onError(e)) setMessage(errorText(e, "Bildirim güncellenemedi."));
    }
  }

  return (
    <section>
      <div className={styles.actions} style={{ marginBottom: 10 }}>
        <button type="button" className={panel.ghost} disabled={loading} onClick={() => void load(1)}>Yenile</button>
      </div>
      {message && <div className={panel.error} role="alert">{message}</div>}
      {error && <div className={panel.error} role="alert">{error}</div>}
      {!loading && !error && items.length === 0 && (
        <p className={panel.muted}>Henüz bildiriminiz yok. Şikayetinizin durumu değiştiğinde burada görebilirsiniz.</p>
      )}
      <ul className={styles.list}>
        {items.map((n) => (
          <li key={n.id}>
            <button type="button" className={`${styles.item} ${n.read_at ? "" : styles.unreadItem}`} onClick={() => void open(n)}>
              <span className={styles.itemTop}>
                <strong>{n.title}</strong>
                {!n.read_at && <span className={panel.tabBadge}>Yeni</span>}
              </span>
              <span>{n.message}</span>
              <small>{when(n.created_at)}</small>
            </button>
          </li>
        ))}
      </ul>
      {loading && <p className={panel.muted} role="status">Yükleniyor…</p>}
      {!loading && (hasMore || error) && (
        <button type="button" className={panel.ghost} style={{ marginTop: 10 }}
          onClick={() => void load(error || page === 0 ? 1 : page + 1)}>
          {error ? "Yeniden Dene" : "Daha Fazla Göster"}
        </button>
      )}
    </section>
  );
}
