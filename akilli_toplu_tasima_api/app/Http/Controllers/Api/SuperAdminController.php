<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class SuperAdminController extends Controller
{
    private function accountStatus(User $user): string
    {
        if ($user->disabled_at !== null) {
            return 'Pasif';
        }

        return $user->frozen_at === null ? 'Aktif' : 'Dondurulmuş';
    }

    // Yalnızca başyönetici: moderatörü pasife alır. Hesap ve geçmiş kayıtları korunur;
    // oturumları ve bildirim kayıtları kapanır, sorumlu olduğu hatlar boşalır.
    public function disable(Request $request, int $admin)
    {
        if ($request->user()?->role !== 'super_admin') {
            return response()->json([
                'success' => false,
                'message' => 'Bu işlem için başyönetici yetkisi gereklidir.',
            ], 403);
        }

        // Yalnızca moderatör hesabı hedeflenebilir (başyönetici ve normal kullanıcı etkilenmez).
        $target = User::query()->where('role', 'admin')->findOrFail($admin);

        \Illuminate\Support\Facades\DB::transaction(function () use ($target) {
            if ($target->disabled_at === null) {
                $target->disabled_at = now();
                $target->save();
            }
            \App\Models\Line::where('responsible_user_id', $target->id)->update(['responsible_user_id' => null]);
            \Illuminate\Support\Facades\DB::table('push_devices')->where('user_id', $target->id)->delete();
            $target->tokens()->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Moderatör hesabı pasife alındı.',
            'data' => ['id' => $target->id, 'status' => $this->accountStatus($target)],
        ]);
    }

    // Yalnızca başyönetici: pasif moderatörü yeniden etkinleştirir (hatlar yeniden atanmalıdır).
    public function enable(Request $request, int $admin)
    {
        if ($request->user()?->role !== 'super_admin') {
            return response()->json([
                'success' => false,
                'message' => 'Bu işlem için başyönetici yetkisi gereklidir.',
            ], 403);
        }

        $target = User::query()->where('role', 'admin')->findOrFail($admin);
        $target->disabled_at = null;
        $target->save();

        return response()->json([
            'success' => true,
            'message' => 'Moderatör hesabı etkinleştirildi.',
            'data' => ['id' => $target->id, 'status' => $this->accountStatus($target)],
        ]);
    }

    // Moderatör hesaplarını yalnızca başyönetici listeler.
    public function admins(Request $request)
    {
        if ($request->user()?->role !== 'super_admin') {
            return response()->json([
                'success' => false,
                'message' => 'Bu işlem için başyönetici yetkisi gereklidir.',
            ], 403);
        }

        $admins = User::query()
            ->where('role', 'admin')
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'email',
                'role',
                'frozen_at',
                'disabled_at',
            ])
            ->map(function (User $admin) {
                return [
                    'id' => $admin->id,
                    'name' => $admin->name,
                    'email' => $admin->email,
                    'role' => $admin->role,
                    'status' => $this->accountStatus($admin),
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $admins,
        ]);
    }

    // Yeni moderatör hesabını yalnızca başyönetici açar.
    // Oluşan hesap her zaman 'admin' (moderatör) rolündedir; üst yetki (super_admin)
    // bu uçla verilemez, rol istemciden alınmaz.
    public function store(Request $request)
    {
        if ($request->user()?->role !== 'super_admin') {
            return response()->json([
                'success' => false,
                'message' => 'Bu işlem için başyönetici yetkisi gereklidir.',
            ], 403);
        }

        // E-posta karşılaştırmalarının tutarlı olması için standartlaştır.
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge([
                'email' => mb_strtolower(trim($email), 'UTF-8'),
            ]);
        }

        $validated = $request->validate([
            'name' => 'required|string|min:2|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|max:72|confirmed',
        ], [
            'email.unique' => 'Bu e-posta adresi zaten kullanılıyor.',
            'password.confirmed' => 'Şifre tekrarı eşleşmiyor.',
        ]);

        // Rol, istemciden alınmaz. Sunucu tarafından atanır.
        $admin = User::create([
            'name' => trim($validated['name']),
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);

        $admin->role = 'admin';
        $admin->save();

        return response()->json([
            'success' => true,
            'message' => 'Personel hesabı oluşturuldu.',
            'data' => [
                'id' => $admin->id,
                'name' => $admin->name,
                'email' => $admin->email,
                'role' => $admin->role,
                'status' => 'Aktif',
            ],
        ], 201);
    }

    // Süper yönetici bir yardımcı yöneticinin adını/e-postasını düzenler.
    public function update(Request $request, int $admin)
    {
        if ($request->user()?->role !== 'super_admin') {
            return response()->json([
                'success' => false,
                'message' => 'Bu işlem için süper yönetici yetkisi gereklidir.',
            ], 403);
        }

        // Yalnızca admin rolündeki hesaplar düzenlenebilir.
        // Süper yönetici veya normal kullanıcı hesabı hedeflenemez.
        $target = User::query()
            ->where('role', 'admin')
            ->findOrFail($admin);

        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge([
                'email' => mb_strtolower(trim($email), 'UTF-8'),
            ]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($target->id),
            ],
        ], [
            'email.unique' => 'Bu e-posta adresi başka bir hesapta kullanılıyor.',
        ]);

        $newEmail = $validated['email'];
        if ($target->email !== $newEmail) {
            $target->email_verified_at = null;
        }

        $target->name = trim($validated['name']);
        $target->email = $newEmail;
        $target->save();

        return response()->json([
            'success' => true,
            'message' => 'Yardımcı yönetici bilgileri güncellendi.',
            'data' => [
                'id' => $target->id,
                'name' => $target->name,
                'email' => $target->email,
                'role' => $target->role,
                'status' => $this->accountStatus($target),
            ],
        ]);
    }

    // Yalnızca Yönetici: bir hattın sorumlu personelini belirler ya da kaldırır (user_id = null).
    public function setLineResponsible(Request $request, int $line)
    {
        if ($request->user()?->role !== 'super_admin') {
            return response()->json([
                'success' => false,
                'message' => 'Bu işlem için yönetici yetkisi gereklidir.',
            ], 403);
        }

        $validated = $request->validate([
            'user_id' => ['nullable', 'integer'],
        ]);

        $model = \App\Models\Line::findOrFail($line);

        if ($validated['user_id'] !== null) {
            // Sorumlu yalnızca belediye personeli (admin rolü) olabilir.
            $staff = User::query()->where('role', 'admin')->whereNull('frozen_at')->whereNull('disabled_at')->find($validated['user_id']);
            if ($staff === null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Seçilen kişi aktif bir belediye personeli değil.',
                ], 422);
            }
        }

        $model->responsible_user_id = $validated['user_id'];
        $model->save();

        return response()->json([
            'success' => true,
            'data' => $model->fresh('responsible')->makeVisible('responsible_user_id'),
        ]);
    }

    // Yalnızca Yönetici: aktif hatları aktif personele art arda, eşit bloklar halinde dağıtır.
    // Örnek: 26 hat, 5 personel → 6, 5, 5, 5, 5 (hat koduna göre sıralı).
    public function distributeLinesEvenly(Request $request)
    {
        if ($request->user()?->role !== 'super_admin') {
            return response()->json([
                'success' => false,
                'message' => 'Bu işlem için yönetici yetkisi gereklidir.',
            ], 403);
        }

        $staff = User::query()->where('role', 'admin')->whereNull('frozen_at')->whereNull('disabled_at')->orderBy('name')->orderBy('id')->get(['id', 'name']);
        if ($staff->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Dağıtmak için en az bir aktif belediye personeli gerekir.',
            ], 422);
        }

        $lines = \App\Models\Line::where('is_active', true)->orderBy('code')->get();
        $base = intdiv($lines->count(), $staff->count());
        $extra = $lines->count() % $staff->count();

        $offset = 0;
        $summary = [];
        foreach ($staff->values() as $i => $member) {
            $take = $base + ($i < $extra ? 1 : 0);
            $chunk = $lines->slice($offset, $take);
            \App\Models\Line::whereIn('id', $chunk->pluck('id'))->update(['responsible_user_id' => $member->id]);
            $summary[] = [
                'user_id' => $member->id,
                'name' => $member->name,
                'lines' => $chunk->pluck('code')->values(),
            ];
            $offset += $take;
        }

        return response()->json(['success' => true, 'data' => $summary]);
    }

    // Hesabı silmeden, yardımcı yöneticinin yönetim yetkisini kaldırır.
    public function revoke(Request $request, int $admin)
    {
        if ($request->user()?->role !== 'super_admin') {
            return response()->json([
                'success' => false,
                'message' => 'Bu işlem için süper yönetici yetkisi gereklidir.',
            ], 403);
        }

        // Süper adminin kendisi veya normal kullanıcılar etkilenmez.
        $target = User::query()
            ->where('role', 'admin')
            ->findOrFail($admin);

        $target->role = 'user';
        $target->save();

        // Yetkisi kalkan personelin sorumlu olduğu hatlar sahipsiz kalır.
        \App\Models\Line::where('responsible_user_id', $target->id)->update(['responsible_user_id' => null]);

        // Eski yönetici oturumları artık API'ye erişemesin.
        $target->tokens()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Yönetici yetkisi kaldırıldı. Hesap normal kullanıcı olarak korundu.',
            'data' => [
                'id' => $target->id,
                'role' => $target->role,
            ],
        ]);
    }

    // Super admin, aktif normal kullanıcı hesaplarından birini yönetici yapabilir.
    // Yetkisi daha önce kaldırılan hesaplar da bu listede yer alır.
    public function users(Request $request)
    {
        if ($request->user()?->role !== 'super_admin') {
            return response()->json([
                'success' => false,
                'message' => 'Bu işlem için süper yönetici yetkisi gereklidir.',
            ], 403);
        }

        $users = User::query()
            ->where('role', 'user')
            ->whereNull('frozen_at')
            ->whereNull('disabled_at')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role'])
            ->map(function (User $user) {
                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $users,
        ]);
    }

    // Super admin normal kullanıcıyı tekrar/ilk kez yardımcı yönetici yapar.
    // Hesap ID, şifre ve şikayet kayıtları korunur.
    public function promote(Request $request, int $user)
    {
        if ($request->user()?->role !== 'super_admin') {
            return response()->json([
                'success' => false,
                'message' => 'Bu işlem için süper yönetici yetkisi gereklidir.',
            ], 403);
        }

        // Süper yöneticiler ve mevcut yöneticiler hedeflenemez.
        // Dondurulmuş hesapların yeniden etkinleşmeden terfi etmesi engellenir.
        $target = User::query()
            ->where('role', 'user')
            ->whereNull('frozen_at')
            ->whereNull('disabled_at')
            ->findOrFail($user);

        $target->role = 'admin';
        $target->save();

        // Kullanıcı eski rolüyle açık oturum taşımasın; tekrar giriş yapsın.
        $target->tokens()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Kullanıcı yardımcı yönetici yapıldı.',
            'data' => [
                'id' => $target->id,
                'name' => $target->name,
                'email' => $target->email,
                'role' => $target->role,
            ],
        ]);
    }
}
