"use client";

import { useCallback, useEffect, useState } from "react";
import { AdminLine, MapComplaint, getPublicLines } from "../../lib/api";
import { getMapPins } from "../../lib/memberApi";
import { hasStaffSession, readSession } from "../../lib/memberSession";
import { Period, PERIOD_PHRASE } from "../../lib/period";
import ComplaintMap from "./complaint-map";
import PeriodSelect from "./period-select";
import { pinPopup } from "./pin-popup";
import styles from "./complaint-map.module.css";

// Şikayet haritası: pinler giriş gerektirmeden çizilir (yalnızca konum, kategori, hat kodu).
// onOpen verilirse (üye alanı) pin balonundan ayrıntı aynı sayfada açılır.
export default function LiveMap({ onOpen }: { onOpen?: (id: number) => void }) {
  const [pins, setPins] = useState<MapComplaint[]>([]);
  const [lines, setLines] = useState<AdminLine[]>([]);
  const [state, setState] = useState<"loading" | "ready" | "error">("loading");
  const [period, setPeriod] = useState<Period>("all");

  const load = useCallback(async () => {
    setState("loading");
    try {
      const [p, l] = await Promise.all([getMapPins(period), getPublicLines()]);
      setPins(p); setLines(l); setState("ready");
    } catch {
      setState("error");
    }
  }, [period]);

  useEffect(() => { void load(); }, [load]);

  const popupFor = useCallback(
    (c: MapComplaint) => pinPopup(c, readSession() !== null || hasStaffSession(), onOpen),
    [onOpen],
  );

  return (
    <div>
      <div className={styles.toolbar} style={{ marginBottom: 10 }}>
        <PeriodSelect value={period} onChange={setPeriod} label="Pinlerin zaman aralığı" />
      </div>
      {state === "loading" && <p className={styles.muted} role="status">Harita pinleri yükleniyor…</p>}
      {state === "error" && (
        <div className={styles.error} role="alert">
          Harita verileri şu an alınamadı. <button type="button" onClick={() => void load()}>Tekrar dene</button>
        </div>
      )}
      {state === "ready" && pins.length === 0 && (
        <p className={styles.muted}>{period === "all" ? "Haritada gösterilecek şikayet yok." : `${PERIOD_PHRASE[period]} yazılmış şikayet yok.`}</p>
      )}
      <ComplaintMap complaints={pins} lines={lines} height={420} popupFor={popupFor} />
    </div>
  );
}
