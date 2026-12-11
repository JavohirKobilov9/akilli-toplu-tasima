<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Assistant;
use Illuminate\Http\Request;

// Akıllı Taşıt Asistanı: girişsiz kullanılabilir; oturum anahtarı varsa yalnızca kendi şikayet özetini de verir.
class AssistantController extends Controller
{
    public function reply(Request $request)
    {
        $validated = $request->validate([
            'message' => 'nullable|string|max:300',
            'context' => 'nullable|array',
            'context.line' => 'nullable|string|max:10',
        ]);

        // Oturum anahtarı gönderildiyse kişiye özel sorular (şikayetlerim) cevaplanır; yoksa misafir sayılır.
        return response()->json(['success' => true, 'data' => Assistant::reply(
            (string) ($validated['message'] ?? ''),
            $validated['context'] ?? [],
            $request->user('sanctum')
        )]);
    }
}
