<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AssistantLog;
use App\Models\Complaint;
use App\Models\ComplaintEvent;
use App\Models\Line;
use App\Services\FirebasePushService;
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
        // Arka arkaya cevaplanamayan sorularda istemci "yetkili ile iletişime geç" önerir.
        $data['fallback'] = $miss;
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

    // "Yetkili ile iletişime geç": sohbet özetiyle özel bir talep açılır. Talep şikayet altyapısını
    // (mesajlaşma, bildirim, puan) kullanır ama topluluk listesinde ve analizlerde görünmez.
    // Hat sorumlusu varsa ona, yoksa tüm personele haber gider; yetkili müsait olunca yanıt yazar.
    public function handoff(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->isAdmin()) {
            return response()->json(['success' => false, 'message' => 'Personel hesabıyla talep oluşturulamaz.'], 403);
        }
        $v = $request->validate([
            'question' => 'required|string|min:2|max:300',
            'transcript' => 'nullable|array|max:8',
            'transcript.*.from' => 'required|in:bot,user',
            'transcript.*.text' => 'required|string|max:600',
            'line_code' => 'nullable|string|max:10',
        ]);

        $lines = collect($v['transcript'] ?? [])->map(fn ($m) => ($m['from'] === 'user' ? 'Kullanıcı: ' : 'Asistan: ').trim($m['text']))->implode("\n");
        $description = "Akıllı Taşıt Asistanı üzerinden iletilen talep.\n\nSoru: ".trim($v['question'])."\n\nSohbet:\n".($lines ?: '-');

        // Açık bir talebi varsa yenisi açılmaz, yeni soru ona eklenir (yetkiliye çift iş çıkmaz).
        $existing = Complaint::where('user_id', $user->id)->where('is_support_request', true)
            ->whereIn('status', ['Beklemede', 'İnceleniyor'])->latest()->first();
        if ($existing) {
            $existing->description = mb_substr($existing->description."\n\n— Yeni soru: ".trim($v['question']), 0, 4000);
            $existing->save();

            return response()->json(['success' => true, 'data' => ['complaint_id' => $existing->id, 'existing' => true]]);
        }

        $line = !empty($v['line_code']) ? Line::where('code', $v['line_code'])->first() : null;
        $title = 'Asistan talebi: '.mb_strimwidth(trim($v['question']), 0, 80, '…');

        $complaint = new Complaint();
        $complaint->fill(['user_id' => $user->id, 'title' => $title, 'category' => 'Diğer', 'description' => mb_substr($description, 0, 4000),
            'line_id' => $line?->id, 'status' => 'Beklemede']);
        $complaint->is_support_request = true;
        $complaint->save();
        ComplaintEvent::create(['complaint_id' => $complaint->id, 'actor_id' => $user->id, 'type' => 'created', 'to_status' => 'Beklemede']);

        app(FirebasePushService::class)->sendToStaff(
            'Asistandan yeni talep',
            '“'.mb_strimwidth(trim($v['question']), 0, 80, '…').'”',
            (int) $complaint->id,
            $line?->responsible_user_id ? [(int) $line->responsible_user_id] : null
        );

        return response()->json(['success' => true, 'data' => ['complaint_id' => $complaint->id, 'existing' => false]], 201);
    }

    // 👍 / 👎: cevabın işe yarayıp yaramadığı.
    public function feedback(Request $request): JsonResponse
    {
        $v = $request->validate(['log_id' => 'required|integer', 'helpful' => 'required|boolean']);
        AssistantLog::whereKey($v['log_id'])->update(['helpful' => $v['helpful']]);

        return response()->json(['success' => true]);
    }
}
