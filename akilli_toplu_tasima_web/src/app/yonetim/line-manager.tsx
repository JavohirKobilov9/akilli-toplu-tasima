"use client";

import { Fragment, useState } from "react";
import { AdminLine, ApiError, StaffMember, distributeLines, setLineResponsible, updateLine } from "../../lib/api";
import { lineColor } from "../../lib/lineColors";
import styles from "./admin-panel.module.css";

export default function LineManager({ token, lines, onChange, staff, isManager, onReload }: {
  token: string; lines: AdminLine[]; onChange: (line: AdminLine) => void;
  staff: StaffMember[]; isManager: boolean; onReload: () => void;
}) {
  const [editId, setEditId] = useState<number | null>(null);
  const [form, setForm] = useState({ name: "", transport_type: "", start_point: "", end_point: "" });
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  function startEdit(l: AdminLine) {
    setEditId(l.id); setError(null);
    setForm({ name: l.name, transport_type: l.transport_type, start_point: l.start_point ?? "", end_point: l.end_point ?? "" });
  }

  const activeStaff = staff.filter((s) => s.status === "Aktif");

  async function assign(line: AdminLine, value: string) {
    setError(null);
    try {
      onChange(await setLineResponsible(token, line.id, value === "" ? null : Number(value)));
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Atama yapılamadı.");
    }
  }

  async function distribute() {
    if (!window.confirm(`${lines.length} hat, ${activeStaff.length} moderatöre eşit bloklar halinde dağıtılacak. Mevcut atamalar değişir. Devam edilsin mi?`)) return;
    setBusy(true); setError(null);
    try {
      await distributeLines(token);
      onReload();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Dağıtılamadı.");
    } finally {
      setBusy(false);
    }
  }

  async function save(e: React.FormEvent) {
    e.preventDefault();
    if (editId === null) return;
    setBusy(true); setError(null);
    try {
      const updated = await updateLine(token, editId, {
        name: form.name.trim(),
        transport_type: form.transport_type.trim(),
        start_point: form.start_point.trim() || null,
        end_point: form.end_point.trim() || null,
      });
      onChange(updated);
      setEditId(null);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Hat güncellenemedi.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className={styles.tableWrap}>
      {error && <div className={styles.error} role="alert">{error}</div>}
      {isManager && (
        <div className={styles.assignBar}>
          <span className={styles.muted}>
            Her hattın şikayetleriyle ilgilenecek moderatörü seç. Moderatör varsayılan olarak yalnızca kendi hatlarını (ve sorumlusu olmayan hatları) görür.
          </span>
          <button className={styles.primary} onClick={distribute} disabled={busy || activeStaff.length === 0}>
            {busy ? "Dağıtılıyor…" : "Hatları eşit dağıt"}
          </button>
        </div>
      )}
      <table>
        <thead><tr><th>Hat</th><th>Ad</th><th>Sorumlu</th><th>Tür</th><th>Başlangıç</th><th>Bitiş</th><th>Güzergâh</th><th /></tr></thead>
        <tbody>
          {lines.length === 0 && <tr><td colSpan={8} className={styles.empty}>Hat bulunamadı.</td></tr>}
          {lines.map((l) => (
            <Fragment key={l.id}>
              <tr>
                <td><span className={styles.dot} style={{ background: lineColor(l.code) }} />{l.code}{!l.is_active && " (pasif)"}</td>
                <td>{l.name}</td>
                <td>
                  {isManager
                    ? (
                      <select value={l.responsible_user_id ?? ""} onChange={(e) => void assign(l, e.target.value)} aria-label={`${l.code} sorumlusu`}>
                        <option value="">Atanmamış</option>
                        {activeStaff.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                      </select>
                    )
                    : (l.responsible?.name ?? "Atanmamış")}
                </td>
                <td>{l.transport_type}</td>
                <td>{l.start_point ?? "—"}</td>
                <td>{l.end_point ?? "—"}</td>
                <td>{l.route_geometry?.coordinates?.length ? `${l.route_geometry.coordinates.length} nokta` : "yok"}</td>
                <td>
                  <button className={styles.ghost} onClick={() => (editId === l.id ? setEditId(null) : startEdit(l))}>
                    {editId === l.id ? "Kapat" : "Düzenle"}
                  </button>
                </td>
              </tr>
              {editId === l.id && (
                <tr>
                  <td colSpan={8} className={styles.detail}>
                    <form className={styles.lineForm} onSubmit={save}>
                      <label>Ad<input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required maxLength={255} /></label>
                      <label>Tür<input value={form.transport_type} onChange={(e) => setForm({ ...form, transport_type: e.target.value })} required maxLength={255} /></label>
                      <label>Başlangıç<input value={form.start_point} onChange={(e) => setForm({ ...form, start_point: e.target.value })} maxLength={255} /></label>
                      <label>Bitiş<input value={form.end_point} onChange={(e) => setForm({ ...form, end_point: e.target.value })} maxLength={255} /></label>
                      <button type="submit" className={styles.primary} disabled={busy}>{busy ? "Kaydediliyor…" : "Kaydet"}</button>
                    </form>
                    <p className={styles.muted}>Hat kodu ve aktiflik durumu güvenlik nedeniyle panelden değiştirilemez.</p>
                  </td>
                </tr>
              )}
            </Fragment>
          ))}
        </tbody>
      </table>
    </div>
  );
}
