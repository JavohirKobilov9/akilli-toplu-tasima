"use client";

import { useCallback, useEffect, useState } from "react";
import { ApiError } from "../../lib/api";
import { getModeratorOverview, getMyPerformance, ModeratorOverview, MyPerformance, Performance } from "../../lib/ratingApi";
import styles from "./admin-panel.module.css";

const decimal = (n: number | null) => (n === null ? "-" : n.toLocaleString("tr-TR", { minimumFractionDigits: 1, maximumFractionDigits: 1 }));
const stars = (score: number) => "★".repeat(score) + "☆".repeat(5 - score);

// Değerlendirme listesi için sıralama ve süzme (istemcide).
type RatingSort = "new" | "old" | "high" | "low";
type ScoreFilter = "all" | "low" | "1" | "2" | "3" | "4" | "5";
type RatingFilters = { sort: RatingSort; score: ScoreFilter; withComment: boolean };
const DEFAULT_FILTERS: RatingFilters = { sort: "new", score: "all", withComment: false };

function applyFilters<T extends { score: number; comment: string | null }>(
  list: T[], dateOf: (r: T) => string, f: RatingFilters,
): T[] {
  const time = (r: T) => new Date(dateOf(r)).getTime();
  return list
    .filter((r) => f.score === "all" || (f.score === "low" ? r.score <= 2 : r.score === Number(f.score)))
    .filter((r) => !f.withComment || !!r.comment?.trim())
    .map((r, i) => ({ r, i }))
    // Eşit değerlerde gelen sıra korunur (moderatörde aynı günün kayıtları karışık kalır).
    .sort((a, b) => {
      const d = f.sort === "new" ? time(b.r) - time(a.r)
        : f.sort === "old" ? time(a.r) - time(b.r)
        : f.sort === "high" ? b.r.score - a.r.score || time(b.r) - time(a.r)
        : a.r.score - b.r.score || time(b.r) - time(a.r);
      return d || a.i - b.i;
    })
    .map(({ r }) => r);
}

function RatingFilterBar({ value, onChange, shown, total }: {
  value: RatingFilters; onChange: (f: RatingFilters) => void; shown: number; total: number;
}) {
  const filtered = value.score !== "all" || value.withComment;
  return (
    <div className={styles.filters} role="group" aria-label="Değerlendirme filtreleri">
      <select value={value.sort} onChange={(e) => onChange({ ...value, sort: e.target.value as RatingSort })} aria-label="Sıralama">
        <option value="new">Yeniden eskiye</option>
        <option value="old">Eskiden yeniye</option>
        <option value="high">Puan: yüksekten düşüğe</option>
        <option value="low">Puan: düşükten yükseğe</option>
      </select>
      <select value={value.score} onChange={(e) => onChange({ ...value, score: e.target.value as ScoreFilter })} aria-label="Puan">
        <option value="all">Tüm puanlar</option>
        {[5, 4, 3, 2, 1].map((n) => <option key={n} value={String(n)}>{stars(n)} ({n})</option>)}
        <option value="low">Düşük puanlar (1-2)</option>
      </select>
      <label className={styles.checkLabel}>
        <input type="checkbox" checked={value.withComment} onChange={(e) => onChange({ ...value, withComment: e.target.checked })} />
        Yalnızca yorumlu
      </label>
      <span className={styles.resultCount}>{filtered ? `${shown} / ${total} değerlendirme` : `${total} değerlendirme`}</span>
      {(filtered || value.sort !== "new") && (
        <button type="button" className={styles.ghost} onClick={() => onChange(DEFAULT_FILTERS)}>Sıfırla</button>
      )}
    </div>
  );
}

function Badges({ data }: { data: Performance }) {
  return (
    <ul className={styles.badgeGrid}>
      {data.badges.map((b) => (
        <li key={b.key} className={`${styles.badgeCard} ${b.earned ? styles.badgeEarned : ""}`}>
          <span aria-hidden="true">{b.earned ? "🏅" : "🔒"}</span>
          <strong>{b.name}</strong>
          <small>{b.description}</small>
          <small><b>{b.earned ? "Kazanıldı" : b.progress}</b></small>
        </li>
      ))}
    </ul>
  );
}

// Moderatör kendi puanını ve rozetlerini, başyönetici bütün moderatörleri görür.
export default function PerformancePanel({ token, manager }: { token: string; manager: boolean }) {
  const [mine, setMine] = useState<MyPerformance | null>(null);
  const [all, setAll] = useState<ModeratorOverview[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [filters, setFilters] = useState<RatingFilters>(DEFAULT_FILTERS);

  const load = useCallback(async () => {
    setError(null);
    try {
      if (manager) setAll(await getModeratorOverview(token));
      else setMine(await getMyPerformance(token));
    } catch (e) {
      setError(e instanceof ApiError ? e.message : "Puan bilgisi alınamadı.");
    }
  }, [token, manager]);

  useEffect(() => { void load(); }, [load]);

  if (error) {
    return <div className={styles.error} role="alert">{error} <button type="button" className={styles.ghost} onClick={() => void load()}>Tekrar dene</button></div>;
  }

  if (manager) {
    if (!all) return <p className={styles.muted}>Yükleniyor…</p>;
    if (all.length === 0) return <p className={styles.muted}>Henüz moderatör yok.</p>;
    const lists = all.map((m) => applyFilters(m.recent, (r) => r.rated_at, filters));
    const totalAll = all.reduce((n, m) => n + m.recent.length, 0);
    return (
      <section className={styles.performance}>
        <div className={styles.card}>
          <h2>Değerlendirme filtreleri</h2>
          <p className={styles.muted}>Bütün moderatörlerin değerlendirme listelerine uygulanır.</p>
          <RatingFilterBar value={filters} onChange={setFilters} total={totalAll}
            shown={lists.reduce((n, l) => n + l.length, 0)} />
        </div>
        {all.map((m, idx) => (
          <article key={m.id} className={styles.card}>
            <h2>{m.name}{!m.active && <span className={styles.muted}> (pasif)</span>}</h2>
            <p className={styles.muted}>
              Ortalama {decimal(m.average)} / 5 · {m.rating_count} değerlendirme · {m.confirmed_resolutions} onaylı çözüm
            </p>
            <Badges data={m} />
            <details className={styles.ratingDetails} open={filters !== DEFAULT_FILTERS && lists[idx].length > 0 ? true : undefined}>
              <summary>
                Değerlendirmeler ({lists[idx].length === m.recent.length ? m.recent.length : `${lists[idx].length} / ${m.recent.length}`})
              </summary>
              {m.recent.length === 0 && <p className={styles.muted}>Henüz değerlendirme yok.</p>}
              {m.recent.length > 0 && lists[idx].length === 0 && <p className={styles.muted}>Bu filtrelere uyan değerlendirme yok.</p>}
              {lists[idx].map((r) => (
                <div key={r.complaint_id} className={`${styles.ratingRow} ${r.score <= 2 ? styles.ratingLow : ""}`}>
                  <span className={styles.ratingStars} aria-label={`${r.score} yıldız`}>{stars(r.score)}</span>
                  <span>
                    <strong>{r.user_name}</strong> · #{r.complaint_id} {r.complaint_title}
                    {r.comment && <><br />{r.comment}</>}
                  </span>
                  <small className={styles.muted}>{new Date(r.rated_at).toLocaleDateString("tr-TR")}</small>
                </div>
              ))}
            </details>
          </article>
        ))}
      </section>
    );
  }

  if (!mine) return <p className={styles.muted}>Yükleniyor…</p>;
  const most = Math.max(1, ...mine.distribution.map((d) => d.count));
  const myList = applyFilters(mine.recent, (r) => r.rated_on, filters);

  return (
    <section className={styles.performance}>
      <div className={styles.stats}>
        <div className={styles.stat}><b>{decimal(mine.average)}</b><span>Ortalama puan (5 üzerinden)</span></div>
        <div className={styles.stat}><b>{mine.rating_count}</b><span>Değerlendirme</span></div>
        <div className={styles.stat}><b>{mine.confirmed_resolutions}</b><span>Onaylanan çözüm</span></div>
        <div className={styles.stat}><b>{decimal(mine.average_first_reply_hours)}</b><span>Ort. ilk yanıt (saat)</span></div>
      </div>
      <div className={styles.card}><h2>Rozetlerim</h2><Badges data={mine} /></div>
      <div className={styles.card}>
        <h2>Puan dağılımı</h2>
        {mine.distribution.map((d) => (
          <div key={d.score} className={styles.barRow}>
            <span>{d.score} yıldız</span>
            <div className={styles.bar}><i style={{ width: `${(d.count / most) * 100}%` }} /></div>
            <b>{d.count}</b>
          </div>
        ))}
      </div>
      <div className={styles.card}>
        <h2>Değerlendirmeler</h2>
        <p className={styles.muted}>Değerlendirmeler anonimdir; kimin ve hangi şikayet için verdiği gösterilmez.</p>
        {mine.recent.length > 0 && (
          <RatingFilterBar value={filters} onChange={setFilters} shown={myList.length} total={mine.recent.length} />
        )}
        {mine.recent.length === 0 && <p className={styles.muted}>Henüz değerlendirme yok.</p>}
        {mine.recent.length > 0 && myList.length === 0 && <p className={styles.muted}>Bu filtrelere uyan değerlendirme yok.</p>}
        {myList.map((r, i) => (
          <div key={i} className={styles.ratingRow}>
            <span className={styles.ratingStars} aria-label={`${r.score} yıldız`}>{stars(r.score)}</span>
            <span>{r.comment ?? <em className={styles.muted}>Yorum yazılmamış</em>}</span>
            <small className={styles.muted}>{new Date(r.rated_on).toLocaleDateString("tr-TR")}</small>
          </div>
        ))}
      </div>
    </section>
  );
}
