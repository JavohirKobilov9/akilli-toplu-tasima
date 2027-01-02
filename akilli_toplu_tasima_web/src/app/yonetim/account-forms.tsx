"use client";

import { useState } from "react";
import { ApiError, changePassword, deleteAccount, freezeAccount, updateProfileName } from "../../lib/api";
import PasswordStrength from "../components/password-strength";
import styles from "./admin-panel.module.css";

type Result = { ok: boolean; text: string } | null;

const Message = ({ result }: { result: Result }) =>
  result ? <div className={result.ok ? styles.success : styles.error} role="status">{result.text}</div> : null;

const errorText = (e: unknown, fallback: string) => (e instanceof ApiError ? e.message : fallback);

// Ad soyad düzenleme.
export function EditNameForm({ token, name, onSaved }: { token: string; name: string; onSaved: (name: string) => void }) {
  const [value, setValue] = useState(name);
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState<Result>(null);
  const unchanged = value.trim() === name || value.trim().length < 2;

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setBusy(true); setResult(null);
    try {
      const user = await updateProfileName(token, value.trim());
      onSaved(user.name);
      setValue(user.name);
      setResult({ ok: true, text: "Bilgilerin güncellendi." });
    } catch (err) {
      setResult({ ok: false, text: errorText(err, "Bilgiler güncellenemedi.") });
    } finally {
      setBusy(false);
    }
  }

  return (
    <form className={styles.accountForm} onSubmit={submit}>
      <h3>Bilgilerimi düzenle</h3>
      <label>Ad soyad
        <input value={value} onChange={(e) => setValue(e.target.value)} minLength={2} maxLength={255} required />
      </label>
      <Message result={result} />
      <button type="submit" className={styles.primary} disabled={busy || unchanged}>{busy ? "Kaydediliyor…" : "Kaydet"}</button>
    </form>
  );
}

// Şifre değiştirme: mevcut şifre zorunlu, yeni şifre en az 6 karakter ve iki kez yazılır.
export function PasswordForm({ token }: { token: string }) {
  const [current, setCurrent] = useState("");
  const [next, setNext] = useState("");
  const [again, setAgain] = useState("");
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState<Result>(null);

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    if (next !== again) { setResult({ ok: false, text: "Yeni şifreler birbiriyle eşleşmiyor." }); return; }
    if (next.length < 6) { setResult({ ok: false, text: "Yeni şifre en az 6 karakter olmalı." }); return; }
    setBusy(true); setResult(null);
    try {
      const response = await changePassword(token, current, next, again);
      setCurrent(""); setNext(""); setAgain("");
      setResult({ ok: true, text: response.message });
    } catch (err) {
      setResult({ ok: false, text: errorText(err, "Şifre değiştirilemedi.") });
    } finally {
      setBusy(false);
    }
  }

  return (
    <form className={styles.accountForm} onSubmit={submit}>
      <h3>Şifre değiştir</h3>
      <label>Mevcut şifre
        <input type="password" value={current} onChange={(e) => setCurrent(e.target.value)} autoComplete="current-password" required />
      </label>
      <label>Yeni şifre
        <input type="password" value={next} onChange={(e) => setNext(e.target.value)} autoComplete="new-password" required />
        <PasswordStrength password={next} />
      </label>
      <label>Yeni şifre (tekrar)
        <input type="password" value={again} onChange={(e) => setAgain(e.target.value)} autoComplete="new-password" required />
      </label>
      <Message result={result} />
      <button type="submit" className={styles.primary} disabled={busy || !current || !next || !again}>
        {busy ? "Değiştiriliyor…" : "Şifreyi değiştir"}
      </button>
    </form>
  );
}

// Hesabı dondurma ve kalıcı silme (yolcular için). İkisi de mevcut şifreyi ister;
// silme ayrıca onay kutusu ister çünkü geri alınamaz.
export function AccountClosingForm({ token, kind, onDone }: {
  token: string; kind: "freeze" | "delete"; onDone: (message: string) => void;
}) {
  const del = kind === "delete";
  const [password, setPassword] = useState("");
  const [sure, setSure] = useState(false);
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState<Result>(null);

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setBusy(true); setResult(null);
    try {
      const r = await (del ? deleteAccount(token, password) : freezeAccount(token, password));
      onDone(r.message);
    } catch (err) {
      setResult({ ok: false, text: errorText(err, del ? "Hesap silinemedi." : "Hesap dondurulamadı.") });
    } finally {
      setBusy(false);
    }
  }

  return (
    <form className={styles.accountForm} onSubmit={submit}>
      <h3>{del ? "Hesabı kalıcı olarak sil" : "Hesabı dondur"}</h3>
      <p className={styles.muted}>
        {del
          ? "DİKKAT: Bu işlem geri alınamaz. Hesabınız ve hesabınıza bağlı veriler (şikayetleriniz dahil) kalıcı olarak silinir."
          : "Oturumunuz kapatılır. 90 gün içinde tekrar giriş yaparsanız hesabınız yeniden aktifleşir; giriş yapmazsanız hesabınız ve verileriniz kalıcı olarak silinir."}
      </p>
      <label>Mevcut şifre
        <input type="password" value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="current-password" required />
      </label>
      {del && (
        <label style={{ flexDirection: "row", gap: 8, alignItems: "center" }}>
          <input type="checkbox" checked={sure} onChange={(e) => setSure(e.target.checked)} />
          Bu işlemin geri alınamayacağını anlıyorum.
        </label>
      )}
      <Message result={result} />
      <button type="submit" className={styles.primary} disabled={busy || !password || (del && !sure)}
        style={{ background: del ? "#c62828" : "#ef6c00" }}>
        {busy ? "İşleniyor…" : del ? "Kalıcı olarak sil" : "Hesabı dondur"}
      </button>
    </form>
  );
}
