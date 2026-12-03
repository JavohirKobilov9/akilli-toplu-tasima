import type { MapComplaint } from "../../lib/api";
import styles from "./complaint-map.module.css";

function link(text: string, href: string, onClick?: () => void) {
  const a = document.createElement("a");
  a.textContent = text;
  a.href = href;
  if (onClick) a.addEventListener("click", (e) => { e.preventDefault(); onClick(); });
  return a;
}

// Pin balonu yalnızca pin verisini (kategori, hat kodu) gösterir; şikayet metni hiçbir zaman içermez.
// Girişsiz ziyaretçi giriş/kayıt daveti görür; üye ayrıntıyı oturumla ayrıca ister.
export function pinPopup(complaint: MapComplaint, signedIn: boolean, onOpen?: (id: number) => void) {
  const box = document.createElement("div");
  box.className = styles.popup;
  const title = document.createElement("strong");
  title.textContent = [complaint.category, complaint.line?.code].filter(Boolean).join(" · ");
  box.append(title);

  if (signedIn) {
    box.append(link("Ayrıntıyı aç", `/sikayetler?id=${complaint.id}`, onOpen && (() => onOpen(complaint.id))));
  } else {
    const warning = document.createElement("div");
    warning.className = styles.popupWarning;
    warning.setAttribute("role", "alert");
    const heading = document.createElement("b");
    heading.textContent = "🔒 Kayıt olmanız lazım";
    const text = document.createElement("p");
    text.textContent = "Şikayetleri görebilmek için kayıt olmanız gerekiyor.";
    warning.append(heading, text);

    const register = link("Kayıt ol", `/sikayetler?kayit=1&id=${complaint.id}`);
    register.className = styles.popupPrimary;
    const actions = document.createElement("div");
    actions.className = styles.popupActions;
    actions.append(register, link("Hesabım var, giriş yap", `/sikayetler?id=${complaint.id}`));
    box.append(warning, actions);
  }
  return box;
}
