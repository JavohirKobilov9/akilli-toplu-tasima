"use client";

import { useState } from "react";
import { ApiError, requestResetCode, resetPassword } from "../../lib/api";
import PasswordStrength from "./password-strength";
import panel from "../yonetim/admin-panel.module.css";

// Mobildeki "Şifremi Unuttum" ile aynı iki adım: kod iste, kodla yeni şifre belirle.
// Hem üye girişinde hem yönetim paneli girişinde kullanılır.
export default function PasswordReset({ initialIdentifier = "", notice, onDone, onCancel }: {
  initialIdentifier?: string;
  notice?: string | null;
  onDone: (identifier: string) => void;
  onCancel: () => void;
}) {
  const [identifier, setIdentifier] = useState(initialIdentifier);
  const [codeSent, setCodeSent] = useState(false);
  const [code, setCode] = useState("");
  const [password, setPassword] = useState("");
  const [confirmation, setConfirmation] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [info, setInfo] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function run(action: () => Promise<void>) {
    setBusy(true); setError(null); setInfo(null);
    try {
      await action();
    } catch (e) {
      if (e instanceof ApiError && e.status === 429) {
        setError("Çok fazla deneme yaptın. Bir dakika sonra tekrar dene.");
      } else {
        setError(e instanceof ApiError ? e.message : "İşlem yapılamadı.");
      }
    } finally {
      setBusy(false);
    }
  }

  const sendCode = () => run(async () => {
    const result = await requestResetCode(identifier.trim());
    setCodeSent(true);
    setCode("");
    setInfo(result.message);
  });

  function submit(e: React.FormEvent) {
    e.preventDefault();
    if (!codeSent) {
      if (identifier.trim()) void sendCode();
      return;
    }
    if (!/^\d{6}$/.test(code) || password.length < 6) {
      setError("6 haneli kodu ve en az 6 karakterlik yeni şifreyi girin.");
      return;
    }
    if (password !== confirmation) {
      setError("Yeni şifreler birbiriyle aynı değil.");
      return;
    }
    void run(async () => {
      await resetPassword(identifier.trim(), code, password, confirmation);
      onDone(identifier.trim());
    });
  }

  return (
    <main className={panel.loginWrap}>
      <form className={panel.loginCard} onSubmit={submit} noValidate>
        <span className={panel.kicker}>BARTIN BELEDİYESİ · AKILLI TAŞIT</span>
        <h1>Şifremi unuttum</h1>
        <p>Hesabındaki e-posta adresine 6 haneli bir kod göndeririz. Kod 10 dakika geçerlidir.</p>
        {notice && !codeSent && <div className={panel.error} role="status">{notice}</div>}
        <label>E-posta veya telefon
          <input value={identifier} onChange={(e) => setIdentifier(e.target.value)} autoComplete="username" disabled={codeSent} />
        </label>
        {codeSent && (
          <>
            <label>6 Haneli Kod
              <input value={code} onChange={(e) => setCode(e.target.value.replace(/\D/g, "").slice(0, 6))}
                inputMode="numeric" autoComplete="one-time-code" />
            </label>
            <label>Yeni Şifre
              <input type="password" value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="new-password" />
              <PasswordStrength password={password} />
            </label>
            <label>Yeni Şifre (tekrar)
              <input type="password" value={confirmation} onChange={(e) => setConfirmation(e.target.value)} autoComplete="new-password" />
            </label>
            <p>Şifre yenilenince web ve mobildeki bütün oturumların kapanır.</p>
          </>
        )}
        {info && <div className={panel.success} role="status">{info}</div>}
        {error && <div className={panel.error} role="alert">{error}</div>}
        <button type="submit" disabled={busy || !identifier.trim()}>
          {busy ? "Bekle…" : codeSent ? "Şifreyi Yenile" : "Kod Gönder"}
        </button>
        {codeSent && (
          <button type="button" className={panel.linkButton} disabled={busy} onClick={() => void sendCode()}>Kodu tekrar gönder</button>
        )}
        <button type="button" className={panel.linkButton} onClick={onCancel}>Girişe dön</button>
      </form>
    </main>
  );
}
