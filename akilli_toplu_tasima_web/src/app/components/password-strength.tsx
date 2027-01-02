import { passwordStrength } from "../../lib/passwordStrength";

const COLORS = ["#d9e0ec", "#d32f2f", "#f9a825", "#2e7d32"];

// Yeni şifre yazılırken altında görünen "zayıf / orta / güçlü" çubuğu.
export default function PasswordStrength({ password }: { password: string }) {
  const { level, label } = passwordStrength(password);
  if (level === 0) return null;
  return (
    <div role="status" aria-live="polite" style={{ display: "flex", alignItems: "center", gap: 8, marginTop: 2 }}>
      <span style={{ display: "flex", gap: 4, flex: 1 }} aria-hidden="true">
        {[1, 2, 3].map((i) => (
          <i key={i} style={{ flex: 1, height: 6, borderRadius: 3, background: i <= level ? COLORS[level] : COLORS[0] }} />
        ))}
      </span>
      <small style={{ color: COLORS[level], fontWeight: 600, minWidth: 44 }}>{label}</small>
    </div>
  );
}
