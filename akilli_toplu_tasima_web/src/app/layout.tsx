import type { Metadata } from "next";
import "./globals.css";

export const metadata: Metadata = {
  title: "Akıllı Taşıt | Bartın Belediyesi",
  description: "Bartın Belediyesi toplu taşıma şikayet ve öneri platformu. Otobüs yolculuklarınızla ilgili sorunları bildirin, çözüm sürecini takip edin.",
};

export default function RootLayout({ children }: Readonly<{ children: React.ReactNode }>) {
  return <html lang="tr"><body>{children}</body></html>;
}
