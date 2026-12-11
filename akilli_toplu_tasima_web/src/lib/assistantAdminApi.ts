// Asistan yönetimi (yalnızca başyönetici): istatistik, cevaplanamayan sorular ve hazır cevaplar.
import { apiRequest as request } from "./api";

export type QuestionStat = { question: string; norm: string; count: number; last_at: string };

export type AssistantSummary = {
  days: number; total: number; answered: number; unanswered: number; helpful_up: number; helpful_down: number;
  unanswered_questions: QuestionStat[]; disliked_questions: QuestionStat[]; popular_questions: QuestionStat[];
};

export type AssistantAnswer = { id: number; title: string; keywords: string; answer: string; is_active: boolean };
export type AnswerInput = { title: string; keywords: string; answer: string; is_active: boolean };

const BASE = "/super-admin/assistant";

export const getAssistantSummary = (token: string) =>
  request<{ data: AssistantSummary }>(`${BASE}/summary`, token).then((r) => r.data);

export const markHandled = (token: string, norm: string) =>
  request(`${BASE}/handle`, token, { method: "POST", body: JSON.stringify({ norm }) });

export const getAnswers = (token: string) =>
  request<{ data: AssistantAnswer[] }>(`${BASE}/answers`, token).then((r) => r.data);

export const saveAnswer = (token: string, input: AnswerInput, id?: number) =>
  request(id ? `${BASE}/answers/${id}` : `${BASE}/answers`, token, { method: id ? "PUT" : "POST", body: JSON.stringify(input) });

export const deleteAnswer = (token: string, id: number) => request(`${BASE}/answers/${id}`, token, { method: "DELETE" });
