"use client";

import { useEffect, useMemo, useState } from "react";
import { AdminLine, ApiError, getPublicLines } from "../../lib/api";
import { lineColor } from "../../lib/lineColors";
import { getLineStops } from "../../lib/memberApi";
import type { Stop } from "../../lib/memberApi";
import { getLineSchedules, istanbulNow, periodAppliesOn, ScheduleRow } from "../../lib/schedulesApi";
import styles from "./schedule.module.css";

const short = (t: string) => t.slice(0, 5);
const unique = <T,>(list: T[]) => [...new Set(list)];

// Herkese açık sefer saatleri: hat seç, tarife (gün) ve yönü seç, kalkış saatlerini gör.
// embedded: üye alanının içinde sekme olarak gösterilir (kendi sayfa başlığı ve arka planı olmaz).
export default function ScheduleView({ embedded = false }: { embedded?: boolean }) {
  const [lines, setLines] = useState<AdminLine[] | null>(null);
  const [lineId, setLineId] = useState<number | null>(null);
  const [rows, setRows] = useState<ScheduleRow[] | null>(null);
  const [stops, setStops] = useState<Stop[]>([]);
  const [period, setPeriod] = useState<string>("");
  const [direction, setDirection] = useState<string>("");
  const [error, setError] = useState<string | null>(null);
  const [now, setNow] = useState(() => istanbulNow());

  // Saat ilerledikçe "sıradaki sefer" güncellensin.
  useEffect(() => {
    const t = setInterval(() => setNow(istanbulNow()), 30000);
    return () => clearInterval(t);
  }, []);

  useEffect(() => {
    let cancelled = false;
    getPublicLines()
      .then((list) => {
        if (cancelled) return;
        const active = list.filter((l) => l.is_active !== false).sort((a, b) => a.code.localeCompare(b.code, "tr", { numeric: true }));
        setLines(active);
        // /sefer-saatleri?hat=BRT01 ile doğrudan bir hat açılabilir.
        const wanted = new URLSearchParams(window.location.search).get("hat")?.toUpperCase();
        const found = wanted ? active.find((l) => l.code.toUpperCase() === wanted) : undefined;
        if (found) setLineId(found.id);
      })
      .catch((e) => { if (!cancelled) { setLines([]); setError(e instanceof ApiError ? e.message : "Hatlar alınamadı."); } });
    return () => { cancelled = true; };
  }, []);

  useEffect(() => {
    if (lineId === null) return;
    let cancelled = false;
    setRows(null); setStops([]); setError(null);
    Promise.all([getLineSchedules(lineId), getLineStops(lineId).catch(() => [] as Stop[])])
      .then(([schedules, stopList]) => {
        if (cancelled) return;
        setRows(schedules);
        setStops(stopList);
        // Bugün geçerli olan tarife varsayılan seçilir; yoksa ilki.
        const periods = unique(schedules.map((r) => r.service_period));
        const today = istanbulNow().isoDay;
        setPeriod(periods.find((p) => periodAppliesOn(p, today)) ?? periods[0] ?? "");
        setDirection("");
      })
      .catch((e) => { if (!cancelled) { setRows([]); setError(e instanceof ApiError ? e.message : "Sefer saatleri alınamadı."); } });
    return () => { cancelled = true; };
  }, [lineId]);

  const line = lines?.find((l) => l.id === lineId) ?? null;
  const periods = useMemo(() => unique((rows ?? []).map((r) => r.service_period)), [rows]);
  const directions = useMemo(
    () => unique((rows ?? []).filter((r) => r.service_period === period).map((r) => r.direction || "Tek yön")), [rows, period]);
  const activeDirection = directions.includes(direction) ? direction : directions[0] ?? "";

  const times = useMemo(() => {
    const list = (rows ?? []).filter((r) => r.service_period === period && (r.direction || "Tek yön") === activeDirection);
    const seen = new Map<string, ScheduleRow>();
    for (const r of list) if (!seen.has(short(r.departure_time))) seen.set(short(r.departure_time), r);
    return [...seen.entries()].sort(([a], [b]) => a.localeCompare(b)).map(([time, r]) => ({ time, note: r.note }));
  }, [rows, period, activeDirection]);

  const isToday = periodAppliesOn(period, now.isoDay);
  const nextTime = isToday ? times.find((t) => t.time >= now.time)?.time ?? null : null;

  return (
    <main className={embedded ? undefined : styles.page}>
      {!embedded && (
        <header className={styles.top}>
          <div>
            <span className={styles.kicker}>BARTIN BELEDİYESİ · AKILLI TAŞIT</span>
            <h1>Hatlar ve sefer saatleri</h1>
          </div>
          <a className={styles.back} href="/">Ana sayfa</a>
        </header>
      )}

      <div className={styles.wrap}>
        <section className={styles.card}>
          <label>Hat seçin
            <select value={lineId ?? ""} disabled={!lines} onChange={(e) => setLineId(e.target.value ? Number(e.target.value) : null)}>
              <option value="">{lines ? "Bir hat seçin" : "Hatlar yükleniyor…"}</option>
              {lines?.map((l) => <option key={l.id} value={l.id}>{l.code} - {l.name}</option>)}
            </select>
          </label>
        </section>

        {error && <div className={styles.error} role="alert">{error}</div>}
        {lineId === null && !error && <p className={styles.muted}>Kalkış saatlerini ve durakları görmek için bir hat seçin.</p>}
        {lineId !== null && rows === null && <p className={styles.muted} role="status">Yükleniyor…</p>}

        {line && rows && !error && (<>
          <section className={styles.card}>
            <div className={styles.lineHead}>
              <i style={{ background: lineColor(line.code) }} aria-hidden="true" />
              <h2>{line.code} · {line.name}</h2>
            </div>
            {rows.length === 0 ? <p className={styles.muted}>Bu hat için henüz sefer saati verisi bulunmuyor.</p> : (<>
              <div className={styles.chips} role="group" aria-label="Tarife">
                {periods.map((p) => (
                  <button key={p} type="button" className={styles.chip} aria-pressed={p === period} onClick={() => setPeriod(p)}>
                    {p}{periodAppliesOn(p, now.isoDay) && <span className={styles.today}>bugün</span>}
                  </button>
                ))}
              </div>
              {directions.length > 1 && (
                <div className={styles.chips} role="group" aria-label="Yön">
                  {directions.map((d) => (
                    <button key={d} type="button" className={styles.chip} aria-pressed={d === activeDirection} onClick={() => setDirection(d)}>{d}</button>
                  ))}
                </div>
              )}
              {isToday && (
                <div className={styles.next} role="status">
                  {nextTime ? <>Sıradaki sefer: <b>{nextTime}</b></> : "Bugünkü seferler tamamlandı."}
                </div>
              )}
              <div className={styles.times}>
                {times.map(({ time, note }) => (
                  <span key={time} title={note ?? undefined}
                    className={`${styles.time} ${isToday && time < now.time ? styles.past : ""} ${time === nextTime ? styles.upcoming : ""}`}>
                    {time}
                  </span>
                ))}
              </div>
              <p className={styles.muted}>Saatler hat çizelgesindeki kalkış saatleridir; trafik durumuna göre değişebilir.</p>
            </>)}
          </section>

          {stops.length > 0 && (
            <details className={styles.card}>
              <summary>Duraklar ({stops.length})</summary>
              <ol className={styles.stops}>
                {stops.map((s, i) => <li key={s.id}><span>{i + 1}</span>{s.name}</li>)}
              </ol>
            </details>
          )}
        </>)}
      </div>
    </main>
  );
}
