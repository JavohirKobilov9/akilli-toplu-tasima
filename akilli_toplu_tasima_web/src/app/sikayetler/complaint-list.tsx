"use client";

import { useCallback, useEffect, useState } from "react";
import { AdminLine, getPublicLines, STATUSES } from "../../lib/api";
import {
  CommunityPeriod, CommunitySummary, CommunityTab, errorText, getCommunity, getMyComplaints, MemberComplaint,
} from "../../lib/memberApi";
import { lineColor } from "../../lib/lineColors";
import panel from "../yonetim/admin-panel.module.css";
import styles from "./member.module.css";
import { lineLabel, simplify, statusClass, when } from "./format";
import PeriodSelect from "../components/period-select";
import { countText, PERIOD_PHRASE } from "../../lib/period";
// Güncelde eski ama çözülmemiş şikayetler kaybolmasın diye varsayılan "Tümü"dür.
const DEFAULT_PERIOD: Record<CommunityTab, CommunityPeriod> = { current: "all", resolved: "month" };
const decimal = (n: number) => n.toLocaleString("tr-TR", { maximumFractionDigits: 1 });
const solvedIn = (days: number | null | undefined) =>
  days === null || days === undefined ? "" : days === 0 ? "aynı gün" : `${days} günde`;

// Topluluk listesi ya da "Şikayetlerim". Arama mobildekiyle aynı: her kelime bir alanda geçmelidir.
export default function ComplaintList({ token, mine, unread, onOpen, onError }: {
  token: string;
  mine: boolean;
  unread: Record<number, number>;
  onOpen: (id: number) => void;
  onError: (error: unknown) => boolean;
}) {
  const [items, setItems] = useState<MemberComplaint[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [query, setQuery] = useState("");
  const [lineF, setLineF] = useState("");
  const [statusF, setStatusF] = useState("");
  const [lines, setLines] = useState<AdminLine[]>([]);
  const [tab, setTab] = useState<CommunityTab>("current");
  const [period, setPeriod] = useState<CommunityPeriod>("all");
  const [summary, setSummary] = useState<CommunitySummary | null>(null);

  // Hat filtresi şikayeti olmayanlar dahil bütün hatları gösterir.
  // Hatlar alınamazsa filtre, listedeki şikayetlerin hatlarıyla çalışmaya devam eder.
  useEffect(() => {
    if (mine) return;
    let cancelled = false;
    getPublicLines().then((l) => { if (!cancelled) setLines(l); }).catch(() => undefined);
    return () => { cancelled = true; };
  }, [mine]);

  const load = useCallback(async () => {
    setError(null); setItems(null);
    try {
      if (mine) {
        setItems(await getMyComplaints(token));
      } else {
        const res = await getCommunity(token, tab, period);
        setSummary(res.summary ?? null);
        setItems(res.data);
      }
    } catch (e) {
      if (!onError(e)) setError(errorText(e, "Şikayetler yüklenirken hata oluştu."));
    }
  }, [token, mine, onError, tab, period]);

  function switchTab(next: CommunityTab) {
    if (next === tab) return;
    setTab(next);
    setPeriod(DEFAULT_PERIOD[next]);
    setLineF("");
  }

  const resolved = !mine && tab === "resolved";
  const header = mine ? null : (
    <>
      <div className={styles.tabs} role="tablist" aria-label="Topluluk şikayetleri">
        {([["current", "Güncel"], ["resolved", "Çözülenler"]] as const).map(([key, label]) => (
          <button key={key} type="button" role="tab" aria-selected={tab === key}
            className={`${styles.tab} ${tab === key ? styles.tabOn : ""}`} onClick={() => switchTab(key)}>
            {label}
          </button>
        ))}
      </div>
      {summary && summary.resolved_last_30_days > 0 && (
        <p className={styles.summary}>
          ✓ Son 30 günde <b>{summary.resolved_last_30_days}</b> şikayet çözüldü
          {summary.average_resolution_days !== null && <> · ortalama <b>{decimal(summary.average_resolution_days)}</b> günde</>}
        </p>
      )}
    </>
  );

  useEffect(() => { void load(); }, [load]);

  if (error) {
    return (
      <section>
        {header}
        <div className={panel.error} role="alert">
          {error} <button type="button" className={panel.ghost} onClick={() => void load()}>Tekrar dene</button>
        </div>
      </section>
    );
  }
  if (!items) return <section>{header}<p className={panel.muted} role="status">Yükleniyor…</p></section>;
  if (mine && items.length === 0) return <p className={panel.muted}>Henüz şikayetiniz bulunmuyor.</p>;

  const lineNames = new Map(lines.map((l) => [l.code, l.name]));
  const lineCounts = new Map<string, number>();
  items.forEach((c) => {
    if (!c.line) return;
    lineCounts.set(c.line.code, (lineCounts.get(c.line.code) ?? 0) + 1);
    if (!lineNames.has(c.line.code)) lineNames.set(c.line.code, c.line.name);
  });
  const lineOptions = [...lineNames].sort((a, b) => a[0].localeCompare(b[0], "tr", { numeric: true }));
  const words = simplify(query).split(/\s+/).filter(Boolean);
  const shown = items.filter((c) => {
    if (lineF && c.line?.code !== lineF) return false;
    if (statusF && c.status !== statusF) return false;
    const text = simplify(`${c.title} ${c.description} ${lineLabel(c)} ${c.stop?.name ?? ""} ${c.category} ${c.user_display_name ?? ""}`);
    return words.every((w) => text.includes(w));
  });

  const periodText = PERIOD_PHRASE[period];
  const emptyText = (() => {
    const where = lineF ? "bu hatta " : "";
    const noun = resolved ? "çözülen şikayet" : "şikayet";
    if (query.trim()) return "Bu filtrelerde şikayet bulunamadı.";
    return periodText ? `${periodText} ${where}${noun} yok.` : `Henüz ${where}${noun} bulunmuyor.`;
  })();

  return (
    <section>
      {header}
      <div className={panel.filters}>
        <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Ara: başlık, açıklama, hat, kategori..." aria-label="Şikayet ara" />
        {mine ? (
          <select value={statusF} onChange={(e) => setStatusF(e.target.value)} aria-label="Durum filtresi">
            <option value="">Tüm durumlar</option>
            {STATUSES.map((s) => <option key={s}>{s}</option>)}
          </select>
        ) : (
          <select value={lineF} onChange={(e) => setLineF(e.target.value)} aria-label="Hat filtresi">
            <option value="">Tüm Hatlar</option>
            {lineOptions.map(([code, name]) => (
              <option key={code} value={code}>{code} - {name} ({lineCounts.get(code) ?? 0})</option>
            ))}
          </select>
        )}
        {!mine && (
          <PeriodSelect value={period} onChange={(p: CommunityPeriod) => setPeriod(p)} allLabel="Tümü" hideAll={resolved}
            label={resolved ? "Çözülme zamanı" : "Yazılma zamanı"} />
        )}
      </div>
      {!mine && resolved && <p className={panel.muted}>Çözülen şikayetler 30 gün sonra arşive kaldırılır.</p>}
      {!mine && shown.length > 0 && (
        <p className={styles.resultCount} role="status">
          {countText(shown.length, period, resolved ? "çözülen şikayet" : "şikayet")}{lineF ? ` · ${lineF}` : ""}
        </p>
      )}
      {shown.length === 0 && <p className={panel.muted}>{mine ? "Bu filtrelerde şikayet bulunamadı." : emptyText}</p>}
      <ul className={styles.list}>
        {shown.map((c) => (
          <li key={c.id}>
            <button type="button" className={styles.item} style={{ borderLeftColor: lineColor(c.line?.code) }} onClick={() => onOpen(c.id)}>
              <span className={styles.itemTop}>
                <strong>{c.title}</strong>
                {resolved ? (
                  <span className={styles.solvedBadge}>✓ Çözüldü{c.resolution_days != null ? ` · ${solvedIn(c.resolution_days)}` : ""}</span>
                ) : (
                  <span className={`${panel.status} ${panel[statusClass(c.status)]}`}>{c.status}</span>
                )}
              </span>
              <span className={styles.excerpt}>{c.description}</span>
              {c.rating_score != null && <span className={styles.score}>★ {c.rating_score}/5</span>}
              <small>
                {[mine ? null : c.user_display_name, c.category, lineLabel(c),
                  resolved && c.resolved_on ? `Çözüldü: ${when(c.resolved_on)}` : when(c.created_at),
                  c.support_count ? `${c.support_count} destek` : null].filter(Boolean).join(" · ")}
              </small>
              {mine && c.status === "Çözüldü" && c.resolution_state === "pending" && <em>Onayınız bekleniyor</em>}
              {(unread[c.id] ?? 0) > 0 && mine && <em>{unread[c.id]} okunmamış mesaj</em>}
            </button>
          </li>
        ))}
      </ul>
    </section>
  );
}
