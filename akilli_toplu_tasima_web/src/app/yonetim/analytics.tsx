"use client";

import { useCallback, useEffect, useState } from "react";
import { ApiError } from "../../lib/api";
import { Analytics, AnalyticsDays, getAnalytics, GroupStat, VehicleStat } from "../../lib/analyticsApi";
import styles from "./admin-panel.module.css";

const RANGES: [AnalyticsDays, string][] = [[7, "Son 7 gün"], [30, "Son 30 gün"], [90, "Son 3 ay"], [365, "Son 1 yıl"]];
// Kategorik palet, sabit sırayla: 1 = gelen, 2 = çözülen (renk körlüğü kontrolünden geçti).
const CREATED = "#257de0";
const RESOLVED = "#f47230";

const num = (n: number | null, suffix = "") =>
  n === null ? "-" : `${n.toLocaleString("tr-TR", { maximumFractionDigits: 1 })}${suffix}`;
const dayLabel = (iso: string, weekly: boolean) => {
  const d = new Date(`${iso}T00:00:00`);
  const s = d.toLocaleDateString("tr-TR", { day: "numeric", month: "short" });
  return weekly ? `${s} haftası` : s;
};

// Gelen ve çözülen şikayetler: iki seri, yan yana ince sütunlar; üzerine gelince ayrıntı.
export function TrendChart({ data }: { data: Analytics }) {
  const [hover, setHover] = useState<number | null>(null);
  const [asTable, setAsTable] = useState(false);
  const weekly = data.grouping === "week";
  const rows = data.trend;
  const max = Math.max(1, ...rows.map((r) => Math.max(r.created, r.resolved)));
  const W = 760, H = 220, L = 34, B = 26, T = 8;
  const step = (W - L) / rows.length;
  const bw = Math.max(2, Math.min(14, step / 2 - 2));
  const y = (v: number) => T + (H - T - B) * (1 - v / max);
  const ticks = [0, Math.round(max / 2), max].filter((v, i, a) => a.indexOf(v) === i);
  const labelEvery = Math.ceil(rows.length / 8);
  const hovered = hover === null ? null : rows[hover];

  return (
    <div className={styles.card}>
      <div className={styles.chartHead}>
        <h2>Gelen ve çözülen şikayetler ({weekly ? "haftalık" : "günlük"})</h2>
        <div className={styles.legend}>
          <span><i style={{ background: CREATED }} />Gelen</span>
          <span><i style={{ background: RESOLVED }} />Çözülen</span>
          <button type="button" className={styles.ghost} onClick={() => setAsTable(!asTable)}>
            {asTable ? "Grafik olarak göster" : "Tablo olarak göster"}
          </button>
        </div>
      </div>
      {asTable ? (
        <div className={styles.tableWrap}>
          <table>
            <thead><tr><th>{weekly ? "Hafta" : "Gün"}</th><th>Gelen</th><th>Çözülen</th></tr></thead>
            <tbody>{rows.map((r) => <tr key={r.date}><td>{dayLabel(r.date, weekly)}</td><td>{r.created}</td><td>{r.resolved}</td></tr>)}</tbody>
          </table>
        </div>
      ) : (
        <div className={styles.chartBox}>
          <svg viewBox={`0 0 ${W} ${H}`} role="img" aria-label="Gelen ve çözülen şikayet trendi" onMouseLeave={() => setHover(null)}>
            {ticks.map((t) => (
              <g key={t}>
                <line x1={L} x2={W} y1={y(t)} y2={y(t)} stroke="#e3e8f0" />
                <text x={L - 6} y={y(t) + 4} textAnchor="end" fontSize="11" fill="#5b6b82">{t}</text>
              </g>
            ))}
            {rows.map((r, i) => {
              const cx = L + step * i + step / 2;
              const bar = (v: number, x: number, color: string) => v > 0 && (
                <rect x={x} y={y(v)} width={bw} height={H - B - y(v)} rx={Math.min(4, bw / 2)} fill={color} />
              );
              return (
                <g key={r.date} onMouseEnter={() => setHover(i)}>
                  {hover === i && <rect x={L + step * i} y={T} width={step} height={H - T - B} fill="#f1f5fb" />}
                  {bar(r.created, cx - bw - 1, CREATED)}
                  {bar(r.resolved, cx + 1, RESOLVED)}
                  {i % labelEvery === 0 && (
                    <text x={cx} y={H - 8} textAnchor="middle" fontSize="11" fill="#5b6b82">{dayLabel(r.date, false)}</text>
                  )}
                  {/* Fare hedefi sütundan geniş. */}
                  <rect x={L + step * i} y={T} width={step} height={H - T - B} fill="transparent" />
                </g>
              );
            })}
            <line x1={L} x2={W} y1={H - B} y2={H - B} stroke="#c9d3e3" />
          </svg>
          {hovered && hover !== null && (
            <div className={styles.chartTip} style={{ left: `${((L + step * hover + step / 2) / W) * 100}%` }}>
              <b>{dayLabel(hovered.date, weekly)}</b>
              <span><i style={{ background: CREATED }} />Gelen: {hovered.created}</span>
              <span><i style={{ background: RESOLVED }} />Çözülen: {hovered.resolved}</span>
            </div>
          )}
        </div>
      )}
    </div>
  );
}

// Hat / kategori bazında çözüm süresi: en yavaş en üstte.
// Dönemde en çok şikayet alan araçlar: aynı plakaya tekrar eden şikayetler öne çıkar.
export function VehicleTable({ rows }: { rows: VehicleStat[] }) {
  return (
    <div className={styles.card}>
      <h2>En çok şikayet alan araçlar</h2>
      {rows.length === 0 ? <p className={styles.muted}>Bu dönemde plaka yazılmış şikayet yok.</p> : (
        <div className={styles.tableWrap}>
          <table>
            <thead><tr><th>Plaka</th><th>Hat</th><th>Şikayet</th><th>Şu an açık</th></tr></thead>
            <tbody>
              {rows.map((v) => (
                <tr key={v.plate}><td><b>{v.plate}</b></td><td>{v.lines.join(", ") || "-"}</td><td>{v.complaints}</td><td>{v.open}</td></tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}

export function ResolutionTable({ title, label, rows }: { title: string; label: string; rows: GroupStat[] }) {
  const max = Math.max(1, ...rows.map((r) => r.average_days ?? 0));
  return (
    <div className={styles.card}>
      <h2>{title}</h2>
      {rows.length === 0 ? <p className={styles.muted}>Bu dönemde çözülen şikayet yok.</p> : (
        <div className={styles.tableWrap}>
          <table>
            <thead><tr><th>{label}</th><th>Ort. çözüm süresi</th><th>Çözülen</th><th>Şu an açık</th></tr></thead>
            <tbody>
              {rows.map((r) => (
                <tr key={r.key}>
                  <td title={r.name ?? undefined}>{r.key}{r.name ? <small className={styles.muted}> · {r.name}</small> : null}</td>
                  <td>
                    <div className={styles.inlineBar}>
                      <div className={styles.bar}><i style={{ width: `${((r.average_days ?? 0) / max) * 100}%` }} /></div>
                      <b>{num(r.average_days, " gün")}</b>
                    </div>
                  </td>
                  <td>{r.resolved}</td>
                  <td>{r.open}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}

// --- Rapor çıktısı ---------------------------------------------------------

const rangeName = (days: AnalyticsDays) => RANGES.find(([d]) => d === days)?.[1] ?? `${days} gün`;

function reportRows(a: Analytics): string[][] {
  const weekly = a.grouping === "week";
  const s = a.summary;
  const group = (title: string, rows: GroupStat[]) => [
    [], [title], ["Ad", "Açıklama", "Ort. çözüm süresi (gün)", "Çözülen", "Şu an açık"],
    ...rows.map((r) => [r.key, r.name ?? "", num(r.average_days), String(r.resolved), String(r.open)]),
  ];
  return [
    ["Akıllı Toplu Taşıma Şikayet Raporu"],
    ["Dönem", rangeName(a.days)],
    ["Oluşturulma", new Date().toLocaleString("tr-TR")],
    [],
    ["Özet"],
    ["Gelen şikayet", String(s.created)],
    ["Çözülen şikayet", String(s.resolved)],
    ["Ortalama çözüm süresi (gün)", num(s.average_resolution_days)],
    ["Ortanca çözüm süresi (gün)", num(s.median_resolution_days)],
    ["Şu an açık", String(s.open_now)],
    ["En eski açık şikayet (gün)", num(s.oldest_open_days)],
    [],
    [weekly ? "Haftalık trend" : "Günlük trend"],
    [weekly ? "Hafta başı" : "Gün", "Gelen", "Çözülen"],
    ...a.trend.map((t) => [t.date, String(t.created), String(t.resolved)]),
    ...group("Hatlara göre çözüm süresi", a.resolution_by_line),
    ...group("Kategorilere göre çözüm süresi", a.resolution_by_category),
    [],
    ["En çok şikayet alan araçlar"],
    ["Plaka", "Hat", "Şikayet", "Şu an açık"],
    ...a.complaints_by_vehicle.map((v) => [v.plate, v.lines.join(", "), String(v.complaints), String(v.open)]),
  ];
}

// Excel Türkçe ayarında ";" ayırıcı ve UTF-8 BOM ile doğru açılır.
function downloadCsv(a: Analytics) {
  const cell = (v: string) => (/[";\n]/.test(v) ? `"${v.replace(/"/g, '""')}"` : v);
  const csv = "﻿" + reportRows(a).map((r) => r.map(cell).join(";")).join("\r\n");
  const url = URL.createObjectURL(new Blob([csv], { type: "text/csv;charset=utf-8" }));
  const link = document.createElement("a");
  link.href = url;
  link.download = `sikayet-raporu-${a.days}-gun-${new Date().toISOString().slice(0, 10)}.csv`;
  link.click();
  URL.revokeObjectURL(url);
}

// Yazdırılabilir rapor; tarayıcının "PDF olarak kaydet" seçeneğiyle PDF alınır.
function printReport(a: Analytics) {
  const esc = (v: string) => v.replace(/[&<>"]/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" })[c]!);
  const s = a.summary;
  const table = (head: string[], rows: string[][]) =>
    `<table><thead><tr>${head.map((h) => `<th>${esc(h)}</th>`).join("")}</tr></thead><tbody>${
      rows.map((r) => `<tr>${r.map((c) => `<td>${esc(c)}</td>`).join("")}</tr>`).join("")}</tbody></table>`;
  const group = (rows: GroupStat[]) => table(["Ad", "Ort. çözüm (gün)", "Çözülen", "Şu an açık"],
    rows.map((r) => [r.name ? `${r.key} · ${r.name}` : r.key, num(r.average_days), String(r.resolved), String(r.open)]));
  const weekly = a.grouping === "week";
  const html = `<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Şikayet Raporu</title><style>
    body{font-family:system-ui,sans-serif;color:#142c4d;margin:32px;font-size:13px}
    h1{font-size:20px;margin:0 0 4px}h2{font-size:15px;margin:24px 0 8px}
    .muted{color:#5b6b82}.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}
    .stats div{border:1px solid #c9d3e3;border-radius:8px;padding:10px}.stats b{display:block;font-size:20px}
    table{border-collapse:collapse;width:100%}th,td{border-bottom:1px solid #e3e8f0;padding:5px 8px;text-align:left}
    th{background:#f1f5fb}@media print{body{margin:12mm}}
  </style></head><body>
    <h1>Akıllı Toplu Taşıma · Şikayet Raporu</h1>
    <p class="muted">Dönem: ${esc(rangeName(a.days))} · Oluşturulma: ${esc(new Date().toLocaleString("tr-TR"))}</p>
    <div class="stats">
      <div><b>${s.created}</b>Gelen şikayet</div><div><b>${s.resolved}</b>Çözülen şikayet</div>
      <div><b>${num(s.average_resolution_days)}</b>Ort. çözüm süresi (gün)</div>
      <div><b>${num(s.median_resolution_days)}</b>Ortanca çözüm süresi (gün)</div>
      <div><b>${s.open_now}</b>Şu an açık</div><div><b>${num(s.oldest_open_days)}</b>En eski açık (gün)</div>
    </div>
    <h2>Hatlara göre çözüm süresi (en yavaş üstte)</h2>${group(a.resolution_by_line)}
    <h2>Kategorilere göre çözüm süresi</h2>${group(a.resolution_by_category)}
    <h2>En çok şikayet alan araçlar</h2>${table(["Plaka", "Hat", "Şikayet", "Şu an açık"],
      a.complaints_by_vehicle.map((v) => [v.plate, v.lines.join(", "), String(v.complaints), String(v.open)]))}
    <h2>${weekly ? "Haftalık" : "Günlük"} trend</h2>${table([weekly ? "Hafta başı" : "Gün", "Gelen", "Çözülen"],
      a.trend.map((t) => [dayLabel(t.date, weekly), String(t.created), String(t.resolved)]))}
  </body></html>`;
  const w = window.open("", "_blank");
  if (!w) return false;
  w.document.write(html);
  w.document.close();
  w.focus();
  w.print();
  return true;
}

export default function AnalyticsPanel({ token }: { token: string }) {
  const [days, setDays] = useState<AnalyticsDays>(30);
  const [data, setData] = useState<Analytics | null>(null);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    setError(null); setData(null);
    try {
      setData(await getAnalytics(token, days));
    } catch (e) {
      setError(e instanceof ApiError ? e.message : "Analiz verileri alınamadı.");
    }
  }, [token, days]);

  useEffect(() => { void load(); }, [load]);

  const s = data?.summary;
  return (
    <section className={styles.performance}>
      <div className={styles.filters} role="group" aria-label="Analiz filtreleri">
        <select value={days} onChange={(e) => setDays(Number(e.target.value) as AnalyticsDays)} aria-label="Dönem">
          {RANGES.map(([d, label]) => <option key={d} value={d}>{label}</option>)}
        </select>
        <button type="button" className={styles.ghost} disabled={!data} onClick={() => data && downloadCsv(data)}>
          Excel&apos;e aktar (CSV)
        </button>
        <button type="button" className={styles.ghost} disabled={!data}
          onClick={() => { if (data && !printReport(data)) setError("Rapor penceresi açılamadı. Açılır pencere engelini kaldırın."); }}>
          Yazdır / PDF
        </button>
      </div>

      {error && <div className={styles.error} role="alert">{error} <button type="button" className={styles.ghost} onClick={() => void load()}>Tekrar dene</button></div>}
      {!data && !error && <p className={styles.muted} role="status">Yükleniyor…</p>}

      {data && s && (<>
        <div className={styles.stats}>
          <div className={styles.stat}><b>{s.created}</b><span>Gelen şikayet</span></div>
          <div className={styles.stat}><b>{s.resolved}</b><span>Çözülen şikayet</span></div>
          <div className={styles.stat}><b>{num(s.average_resolution_days)}</b><span>Ort. çözüm süresi (gün)</span></div>
          <div className={styles.stat}><b>{s.open_now}</b><span>Şu an açık</span></div>
          <div className={styles.stat}><b>{num(s.oldest_open_days)}</b><span>En eski açık şikayet (gün)</span></div>
        </div>
        <TrendChart data={data} />
        <div className={styles.charts}>
          <ResolutionTable title="Hatlara göre çözüm süresi" label="Hat" rows={data.resolution_by_line} />
          <ResolutionTable title="Kategorilere göre çözüm süresi" label="Kategori" rows={data.resolution_by_category} />
        </div>
        <VehicleTable rows={data.complaints_by_vehicle} />
        <p className={styles.muted}>
          Çözüm süresi, şikayetin yazılmasından personelin &quot;Çözüldü&quot; yapmasına kadar geçen süredir. Ortanca: {num(s.median_resolution_days, " gün")}.
          En yavaş çözülen hat ve kategori listenin en üstündedir.
        </p>
      </>)}
    </section>
  );
}
