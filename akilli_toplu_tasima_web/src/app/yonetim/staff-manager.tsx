"use client";

import { Fragment, useCallback, useEffect, useState } from "react";
import {
  ApiError, RegularUser, StaffMember, createStaff, disableStaff, enableStaff, getRegularUsers, getStaff, promoteUser, revokeStaff, updateStaff,
} from "../../lib/api";
import styles from "./admin-panel.module.css";

const errorText = (e: unknown, fallback: string) => (e instanceof ApiError ? e.message : fallback);

const EMPTY = { name: "", email: "", password: "", password_confirmation: "" };

// Moderatör Yönetimi: yalnızca başyönetici görür (API de aynı kuralı uygular).
export default function StaffManager({ token, isManager, onChanged }: { token: string; isManager: boolean; onChanged: () => void }) {
  const [staff, setStaff] = useState<StaffMember[] | null>(null);
  const [users, setUsers] = useState<RegularUser[]>([]);
  const [selectedUser, setSelectedUser] = useState("");
  const [form, setForm] = useState(EMPTY);
  const [editId, setEditId] = useState<number | null>(null);
  const [edit, setEdit] = useState({ name: "", email: "" });
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const load = useCallback(async () => {
    try {
      setStaff(await getStaff(token));
      if (isManager) setUsers(await getRegularUsers(token));
    } catch (e) {
      setStaff((s) => s ?? []);
      setError(errorText(e, "Moderatör listesi alınamadı."));
    }
  }, [token, isManager]);

  useEffect(() => { void load(); }, [load]);

  async function run(action: () => Promise<unknown>, done: string, fallback: string): Promise<boolean> {
    setBusy(true); setError(null); setNotice(null);
    try {
      await action();
      setNotice(done);
      await load();
      onChanged(); // hat sorumlusu listeleri de güncellensin
      return true;
    } catch (e) {
      setError(errorText(e, fallback));
      return false;
    } finally {
      setBusy(false);
    }
  }

  async function add(e: React.FormEvent) {
    e.preventDefault();
    if (form.password !== form.password_confirmation) { setError("Şifreler birbiriyle eşleşmiyor."); return; }
    if (await run(() => createStaff(token, { ...form, name: form.name.trim(), email: form.email.trim() }),
      "Moderatör hesabı oluşturuldu.", "Moderatör oluşturulamadı.")) setForm(EMPTY);
  }

  async function saveEdit(e: React.FormEvent) {
    e.preventDefault();
    if (editId === null) return;
    if (await run(() => updateStaff(token, editId, { name: edit.name.trim(), email: edit.email.trim() }),
      "Moderatör bilgileri güncellendi.", "Moderatör güncellenemedi.")) setEditId(null);
  }

  function revoke(member: StaffMember) {
    if (!window.confirm(`${member.name} hesabının moderatör yetkisi kaldırılacak. Hesap silinmez, normal kullanıcıya döner; sorumlu olduğu hatlar boşalır. Devam edilsin mi?`)) return;
    void run(() => revokeStaff(token, member.id), "Moderatör yetkisi kaldırıldı.", "Yetki kaldırılamadı.");
  }

  // Pasife alma hesabı silmez: oturumlar kapanır, hatlar boşalır; istenince geri açılır.
  function toggleDisabled(member: StaffMember) {
    if (member.status === "Pasif") {
      void run(() => enableStaff(token, member.id), "Moderatör etkinleştirildi. Hatlarını yeniden atayabilirsin.", "Etkinleştirilemedi.");
      return;
    }
    if (!window.confirm(`${member.name} pasife alınacak. Web ve mobil oturumları kapanır, giriş yapamaz ve sorumlu olduğu hatlar boşalır. Hesap ve geçmiş kayıtlar silinmez. Devam edilsin mi?`)) return;
    void run(() => disableStaff(token, member.id), "Moderatör pasife alındı.", "Pasife alınamadı.");
  }

  function promote() {
    const user = users.find((u) => String(u.id) === selectedUser);
    if (!user || !window.confirm(`${user.name} hesabına moderatör yetkisi verilecek. Devam edilsin mi?`)) return;
    void run(() => promoteUser(token, user.id), "Kullanıcı moderatör yapıldı.", "Yetki verilemedi.")
      .then((ok) => { if (ok) setSelectedUser(""); });
  }

  return (
    <section className={styles.staff}>
      {error && <div className={styles.error} role="alert">{error}</div>}
      {notice && <div className={styles.success} role="status">{notice}</div>}

      <div className={styles.accountForms}>
        <form className={styles.accountForm} onSubmit={add}>
          <h3>Yeni moderatör ekle</h3>
          <label>Ad soyad
            <input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} minLength={2} maxLength={255} required />
          </label>
          <label>E-posta
            <input type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} autoComplete="off" required />
          </label>
          <label>Geçici şifre (en az 8 karakter)
            <input type="password" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} autoComplete="new-password" minLength={8} required />
          </label>
          <label>Şifre (tekrar)
            <input type="password" value={form.password_confirmation} onChange={(e) => setForm({ ...form, password_confirmation: e.target.value })} autoComplete="new-password" minLength={8} required />
          </label>
          <button type="submit" className={styles.primary} disabled={busy}>Moderatör oluştur</button>
        </form>

        {isManager && (
          <div className={styles.accountForm}>
            <h3>Kullanıcıyı moderatör yap</h3>
            <p className={styles.muted}>Kayıtlı bir kullanıcıya (ya da yetkisi kaldırılmış hesaba) moderatör yetkisi ver.</p>
            <label>Kullanıcı
              <select value={selectedUser} onChange={(e) => setSelectedUser(e.target.value)}>
                <option value="">Kullanıcı seç…</option>
                {users.map((u) => <option key={u.id} value={u.id}>{u.name}{u.email ? ` (${u.email})` : ""}</option>)}
              </select>
            </label>
            <button type="button" className={styles.primary} disabled={busy || !selectedUser} onClick={promote}>Moderatör yap</button>
          </div>
        )}
      </div>

      <div className={styles.tableWrap}>
        <table>
          <thead><tr><th>Ad soyad</th><th>E-posta</th><th>Durum</th>{isManager && <th />}</tr></thead>
          <tbody>
            {!staff && <tr><td colSpan={4} className={styles.empty}>Yükleniyor…</td></tr>}
            {staff?.length === 0 && <tr><td colSpan={4} className={styles.empty}>Henüz moderatör yok.</td></tr>}
            {staff?.map((m) => (
              <Fragment key={m.id}>
                <tr>
                  <td>{m.name}</td>
                  <td>{m.email ?? "—"}</td>
                  <td><span className={m.status === "Aktif" ? styles.stateActive : styles.statePassive}>{m.status}</span></td>
                  {isManager && (
                    <td className={styles.rowActions}>
                      <button className={styles.ghost} disabled={busy}
                        onClick={() => { if (editId === m.id) { setEditId(null); } else { setEditId(m.id); setEdit({ name: m.name, email: m.email ?? "" }); } }}>
                        {editId === m.id ? "Kapat" : "Düzenle"}
                      </button>
                      <button className={styles.ghost} disabled={busy} onClick={() => toggleDisabled(m)}>
                        {m.status === "Pasif" ? "Etkinleştir" : "Pasife al"}
                      </button>
                      <button className={styles.ghost} disabled={busy} onClick={() => revoke(m)}>Yetkiyi kaldır</button>
                    </td>
                  )}
                </tr>
                {isManager && editId === m.id && (
                  <tr>
                    <td colSpan={4} className={styles.detail}>
                      <form className={styles.lineForm} onSubmit={saveEdit}>
                        <label>Ad soyad<input value={edit.name} onChange={(e) => setEdit({ ...edit, name: e.target.value })} minLength={2} required /></label>
                        <label>E-posta<input type="email" value={edit.email} onChange={(e) => setEdit({ ...edit, email: e.target.value })} required /></label>
                        <button type="submit" className={styles.primary} disabled={busy}>Kaydet</button>
                      </form>
                    </td>
                  </tr>
                )}
              </Fragment>
            ))}
          </tbody>
        </table>
      </div>
    </section>
  );
}
