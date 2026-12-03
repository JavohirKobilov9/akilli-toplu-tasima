// Sunucu kuralı: jpg, jpeg, png, webp, heic, heif, mp4, mov, 3gp; en fazla 51200 KB.
const MAX_BYTES = 51200 * 1024;
const ALLOWED = { photo: /\.(jpe?g|png|webp|heic|heif)$/i, video: /\.(mp4|mov|3gp)$/i };
// Mobil uygulama fotoğrafı en fazla 800x800 piksel ve %85 kaliteyle yükler.
const MAX_SIDE = 800;

async function shrinkPhoto(file: File): Promise<File> {
  let bitmap: ImageBitmap;
  try {
    bitmap = await createImageBitmap(file);
  } catch {
    // Tarayıcının açamadığı biçimler (ör. HEIC) olduğu gibi gönderilir.
    return file;
  }
  const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
  const canvas = document.createElement("canvas");
  canvas.width = Math.round(bitmap.width * scale);
  canvas.height = Math.round(bitmap.height * scale);
  const context = canvas.getContext("2d");
  if (!context) return file;
  // Saydam PNG, JPEG'e çevrilirken siyah olmasın.
  context.fillStyle = "#fff";
  context.fillRect(0, 0, canvas.width, canvas.height);
  context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
  bitmap.close();
  const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, "image/jpeg", 0.85));
  if (!blob) return file;
  return new File([blob], file.name.replace(/\.[^.]+$/, "") + ".jpg", { type: "image/jpeg" });
}

export async function prepareMedia(file: File, kind: "photo" | "video"): Promise<File> {
  if (!ALLOWED[kind].test(file.name)) {
    throw new Error(kind === "photo"
      ? "Desteklenen fotoğraf türleri: jpg, png, webp, heic."
      : "Desteklenen video türleri: mp4, mov, 3gp.");
  }
  const ready = kind === "photo" ? await shrinkPhoto(file) : file;
  if (ready.size > MAX_BYTES) throw new Error("Dosya en fazla 50 MB olabilir.");
  return ready;
}
