// Ortak süre filtresi: topluluk listesi, yönetim paneli ve haritalar aynı seçenekleri kullanır.
export type Period = "all" | "day" | "week" | "month";

export const PERIOD_OPTIONS: [Period, string][] = [
  ["all", "Tüm zamanlar"], ["day", "Son 24 saat"], ["week", "Son 7 gün"], ["month", "Son 30 gün"],
];

// "Son 7 günde" gibi cümle içi kullanım; "all" için boş.
export const PERIOD_PHRASE: Record<Period, string> = {
  all: "", day: "Son 24 saatte", week: "Son 7 günde", month: "Son 30 günde",
};

const HOURS: Record<Exclude<Period, "all">, number> = { day: 24, week: 24 * 7, month: 24 * 30 };

export function withinPeriod(iso: string | null | undefined, period: Period, now = Date.now()): boolean {
  if (period === "all") return true;
  if (!iso) return false;
  const t = new Date(iso).getTime();
  return !Number.isNaN(t) && now - t <= HOURS[period] * 3600_000;
}

// "Son 7 günde 31 şikayet" / "Toplam 255 şikayet"
export const countText = (count: number, period: Period, noun = "şikayet") =>
  period === "all" ? `Toplam ${count} ${noun}` : `${PERIOD_PHRASE[period]} ${count} ${noun}`;
