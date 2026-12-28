"use client";

import { useCallback, useEffect, useState } from "react";
import { AdminLine, getPublicLines } from "../../lib/api";
import { CATEGORIES, createComplaint, errorText, getLineStops, Stop, suggestCategory } from "../../lib/memberApi";
import SimilarComplaints from "./similar-complaints";
import { prepareMedia } from "./media";
import { normalizePlate } from "../../lib/plate";
import panel from "../yonetim/admin-panel.module.css";
import styles from "./member.module.css";

type Position = { latitude: number; longitude: number };

// Asistanın hazırladığı taslak. Metin adres çubuğuna konmaz; sekme içinde sessionStorage ile taşınır.
export type ComplaintDraft = { title: string; description: string; category: string; line_code: string | null };
const DRAFT_KEY = "assistant_draft";

export function saveDraft(draft: ComplaintDraft) {
  try { sessionStorage.setItem(DRAFT_KEY, JSON.stringify(draft)); } catch { /* depolama kapalıysa form boş açılır */ }
}

export function takeDraft(): ComplaintDraft | null {
  try {
    const raw = sessionStorage.getItem(DRAFT_KEY);
    sessionStorage.removeItem(DRAFT_KEY);
    return raw ? (JSON.parse(raw) as ComplaintDraft) : null;
  } catch {
    return null;
  }
}

// Mobildeki "Şikayet Oluştur" ekranının karşılığı: aynı alanlar, kategoriler, kurallar ve mesajlar.
export default function ComplaintForm({ token, draft, onCreated, onError }: {
  token: string; draft?: ComplaintDraft | null; onCreated: (id: number) => void; onError: (error: unknown) => boolean;
}) {
  const [title, setTitle] = useState(draft?.title ?? "");
  const [category, setCategory] = useState(draft?.category ?? "");
  const [lineId, setLineId] = useState("");
  const [stopId, setStopId] = useState("");
  const [plate, setPlate] = useState("");
  const [description, setDescription] = useState(draft?.description ?? "");
  const [media, setMedia] = useState<File | null>(null);
  const [mediaError, setMediaError] = useState<string | null>(null);
  const [lines, setLines] = useState<AdminLine[] | null>(null);
  const [linesFailed, setLinesFailed] = useState(false);
  // null = yükleniyor
  const [stops, setStops] = useState<Stop[] | null>([]);
  const [position, setPosition] = useState<Position | null>(null);
  const [locating, setLocating] = useState(true);
  const [locationError, setLocationError] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  // Başlık ve açıklamadaki anahtar kelimelere göre önerilen kategori.
  const [suggested, setSuggested] = useState<{ category: string; keyword: string } | null>(null);

  const loadLines = useCallback(() => {
    setLinesFailed(false);
    getPublicLines().then((all) => {
      setLines(all);
      // Taslakta hat varsa seçili gelir.
      const match = draft?.line_code ? all.find((l) => l.code === draft.line_code) : null;
      if (match) setLineId(String(match.id));
    }).catch(() => setLinesFailed(true));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  // Konum mobildeki gibi otomatik alınır.
  const locate = useCallback(() => {
    setLocating(true); setLocationError(null); setPosition(null);
    if (!window.isSecureContext || !navigator.geolocation) {
      setLocating(false);
      setLocationError("Tarayıcı bu adreste konum vermiyor. Siteyi https ya da localhost adresinden açın.");
      return;
    }
    navigator.geolocation.getCurrentPosition(
      (p) => { setPosition({ latitude: p.coords.latitude, longitude: p.coords.longitude }); setLocating(false); },
      (e) => {
        setLocating(false);
        setLocationError(e.code === e.PERMISSION_DENIED
          ? "Konum izni verilmedi. Şikayet oluşturmak için konum izni gereklidir."
          : "Konum alınamadı. Konum servisini kontrol edip tekrar deneyin.");
      },
      { enableHighAccuracy: true, timeout: 20000 },
    );
  }, []);

  useEffect(() => { loadLines(); locate(); }, [loadLines, locate]);

  useEffect(() => {
    setStopId("");
    if (!lineId) { setStops([]); return; }
    let cancelled = false;
    setStops(null);
    getLineStops(Number(lineId))
      .then((s) => { if (!cancelled) setStops(s); })
      .catch(() => { if (!cancelled) { setStops([]); setError("Duraklar yüklenemedi."); } });
    return () => { cancelled = true; };
  }, [lineId]);

  useEffect(() => {
    const text = `${title} ${description}`.trim();
    if (text.length < 4) { setSuggested(null); return; }
    let cancelled = false;
    const t = setTimeout(() => {
      suggestCategory(token, text)
        .then((r) => { if (!cancelled) setSuggested(r.category && r.keyword ? { category: r.category, keyword: r.keyword } : null); })
        .catch(() => { if (!cancelled) setSuggested(null); });
    }, 600);
    return () => { cancelled = true; clearTimeout(t); };
  }, [token, title, description]);

  async function pickMedia(input: HTMLInputElement, kind: "photo" | "video") {
    const file = input.files?.[0];
    input.value = "";
    if (!file) return;
    setMediaError(null);
    try {
      setMedia(await prepareMedia(file, kind));
    } catch (e) {
      setMediaError(e instanceof Error ? e.message : "Dosya seçilemedi.");
    }
  }

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setError(null);
    const found: Record<string, string> = {};
    if (!title.trim()) found.title = "Başlık girin.";
    if (!category) found.category = "Kategori seçin.";
    if (!lineId) found.line = "Hat seçin.";
    if (description.trim().length < 10) found.description = "Açıklama en az 10 karakter olmalıdır.";
    if (plate.trim() && !normalizePlate(plate)) found.plate = "Geçerli bir plaka yazın (örnek: 74 ABC 123).";
    setErrors(found);
    if (Object.keys(found).length > 0) return;
    if (locating) return setError("Konumunuz henüz alınıyor. Lütfen birkaç saniye bekleyin.");
    if (!position) return setError("Konum alınamadı. Konum servisini ve tarayıcı iznini kontrol edip tekrar deneyin.");

    // Alan adları mobil uygulamayla aynıdır.
    const form = new FormData();
    form.append("title", title.trim());
    form.append("category", category);
    form.append("description", description.trim());
    form.append("line_id", lineId);
    if (stopId) form.append("stop_id", stopId);
    if (plate.trim()) form.append("vehicle_plate", normalizePlate(plate) ?? plate.trim());
    form.append("latitude", String(position.latitude));
    form.append("longitude", String(position.longitude));
    if (media) form.append("media", media);

    setBusy(true);
    try {
      onCreated((await createComplaint(token, form)).id);
    } catch (err) {
      // Girilen bilgiler formda kalır; kullanıcı tekrar gönderebilir.
      if (!onError(err)) setError(errorText(err, "Şikayet gönderilemedi."));
    } finally {
      setBusy(false);
    }
  }

  const fieldError = (key: string) => errors[key] && <small className={styles.fieldError} role="alert">{errors[key]}</small>;

  return (
    <form className={styles.form} onSubmit={submit} noValidate>
      <label>Başlık
        <input value={title} onChange={(e) => setTitle(e.target.value)} maxLength={255} />
        {fieldError("title")}
      </label>
      <label>Kategori
        <select value={category} onChange={(e) => setCategory(e.target.value)}>
          <option value="">Kategori seçin</option>
          {CATEGORIES.map((c) => <option key={c}>{c}</option>)}
        </select>
        {fieldError("category")}
      </label>
      {suggested && suggested.category !== category && (
        <p className={styles.suggestion} role="status">
          Önerilen kategori: <strong>{suggested.category}</strong> <small>(&quot;{suggested.keyword}&quot; ifadesine göre)</small>
          <button type="button" className={panel.ghost} onClick={() => setCategory(suggested.category)}>Uygula</button>
        </p>
      )}
      <label>Hat
        <select value={lineId} onChange={(e) => setLineId(e.target.value)} disabled={!lines}>
          <option value="">{lines ? "Hat seçin" : linesFailed ? "Hatlar yüklenemedi" : "Hatlar yükleniyor…"}</option>
          {lines?.map((l) => <option key={l.id} value={l.id}>{l.code} - {l.name}</option>)}
        </select>
        {fieldError("line")}
      </label>
      {linesFailed && <button type="button" className={panel.ghost} onClick={loadLines}>Hatları tekrar yükle</button>}
      {lineId && (stops === null ? <p className={panel.muted}>Duraklar yükleniyor…</p>
        : stops.length > 0 ? (
          <label>Durak / Güzergah Noktası
            <select value={stopId} onChange={(e) => setStopId(e.target.value)}>
              <option value="">Seçilmedi</option>
              {stops.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
            </select>
          </label>
        ) : <p className={panel.muted}>Bu güzergah için durak verisi bulunmuyor. Cihaz konumu kullanılacaktır.</p>)}

      <label>Araç plakası (isteğe bağlı)
        <input value={plate} onChange={(e) => setPlate(e.target.value)} maxLength={20} placeholder="Örnek: 74 ABC 123"
          autoCapitalize="characters" autoComplete="off" />
        {fieldError("plate")}
      </label>

      <SimilarComplaints token={token} lineId={lineId} category={category} stopId={stopId} position={position} />

      <div className={styles.location} role="status">
        <span>
          {locating ? "Konumunuz otomatik olarak alınıyor…" : locationError ?? "Konumunuz otomatik olarak alındı."}
        </span>
        {!locating && <button type="button" className={panel.ghost} onClick={locate}>Konumu tekrar al</button>}
      </div>

      <fieldset>
        <legend>Fotoğraf veya Video Ekle</legend>
        <label>Fotoğraf
          <input type="file" accept="image/jpeg,image/png,image/webp,.heic,.heif" onChange={(e) => void pickMedia(e.target, "photo")} />
        </label>
        <label>Video
          <input type="file" accept="video/mp4,video/quicktime,video/3gpp,.mp4,.mov,.3gp" onChange={(e) => void pickMedia(e.target, "video")} />
        </label>
        {media && (
          <p>Seçilen dosya: {media.name} <button type="button" className={panel.ghost} onClick={() => setMedia(null)}>Medyayı kaldır</button></p>
        )}
        {mediaError && <small className={styles.fieldError} role="alert">{mediaError}</small>}
      </fieldset>

      <label>Açıklama
        <textarea value={description} onChange={(e) => setDescription(e.target.value)} rows={5} />
        {fieldError("description")}
      </label>
      {error && <div className={panel.error} role="alert">{error}</div>}
      <button type="submit" className={panel.primary} disabled={busy}>{busy ? "Gönderiliyor…" : "Şikayeti Gönder"}</button>
    </form>
  );
}
