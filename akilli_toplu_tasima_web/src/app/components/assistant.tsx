"use client";

import { useEffect, useRef, useState } from "react";
import { Bot, RotateCcw, Send, X } from "lucide-react";
import { apiRequest } from "../../lib/api";
import { KURUM, telLink } from "../../lib/kurum";
import { readSession } from "../../lib/memberSession";
import { ComplaintDraft, saveDraft } from "../sikayetler/complaint-form";
import styles from "./assistant.module.css";

type Link = { label: string; href: string; action?: string; draft?: ComplaintDraft };
type Reply = { answer: string; suggestions: string[]; link?: Link; context?: { line: string } | null };
type Message = { from: "bot" | "user"; text: string; link?: Link };

// Sunucuya ulaşılamazsa gösterilen hazır başlangıç.
const OFFLINE: Reply = {
  answer: `Asistana şu an ulaşılamıyor. ${KURUM.ad}’ni ${KURUM.telefon} numarasından arayabilirsiniz.`,
  suggestions: [],
};

// Sağ alttaki "Akıllı Taşıt Asistanı": hat, sefer, şikayet süreci ve iletişim sorularını kendi verimizle yanıtlar.
export default function Assistant() {
  const [open, setOpen] = useState(false);
  const [messages, setMessages] = useState<Message[]>([]);
  const [suggestions, setSuggestions] = useState<string[]>([]);
  const [text, setText] = useState("");
  const [busy, setBusy] = useState(false);
  // Önceki cevaptan gelen bağlam ("peki yarın?" gibi devam soruları için).
  const context = useRef<Reply["context"]>(null);
  const log = useRef<HTMLDivElement>(null);
  const input = useRef<HTMLInputElement>(null);

  async function ask(message: string, show = true) {
    if (show) setMessages((m) => [...m, { from: "user", text: message }]);
    setBusy(true);
    setSuggestions([]);
    let reply: Reply;
    try {
      // Giriş yapılmışsa oturum anahtarı gönderilir; "şikayetlerim ne durumda?" gibi sorular kişiye özel cevaplanır.
      const token = readSession()?.token ?? null;
      reply = (await apiRequest<{ data: Reply }>("/assistant", token, { method: "POST", body: JSON.stringify({ message, context: context.current ?? undefined }) })).data;
      context.current = reply.context ?? null;
    } catch {
      reply = OFFLINE;
    }
    setMessages((m) => [...m, { from: "bot", text: reply.answer, link: reply.link }]);
    setSuggestions(reply.suggestions);
    setBusy(false);
  }

  // İlk açılışta karşılama mesajı ve hazır sorular gelir.
  useEffect(() => {
    if (open && messages.length === 0) void ask("merhaba", false);
    if (open) input.current?.focus();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open]);

  useEffect(() => { log.current?.scrollTo({ top: log.current.scrollHeight }); }, [messages, busy]);

  function submit(e: React.FormEvent) {
    e.preventDefault();
    const value = text.trim();
    if (!value || busy) return;
    setText("");
    void ask(value);
  }

  function reset() {
    setMessages([]);
    context.current = null;
    void ask("merhaba", false);
  }

  if (!open) {
    return (
      <button type="button" className={styles.launcher} onClick={() => setOpen(true)} aria-label="Akıllı Taşıt Asistanı’nı aç">
        <Bot size={26} />
        <span>Bana sor</span>
      </button>
    );
  }

  return (
    <section className={styles.panel} role="dialog" aria-label="Akıllı Taşıt Asistanı" onKeyDown={(e) => { if (e.key === "Escape") setOpen(false); }}>
      <header>
        <span className={styles.avatar}><Bot size={20} /></span>
        <span className={styles.title}><strong>Akıllı Taşıt Asistanı</strong><small>{KURUM.ad}</small></span>
        <button type="button" onClick={reset} aria-label="Sohbeti yenile" title="Sohbeti yenile"><RotateCcw size={16} /></button>
        <button type="button" onClick={() => setOpen(false)} aria-label="Kapat" title="Kapat"><X size={18} /></button>
      </header>

      <div className={styles.log} ref={log} role="log" aria-live="polite">
        {messages.map((m, i) => (
          <div key={i} className={m.from === "bot" ? styles.bot : styles.user}>
            <p>{m.text}</p>
            {m.link && (
              <a href={m.link.href} target={m.link.href.startsWith("http") ? "_blank" : undefined} rel="noreferrer"
                onClick={() => { if (m.link?.draft) saveDraft(m.link.draft); }}>{m.link.label} →</a>
            )}
          </div>
        ))}
        {busy && <div className={styles.bot}><p className={styles.typing} aria-label="Yazıyor">● ● ●</p></div>}
        {!busy && suggestions.length > 0 && (
          <div className={styles.chips}>
            {suggestions.map((s) => <button key={s} type="button" onClick={() => void ask(s)}>{s}</button>)}
          </div>
        )}
      </div>

      <form onSubmit={submit}>
        <input ref={input} value={text} onChange={(e) => setText(e.target.value)} maxLength={300}
          placeholder="Sorunuzu yazın…" aria-label="Sorunuz" />
        <button type="submit" disabled={busy || !text.trim()} aria-label="Gönder"><Send size={18} /></button>
      </form>
      <footer>
        Asistan hata yapabilir. Acil durumlarda <a href={telLink(KURUM.acil)}>{KURUM.acil}</a>’yi arayın.
      </footer>
    </section>
  );
}
