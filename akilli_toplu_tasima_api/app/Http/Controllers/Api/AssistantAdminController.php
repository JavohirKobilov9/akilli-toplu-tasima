<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AssistantAnswer;
use App\Models\AssistantLog;
use App\Support\Assistant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Asistanın yönetimi: yalnızca başyönetici. Soru istatistikleri, cevaplanamayanlar ve hazır cevaplar.
class AssistantAdminController extends Controller
{
    private function deny(Request $request): ?JsonResponse
    {
        return $request->user()?->isSuperAdmin()
            ? null
            : response()->json(['success' => false, 'message' => 'Bu işlem yalnızca başyönetici içindir.'], 403);
    }

    public function summary(Request $request): JsonResponse
    {
        if ($denied = $this->deny($request)) {
            return $denied;
        }
        $since = now()->subDays(30);
        $logs = AssistantLog::where('created_at', '>=', $since);
        $total = (clone $logs)->count();
        $answered = (clone $logs)->where('answered', true)->count();

        // Aynı soru farklı yazımlarla gelse de ("BRT5 nerede" / "brt5 nerede") tek satırda toplanır.
        $grouped = fn ($query) => $query->selectRaw('question_norm, max(question) as question, count(*) as total, max(created_at) as last_at')
            ->groupBy('question_norm')->orderByDesc('total')->orderByDesc('last_at')->limit(30)->get()
            ->map(fn ($r) => ['question' => $r->question, 'norm' => $r->question_norm, 'count' => (int) $r->total, 'last_at' => $r->last_at]);

        return response()->json(['success' => true, 'data' => [
            'days' => 30,
            'total' => $total,
            'answered' => $answered,
            'unanswered' => $total - $answered,
            'helpful_up' => (clone $logs)->where('helpful', true)->count(),
            'helpful_down' => (clone $logs)->where('helpful', false)->count(),
            'unanswered_questions' => $grouped(AssistantLog::where('created_at', '>=', $since)->where('answered', false)->whereNull('handled_at')),
            'disliked_questions' => $grouped(AssistantLog::where('created_at', '>=', $since)->where('helpful', false)->whereNull('handled_at')),
            'popular_questions' => $grouped(AssistantLog::where('created_at', '>=', $since)->where('answered', true)),
        ]]);
    }

    // Soru, yeni cevap eklenerek ya da gerek görülmeyerek "ele alındı" olarak işaretlenir.
    public function handle(Request $request): JsonResponse
    {
        if ($denied = $this->deny($request)) {
            return $denied;
        }
        $v = $request->validate(['norm' => 'required|string|max:300']);
        $count = AssistantLog::where('question_norm', $v['norm'])->whereNull('handled_at')->update(['handled_at' => now()]);

        return response()->json(['success' => true, 'data' => ['handled' => $count]]);
    }

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->deny($request)) {
            return $denied;
        }

        return response()->json(['success' => true, 'data' => AssistantAnswer::orderByDesc('is_active')->orderBy('title')->get()]);
    }

    private function rules(): array
    {
        return [
            'title' => 'required|string|max:100',
            'keywords' => 'required|string|max:500',
            'answer' => 'required|string|min:5|max:1000',
            'is_active' => 'sometimes|boolean',
        ];
    }

    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->deny($request)) {
            return $denied;
        }
        $v = $request->validate($this->rules());
        if (count(Assistant::keywordList($v['keywords'])) === 0) {
            return response()->json(['success' => false, 'message' => 'En az bir anahtar sözcük girin (en az 3 harf).', 'errors' => ['keywords' => ['En az bir anahtar sözcük girin (en az 3 harf).']]], 422);
        }

        return response()->json(['success' => true, 'data' => AssistantAnswer::create($v)], 201);
    }

    public function update(Request $request, AssistantAnswer $answer): JsonResponse
    {
        if ($denied = $this->deny($request)) {
            return $denied;
        }
        $v = $request->validate($this->rules());
        if (count(Assistant::keywordList($v['keywords'])) === 0) {
            return response()->json(['success' => false, 'message' => 'En az bir anahtar sözcük girin (en az 3 harf).', 'errors' => ['keywords' => ['En az bir anahtar sözcük girin (en az 3 harf).']]], 422);
        }
        $answer->update($v);

        return response()->json(['success' => true, 'data' => $answer]);
    }

    public function destroy(Request $request, AssistantAnswer $answer): JsonResponse
    {
        if ($denied = $this->deny($request)) {
            return $denied;
        }
        $answer->delete();

        return response()->json(['success' => true]);
    }
}
