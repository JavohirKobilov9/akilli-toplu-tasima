<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Models\ComplaintNotification;
use App\Models\Line;
use App\Services\FirebasePushService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ComplaintController extends Controller
{
    public function media(Request $request, Complaint $complaint)
    {
        if (!$request->user()->isAdmin() && (int) $complaint->user_id !== (int) $request->user()->id) {
            return response()->json(['message' => 'Bu dosyayı yalnızca şikayet sahibi ve yöneticiler görüntüleyebilir.'], 403);
        }
        $path = $complaint->media_path;
        if (!is_string($path) || !str_starts_with($path, 'complaints/') ||
            preg_match('~(^|/)\.\.?(/|$)|\\\\~', $path) || !Storage::disk('public')->exists($path)) {
            abort(404);
        }

        return response()->file(Storage::disk('public')->path($path), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate();
    }

    // Kullanıcı yalnızca kendisine ait şikayeti silebilir.
    public function destroy(Request $request, Complaint $complaint)
    {
        if ((int) $complaint->user_id !== (int) $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'Bu şikayeti silme yetkiniz yok.',
            ], 403);
        }

        $mediaPath = $complaint->media_path;
        $complaint->delete();

        if (is_string($mediaPath) && str_starts_with($mediaPath, 'complaints/')) {
            Storage::disk('public')->delete($mediaPath);
        }

        return response()->json([
            'success' => true,
            'message' => 'Şikayet başarıyla silindi.',
        ]);
    }

    
// Girişsiz ziyaretçiye giden tek şikayet verisi: haritada pin çizmeye yetecek kadarı.
// Alanlar açıkça seçilir; tabloya yeni sütun eklense bile buraya sızmaz.
// period=day|week|month|all: pinleri şikayetin yazıldığı zamana göre süzer.
public function mapPins(Request $request)
{
    $validated = $request->validate(['period' => 'nullable|in:day,week,month,all', 'date' => 'nullable|date_format:Y-m-d']);
    $since = self::periodStart($validated['period'] ?? 'all');
    // date: takvimden seçilen tek gün (Bartın saatiyle); period yerine geçer.
    [$dayFrom, $dayTo] = self::dayRange($validated['date'] ?? null);

    $pins = Complaint::publiclyListed()
        ->when($dayFrom, fn ($q) => $q->where('complaints.created_at', '>=', $dayFrom)->where('complaints.created_at', '<', $dayTo))
        ->when(!$dayFrom && $since, fn ($q) => $q->where('complaints.created_at', '>=', $since))
        ->whereNotNull('complaints.latitude')
        ->whereNotNull('complaints.longitude')
        ->leftJoin('lines', 'lines.id', '=', 'complaints.line_id')
        ->orderByDesc('complaints.id')
        ->toBase()
        ->get([
            'complaints.id', 'complaints.category',
            'complaints.latitude', 'complaints.longitude',
            'lines.code as line_code',
        ]);

    return response()->json(['success' => true, 'data' => $pins]);
}

// Takvim gününün [başlangıç, ertesi gün başlangıcı) aralığı; Bartın saatine göre, UTC'ye çevrilmiş. Gün yoksa [null, null].
private static function dayRange(?string $date): array
{
    if ($date === null) {
        return [null, null];
    }
    $from = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $date, 'Europe/Istanbul')->startOfDay();

    return [$from->copy()->utc(), $from->copy()->addDay()->utc()];
}

// Süre filtresinin başlangıcı; "all" için sınır yok.
private static function periodStart(string $period): ?\Illuminate\Support\Carbon
{
    return match ($period) {
        'day' => now()->subDay(),
        'week' => now()->subWeek(),
        'month' => now()->subDays(30),
        default => null,
    };
}

// Üyelere açık topluluk listesi.
// tab=current (varsayılan): açık şikayetler; tab=resolved: çözümü kapanmış şikayetler.
// period=day|week|month|all: güncelde yazılma, çözülenlerde çözülme tarihine göre süzer.
public function index(Request $request)
{
    $validated = $request->validate([
        'tab' => 'nullable|in:current,resolved',
        'period' => 'nullable|in:day,week,month,all',
        'date' => 'nullable|date_format:Y-m-d',
    ]);
    [$dayFrom, $dayTo] = self::dayRange($validated['date'] ?? null);
    $resolved = ($validated['tab'] ?? 'current') === 'resolved';
    $since = self::periodStart($validated['period'] ?? 'all');
    // Eski kayıtlarda çözüm zamanı yoksa son güncelleme kullanılır.
    $resolvedAtSql = 'COALESCE(complaints.resolved_at, complaints.updated_at)';

    $query = Complaint::with([
        'line',
        'stop',
        'user:id,name',
        'rating:id,complaint_id,score',
    ])->withCount('supporters');

    if ($resolved) {
        $query->resolvedListed()->orderByRaw($resolvedAtSql.' DESC');
        if ($dayFrom) {
            $query->whereRaw($resolvedAtSql.' >= ?', [$dayFrom])->whereRaw($resolvedAtSql.' < ?', [$dayTo]);
        } elseif ($since) {
            $query->whereRaw($resolvedAtSql.' >= ?', [$since]);
        }
    } else {
        // Reddedilenler ve kapanmış çözümler güncel listede görünmez.
        $query->publiclyListed()->latest();
        if ($dayFrom) {
            $query->where('complaints.created_at', '>=', $dayFrom)->where('complaints.created_at', '<', $dayTo);
        } elseif ($since) {
            $query->where('complaints.created_at', '>=', $since);
        }
    }

    $complaints = $query->get();
    $mySupports = \DB::table('complaint_supports')->where('user_id', $request->user()->id)
        ->whereIn('complaint_id', $complaints->pluck('id'))->pluck('complaint_id')->flip();

    $data = $complaints->map(function (Complaint $complaint) use ($resolved, $mySupports) {
        $item = $complaint->toArray();
        $item['support_count'] = (int) $complaint->supporters_count;
        $item['supported_by_me'] = $mySupports->has($complaint->id);
        $item['rating_score'] = $complaint->publicRatingScore();
        unset($item['supporters_count'], $item['rating']);

        if ($resolved) {
            $solvedAt = $complaint->resolved_at ?? $complaint->updated_at;
            $item['resolved_on'] = $solvedAt?->toIso8601String();
            $item['resolution_days'] = $solvedAt && $complaint->created_at
                ? max(0, (int) floor($complaint->created_at->diffInHours($solvedAt) / 24))
                : null;
        }

        if ($complaint->user_id === null) {
            $item['user_display_name'] = $complaint->guestDisplayName();
        } else {
            $item['user_display_name'] =
                $complaint->user?->name ?? 'Silinmiş Kullanıcı';
        }

        // Kişisel iletişim bilgilerini topluluğa göndermiyoruz.
        unset(
            $item['user'],
            $item['guest_email'],
            $item['guest_phone'],
            $item['guest_email_verified_at'],
            $item['guest_phone_verified_at']
        );

        return $item;
    });

    // Üstteki özet satırı: son 30 günde çözülen sayısı ve ortalama çözüm süresi.
    $recent = Complaint::resolvedListed()
        ->whereRaw($resolvedAtSql.' >= ?', [now()->subDays(30)])
        ->get(['complaints.created_at', 'complaints.resolved_at', 'complaints.updated_at']);
    $days = $recent->map(fn (Complaint $c) => $c->created_at->diffInHours($c->resolved_at ?? $c->updated_at) / 24);

    return response()->json([
        'success' => true,
        'data' => $data,
        'summary' => [
            'resolved_last_30_days' => $recent->count(),
            'average_resolution_days' => $days->isEmpty() ? null : round($days->avg(), 1),
        ],
    ]);
}


    public function myComplaints(Request $request)
    {
        $complaints = Complaint::with(['line', 'stop'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'data' => $complaints,
        ]);
    }

    // Giriş yapan kullanıcı için mevcut şikayet oluşturma adresi.
    public function store(Request $request)
    {
        // Belediye personeli şikayet açmaz; gelen şikayetleri inceler.
        abort_if($request->user()->isAdmin(), 403, 'Personel hesabıyla şikayet oluşturulamaz.');

        return $this->createComplaint($request, (int) $request->user()->id);
    }

    // Hem kayıtlı kullanıcı hem e-posta doğrulamış misafir için ortak kayıt işlemi.
    // Misafir çağrısında userId null, guestEmail doğrulanmış e-posta olur.
    protected function createComplaint(
        Request $request,
        ?int $userId,
        ?string $guestEmail = null,
        ?string $guestPhone = null,
        ?string $guestName = null
    ) {
        $validated = $request->validate([
            // Başlık artık istenmez; boşsa kategori ve hat kodundan üretilir (eski istemciler yazabilir).
            'title' => 'nullable|string|max:255',
            'category' => 'required|string|max:100',
            'description' => 'required|string|min:10',
            'line_id' => 'required|integer|exists:lines,id',
            'stop_id' => 'nullable|integer|exists:stops,id',
            // İsteğe bağlı otobüs plakası; "74 abc 123" gibi yazımlar tek biçime çevrilir.
            'vehicle_plate' => 'nullable|string|max:20',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'media' => 'nullable|file|mimes:jpg,jpeg,png,webp,heic,heif,mp4,mov,3gp|max:51200',
        ]);

        $title = filled($validated['title'] ?? null) ? $this->formatTitle($validated['title']) : '';
        $description = trim($validated['description']);

        $plate = null;
        if (filled($validated['vehicle_plate'] ?? null)) {
            $plate = \App\Support\VehiclePlate::normalize($validated['vehicle_plate']);
            if ($plate === null) {
                throw ValidationException::withMessages([
                    'vehicle_plate' => ['Geçerli bir plaka yazın (örnek: 74 ABC 123).'],
                ]);
            }
        }

        if (
            $this->containsForbiddenLanguage($title) ||
            $this->containsForbiddenLanguage($description)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Şikayet metninde uygun olmayan ifadeler bulunmaktadır. Lütfen metni düzenleyiniz.',
            ], 422);
        }

        $line = Line::findOrFail($validated['line_id']);
        if ($title === '') {
            $title = mb_substr($validated['category'] . ' - ' . $line->code, 0, 255);
        }
        if (!empty($validated['stop_id'])) {
            $stopBelongsToLine = $line->stops()
                ->where('stops.id', $validated['stop_id'])
                ->exists();

            if (!$stopBelongsToLine) {
                throw ValidationException::withMessages([
                    'stop_id' => ['Seçilen durak, seçilen hatta ait değildir.'],
                ]);
            }
        }

        $mediaPath = null;
        $mediaType = null;
        if ($request->hasFile('media')) {
            $file = $request->file('media');
            $mediaType = str_starts_with((string) $file->getMimeType(), 'video/')
                ? 'video'
                : 'photo';

            $mediaPath = $file->store('complaints', 'public');
            if (!$mediaPath) {
                throw ValidationException::withMessages([
                    'media' => ['Medya dosyası yüklenemedi. Lütfen tekrar deneyin.'],
                ]);
            }
        }

        try {
            $complaint = new Complaint();
            $complaint->fill([
                'user_id' => $userId,
                'title' => $title,
                'category' => $validated['category'],
                'description' => $description,
                'line_id' => $validated['line_id'],
                'stop_id' => $validated['stop_id'] ?? null,
                'vehicle_plate' => $plate,
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'status' => 'Beklemede',
            ]);
            // Model fillable alanlarına güvenmeden misafir bilgilerini açıkça ata.
            $complaint->user_id = $userId;
            $complaint->guest_email = $guestEmail;
            $complaint->guest_email_verified_at = $guestEmail !== null ? now() : null;
            $complaint->guest_phone = $guestPhone;
            $complaint->guest_phone_verified_at = $guestPhone !== null ? now() : null;
            // Hesapsız (doğrulamasız) misafirin görünen adı.
            $complaint->guest_name = $guestName;
            $complaint->media_path = $mediaPath;
            $complaint->media_type = $mediaType;
            $complaint->save();

            // Hattın sorumlu personeline "yeni şikayet" bildirimi (sorumlu yoksa kimseye gitmez).
            if ($line->responsible_user_id !== null) {
                app(\App\Services\FirebasePushService::class)->sendToStaff(
                    'Hattınıza yeni şikayet',
                    '“' . $title . '” — ' . $line->code,
                    (int) $complaint->id,
                    [(int) $line->responsible_user_id]
                );
            }

            // Şikayet geçmişinin ilk kaydı.
            \App\Models\ComplaintEvent::create([
                'complaint_id' => $complaint->id,
                'actor_id' => $userId,
                'type' => 'created',
                'to_status' => 'Beklemede',
            ]);
        } catch (\Throwable $e) {
            if ($mediaPath) {
                Storage::disk('public')->delete($mediaPath);
            }
            throw $e;
        }

        $complaint->load(['line', 'stop']);

        return response()->json([
            'success' => true,
            'message' => 'Şikayet başarıyla oluşturuldu.',
            'data' => $complaint,
        ], 201);
    }

    public function show(Request $request, Complaint $complaint)
    {
        // Listede görünmeyen şikayeti yalnızca sahibi ve personel açabilir.
        abort_unless($complaint->isVisibleTo($request->user()), 404);

        $ownerName = $complaint->user_id === null
            ? $complaint->guestDisplayName()
            : (\App\Models\User::whereKey($complaint->user_id)->value('name') ?? 'Silinmiş Kullanıcı');
        $complaint->load(['line', 'stop']);
        $supportCount = $complaint->supporters()->count();
        $attributes = $complaint->toArray();

        return response()->json([
            'success' => true,
            'data' => array_merge($attributes, [
                'rating_score' => $complaint->publicRatingScore(),
                'user_display_name' => $ownerName,
                'support_count' => $supportCount,
                'supported_by_me' => $complaint->supporters()->whereKey($request->user()->id)->exists(),
            ]),
        ]);
    }

    // Şikayet geçmişi (zaman çizelgesi): oluşturulma ve durum değişiklikleri.
    // Üyelere açıktır; değişikliği yapan personelin adı yalnızca personele gösterilir.
    public function timeline(Request $request, Complaint $complaint)
    {
        abort_unless($complaint->isVisibleTo($request->user()), 404);
        $isStaff = $request->user()->isAdmin();

        $events = \App\Models\ComplaintEvent::with('actor:id,name')
            ->where('complaint_id', $complaint->id)
            ->orderBy('id')
            ->get();

        $data = $events->map(fn ($e) => [
            'type' => $e->type,
            'from_status' => $e->from_status,
            'to_status' => $e->to_status,
            'actor_name' => $isStaff && in_array($e->type, ['status_changed', 'moderator_reply'], true)
                ? $e->actor?->name
                : null,
            // Çözüm notu herkese açıktır; kullanıcının "çözülmedi" açıklaması yalnızca personele görünür.
            'note' => ($e->type === 'resolution_rejected' && !$isStaff) ? null : $e->note,
            'created_at' => $e->created_at,
        ])->values();

        // Geçmiş kaydı tutulmadan önce açılmış şikayetler için oluşturulma satırı eklenir.
        if (!$events->contains('type', 'created')) {
            $data->prepend([
                'type' => 'created',
                'from_status' => null,
                'to_status' => 'Beklemede',
                'actor_name' => null,
                'note' => null,
                'created_at' => $complaint->created_at,
            ]);
        }

        return response()->json(['success' => true, 'data' => $data->values()]);
    }

    public function updateStatus(Request $request, Complaint $complaint)
    {
        // Çözüldü için çözüm notu (ya da resmi yanıt), Reddedildi için gerekçe zorunludur.
        $validated = $request->validate([
            'status' => 'required|in:Beklemede,İnceleniyor,Çözüldü,Reddedildi',
            'resolution_note' => 'nullable|string|min:5|max:500',
            'moderator_reply' => 'nullable|string|min:5|max:1000',
        ], [
            'resolution_note.min' => 'Çözüm notu en az 5 karakter olmalı.',
            'moderator_reply.min' => 'Resmi yanıt en az 5 karakter olmalı.',
        ]);
        $resolved = $validated['status'] === 'Çözüldü';
        $rejected = $validated['status'] === 'Reddedildi';
        $reply = filled($validated['moderator_reply'] ?? null) ? trim($validated['moderator_reply']) : null;

        // Ayrı çözüm notu yazılmadıysa resmi yanıt çözüm notu olarak kullanılır.
        $note = null;
        if ($resolved) {
            $note = filled($validated['resolution_note'] ?? null)
                ? trim($validated['resolution_note'])
                : ($reply !== null ? mb_substr($reply, 0, 500) : null);
            if ($note === null) {
                throw ValidationException::withMessages([
                    'resolution_note' => ['Çözüldü olarak işaretlemek için bir çözüm notu yazın.'],
                ]);
            }
        }
        if ($rejected && $reply === null) {
            throw ValidationException::withMessages([
                'moderator_reply' => ['Reddetmek için şikayet edene gösterilecek bir gerekçe yazın.'],
            ]);
        }

        $notification = DB::transaction(function () use ($complaint, $validated, $request, $resolved, $rejected, $note, $reply) {
            // Aynı anda gelen güncellemelerde ve tekrar kaydetmede mükerrer bildirim üretme.
            $current = Complaint::whereKey($complaint->id)->lockForUpdate()->firstOrFail();
            if ($current->status === $validated['status']) {
                // Durum aynıysa gönderilen yeni yanıt yine de kaydedilir (sessizce kaybolmaz).
                return $reply !== null ? $this->storeReply($current, $reply, $request->user()) : null;
            }
            $oldStatus = $current->status;

            $this->assignModerator($current, $request->user());

            // Reddedilme gerekçesi, şikayet yeniden açılınca geçersiz kalır.
            $newReply = $reply ?? ($oldStatus === 'Reddedildi' ? null : $current->moderator_reply);

            // Çözüldü: kullanıcı onayı beklenir. Başka duruma geçiş çözüm bilgisini temizler.
            $current->forceFill([
                'status' => $validated['status'],
                'resolution_note' => $note,
                'resolution_state' => $resolved ? 'pending' : null,
                'resolved_at' => $resolved ? now() : null,
                'resolved_by' => $resolved ? $request->user()?->id : null,
                'moderator_reply' => $newReply,
            ])->save();

            // Şikayet geçmişine durum değişikliğini ve değiştiren personeli yaz.
            \App\Models\ComplaintEvent::create([
                'complaint_id' => $current->id,
                'actor_id' => $request->user()?->id,
                'type' => 'status_changed',
                'from_status' => $oldStatus,
                'to_status' => $validated['status'],
                'note' => $rejected ? $reply : $note,
            ]);
            // Çözüm ve ret dışındaki geçişlerde yazılan yanıt geçmişte ayrı satırdır.
            if ($reply !== null && !$resolved && !$rejected) {
                $this->recordReplyEvent($current, $reply, $request->user()?->id);
            }
            if ($current->user_id === null) {
                return null;
            }

            if ($resolved) {
                $title = 'Şikayetiniz için çözüm bildirildi';
                $message = '“' . $current->title . '” şikayetiniz çözüldü olarak bildirildi: ' . $note . ' Sorun çözüldü mü? Lütfen onaylayın.';
            } elseif ($rejected) {
                $title = 'Şikayetiniz reddedildi';
                $message = '“' . $current->title . '” şikayetiniz reddedildi. Gerekçe: ' . $reply;
            } else {
                $title = 'Şikayetinizin durumu güncellendi';
                $message = '“' . $current->title . '” başlıklı şikayetiniz: ' . $current->status . '.'
                    . ($reply !== null ? ' Yanıt: ' . $reply : '');
            }

            return ComplaintNotification::create([
                'user_id' => $current->user_id,
                'complaint_id' => $current->id,
                'title' => $title,
                'message' => $message,
                'status' => $current->status,
            ]);
        });
        // Bildirim kaydı kalıcıdır. Push hatası durum güncellemesini geri almaz.
        if ($notification !== null) {
            app(FirebasePushService::class)->send($notification);
        }
        $complaint->refresh();
        $complaint->load(['line', 'stop']);

        return response()->json([
            'success' => true,
            'message' => 'Şikayet durumu güncellendi.',
            'data' => $complaint,
        ]);
    }

    // Durumu değiştirmeden resmi yanıt yazma / güncelleme (moderatör ve başyönetici).
    public function reply(Request $request, Complaint $complaint)
    {
        $validated = $request->validate([
            'moderator_reply' => 'required|string|min:5|max:1000',
        ], [
            'moderator_reply.required' => 'Bir yanıt yazın.',
            'moderator_reply.min' => 'Resmi yanıt en az 5 karakter olmalı.',
        ]);

        $notification = DB::transaction(function () use ($complaint, $validated, $request) {
            $current = Complaint::whereKey($complaint->id)->lockForUpdate()->firstOrFail();

            return $this->storeReply($current, trim($validated['moderator_reply']), $request->user());
        });

        if ($notification !== null) {
            app(FirebasePushService::class)->send($notification);
        }
        $complaint->refresh();

        return response()->json([
            'success' => true,
            'message' => 'Yanıt kaydedildi.',
            'data' => $complaint,
        ]);
    }

    // İlgilenen moderatör ilk işlemde atanır; atanmış kişi artık yetkili değilse devralınır.
    private function assignModerator(Complaint $complaint, ?\App\Models\User $actor): void
    {
        if ($actor === null || ($complaint->moderator_id !== null && $complaint->moderator?->isAdmin())) {
            return;
        }
        $complaint->moderator_id = $actor->id;
        $complaint->unsetRelation('moderator');
    }

    private function recordReplyEvent(Complaint $complaint, string $reply, ?int $actorId): void
    {
        \App\Models\ComplaintEvent::create([
            'complaint_id' => $complaint->id,
            'actor_id' => $actorId,
            'type' => 'moderator_reply',
            'from_status' => $complaint->status,
            'to_status' => $complaint->status,
            'note' => $reply,
        ]);
    }

    // Transaction içinde çağrılır. Aynı metin tekrar kaydedilirse hiçbir şey yapılmaz.
    private function storeReply(Complaint $complaint, string $reply, ?\App\Models\User $actor): ?ComplaintNotification
    {
        if ($complaint->moderator_reply === $reply) {
            return null;
        }

        $this->assignModerator($complaint, $actor);
        $complaint->moderator_reply = $reply;
        $complaint->save();
        $this->recordReplyEvent($complaint, $reply, $actor?->id);

        if ($complaint->user_id === null) {
            return null;
        }

        return ComplaintNotification::create([
            'user_id' => $complaint->user_id,
            'complaint_id' => $complaint->id,
            'title' => 'Şikayetinize resmi yanıt verildi',
            'message' => '“' . $complaint->title . '”: ' . \Illuminate\Support\Str::limit($reply, 200),
            'status' => $complaint->status,
        ]);
    }

    // Çözüm onayı: şikayet eden "sorun çözüldü mü?" sorusuna yanıt verir.
    //  - evet: şikayet kesin kapanır (herkese açık listelerden çıkar).
    //  - hayır: şikayet "İnceleniyor"a döner, hattın sorumlu personeline bildirim gider.
    protected function applyResolutionAnswer(Request $request, Complaint $complaint, ?int $actorId)
    {
        $validated = $request->validate([
            'answer' => 'required|in:yes,no',
            'comment' => 'nullable|string|max:500',
        ]);

        $result = DB::transaction(function () use ($complaint, $validated, $actorId) {
            $current = Complaint::whereKey($complaint->id)->lockForUpdate()->firstOrFail();
            if ($current->status !== 'Çözüldü' || $current->resolution_state !== 'pending') {
                return null;
            }

            if ($validated['answer'] === 'yes') {
                $current->forceFill(['resolution_state' => 'confirmed'])->save();
                \App\Models\ComplaintEvent::create([
                    'complaint_id' => $current->id,
                    'actor_id' => $actorId,
                    'type' => 'resolution_confirmed',
                    'from_status' => 'Çözüldü',
                    'to_status' => 'Çözüldü',
                ]);
                return 'yes';
            }

            $current->forceFill([
                'status' => 'İnceleniyor',
                'resolution_state' => null,
                'resolution_note' => null,
                'resolved_at' => null,
                'resolved_by' => null,
            ])->save();
            \App\Models\ComplaintEvent::create([
                'complaint_id' => $current->id,
                'actor_id' => $actorId,
                'type' => 'resolution_rejected',
                'from_status' => 'Çözüldü',
                'to_status' => 'İnceleniyor',
                'note' => isset($validated['comment']) ? trim($validated['comment']) : null,
            ]);
            return 'no';
        });

        if ($result === null) {
            return response()->json([
                'success' => false,
                'message' => 'Bu şikayet için onay bekleyen bir çözüm yok.',
            ], 422);
        }

        // Çözüm kesinleşti: şikayeti destekleyenlere de haber verilir.
        if ($result === 'yes') {
            \App\Support\SupporterNotifier::resolved($complaint->fresh());
        }

        // Çözüm kabul edilmediyse sorumlu personel haberdar edilir (yoksa tüm personel).
        if ($result === 'no') {
            $responsible = Line::find($complaint->line_id)?->responsible_user_id;
            app(FirebasePushService::class)->sendToStaff(
                'Çözüm kabul edilmedi',
                '“' . $complaint->title . '” şikayetinde kullanıcı sorunun devam ettiğini bildirdi.',
                (int) $complaint->id,
                $responsible !== null ? [(int) $responsible] : null
            );
        }

        $complaint->refresh();

        return response()->json([
            'success' => true,
            'message' => $result === 'yes' ? 'Teşekkürler, şikayet kapatıldı.' : 'Şikayetiniz yeniden incelemeye alındı.',
            'data' => $complaint,
        ]);
    }

    // Hesaplı kullanıcı: yalnızca kendi şikayetinin çözümünü onaylayabilir.
    public function respondToResolution(Request $request, Complaint $complaint)
    {
        if ((int) $complaint->user_id !== (int) $request->user()->id) {
            return response()->json([
                'success' => false,
                'message' => 'Bu işlem için yetkiniz yok.',
            ], 403);
        }

        return $this->applyResolutionAnswer($request, $complaint, (int) $request->user()->id);
    }

    private function normalizeText(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        $text = str_replace(
            ['ç', 'ğ', 'ı', 'ö', 'ş', 'ü'],
            ['c', 'g', 'i', 'o', 's', 'u'],
            $text
        );
        $text = preg_replace('/[^a-z0-9\s]/u', ' ', $text);
        $text = preg_replace('/\s+/u', ' ', $text);
        return trim($text);
    }

    private function containsForbiddenLanguage(string $text): bool
    {
        $normalizedText = $this->normalizeText($text);
        $searchableText = ' ' . $normalizedText . ' ';

        foreach (config('profanity.words', []) as $forbiddenWord) {
            $normalizedForbidden = $this->normalizeText($forbiddenWord);
            if ($normalizedForbidden === '') {
                continue;
            }
            if (str_contains($searchableText, ' ' . $normalizedForbidden . ' ')) {
                return true;
            }
        }
        return false;
    }

    private function formatTitle(string $title): string
    {
        $title = trim($title);
        if ($title === '') {
            return $title;
        }

        return preg_replace_callback(
            '/\p{L}/u',
            function ($matches) {
                $firstLetter = $matches[0];
                $turkishUppercase = [
                    'i' => 'İ',
                    'ı' => 'I',
                    'ş' => 'Ş',
                    'ğ' => 'Ğ',
                    'ü' => 'Ü',
                    'ö' => 'Ö',
                    'ç' => 'Ç',
                ];
                return $turkishUppercase[$firstLetter]
                    ?? mb_strtoupper($firstLetter, 'UTF-8');
            },
            $title,
            1
        );
    }
}
