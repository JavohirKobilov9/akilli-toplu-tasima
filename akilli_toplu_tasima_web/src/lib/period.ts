// Ortak süre filtresi: topluluk listesi, yönetim paneli ve haritalar aynı seçenekleri kullanır.
// "date:2026-12-28" biçimi: takvimden seçilen tek bir gün (Bartın saatine göre).
export type Period = "all" | "day" | "week" | "month" | `date:${string}`;
export type FixedPeriod = "all" | "day" | "week" | "month";

export const PERIOD_OPTIONS: [FixedPeriod, string][] = [
  ["all", "Tüm zamanlar"], ["day", "Son 24 saat"], ["week", "Son 7 gün"], ["month", "Son 30 gün"],
];

const FIXED_PHRASE: Record<FixedPeriod, string> = {
  all: "", day: "Son 24 saatte", week: "Son 7 günde", month: "Son 30 günde",
};

export const isDatePeriod = (p: Period): p is `date:${string}` => p.startsWith("date:");
export const periodDate = (p: Period) => (isDatePeriod(p) ? p.slice(5) : "");

// Bartın saatiyle bugünün tarihi: "2026-12-28".
export const todayIso = (now = new Date()) =>
  new Intl.DateTimeFormat("en-CA", { timeZone: "Europe/Istanbul" }).format(now);

// "Son 7 günde" / "28 Aralık 2026 tarihinde" gibi cümle içi kullanım; "all" için boş.
export function periodPhrase(period: Period): string {
  if (!isDatePeriod(period)) return FIXED_PHRASE[period];
  const d = new Date(`${periodDate(period)}T12:00:00+03:00`);
  return Number.isNaN(d.getTime()) ? "" : `${d.toLocaleDateString("tr-TR", { day: "numeric", month: "long", year: "numeric", timeZone: "Europe/Istanbul" })} tarihinde`;
}

const HOURS: Record<Exclude<FixedPeriod, "all">, number> = { day: 24, week: 24 * 7, month: 24 * 30 };

export function withinPeriod(iso: string | null | undefined, period: Period, now = Date.now()): boolean {
  if (period === "all") return true;
  if (!iso) return false;
  const t = new Date(iso).getTime();
  if (Number.isNaN(t)) return false;
  if (isDatePeriod(period)) return todayIso(new Date(t)) === periodDate(period);
  return now - t <= HOURS[period] * 3600_000;
}

// API sorgusu: sabit süreler "period", takvim günü "date" olarak gider.
export const periodQuery = (period: Period) =>
  period === "all" ? "" : isDatePeriod(period) ? `date=${periodDate(period)}` : `period=${period}`;

// "Son 7 günde 31 şikayet" / "Toplam 255 şikayet"
export const countText = (count: number, period: Period, noun = "şikayet") =>
  period === "all" ? `Toplam ${count} ${noun}` : `${periodPhrase(period)} ${count} ${noun}`;
