"use client";

import { useEffect, useState } from "react";
import { Account, AdminLine, ApiError, getMe } from "../../lib/api";
import { lineColor } from "../../lib/lineColors";
import { formatPhone } from "../../lib/phone";
import { EmailForm, PhoneForm, PhotoControls } from "./account-contact";
import { AccountClosingForm, EditNameForm, PasswordForm } from "./account-forms";
import styles from "./admin-panel.module.css";

const date = (iso: string | null) =>
  iso ? new Date(iso).toLocaleDateString("tr-TR", { day: "2-digit", month: "long", year: "numeric" }) : "—";

// Açılıp kapanan ayar satırı: başlık solda, mevcut değer sağda; tıklayınca form açılır.
function Section({ title, value, danger = false, children }: {
  title: string; value: string; danger?: boolean; children: React.ReactNode;
}) {
  return (
    <details className={`${styles.accountSection} ${danger ? styles.accountDanger : ""}`}>
      <summary><b>{title}</b><span>{value}</span></summary>
      <div className={styles.accountSectionBody}>{children}</div>
    </details>
  );
}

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
        <dt>Telefon</dt><dd>{me.phone ? formatPhone(me.phone) : "—"}</dd>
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
    <div className={styles.accountStack}>
      <h3 className={styles.accountGroup}>Hesap bilgileri</h3>
      <Section title="Ad soyad" value={me.name}>
        <EditNameForm token={token} name={me.name}
          onSaved={(name) => { setMe({ ...me, name }); onNameChange(name); }} />
      </Section>
      <Section title="E-posta" value={me.email ?? "Eklenmemiş"}>
        <EmailForm token={token} me={me} onSaved={setMe} />
      </Section>
      <Section title="Telefon" value={me.phone ? formatPhone(me.phone) : "Eklenmemiş"}>
        <PhoneForm token={token} me={me} onSaved={setMe} />
      </Section>
      <h3 className={styles.accountGroup}>Güvenlik</h3>
      <Section title="Şifre" value="Şifreni değiştir">
        <PasswordForm token={token} />
      </Section>
      {onAccountClosed && !isStaffAccount && (<>
        <h3 className={styles.accountGroup}>Hesap işlemleri</h3>
        <Section title="Hesabı dondur" value="Geçici olarak kapat" danger>
          <AccountClosingForm token={token} kind="freeze" onDone={onAccountClosed} />
        </Section>
        <Section title="Hesabı kalıcı olarak sil" value="Geri alınamaz" danger>
          <AccountClosingForm token={token} kind="delete" onDone={onAccountClosed} />
        </Section>
      </>)}
    </div>
    </>
  );
}
