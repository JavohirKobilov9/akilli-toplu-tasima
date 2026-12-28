<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Models\Line;
use Illuminate\Http\Request;

class AdminComplaintController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        if (!$user || !$user->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Bu işlem için yönetici yetkisi gerekiyor.',
            ], 403);
        }

        // Asistandan gelen talepler ayrı bölümde yönetilir: ?support=1 yalnızca onları, varsayılan onlar olmadan listeler.
        $support = $request->boolean('support');

        $complaints = Complaint::where('complaints.is_support_request', $support)->with([
            'line:id,code,name,responsible_user_id',
            'line.responsible:id,name',
            'moderator:id,name',
            'stop:id,name',
            'user:id,name,email,phone',
        ])->with('rating:id,complaint_id,score')->withCount('supporters')->latest()->get();

        $data = $complaints->map(function (Complaint $complaint) {

            // Sentetik (deneme) kayıtlar personel ekranında gerçek kullanıcı kaydı gibi görünür.
            $isGuest = $complaint->user_id === null
                && !$complaint->is_synthetic
                && (
                    $complaint->guest_email_verified_at !== null
                    || $complaint->guest_phone_verified_at !== null
                    || $complaint->guest_name !== null
                );

            $userName = $complaint->user?->name
                ?? $complaint->guest_name
                ?? ($isGuest ? 'Misafir Kullanıcı' : 'Silinmiş kullanıcı');

            return [
                'id' => $complaint->id,
                'title' => $complaint->title,
                'category' => $complaint->category,
                'vehicle_plate' => $complaint->vehicle_plate,
                'description' => $complaint->description,
                'media_path' => $complaint->media_path,
                'media_type' => $complaint->media_type,
                'latitude' => $complaint->latitude,
                'longitude' => $complaint->longitude,

                
'line' => $complaint->line_id
    ? (
        ($line = Line::find($complaint->line_id))
            ? [
                'id' => $line->id,
                'code' => $line->code,
                'name' => $line->name,
            ]
            : null
    )
    : null,


                // complaints tablosunda eski "stop" metin sütunu da olduğu için ilişki açıkça okunur.
                'stop' => ($stop = $complaint->getRelationValue('stop'))
                    ? [
                        'id' => $stop->id,
                        'name' => $stop->name,
                    ]
                    : null,

                'status' => $complaint->status,
                'created_at' => $complaint->created_at,

                'user_id' => $complaint->user_id,
                'user_name' => $userName,
                'user_display_name' => $userName,

                'user_email' => $complaint->user?->email
                    ?? $complaint->guest_email,

                'user_phone' => $complaint->user?->phone
                    ?? $complaint->guest_phone,

                'is_guest' => $isGuest,
                // Hattın sorumlu personeli: liste filtresi ("Hatlarım") ve görüntüleme için.
                // İlgilenen moderatör ve resmi yanıt.
                'moderator_id' => $complaint->moderator_id,
                'moderator_name' => $complaint->moderator?->name,
                'moderator_reply' => $complaint->moderator_reply,
                'updated_at' => $complaint->updated_at,
                'resolution_note' => $complaint->resolution_note,
                'resolution_state' => $complaint->resolution_state,
                'rating_score' => $complaint->publicRatingScore(),
                'responsible_id' => $complaint->getRelationValue('line')?->responsible_user_id,
                'responsible_name' => $complaint->getRelationValue('line')?->responsible?->name,
                // Mesajlaşma yalnızca hesaplı şikayet sahibiyle yapılabilir.
                'can_message' => $complaint->user_id !== null,
                'is_support_request' => (bool) $complaint->is_support_request,
                // "Ben de yaşıyorum" desteği ve öncelik (güvenlik kelimeleri / çok destek).
                'support_count' => (int) $complaint->supporters_count,
                'urgent_reasons' => in_array($complaint->status, ['Beklemede', 'İnceleniyor'], true)
                    ? $complaint->urgencyReasons((int) $complaint->supporters_count)
                    : [],
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }
}
