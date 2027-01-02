// Herkese açık sefer saatleri (girişsiz).
import { apiRequest as request } from "./api";

export type ScheduleRow = {
  id: number;
  service_period: string;
  direction: string | null;
  departure_time: string;
  note: string | null;
};

export const getLineSchedules = (lineId: number) =>
  request<{ data: ScheduleRow[] }>(`/lines/${lineId}/schedules`, null).then((r) => r.data);

const norm = (s: string) =>
  s.toLocaleLowerCase("tr-TR").replace(/ı/g, "i").replace(/ş/g, "s").replace(/ğ/g, "g").replace(/ç/g, "c").replace(/ö/g, "o").replace(/ü/g, "u");

// Bir tarife adı ("Hafta İçi", "Cumartesi", "Hafta Sonu"…) verilen haftanın gününde geçerli mi?
// Sunucudaki asistanın kuralıyla aynıdır (1 = pazartesi … 7 = pazar). Bayram / özel tarifeler hiçbir güne bağlanmaz.
export function periodAppliesOn(period: string, isoDay: number): boolean {
  const t = norm(period);
  if (/bayram|ring|basarkon|ozel/.test(t)) return false;
  const days: number[] = [];
  if (t.includes("hafta ici")) days.push(1, 2, 3, 4, 5);
  if (t.includes("hafta sonu")) days.push(6, 7);
  const names: Record<string, number> = { pazartesi: 1, sali: 2, carsamba: 3, persembe: 4, cuma: 5, cumartesi: 6, pazar: 7 };
  for (const w of t.split(" ")) if (names[w]) days.push(names[w]);
  return days.includes(isoDay);
}

// Bartın saatiyle şu an: haftanın günü (1-7) ve "SS:DD".
export function istanbulNow(date = new Date()): { isoDay: number; time: string } {
  const parts = new Intl.DateTimeFormat("en-GB", { timeZone: "Europe/Istanbul", weekday: "short", hour: "2-digit", minute: "2-digit", hourCycle: "h23" })
    .formatToParts(date);
  const get = (t: string) => parts.find((p) => p.type === t)?.value ?? "";
  const isoDay = ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"].indexOf(get("weekday")) + 1;
  return { isoDay, time: `${get("hour")}:${get("minute")}` };
}
