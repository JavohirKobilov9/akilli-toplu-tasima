<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AssistantLog;
use App\Support\Assistant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Akıllı Taşıt Asistanı: girişsiz kullanılabilir; oturum anahtarı varsa yalnızca kendi şikayet özetini de verir.
class AssistantController extends Controller
{
    public function reply(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => 'nullable|string|max:300',
            'context' => 'nullable|array',
            'context.line' => 'nullable|string|max:10',
        ]);
        $message = (string) ($validated['message'] ?? '');

        // Oturum anahtarı gönderildiyse kişiye özel sorular (şikayetlerim) cevaplanır; yoksa misafir sayılır.
        $data = Assistant::reply($message, $validated['context'] ?? [], $request->user('sanctum'));

        // Soru (kullanıcı bilgisi olmadan) kaydedilir: panelde "cevaplanamayanlar" ve geri bildirim için.
        // Açılıştaki otomatik karşılama kaydedilmez.
        $norm = Assistant::norm($message);
        $miss = (bool) ($data['_miss'] ?? false);
        unset($data['_miss']);
        if ($norm !== '' && $norm !== 'merhaba') {
            $data['log_id'] = AssistantLog::create([
                'question' => $message,
                'question_norm' => mb_substr($norm, 0, 300),
                'answered' => !$miss,
                'created_at' => now(),
            ])->id;
        }

        return response()->json(['success' => true, 'data' => $data]);
    }

    // 👍 / 👎: cevabın işe yarayıp yaramadığı.
    public function feedback(Request $request): JsonResponse
    {
        $v = $request->validate(['log_id' => 'required|integer', 'helpful' => 'required|boolean']);
        AssistantLog::whereKey($v['log_id'])->update(['helpful' => $v['helpful']]);

        return response()->json(['success' => true]);
    }
}
