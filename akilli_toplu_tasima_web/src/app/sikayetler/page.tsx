import type { Metadata } from "next";
import MemberApp from "./member-app";
import Assistant from "../components/assistant";

export const metadata: Metadata = { title: "Şikayetler | Akıllı Taşıt" };

export default function Page() {
  return <><MemberApp /><Assistant /></>;
}
