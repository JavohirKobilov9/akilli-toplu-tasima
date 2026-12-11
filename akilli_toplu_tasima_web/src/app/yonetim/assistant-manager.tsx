"use client";

import { useCallback, useEffect, useState } from "react";
import { ApiError } from "../../lib/api";
import {
  AnswerInput, AssistantAnswer, AssistantSummary, QuestionStat, deleteAnswer, getAnswers, getAssistantSummary, markHandled, saveAnswer,
} from "../../lib/assistantAdminApi";
import styles from "./admin-panel.module.css";

const errorText = (e: unknown, fallback: string) => (e instanceof ApiError ? e.message : fallback);
const EMPTY: AnswerInput = { title: "", keywords: "", answer: "", is_active: true };
const percent = (a: number, b: number) => (b === 0 ? "-" : `%${Math.round((a / b) * 100)}`);

// Asistan sekmesi (başyönetici): sorulanlar, cevaplanamayanlar, 👍/👎 ve belediyenin hazır cevapları.
export default function AssistantManager({ token }: { token: string }) {
  const [summary, setSummary] = useState<AssistantSummary | null>(null);
  const [answers, setAnswers] = useState<AssistantAnswer[] | null>(null);
  const [form, setForm] = useState<AnswerInput>(EMPTY);
  const [editId, setEditId] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const load = useCallback(async () => {
    try {
      const [s, a] = await Promise.all([getAssistantSummary(token), getAnswers(token)]);
      setSummary(s); setAnswers(a);
    } catch (e) {
      setAnswers((a) => a ?? []);
      setError(errorText(e, "Asistan bilgileri alınamadı."));
    }
  }, [token]);

  useEffect(() => { void load(); }, [load]);

  async function run(action: () => Promise<unknown>, done: string, fallback: string): Promise<boolean> {
    setBusy(true); setError(null); setNotice(null);
    try {
      await action();
      setNotice(done);
      await load();
      return true;
    } catch (e) {
      setError(errorText(e, fallback));
      return false;
    } finally {
      setBusy(false);
    }
  }

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    if (await run(() => saveAnswer(token, form, editId ?? undefined), editId ? "Cevap güncellendi." : "Cevap eklendi.", "Cevap kaydedilemedi.")) {
      setForm(EMPTY); setEditId(null);
    }
  }

  // Cevaplanamayan sorudan hızlı cevap: soru başlık ve anahtar sözcük olarak forma taşınır.
  function answerFor(q: QuestionStat) {
    setEditId(null);
    setForm({ title: q.question.slice(0, 100), keywords: q.question.toLowerCase(), answer: "", is_active: true });
    document.getElementById("asistan-cevap-formu")?.scrollIntoView({ behavior: "smooth" });
  }

  const questionTable = (title: string, hint: string, list: QuestionStat[], canHandle: boolean) => (
    <section className={styles.card}>
      <h2>{title}</h2>
      <p className={styles.hint}>{hint}</p>
      {list.length === 0 ? <p className={styles.empty}>Kayıt yok.</p> : (
        <div className={styles.tableWrap}>
          <table>
            <thead><tr><th>Soru</th><th>Kez</th><th aria-label="İşlemler" /></tr></thead>
            <tbody>
              {list.map((q) => (
                <tr key={q.norm}>
                  <td>{q.question}</td>
                  <td>{q.count}</td>
                  <td>
                    {canHandle && (
                      <>
                        <button type="button" className={styles.ghost} disabled={busy} onClick={() => answerFor(q)}>Cevap yaz</button>{" "}
                        <button type="button" className={styles.ghost} disabled={busy}
                          onClick={() => void run(() => markHandled(token, q.norm), "Soru ele alındı olarak işaretlendi.", "İşaretlenemedi.")}>Gerek yok</button>
                      </>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </section>
  );

  return (
    <div className={styles.performance}>
      {error && <p className={styles.error} role="alert">{error}</p>}
      {notice && <p className={styles.notice} role="status">{notice}</p>}

      <section className={styles.card}>
        <h2>Son {summary?.days ?? 30} gün</h2>
        {!summary ? <p>Yükleniyor…</p> : (
          <div className={styles.stats}>
            <div className={`${styles.stat} ${styles.s1}`}><b>{summary.total}</b><span>Sorulan soru</span></div>
            <div className={`${styles.stat} ${styles.s2}`}><b>{percent(summary.answered, summary.total)}</b><span>Cevaplanan</span></div>
            <div className={`${styles.stat} ${styles.s0}`}><b>{summary.unanswered}</b><span>Cevaplanamayan</span></div>
            <div className={`${styles.stat} ${styles.s1}`}><b>👍 {summary.helpful_up} · 👎 {summary.helpful_down}</b><span>Geri bildirim</span></div>
          </div>
        )}
      </section>

      {summary && questionTable("Cevaplanamayan sorular", "Asistanın anlayamadığı sorular. Sık sorulanlara hazır cevap yazın.", summary.unanswered_questions, true)}
      {summary && questionTable("İşe yaramadı denen cevaplar", "Kullanıcıların 👎 verdiği sorular. Cevabı iyileştirmek için hazır cevap ekleyebilirsiniz.", summary.disliked_questions, true)}
      {summary && questionTable("En çok sorulanlar", "Asistanın cevapladığı sık sorular.", summary.popular_questions, false)}

      <section className={styles.card} id="asistan-cevap-formu">
        <h2>{editId ? "Hazır cevabı düzenle" : "Hazır cevap ekle"}</h2>
        <p className={styles.hint}>Soruda anahtar sözcüklerden biri geçerse asistan bu cevabı verir (virgülle ayırın, örneğin: kayıp eşya, unuttum).</p>
        <form className={styles.stack} onSubmit={submit}>
          <label>Başlık
            <input value={form.title} maxLength={100} required onChange={(e) => setForm({ ...form, title: e.target.value })} />
          </label>
          <label>Anahtar sözcükler
            <input value={form.keywords} maxLength={500} required onChange={(e) => setForm({ ...form, keywords: e.target.value })} />
          </label>
          <label>Cevap
            <textarea value={form.answer} rows={4} minLength={5} maxLength={1000} required onChange={(e) => setForm({ ...form, answer: e.target.value })} />
          </label>
          <label className={styles.checkLabel}>
            <input type="checkbox" checked={form.is_active} onChange={(e) => setForm({ ...form, is_active: e.target.checked })} /> Yayında
          </label>
          <div>
            <button type="submit" className={styles.primary} disabled={busy}>{editId ? "Kaydet" : "Ekle"}</button>{" "}
            {(editId || form.title) && <button type="button" className={styles.ghost} onClick={() => { setForm(EMPTY); setEditId(null); }}>Vazgeç</button>}
          </div>
        </form>
      </section>

      <section className={styles.card}>
        <h2>Hazır cevaplar</h2>
        {answers === null ? <p>Yükleniyor…</p> : answers.length === 0 ? <p className={styles.empty}>Henüz hazır cevap eklenmedi.</p> : (
          <div className={styles.tableWrap}>
            <table>
              <thead><tr><th>Başlık</th><th>Anahtar sözcükler</th><th>Durum</th><th aria-label="İşlemler" /></tr></thead>
              <tbody>
                {answers.map((a) => (
                  <tr key={a.id}>
                    <td><strong>{a.title}</strong><br /><small>{a.answer}</small></td>
                    <td>{a.keywords}</td>
                    <td>{a.is_active ? "Yayında" : "Kapalı"}</td>
                    <td>
                      <button type="button" className={styles.ghost} onClick={() => { setEditId(a.id); setForm({ title: a.title, keywords: a.keywords, answer: a.answer, is_active: a.is_active }); document.getElementById("asistan-cevap-formu")?.scrollIntoView({ behavior: "smooth" }); }}>Düzenle</button>{" "}
                      <button type="button" className={styles.ghost} disabled={busy}
                        onClick={() => { if (window.confirm("Bu hazır cevap silinsin mi?")) void run(() => deleteAnswer(token, a.id), "Cevap silindi.", "Cevap silinemedi."); }}>Sil</button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </div>
  );
}
