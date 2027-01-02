"use client";

import { isDatePeriod, Period, PERIOD_OPTIONS, periodDate, todayIso } from "../../lib/period";

export default function PeriodSelect({ value, onChange, label = "Zaman aralığı", allLabel, hideAll }: {
  value: Period; onChange: (p: Period) => void; label?: string; allLabel?: string; hideAll?: boolean;
}) {
  const dated = isDatePeriod(value);
  return (
    <>
      <select value={dated ? "date" : value} aria-label={label}
        onChange={(e) => onChange(e.target.value === "date" ? `date:${todayIso()}` : (e.target.value as Period))}>
        {PERIOD_OPTIONS.filter(([key]) => !(hideAll && key === "all")).map(([key, text]) => (
          <option key={key} value={key}>{key === "all" && allLabel ? allLabel : text}</option>
        ))}
        <option value="date">Belirli bir gün…</option>
      </select>
      {dated && (
        <input type="date" value={periodDate(value)} max={todayIso()} aria-label={`${label}: gün seçin`}
          onChange={(e) => { if (e.target.value) onChange(`date:${e.target.value}`); }} />
      )}
    </>
  );
}
