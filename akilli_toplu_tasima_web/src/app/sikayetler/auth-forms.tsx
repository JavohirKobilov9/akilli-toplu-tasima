"use client";

import { useState } from "react";
import { ApiError } from "../../lib/api";
import { memberLogin, memberRegister } from "../../lib/memberApi";
import type { MemberSession } from "../../lib/memberSession";
import PasswordReset from "../components/password-reset";
import PasswordStrength from "../components/password-strength";
import panel from "../yonetim/admin-panel.module.css";

// Giriş ve kayıt. Alanlar ve kurallar mobildeki ekranlarla aynıdır.
export default function AuthForms({ initialRegister, notice, onLogin }: {
  initialRegister: boolean; notice: string | null; onLogin: (session: MemberSession) => void;
}) {
  const [register, setRegister] = useState(initialRegister);
  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [phone, setPhone] = useState("");
  const [identifier, setIdentifier] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  // Şifre sıfırlama ekranı; mesaj varsa neden açıldığını anlatır.
  const [reset, setReset] = useState<{ reason: string | null } | null>(null);
  const [done, setDone] = useState<string | null>(null);

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setError(null);
    setDone(null);
    if (register) {
      if (!name.trim()) return setError("Ad soyad girin.");
      if (!email.trim() && !phone.trim()) return setError("E-posta veya telefon numarasından en az birini girmelisiniz.");
      if (password.length < 6) return setError("Şifre en az 6 karakter olmalıdır.");
    }
    setBusy(true);
    try {
      const result = register
        ? await memberRegister({
            name: name.trim(),
            ...(email.trim() ? { email: email.trim() } : {}),
            ...(phone.trim() ? { phone: phone.trim() } : {}),
            password,
          })
        : await memberLogin(identifier.trim(), password);
      onLogin({ token: result.token, user: result.user });
    } catch (err) {
      // 423: çok sayıda hatalı denemeden sonra şifre yenilenmeli.
      if (err instanceof ApiError && err.status === 423) {
        setPassword("");
        setReset({ reason: err.message });
      } else {
        setError(err instanceof ApiError ? err.message : "İşlem yapılamadı.");
      }
    } finally {
      setBusy(false);
    }
  }

  if (reset) {
    return (
      <PasswordReset initialIdentifier={identifier} notice={reset.reason}
        onCancel={() => setReset(null)}
        onDone={(value) => {
          setReset(null);
          setIdentifier(value);
          setPassword("");
          setError(null);
          setDone("Şifreniz başarıyla yenilendi. Yeni şifrenle giriş yapabilirsin.");
        }} />
    );
  }

  return (
    <main className={panel.loginWrap}>
      <form className={panel.loginCard} onSubmit={submit} noValidate>
        <span className={panel.kicker}>BARTIN BELEDİYESİ · AKILLI TAŞIT</span>
        <h1>{register ? "Kayıt ol" : "Giriş yap"}</h1>
        <p>Şikayetleri okumak ve şikayet göndermek için üye girişi gerekir. Mobil uygulama hesabın burada da geçerli.</p>
        {notice && !done && <div className={panel.error} role="status">{notice}</div>}
        {done && <div className={panel.success} role="status">{done}</div>}
        {register ? (
          <>
            <label>Ad Soyad
              <input value={name} onChange={(e) => setName(e.target.value)} autoComplete="name" maxLength={255} />
            </label>
            <label>E-posta (opsiyonel)
              <input type="email" value={email} onChange={(e) => setEmail(e.target.value)} autoComplete="email" placeholder="ornek@gmail.com" />
            </label>
            <label>Telefon (opsiyonel)
              <input type="tel" value={phone} onChange={(e) => setPhone(e.target.value)} autoComplete="tel" placeholder="05551234567" />
            </label>
            <p>E-posta veya telefon numarasından en az birini girmelisiniz.</p>
          </>
        ) : (
          <label>E-posta veya telefon
            <input value={identifier} onChange={(e) => setIdentifier(e.target.value)} autoComplete="username" required />
          </label>
        )}
        <label>Şifre
          <input type="password" value={password} onChange={(e) => setPassword(e.target.value)}
            autoComplete={register ? "new-password" : "current-password"} />
          {register && <PasswordStrength password={password} />}
        </label>
        {error && <div className={panel.error} role="alert">{error}</div>}
        <button type="submit" disabled={busy || (!register && (!identifier.trim() || !password))}>
          {busy ? "Bekle…" : register ? "Kayıt ol" : "Giriş yap"}
        </button>
        {!register && (
          <button type="button" className={panel.linkButton} onClick={() => { setError(null); setReset({ reason: null }); }}>
            Şifremi unuttum
          </button>
        )}
        <button type="button" className={panel.ghost} style={{ color: "#142c4d", background: "#fff" }}
          onClick={() => { setRegister(!register); setError(null); }}>
          {register ? "Hesabım var, giriş yap" : "Hesabın yok mu? Kayıt ol"}
        </button>
        <p><a href="/#bartin-haritasi">← Haritaya dön</a></p>
      </form>
    </main>
  );
}
