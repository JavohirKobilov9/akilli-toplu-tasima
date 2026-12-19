"use client";

import { useEffect, useRef, useState } from "react";
import { Bot, RotateCcw, Send, ThumbsDown, ThumbsUp, X } from "lucide-react";
import { apiRequest } from "../../lib/api";
import { KURUM, telLink } from "../../lib/kurum";
import { readSession } from "../../lib/memberSession";
import { ComplaintDraft, saveDraft } from "../sikayetler/complaint-form";
import styles from "./assistant.module.css";

type Link = { label: string; href: string; action?: string; draft?: ComplaintDraft };
type Reply = { answer: string; suggestions: string[]; link?: Link; context?: { line: string } | null; log_id?: number; fallback?: boolean };
// offer: altında "Yetkili ile iletişime geç" butonu çıkar. offerUsed: buton kullanıldı.
type Message = { from: "bot" | "user"; text: string; link?: Link; logId?: number; vote?: boolean; offer?: boolean; offerUsed?: boolean };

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
  // Arka arkaya cevaplanamayan soru sayısı: ikiye çıkınca yetkiliye iletme önerilir.
  const misses = useRef(0);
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
    misses.current = reply.fallback ? misses.current + 1 : 0;
    const offer = misses.current >= 2 && reply.link?.action !== "handoff";
    setMessages((m) => [...m, { from: "bot", text: reply.answer, link: reply.link, logId: reply.log_id, offer }]);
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

  // 👍 / 👎: cevabın işe yarayıp yaramadığı panelde başyöneticiye görünür.
  function vote(index: number, helpful: boolean) {
    const logId = messages[index]?.logId;
    if (logId === undefined || messages[index].vote !== undefined) return;
    setMessages((m) => m.map((x, i) => (i === index ? { ...x, vote: helpful } : x)));
    void apiRequest("/assistant/feedback", null, { method: "POST", body: JSON.stringify({ log_id: logId, helpful }) }).catch(() => {});
  }

  // 👎 verilince, cevap yetmediyse yetkiliye ulaşma seçeneği sunulur.
  function voteDown(index: number) {
    vote(index, false);
    setMessages((m) => [...m, {
      from: "bot", offer: true,
      text: "Cevap işinize yaramadıysa bir yetkiliyle iletişime geçebilirsiniz. Yetkili müsait olduğunda size dönüş yapar; beklemeniz yeterli.",
    }]);
  }

  // Sohbeti özetiyle bir talebe çevirir; yetkili müsait olunca "Mesajlarım"dan yanıt yazar.
  async function handoff(index: number) {
    const session = readSession();
    if (!session) {
      setMessages((m) => [...m, { from: "bot", text: "Yetkiliye ulaşabilmem için giriş yapmanız gerekir; yanıtı da hesabınızdan okuyacaksınız.", link: { label: "Giriş yap", href: "/sikayetler" } }]);
      return;
    }
    setMessages((m) => m.map((x, i) => (i === index ? { ...x, offerUsed: true } : x)));
    setBusy(true);
    const lastQuestion = [...messages].reverse().find((x) => x.from === "user")?.text ?? "Yetkiliyle görüşmek istiyorum";
    const transcript = messages.slice(-8).map((x) => ({ from: x.from, text: x.text.slice(0, 600) }));
    try {
      const res = await apiRequest<{ data: { complaint_id: number; existing: boolean } }>("/assistant/handoff", session.token, {
        method: "POST",
        body: JSON.stringify({ question: lastQuestion, transcript, line_code: context.current?.line }),
      });
      setMessages((m) => [...m, {
        from: "bot",
        text: (res.data.existing
          ? "Zaten açık bir talebiniz var; yeni sorunuzu ona ekledim. "
          : "Talebiniz yetkiliye iletildi. ")
          + "Yetkili müsait olduğunda size dönüş yapacak, beklemeniz yeterli. Yanıt gelince bildirim alırsınız; “Mesajlarım” bölümünden de okuyabilirsiniz.",
        link: { label: "Talebimi görüntüle", href: `/sikayetler?id=${res.data.complaint_id}` },
      }]);
    } catch (e) {
      setMessages((m) => m.map((x, i) => (i === index ? { ...x, offerUsed: false } : x)));
      setMessages((m) => [...m, { from: "bot", text: e instanceof Error ? e.message : `Talep iletilemedi. ${KURUM.ad}’ni ${KURUM.telefon} numarasından arayabilirsiniz.` }]);
    }
    setBusy(false);
  }

  function reset() {
    setMessages([]);
    context.current = null;
    misses.current = 0;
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
            {m.logId !== undefined && (
              <div className={styles.vote} role="group" aria-label="Bu cevap işinize yaradı mı?">
                {m.vote === undefined ? (
                  <>
                    <span>İşe yaradı mı?</span>
                    <button type="button" onClick={() => vote(i, true)} aria-label="Evet, işe yaradı"><ThumbsUp size={14} /></button>
                    <button type="button" onClick={() => voteDown(i)} aria-label="Hayır, işe yaramadı"><ThumbsDown size={14} /></button>
                  </>
                ) : <span role="status">Geri bildiriminiz için teşekkürler.</span>}
              </div>
            )}
            {(m.offer || m.link?.action === "handoff") && !m.offerUsed && (
              <button type="button" className={styles.handoff} disabled={busy} onClick={() => void handoff(i)}>Yetkili ile iletişime geç</button>
            )}
            {m.link && m.link.action !== "handoff" && (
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
