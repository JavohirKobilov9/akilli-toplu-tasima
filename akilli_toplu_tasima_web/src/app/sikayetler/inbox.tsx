"use client";

import { useCallback, useEffect, useState } from "react";
import { Conversation, getConversations } from "../../lib/api";
import { errorText, getMyComplaints, MemberComplaint } from "../../lib/memberApi";
import Messages from "../yonetim/messages";
import panel from "../yonetim/admin-panel.module.css";
import { lineLabel, when } from "./format";

// Üyenin mesaj kutusu. "Yeni mesaj" mobildeki gibi önce kendi şikayetini seçtirir.
export default function Inbox({ token, onOpenComplaint, onRead, onError }: {
  token: string;
  onOpenComplaint: (id: number) => void;
  onRead: () => void;
  onError: (error: unknown) => boolean;
}) {
  const [items, setItems] = useState<Conversation[] | null>(null);
  const [own, setOwn] = useState<MemberComplaint[]>([]);
  const [selected, setSelected] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    try {
      const [conversations, complaints] = await Promise.all([getConversations(token), getMyComplaints(token)]);
      setItems(conversations); setOwn(complaints); setError(null);
      onRead();
    } catch (e) {
      if (!onError(e)) setError(errorText(e, "Mesajlar alınamadı."));
    }
  }, [token, onRead, onError]);

  useEffect(() => {
    void load();
    const timer = setInterval(() => { if (document.visibilityState === "visible") void load(); }, 10000);
    return () => clearInterval(timer);
  }, [load]);

  return (
    <section className={panel.inbox}>
      <div className={panel.inboxList}>
        {error && <div className={panel.error} role="alert">{error}</div>}
        {own.length > 0 && (
          <select className={panel.quick} value="" aria-label="Yeni mesaj için şikayet seç"
            onChange={(e) => setSelected(Number(e.target.value) || null)}>
            <option value="">✎ Yeni mesaj: şikayetini seç…</option>
            {own.map((c) => <option key={c.id} value={c.id}>{c.line ? `${c.line.code} · ` : ""}{c.title}</option>)}
          </select>
        )}
        {!items && !error && <p className={panel.muted}>Yükleniyor…</p>}
        {items?.length === 0 && (
          <p className={panel.muted}>
            {own.length === 0 ? "Mesaj yazmak için önce bir şikayet oluştur." : "Henüz mesajlaşma yok."}
          </p>
        )}
        {items?.map((c) => (
          <button key={c.complaint_id} type="button" onClick={() => setSelected(c.complaint_id)}
            className={`${panel.convo} ${selected === c.complaint_id ? panel.convoActive : ""}`}>
            <span className={panel.convoTop}>
              <strong>{c.title}</strong>
              <small>{c.last_at ? when(c.last_at) : ""}</small>
            </span>
            <span className={panel.convoBody}>{c.last_sender_role === "user" ? "Sen: " : ""}{c.last_body}</span>
            {c.unread > 0 && <b className={panel.unread}>{c.unread}</b>}
          </button>
        ))}
      </div>
      <div className={panel.inboxChat}>
        {selected ? (
          <>
            <button type="button" className={panel.ghost} onClick={() => onOpenComplaint(selected)}>
              {lineLabel(own.find((c) => c.id === selected) ?? ({ line: null } as MemberComplaint))} · Şikayeti aç
            </button>
            <Messages key={selected} token={token} complaintId={selected} showSummary member />
          </>
        ) : <p className={panel.muted}>Sohbet etmek için soldan bir konuşma ya da şikayet seç.</p>}
      </div>
    </section>
  );
}
