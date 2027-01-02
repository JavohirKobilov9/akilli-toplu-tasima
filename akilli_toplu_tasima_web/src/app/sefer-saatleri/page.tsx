import type { Metadata } from "next";
import ScheduleView from "./schedule-view";
import Assistant from "../components/assistant";

export const metadata: Metadata = { title: "Sefer Saatleri | Akıllı Taşıt" };

export default function Page() {
  return <><ScheduleView /><Assistant /></>;
}
