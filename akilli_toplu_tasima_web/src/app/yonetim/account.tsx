"use client";

import { useEffect, useState } from "react";
import { Account, AdminLine, ApiError, getMe } from "../../lib/api";
import { lineColor } from "../../lib/lineColors";
import { EmailForm, PhoneForm, PhotoControls } from "./account-contact";
import { AccountClosingForm, EditNameForm, PasswordForm } from "./account-forms";
import styles from "./admin-panel.module.css";

const date = (iso: string | null) =>
  iso ? new Date(iso).toLocaleDateString("tr-TR", { day: "2-digit", month: "long", year: "numeric" }) : "—";

// Giriş yapan yöneticinin / personelin kendi hesap bilgileri.
// Yolcu (üye) hesabı da aynı sayfayı kullanır; personele özel satırlar yalnızca personelde görünür.
export default function MyAccount({ token, lines = [], onNameChange, onAccountClosed }: {
  token: string; lines?: AdminLine[]; onNameChange: (name: string) => void;
  // Verilirse (yolcu sitesi) hesabı dondurma ve silme bölümleri de gösterilir.
  onAccountClosed?: (message: string) => void;
}) {
  const [me, setMe] = useState<Account | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let cancelled = false;
    getMe(token)
      .then((u) => { if (!cancelled) setMe(u); })
      .catch((e) => { if (!cancelled) setError(e instanceof ApiError ? e.message : "Hesap bilgileri alınamadı."); });
    return () => { cancelled = true; };
  }, [token]);

  if (error) return <div className={styles.error} role="alert">{error}</div>;
  if (!me) return <p className={styles.muted}>Yükleniyor…</p>;

  const isManager = me.role === "super_admin";
  const isStaffAccount = me.role === "admin" || isManager;
  const myLines = lines.filter((l) => l.responsible_user_id === me.id);

  return (
    <>
    <section className={styles.account}>
      <div className={styles.accountHead}>
        {me.profile_photo_url
          // eslint-disable-next-line @next/next/no-img-element
          ? <img src={me.profile_photo_url} alt="" className={styles.avatar} />
          : <span className={styles.avatar} aria-hidden="true">{me.name.trim().charAt(0).toLocaleUpperCase("tr-TR")}</span>}
        <div>
          <h2>{me.name}</h2>
          <span className={styles.rolePill}>{isManager ? "Başyönetici" : isStaffAccount ? "Moderatör" : "Yolcu"}</span>
        </div>
      </div>
      <PhotoControls token={token} hasPhoto={!!me.profile_photo_url} onSaved={setMe} />

      <dl className={styles.accountList}>
        <dt>Ad soyad</dt><dd>{me.name}</dd>
        <dt>E-posta</dt><dd>{me.email ?? "—"}</dd>
        <dt>Telefon</dt><dd>{me.phone ?? "—"}</dd>
        <dt>Hesap açılış tarihi</dt><dd>{date(me.created_at)}</dd>
        {isStaffAccount && (<>
          <dt>Yetki</dt>
          <dd>
            {isManager
              ? "Tüm şikayetler; hat sorumlularını belirleme ve moderatör yönetimi."
              : "Şikayetleri inceleme, durum güncelleme ve şikayet edenle yazışma."}
          </dd>
          <dt>Sorumlu olduğum hatlar</dt>
          <dd>
            {myLines.length === 0
              ? (isManager ? "Hat atanmamış (Başyönetici tüm hatları görür)." : "Henüz hat atanmamış.")
              : (
                <span className={styles.lineChips}>
                  {myLines.map((l) => (
                    <span key={l.id} title={l.name}><i style={{ background: lineColor(l.code) }} />{l.code}</span>
                  ))}
                </span>
              )}
          </dd>
        </>)}
      </dl>
    </section>
    <div className={styles.accountForms}>
      <EditNameForm token={token} name={me.name}
        onSaved={(name) => { setMe({ ...me, name }); onNameChange(name); }} />
      <EmailForm token={token} me={me} onSaved={setMe} />
      <PhoneForm token={token} me={me} onSaved={setMe} />
      <PasswordForm token={token} />
      {onAccountClosed && !isStaffAccount && (<>
        <AccountClosingForm token={token} kind="freeze" onDone={onAccountClosed} />
        <AccountClosingForm token={token} kind="delete" onDone={onAccountClosed} />
      </>)}
    </div>
    </>
  );
}
