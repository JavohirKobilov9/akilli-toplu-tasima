<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Models\ComplaintMessage;
use App\Models\ComplaintNotification;
use App\Models\Line;
use App\Models\Stop;
use App\Models\User;
use App\Services\FirebasePushService;
use App\Support\ProfanityFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Şikayet eden ile belediye personeli arasındaki mesajlaşma.
 *
 * - Hesaplı kullanıcı: yalnızca kendi şikayetinde (oturum ile).
 * - Hesapsız misafir: yalnızca kendi şikayetinde, şikayet sırasında verilen takip koduyla
 *   (X-Guest-Token başlığı). Takip kodunun yalnızca SHA-256 özeti saklanır.
 * - Belediye personeli (admin / super_admin): tüm mesajlaşılabilir şikayetlerde.
 */
class MessageController extends Controller
{
    // ---------- Ortak yardımcılar ----------

    // Mesajlaşma yalnızca hesaplı şikayet sahibiyle yapılabilir. Eski misafir şikayetlerinde
    // karşı taraf mesajı okuyamayacağı için kapalıdır.
    private function messagingAvailable(Complaint $complaint): bool
    {
        return $complaint->user_id !== null;
    }

    private function guestTokenValid(Complaint $complaint, ?string $token): bool
    {
        return $complaint->user_id === null
            && $complaint->guest_token_hash !== null
            && is_string($token)
            && $token !== ''
            && hash_equals($complaint->guest_token_hash, hash('sha256', $token));
    }

    private function role(User $user): string
    {
        return $user->isAdmin() ? 'staff' : 'user';
    }

    // Belediye Personeli kendi kutusunda yalnızca sorumlu olduğu hatların (ve sorumlusu olmayan
    // hatların) konuşmalarını görür. Yönetici hepsini görür. Konuşmalara erişim kısıtlanmaz:
    // herhangi bir personel şikayet listesinden bir konuşmayı açıp yanıtlayabilir.
    private function scopeToStaffLines($query, User $user): void
    {
        if ($user->role !== 'admin') {
            return;
        }

        $query->leftJoin('lines', 'lines.id', '=', 'complaints.line_id')
            ->where(function ($q) use ($user) {
                $q->where('lines.responsible_user_id', $user->id)
                    ->orWhereNull('lines.responsible_user_id');
            });
    }

    private function unavailable()
    {
        return response()->json([
            'success' => false,
            'message' => 'Bu şikayet için mesajlaşma yapılamaz.',
        ], 422);
    }

    // Oturumlu kullanıcı için erişim denetimi: yanıt döner, erişim varsa null.
    private function denied(User $user, Complaint $complaint)
    {
        if (!$this->messagingAvailable($complaint)) {
            return $this->unavailable();
        }

        if (!$user->isAdmin() && (int) $complaint->user_id !== (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Bu konuşmaya erişim yetkiniz yok.',
            ], 403);
        }

        return null;
    }

    private function guestDenied(Request $request, Complaint $complaint)
    {
        if (!$this->guestTokenValid($complaint, $request->header('X-Guest-Token'))) {
            return response()->json([
                'success' => false,
                'message' => 'Bu konuşmaya erişim yetkiniz yok.',
            ], 403);
        }

        return null;
    }

    // $viewerRole: 'staff' | 'user' (misafir de 'user' sayılır). $viewerId: personelin kullanıcı kimliği.
    private function format(ComplaintMessage $message, string $viewerRole, ?int $viewerId): array
    {
        $isMine = $viewerRole === 'staff'
            ? ($message->sender_role === 'staff' && $viewerId !== null && (int) $message->sender_id === $viewerId)
            : $message->sender_role === 'user';

        return [
            'id' => $message->id,
            'complaint_id' => $message->complaint_id,
            'body' => $message->body,
            'sender_role' => $message->sender_role,
            'sender_name' => $message->sender_role === 'staff'
                ? 'Belediye Personeli' . ($message->sender?->name ? ' · ' . $message->sender->name : '')
                : ($message->sender?->name ?? 'Misafir Kullanıcı'),
            'is_mine' => $isMine,
            'read_at' => $message->read_at,
            'created_at' => $message->created_at,
        ];
    }

    private function list(Request $request, Complaint $complaint, string $viewerRole, ?int $viewerId)
    {
        $afterId = max(0, (int) $request->query('after_id', 0));

        $messages = ComplaintMessage::with('sender:id,name')
            ->where('complaint_id', $complaint->id)
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit(300)
            ->get();

        // Karşı tarafın mesajları okundu olur.
        ComplaintMessage::where('complaint_id', $complaint->id)
            ->where('sender_role', '!=', $viewerRole)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json([
            'success' => true,
            'data' => $messages->map(fn ($m) => $this->format($m, $viewerRole, $viewerId))->values(),
            // Sohbetin üstünde sabit duran şikayet özeti (durum her yenilemede güncel gelir).
            'complaint' => $this->summary($complaint),
        ]);
    }

    // Moderatör kimliği, dahili notlar ve iletişim bilgileri bilerek eklenmez:
    // aynı özet kullanıcıya ve misafire de gider.
    private function summary(Complaint $complaint): array
    {
        // complaints tablosunda eski "line" ve "stop" metin sütunları olduğu için kimlikle aranır.
        $line = $complaint->line_id ? Line::find($complaint->line_id) : null;
        $stop = $complaint->stop_id ? Stop::find($complaint->stop_id) : null;

        return [
            'id' => $complaint->id,
            'title' => $complaint->title,
            'category' => $complaint->category,
            'status' => $complaint->status,
            'description' => $complaint->description,
            'created_at' => $complaint->created_at,
            'line_code' => $line?->code,
            'line_name' => $line?->name,
            'stop_name' => $stop?->name,
            'moderator_reply' => $complaint->moderator_reply,
            'media_type' => $complaint->media_path ? $complaint->media_type : null,
        ];
    }

    private function create(Request $request, Complaint $complaint, string $viewerRole, ?User $user)
    {
        $validated = $request->validate([
            'body' => 'required|string|min:1|max:1000',
        ]);
        $body = trim($validated['body']);

        // Şikayet eden tarafın (hesaplı ya da misafir) mesajları küfür filtresinden geçer.
        if ($viewerRole === 'user' && ProfanityFilter::contains($body)) {
            return response()->json([
                'success' => false,
                'message' => 'Mesajınızda uygun olmayan ifadeler bulunmaktadır. Lütfen düzenleyiniz.',
            ], 422);
        }

        $notification = null;
        $message = DB::transaction(function () use ($complaint, $user, $viewerRole, $body, &$notification) {
            $message = ComplaintMessage::create([
                'complaint_id' => $complaint->id,
                'sender_id' => $user?->id,
                'sender_role' => $viewerRole,
                'body' => $body,
            ]);

            // Personel yazdıysa hesaplı şikayet sahibine bildirim kaydı oluşturulur.
            // (Misafirin hesabı olmadığı için bildirim yok; uygulamayı açınca mesajı görür.)
            if ($viewerRole === 'staff' && $complaint->user_id !== null) {
                $notification = ComplaintNotification::create([
                    'user_id' => $complaint->user_id,
                    'complaint_id' => $complaint->id,
                    'title' => 'Belediyeden yeni mesaj',
                    'message' => '“' . $complaint->title . '” şikayetiniz için yeni mesaj: ' . Str::limit($body, 80),
                    'status' => $complaint->status,
                ]);
            }

            return $message;
        });

        // Bildirim kaydı kalıcıdır; push hatası mesajı geri almaz.
        if ($notification !== null) {
            app(FirebasePushService::class)->send($notification);
        }

        // Kullanıcı ya da misafir yazdıysa belediye personeline bildirim gider.
        // Hattın sorumlu personeline gider; sorumlu yoksa tüm personele.
        if ($viewerRole === 'user') {
            $responsible = $complaint->getRelationValue('line')?->responsible_user_id;
            app(FirebasePushService::class)->sendToStaff(
                'Yeni mesaj',
                '“' . $complaint->title . '” şikayeti için yeni mesaj: ' . Str::limit($body, 80),
                $complaint->id,
                $responsible !== null ? [(int) $responsible] : null
            );
        }

        $message->load('sender:id,name');

        return response()->json([
            'success' => true,
            'data' => $this->format($message, $viewerRole, $user?->id),
        ], 201);
    }

    // ---------- Oturumlu kullanıcı / personel ----------

    public function index(Request $request, Complaint $complaint)
    {
        $user = $request->user();
        if ($response = $this->denied($user, $complaint)) {
            return $response;
        }

        return $this->list($request, $complaint, $this->role($user), $user->id);
    }

    public function store(Request $request, Complaint $complaint)
    {
        $user = $request->user();
        if ($response = $this->denied($user, $complaint)) {
            return $response;
        }

        return $this->create($request, $complaint, $this->role($user), $user);
    }

    // Mesajı olan şikayetlerin kutusu (en yeni mesaj üstte).
    // Kullanıcı: kendi şikayetleri. Personel: tüm konuşmalar.
    public function conversations(Request $request)
    {
        $user = $request->user();
        $role = $this->role($user);

        $query = ComplaintMessage::query()
            ->join('complaints', 'complaints.id', '=', 'complaint_messages.complaint_id')
            ->selectRaw(
                'complaint_messages.complaint_id as complaint_id, MAX(complaint_messages.id) as last_id, '
                . 'SUM(CASE WHEN complaint_messages.read_at IS NULL AND complaint_messages.sender_role <> ? THEN 1 ELSE 0 END) as unread',
                [$role]
            )
            ->groupBy('complaint_messages.complaint_id')
            ->orderByDesc('last_id')
            ->limit(100);

        if ($role === 'user') {
            $query->where('complaints.user_id', $user->id);
        } else {
            $this->scopeToStaffLines($query, $user);
        }

        $rows = $query->get();
        $last = ComplaintMessage::whereIn('id', $rows->pluck('last_id'))->get()->keyBy('id');
        $complaints = Complaint::whereIn('id', $rows->pluck('complaint_id'))
            ->get(['id', 'title', 'status', 'user_id'])->keyBy('id');

        return response()->json([
            'success' => true,
            'data' => $rows->map(function ($row) use ($last, $complaints) {
                $message = $last[$row->last_id] ?? null;
                $complaint = $complaints[$row->complaint_id] ?? null;

                return [
                    'complaint_id' => (int) $row->complaint_id,
                    'title' => $complaint?->title ?? 'Şikayet',
                    'status' => $complaint?->status,
                    'is_guest' => $complaint?->user_id === null,
                    'unread' => (int) $row->unread,
                    'last_body' => $message?->body,
                    'last_sender_role' => $message?->sender_role,
                    'last_at' => $message?->created_at,
                ];
            })->values(),
        ]);
    }

    // Okunmamış mesajı olan şikayetler: [{complaint_id, count}]
    public function unread(Request $request)
    {
        $user = $request->user();
        $role = $this->role($user);

        $query = ComplaintMessage::query()
            ->join('complaints', 'complaints.id', '=', 'complaint_messages.complaint_id')
            ->whereNull('complaint_messages.read_at')
            ->where('complaint_messages.sender_role', '!=', $role);

        if ($role === 'user') {
            $query->where('complaints.user_id', $user->id);
        } else {
            $this->scopeToStaffLines($query, $user);
        }

        $rows = $query
            ->groupBy('complaint_messages.complaint_id')
            ->get(['complaint_messages.complaint_id', DB::raw('COUNT(*) as count')]);

        return response()->json([
            'success' => true,
            'data' => $rows->map(fn ($r) => [
                'complaint_id' => (int) $r->complaint_id,
                'count' => (int) $r->count,
            ])->values(),
        ]);
    }

    // ---------- Hesapsız misafir (takip koduyla) ----------

    public function guestIndex(Request $request, Complaint $complaint)
    {
        if ($response = $this->guestDenied($request, $complaint)) {
            return $response;
        }

        return $this->list($request, $complaint, 'user', null);
    }

    public function guestStore(Request $request, Complaint $complaint)
    {
        if ($response = $this->guestDenied($request, $complaint)) {
            return $response;
        }

        return $this->create($request, $complaint, 'user', null);
    }

    // Misafirin cihazındaki şikayetler için okunmamış sayıları: items = [{complaint_id, token}]
    public function guestUnread(Request $request)
    {
        $validated = $request->validate([
            'items' => 'required|array|max:50',
            'items.*.complaint_id' => 'required|integer',
            'items.*.token' => 'required|string|max:100',
        ]);

        $result = [];
        foreach ($validated['items'] as $item) {
            $complaint = Complaint::find($item['complaint_id']);
            if ($complaint === null || !$this->guestTokenValid($complaint, $item['token'])) {
                continue;
            }
            $count = ComplaintMessage::where('complaint_id', $complaint->id)
                ->where('sender_role', 'staff')
                ->whereNull('read_at')
                ->count();
            if ($count > 0) {
                $result[] = ['complaint_id' => $complaint->id, 'count' => $count];
            }
        }

        return response()->json(['success' => true, 'data' => $result]);
    }
}
