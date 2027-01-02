// Şifre gücü göstergesi için basit puanlama. Yalnızca yol gösterir; zorunlu kural sunucudadır (en az 6 karakter).
export type Strength = { level: 0 | 1 | 2 | 3; label: string };

const COMMON = ["123456", "1234567", "12345678", "123456789", "111111", "000000", "password", "qwerty", "sifre", "şifre", "parola", "bartin", "bartın", "74740"];

export function passwordStrength(password: string): Strength {
  if (!password) return { level: 0, label: "" };
  const lower = password.toLocaleLowerCase("tr-TR");
  const weak = password.length < 6 || new Set(password).size <= 2 || COMMON.some((c) => lower === c || lower.startsWith(c) && password.length <= c.length + 2);
  let score = 0;
  if (password.length >= 6) score++;
  if (password.length >= 8) score++;
  if (password.length >= 12) score++;
  if (/\p{Ll}/u.test(password) && /\p{Lu}/u.test(password)) score++;
  if (/\d/.test(password)) score++;
  if (/[^\p{L}\d]/u.test(password)) score++;
  if (weak || score <= 2) return { level: 1, label: "Zayıf" };
  if (score <= 4) return { level: 2, label: "Orta" };
  return { level: 3, label: "Güçlü" };
}
