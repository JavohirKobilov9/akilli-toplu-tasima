// Personel analizi: trend ve çözüm süreleri.
import { apiRequest as request } from "./api";

export type AnalyticsDays = 7 | 30 | 90 | 365;

export type GroupStat = { key: string; name: string | null; resolved: number; average_days: number | null; open: number };

export type VehicleStat = { plate: string; complaints: number; open: number; lines: string[] };

export type Analytics = {
  days: AnalyticsDays;
  grouping: "day" | "week";
  summary: {
    created: number;
    resolved: number;
    average_resolution_days: number | null;
    median_resolution_days: number | null;
    open_now: number;
    oldest_open_days: number | null;
  };
  trend: { date: string; created: number; resolved: number }[];
  resolution_by_line: GroupStat[];
  resolution_by_category: GroupStat[];
  // Dönemde en çok şikayet alan araçlar (plaka yazılmış şikayetler).
  complaints_by_vehicle: VehicleStat[];
};

export const getAnalytics = (token: string, days: AnalyticsDays) =>
  request<{ data: Analytics }>(`/admin/analytics?days=${days}`, token).then((r) => r.data);
