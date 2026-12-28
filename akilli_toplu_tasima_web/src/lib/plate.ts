// Otobüs plakası: il kodu (01-81) + 1-3 harf + 2-4 rakam. Sunucudaki kuralla aynıdır.
// Boşluk, tire ve nokta ile küçük harf fark etmez. Geçersizse null.
export function normalizePlate(input: string): string | null {
  const plate = input.replace(/[\s.\-_]+/g, "").toLocaleUpperCase("en-US");
  return /^(0[1-9]|[1-7][0-9]|8[01])[A-Z]{1,3}[0-9]{2,4}$/.test(plate) ? plate : null;
}

// "74ABC123" -> "74 ABC 123"
export function formatPlate(stored: string | null | undefined): string {
  const m = stored?.match(/^(\d{2})([A-Z]{1,3})(\d{2,4})$/);
  return m ? `${m[1]} ${m[2]} ${m[3]}` : stored ?? "";
}
