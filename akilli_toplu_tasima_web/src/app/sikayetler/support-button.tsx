"use client";

import { useState } from "react";
import { errorText, setSupport, SupportState } from "../../lib/memberApi";
import panel from "../yonetim/admin-panel.module.css";
import styles from "./member.module.css";

// "Ben de yaşıyorum": aynı sorunu yaşayan üye şikayeti destekler (tekrar basınca geri alır).
export default function SupportButton({ token, complaintId, initial, disabled, onChange }: {
  token: string;
  complaintId: number;
  initial: SupportState;
  disabled?: boolean;
  onChange?: (s: SupportState) => void;
}) {
  const [state, setState] = useState(initial);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function toggle() {
    setBusy(true); setError(null);
    try {
      const next = await setSupport(token, complaintId, !state.supported_by_me);
      setState(next);
      onChange?.(next);
    } catch (e) {
      setError(errorText(e, "Destek kaydedilemedi."));
    } finally {
      setBusy(false);
    }
  }

  return (
    <span className={styles.support}>
      <button type="button" className={state.supported_by_me ? panel.primary : panel.ghost}
        onClick={() => void toggle()} disabled={busy || disabled} aria-pressed={state.supported_by_me}>
        {state.supported_by_me ? "✓ Destekledin" : "Ben de yaşıyorum"}
      </button>
      <span className={styles.supportCount}>{state.support_count} kişi destekledi</span>
      {error && <small className={styles.fieldError} role="alert">{error}</small>}
    </span>
  );
}
