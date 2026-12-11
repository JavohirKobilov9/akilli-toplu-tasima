<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Assistant;
use Illuminate\Http\Request;

// Akıllı Taşıt Asistanı: girişsiz kullanılabilir; kişisel veri almaz, yalnızca genel bilgi verir.
class AssistantController extends Controller
{
    public function reply(Request $request)
    {
        $validated = $request->validate(['message' => 'nullable|string|max:300']);

        return response()->json(['success' => true, 'data' => Assistant::reply((string) ($validated['message'] ?? ''))]);
    }
}
