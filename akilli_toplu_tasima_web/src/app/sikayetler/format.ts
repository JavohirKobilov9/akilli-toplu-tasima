import type { MemberComplaint } from "../../lib/memberApi";

export const when = (iso: string) =>
  new Date(iso).toLocaleString("tr-TR", { day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit" });

export const lineLabel = (c: MemberComplaint) => (c.line ? `${c.line.code} - ${c.line.name}` : "Hat bilgisi yok");

const STATUS_CLASS: Record<string, string> = { "Beklemede": "s0", "İnceleniyor": "s1", "Çözüldü": "s2", "Reddedildi": "s3" };
export const statusClass = (status: string) => STATUS_CLASS[status] ?? "s0";

// Türkçe büyük/küçük harf farkını (İ, I, ı) gözetmeden kıyaslamak için (mobildeki arama ile aynı).
export const simplify = (text: string) => text.replaceAll("İ", "i").replaceAll("I", "ı").toLowerCase();
