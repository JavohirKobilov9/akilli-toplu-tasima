// Ekranda telefon her zaman "+90 555 123 45 67" biçiminde gösterilir.
// Saklanan değer 5551234567, 05551234567 ya da 905551234567 olabilir; tanınmazsa olduğu gibi döner.
export function formatPhone(phone: string | null | undefined): string {
  if (!phone) return "";
  let digits = phone.replace(/\D+/g, "");
  if (digits.startsWith("90") && digits.length === 12) digits = digits.slice(2);
  else if (digits.startsWith("0") && digits.length === 11) digits = digits.slice(1);
  const m = digits.match(/^(\d{3})(\d{3})(\d{2})(\d{2})$/);
  return m ? `+90 ${m[1]} ${m[2]} ${m[3]} ${m[4]}` : phone;
}
