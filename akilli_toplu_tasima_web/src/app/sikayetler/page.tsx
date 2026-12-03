import type { Metadata } from "next";
import MemberApp from "./member-app";

export const metadata: Metadata = { title: "Şikayetler | Akıllı Taşıt" };

export default function Page() {
  return <MemberApp />;
}
