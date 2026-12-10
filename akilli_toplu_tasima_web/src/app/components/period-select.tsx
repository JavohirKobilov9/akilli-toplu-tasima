"use client";

import { Period, PERIOD_OPTIONS } from "../../lib/period";

export default function PeriodSelect({ value, onChange, label = "Zaman aralığı", allLabel, hideAll }: {
  value: Period; onChange: (p: Period) => void; label?: string; allLabel?: string; hideAll?: boolean;
}) {
  return (
    <select value={value} onChange={(e) => onChange(e.target.value as Period)} aria-label={label}>
      {PERIOD_OPTIONS.filter(([key]) => !(hideAll && key === "all")).map(([key, text]) => (
        <option key={key} value={key}>{key === "all" && allLabel ? allLabel : text}</option>
      ))}
    </select>
  );
}
