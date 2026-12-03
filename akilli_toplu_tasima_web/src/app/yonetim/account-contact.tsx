"use client";

import { useRef, useState } from "react";
import { Account, ApiError, confirmEmailCode, deletePhoto, requestEmailCode, updatePhone, uploadPhoto } from "../../lib/api";
import styles from "./admin-panel.module.css";

type Result = { ok: boolean; text: string } | null;

const Message = ({ result }: { result: Result }) =>
  result ? <div className={result.ok ? styles.success : styles.error} role="status">{result.text}</div> : null;

const errorText = (e: unknown, fallback: string) => (e instanceof ApiError ? e.message : fallback);

// E-posta değiştirme: 1) yeni adres + mevcut şifre → kod gönderilir, 2) kod girilir → e-posta değişir.
export function EmailForm({ token, me, onSaved }: { token: string; me: Account; onSaved: (user: Account) => void }) {
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [code, setCode] = useState("");
  const [sentTo, setSentTo] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState<Result>(null);

  async function send() {
    const response = await requestEmailCode(token, email.trim(), password);
    setSentTo(email.trim());
    setPassword("");
    setResult({ ok: true, text: response.message });
  }

  async function confirm() {
    const response = await confirmEmailCode(token, code.trim());
    onSaved(response.user);
    setSentTo(null);
    setEmail("");
    setCode("");
    setResult({ ok: true, text: response.message });
  }

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setBusy(true); setResult(null);
    try {
      await (sentTo ? confirm() : send());
    } catch (err) {
      setResult({ ok: false, text: errorText(err, sentTo ? "Kod doğrulanamadı." : "Kod gönderilemedi.") });
    } finally {
      setBusy(false);
    }
  }

  const disabled = busy || (sentTo ? code.trim().length !== 6 : !email || !password);

  return (
    <form className={styles.accountForm} onSubmit={submit}>
      <h3>E-posta değiştir</h3>
      <p className={styles.muted}>Mevcut: {me.email ?? "yok"}</p>
      {!sentTo ? (
        <>
          <label>Yeni e-posta
            <input type="email" value={email} onChange={(e) => setEmail(e.target.value)} autoComplete="email" required />
          </label>
          <label>Mevcut şifre
            <input type="password" value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="current-password" required />
          </label>
        </>
      ) : (
        <label>{sentTo} adresine gelen 6 haneli kod
          <input value={code} onChange={(e) => setCode(e.target.value)} inputMode="numeric" pattern="[0-9]{6}" maxLength={6} required />
        </label>
      )}
      <Message result={result} />
      <button type="submit" className={styles.primary} disabled={disabled}>
        {busy ? "Lütfen bekleyin…" : sentTo ? "Kodu doğrula" : "Doğrulama kodu gönder"}
      </button>
      {sentTo && (
        <button type="button" className={styles.ghost} onClick={() => { setSentTo(null); setCode(""); setResult(null); }}>Vazgeç</button>
      )}
    </form>
  );
}

// Telefon numarası: değiştirmek için mevcut şifre gerekir. Boş bırakılırsa numara kaldırılır.
export function PhoneForm({ token, me, onSaved }: { token: string; me: Account; onSaved: (user: Account) => void }) {
  const [phone, setPhone] = useState(me.phone ?? "");
  const [password, setPassword] = useState("");
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState<Result>(null);

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setBusy(true); setResult(null);
    try {
      const user = await updatePhone(token, me.name, phone.trim(), password);
      onSaved(user);
      setPhone(user.phone ?? "");
      setPassword("");
      setResult({ ok: true, text: "Telefon numarası güncellendi." });
    } catch (err) {
      setResult({ ok: false, text: errorText(err, "Telefon güncellenemedi.") });
    } finally {
      setBusy(false);
    }
  }

  return (
    <form className={styles.accountForm} onSubmit={submit}>
      <h3>Telefon numarası</h3>
      <label>Cep telefonu (05XXXXXXXXX)
        <input type="tel" value={phone} onChange={(e) => setPhone(e.target.value)} autoComplete="tel" />
      </label>
      <label>Mevcut şifre
        <input type="password" value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="current-password" required />
      </label>
      <Message result={result} />
      <button type="submit" className={styles.primary} disabled={busy || !password}>{busy ? "Kaydediliyor…" : "Telefonu kaydet"}</button>
    </form>
  );
}

// Profil fotoğrafı: JPG, PNG ya da WEBP, en fazla 2 MB.
export function PhotoControls({ token, hasPhoto, onSaved }: { token: string; hasPhoto: boolean; onSaved: (user: Account) => void }) {
  const input = useRef<HTMLInputElement>(null);
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState<Result>(null);

  async function run(action: () => Promise<Account>, done: string) {
    setBusy(true); setResult(null);
    try {
      onSaved(await action());
      setResult({ ok: true, text: done });
    } catch (err) {
      setResult({ ok: false, text: errorText(err, "Fotoğraf işlemi yapılamadı.") });
    } finally {
      setBusy(false);
    }
  }

  function choose(file: File | undefined) {
    if (!file) return;
    if (file.size > 2 * 1024 * 1024) {
      setResult({ ok: false, text: "Fotoğraf en fazla 2 MB olabilir." });
      return;
    }
    void run(() => uploadPhoto(token, file), "Profil fotoğrafı güncellendi.");
  }

  return (
    <div className={styles.photoControls}>
      <input ref={input} type="file" accept="image/jpeg,image/png,image/webp" hidden
        onChange={(e) => { choose(e.target.files?.[0]); e.target.value = ""; }} />
      <button type="button" className={styles.ghost} disabled={busy} onClick={() => input.current?.click()}>
        {busy ? "Yükleniyor…" : hasPhoto ? "Fotoğrafı değiştir" : "Fotoğraf ekle"}
      </button>
      {hasPhoto && (
        <button type="button" className={styles.ghost} disabled={busy}
          onClick={() => void run(() => deletePhoto(token), "Fotoğraf kaldırıldı.")}>Fotoğrafı kaldır</button>
      )}
      <Message result={result} />
    </div>
  );
}
