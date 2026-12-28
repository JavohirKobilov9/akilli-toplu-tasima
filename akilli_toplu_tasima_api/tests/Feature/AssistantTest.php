<?php

namespace Tests\Feature;

use App\Models\AssistantAnswer;
use App\Models\AssistantLog;
use App\Models\Complaint;
use App\Models\Line;
use App\Models\Stop;
use App\Models\User;
use App\Support\Assistant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\UsesIsolatedSchema;
use Tests\TestCase;

// Kural tabanlı Akıllı Taşıt Asistanı: niyet bulma, hat/durak tanıma ve sefer saatleri.
class AssistantTest extends TestCase
{
    use UsesIsolatedSchema;

    private Line $line;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createIsolatedSchema();
        $this->line = Line::create(['code' => 'BRT05', 'name' => 'Orduyeri - Cezaevi', 'transport_type' => 'Otobüs', 'is_active' => true]);
        foreach ([['Hafta İçi', 'Gidiş', '08:10'], ['Hafta İçi', 'Gidiş', '09:30'], ['Hafta İçi', 'Dönüş', '08:50'],
            ['Cumartesi', 'Gidiş', '10:00'], ['Pazar', 'Gidiş', '11:00'], ['Kurban Bayramı', 'Gidiş', '07:00']] as [$period, $direction, $time]) {
            DB::table('line_schedules')->insert(['line_id' => $this->line->id, 'service_period' => $period, 'direction' => $direction,
                'departure_time' => $time.':00', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        try {
            $this->dropIsolatedSchema();
        } finally {
            parent::tearDown();
        }
    }

    private function ask(string $message, ?array $context = null): array
    {
        return $this->postJson('/api/assistant', ['message' => $message] + ($context ? ['context' => $context] : []))
            ->assertOk()->assertJsonPath('success', true)->json('data');
    }

    public function test_general_questions_get_clear_answers(): void
    {
        $how = $this->ask('Şikayet nasıl yapılır?');
        $this->assertStringContainsString('Şikayet oluştur', $how['answer']);
        $this->assertSame('/sikayetler?yeni=1', $how['link']['href']);
        $this->assertSame('create', $how['link']['action']);

        $this->assertStringContainsString('7 gün', $this->ask('Şikayetim ne zaman cevaplanır?')['answer']);
        $this->assertStringContainsString('0378 227 10 25', $this->ask('Belediyeye nasıl ulaşırım')['answer']);
        $this->assertStringContainsString('112', $this->ask('ACİL yaralı var')['answer']);
        $this->assertStringContainsString('Şifremi unuttum', $this->ask('şifremi unuttum')['answer']);
        $this->assertStringContainsString('yıldız', $this->ask('puan nasıl veriliyor')['answer']);
        $this->assertStringContainsString('Ben de yaşıyorum', $this->ask('ben de yaşıyorum ne işe yarar')['answer']);
    }

    public function test_greeting_and_unknown_text_offer_suggestions(): void
    {
        $hello = $this->ask('merhaba');
        $this->assertStringContainsString('Akıllı Taşıt Asistanı', $hello['answer']);
        $this->assertContains('BRT05 ne zaman kalkıyor?', $hello['suggestions']);

        $unknown = $this->ask('zxqv');
        $this->assertStringContainsString('anlayamadım', $unknown['answer']);
        $this->assertNotEmpty($unknown['suggestions']);
        $this->assertNotEmpty($this->ask('')['suggestions']);
    }

    public function test_next_departures_follow_the_day_and_time(): void
    {
        // 2026-12-14 Pazartesi 08:30 (İstanbul) → hafta içi çizelgesi.
        Carbon::setTestNow(Carbon::parse('2026-12-14 08:30', 'Europe/Istanbul'));
        $answer = $this->ask('BRT05 ne zaman kalkıyor?')['answer'];
        $this->assertStringContainsString('Gidiş: 09:30', $answer);
        $this->assertStringContainsString('Dönüş: 08:50', $answer);
        $this->assertStringNotContainsString('08:10', $answer);
        $this->assertStringNotContainsString('10:00', $answer); // cumartesi çizelgesi karışmaz
        $this->assertStringNotContainsString('07:00', $answer); // bayram çizelgesi karışmaz

        // Cumartesi → yalnızca cumartesi çizelgesi.
        Carbon::setTestNow(Carbon::parse('2026-12-12 09:00', 'Europe/Istanbul'));
        $this->assertStringContainsString('Gidiş: 10:00', $this->ask('brt 5 sefer saatleri')['answer']);

        // Gün biterse yarının ilk seferi söylenir.
        Carbon::setTestNow(Carbon::parse('2026-12-14 23:00', 'Europe/Istanbul'));
        $late = $this->ask('BRT05 ne zaman kalkıyor')['answer'];
        $this->assertStringContainsString('kalan sefer görünmüyor', $late);
        $this->assertStringContainsString('Gidiş: 08:10', $late);
    }

    public function test_line_and_stop_questions_use_our_data_and_do_not_invent(): void
    {
        $info = $this->ask('BRT05 hangi duraklardan geçiyor')['answer'];
        $this->assertStringContainsString('Orduyeri - Cezaevi', $info);
        $this->assertStringContainsString('henüz yer almıyor', $info);

        $stop = Stop::create(['code' => 'D1', 'name' => 'Kemerköprü Kavşağı', 'latitude' => 41.63, 'longitude' => 32.34, 'is_active' => true]);
        $this->assertStringContainsString('hat bilgisi henüz girilmemiş', $this->ask('Kemerköprüden hangi otobüs geçer')['answer']);
        $this->line->stops()->attach($stop->id, ['stop_order' => 1]);
        $this->assertStringContainsString('BRT05', $this->ask('Kemerköprü durağından hangi hatlar geçiyor')['answer']);
        $this->assertStringContainsString('Kemerköprü Kavşağı', $this->ask('BRT05 durakları')['answer']);

        $this->assertStringContainsString('BRT05', $this->ask('hangi hatlar var')['answer']);
        $this->assertStringContainsString('Hangi hattın', $this->ask('otobüs kaçta')['answer']);
    }

    public function test_input_is_validated_and_helpers_normalize_turkish(): void
    {
        $this->postJson('/api/assistant', ['message' => str_repeat('a', 301)])->assertStatus(422);
        $this->assertSame('sikayet icin', Assistant::norm('ŞİKAYET İÇİN!'));
        $this->assertTrue(Assistant::appliesOn('Hafta İçi ve Cumartesi', 6));
        $this->assertTrue(Assistant::appliesOn('Salı - Cuma', 5));
        $this->assertFalse(Assistant::appliesOn('Pazartesi - Çarşamba - Perşembe', 2));
        $this->assertFalse(Assistant::appliesOn('Ring Servisi', 1));
    }

    public function test_follow_up_questions_use_the_previous_line(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 08:30', 'Europe/Istanbul')); // Pazartesi
        $first = $this->ask('BRT05 ne zaman kalkıyor?');
        $this->assertSame(['line' => 'BRT05'], $first['context']);

        $saturday = $this->ask('peki cumartesi?', $first['context']);
        $this->assertStringContainsString('Cumartesi seferleri', $saturday['answer']);
        $this->assertStringContainsString('Gidiş: 10:00', $saturday['answer']);
        $this->assertSame(['line' => 'BRT05'], $saturday['context']);

        $back = $this->ask('peki dönüş?', $first['context'])['answer'];
        $this->assertStringContainsString('Dönüş: 08:50', $back);
        $this->assertStringNotContainsString('Gidiş', $back);

        $this->assertStringContainsString('ilk sefer:', $this->ask('yarın ilk sefer', $first['context'])['answer']);
        $this->assertStringContainsString('Gidiş: 09:30', $this->ask('BRT05 son sefer', null)['answer']);
        // Bağlam yoksa ve hat söylenmediyse hat sorulur.
        $this->assertStringContainsString('anlayamadım', $this->ask('peki yarın?')['answer']);
    }

    public function test_small_typos_are_understood(): void
    {
        $this->assertStringContainsString('Şikayet oluştur', $this->ask('şikayat nasıl yapılır')['answer']);
        $this->assertStringContainsString('0378 227 10 25', $this->ask('iletisim bilgilrei')['answer']);
        $this->assertStringContainsString('BRT05', $this->ask('hat 5 hangi duraklardan geciyor')['answer']);
        $this->assertStringContainsString('BRT05', $this->ask('brt-5 ne zaman kalkıyor')['answer']);
    }

    public function test_describing_a_problem_prepares_the_complaint_form(): void
    {
        $owner = User::factory()->create();
        $other = Complaint::create(['user_id' => $owner->id, 'title' => 'Kirli', 'category' => 'Araç Temizliği', 'description' => 'Kirli araç.',
            'status' => 'Beklemede', 'line_id' => $this->line->id]);

        $reply = $this->ask('BRT05 otobüsü çok kirliydi, koltuklar pis');
        $this->assertStringContainsString('Araç Temizliği', $reply['answer']);
        $this->assertStringContainsString('1 açık şikayet', $reply['answer']);
        $this->assertSame('create', $reply['link']['action']);
        $this->assertSame('Araç Temizliği', $reply['link']['draft']['category']);
        $this->assertSame('BRT05', $reply['link']['draft']['line_code']);
        $this->assertSame('/sikayetler?yeni=1', $reply['link']['href']);

        $this->assertStringContainsString('112', $this->ask('otobüste kaza oldu şoför çok hızlı gidiyordu')['answer']);
        // Soru ya da kısa ifade şikayet taslağı üretmez.
        $this->assertArrayNotHasKey('draft', $this->ask('BRT05 durakları')['link'] ?? []);
        $this->assertArrayNotHasKey('draft', $this->ask('Durak nerede')['link'] ?? []);
    }

    public function test_my_complaints_need_login_and_only_show_own_summary(): void
    {
        $guest = $this->ask('şikayetlerim ne durumda?');
        $this->assertStringContainsString('giriş yapmanız', $guest['answer']);
        $this->assertSame('login', $guest['link']['action']);

        $me = User::factory()->create();
        $stranger = User::factory()->create();
        $mk = function ($owner, $title, $status, $state = null) {
            $c = new Complaint();
            $c->forceFill(['user_id' => $owner->id, 'title' => $title, 'category' => 'Diğer', 'description' => 'Metin metin metin.',
                'status' => $status, 'resolution_state' => $state, 'line_id' => $this->line->id])->save();

            return $c;
        };
        $mk($me, 'Sabah seferi geç geldi', 'Beklemede');
        $mk($me, 'Koltuklar kirliydi', 'Çözüldü', 'pending');
        $mk($stranger, 'Başkasının gizli şikayeti', 'Beklemede');

        Sanctum::actingAs($me);
        $mine = $this->ask('kaç şikayetim çözüldü')['answer'];
        $this->assertStringContainsString('Toplam 2 şikayetiniz', $mine);
        $this->assertStringContainsString('1 şikayetinizde çözüm onayınızı', $mine);
        $this->assertStringContainsString('Sabah seferi geç geldi', $mine);
        $this->assertStringNotContainsString('Başkasının', $mine);

        $staff = User::factory()->create();
        $staff->forceFill(['role' => 'admin'])->save();
        Sanctum::actingAs($staff);
        $this->assertStringContainsString('vatandaş hesapları', $this->ask('şikayetlerim')['answer']);
    }

    private function superAdmin(): User
    {
        $u = User::factory()->create();
        $u->forceFill(['role' => 'super_admin'])->save();

        return $u;
    }

    public function test_questions_are_logged_without_user_and_feedback_is_saved(): void
    {
        $miss = $this->ask('kuyruk numarası nasıl alınır');
        $this->assertArrayNotHasKey('_miss', $miss);
        $hit = $this->ask('iletişim bilgileri');
        $this->ask('merhaba'); // otomatik karşılama kaydedilmez

        $this->assertSame(2, AssistantLog::count());
        $this->assertFalse(AssistantLog::find($miss['log_id'])->answered);
        $this->assertTrue(AssistantLog::find($hit['log_id'])->answered);
        $this->assertSame(['id', 'question', 'question_norm', 'answered', 'helpful', 'handled_at', 'created_at'], array_keys(AssistantLog::first()->getAttributes()));

        $this->postJson('/api/assistant/feedback', ['log_id' => $hit['log_id'], 'helpful' => false])->assertOk();
        $this->assertFalse(AssistantLog::find($hit['log_id'])->helpful);
        $this->postJson('/api/assistant/feedback', ['log_id' => $hit['log_id']])->assertStatus(422);
    }

    public function test_custom_answers_from_the_panel_are_used_and_inactive_ones_are_not(): void
    {
        AssistantAnswer::create(['title' => 'Kayıp eşya', 'keywords' => 'kayıp eşya, unuttum, eşyamı', 'answer' => 'Kayıp eşya için Zabıta Müdürlüğü’ne başvurun.']);
        AssistantAnswer::create(['title' => 'Eski', 'keywords' => 'otopark', 'answer' => 'Pasif cevap.', 'is_active' => false]);

        $this->assertStringContainsString('Zabıta', $this->ask('Otobüste çantamı unuttum')['answer']);
        $this->assertStringContainsString('Zabıta', $this->ask('kayıp eşya nereye')['answer']);
        $this->assertStringNotContainsString('Pasif', $this->ask('otopark nerede')['answer']);
    }

    public function test_general_figures_are_answered_without_personal_data(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 12:00', 'Europe/Istanbul'));
        $u = User::factory()->create();
        $mk = function ($status, $created, $resolved = null) use ($u) {
            $c = new Complaint();
            $c->forceFill(['user_id' => $u->id, 'title' => 'Gizli başlık', 'category' => 'Sefer Gecikmesi', 'description' => 'Açıklama metni burada.',
                'status' => $status, 'line_id' => $this->line->id, 'created_at' => $created, 'resolved_at' => $resolved])->save();
        };
        $mk('Çözüldü', '2026-12-02 09:00', '2026-12-04 09:00');
        $mk('Çözüldü', '2026-12-03 09:00', '2026-12-07 09:00');
        $mk('Çözüldü', '2026-12-05 09:00', '2026-12-11 09:00');
        $mk('Beklemede', '2026-12-10 09:00');
        $mk('Çözüldü', '2026-11-10 09:00', '2026-11-12 09:00'); // geçen ay

        $text = $this->ask('bu ay kaç şikayet çözüldü?')['answer'];
        $this->assertStringContainsString('Aralık ayında 4 şikayet alındı, 3 şikayet çözüldü', $text);
        $this->assertStringContainsString('1 şikayet beklemede', $text);
        $this->assertStringContainsString('ortalama çözüm süresi 3,5 gündür', $text);
        $this->assertStringNotContainsString('Gizli başlık', $text);
        $this->assertStringContainsString('ortalama çözüm süresi', $this->ask('ortalama çözüm süresi nedir')['answer']);
        // "şikayetim" kişisel sorudur, genel rakam değildir.
        $this->assertStringContainsString('giriş yapmanız', $this->ask('kaç şikayetim var')['answer']);
    }

    public function test_only_super_admin_manages_the_assistant(): void
    {
        $citizen = User::factory()->create();
        $mod = User::factory()->create();
        $mod->forceFill(['role' => 'admin'])->save();
        $payload = ['title' => 'Kart ücreti', 'keywords' => 'kart ücreti, bilet', 'answer' => 'Tam bilet ücreti belediyeden öğrenilebilir.'];

        $this->getJson('/api/super-admin/assistant/summary')->assertUnauthorized();
        Sanctum::actingAs($citizen);
        $this->getJson('/api/super-admin/assistant/summary')->assertForbidden();
        Sanctum::actingAs($mod);
        $this->getJson('/api/super-admin/assistant/summary')->assertForbidden();
        $this->postJson('/api/super-admin/assistant/answers', $payload)->assertForbidden();

        Sanctum::actingAs($this->superAdmin());
        $id = $this->postJson('/api/super-admin/assistant/answers', $payload)->assertCreated()->json('data.id');
        $this->postJson('/api/super-admin/assistant/answers', ['keywords' => 'ab,c'] + $payload)->assertStatus(422);
        $this->putJson("/api/super-admin/assistant/answers/{$id}", ['is_active' => false] + $payload)->assertOk();
        $this->assertFalse(AssistantAnswer::find($id)->is_active);
        $this->getJson('/api/super-admin/assistant/answers')->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson("/api/super-admin/assistant/answers/{$id}")->assertOk();
        $this->assertSame(0, AssistantAnswer::count());
    }

    public function test_summary_groups_unanswered_questions_and_handle_hides_them(): void
    {
        foreach (['Kuyruk numarası nasıl alınır', 'kuyruk numarası nasıl alınır', 'Kuyruk numarası nasıl alınır'] as $q) {
            $this->ask($q);
        }
        $this->ask('rastgele bir şey yazıyorum burada');
        $liked = $this->ask('iletişim bilgileri');
        $this->postJson('/api/assistant/feedback', ['log_id' => $liked['log_id'], 'helpful' => true]);
        $bad = $this->ask('BRT05 durakları');
        $this->postJson('/api/assistant/feedback', ['log_id' => $bad['log_id'], 'helpful' => false]);

        Sanctum::actingAs($this->superAdmin());
        $sum = $this->getJson('/api/super-admin/assistant/summary')->assertOk()->json('data');
        $this->assertSame(6, $sum['total']);
        $this->assertSame(2, $sum['answered']);
        $this->assertSame(4, $sum['unanswered']);
        $this->assertSame(1, $sum['helpful_up']);
        $this->assertSame(1, $sum['helpful_down']);
        $this->assertSame(3, $sum['unanswered_questions'][0]['count']);
        $this->assertCount(2, $sum['unanswered_questions']);
        $this->assertSame('BRT05 durakları', $sum['disliked_questions'][0]['question']);

        $this->postJson('/api/super-admin/assistant/handle', ['norm' => $sum['unanswered_questions'][0]['norm']])->assertOk()->assertJsonPath('data.handled', 3);
        $after = $this->getJson('/api/super-admin/assistant/summary')->json('data');
        $this->assertCount(1, $after['unanswered_questions']);
    }

    public function test_asking_for_a_human_offers_handoff_and_consecutive_misses_are_flagged(): void
    {
        $reply = $this->ask('bir yetkili ile görüşmek istiyorum');
        $this->assertSame('handoff', $reply['link']['action']);
        $this->assertStringContainsString('müsait olduğunda', $reply['answer']);
        $this->assertFalse($this->ask('iletişim bilgileri')['fallback']);
        $this->assertTrue($this->ask('kuyruk numarası nasıl alınır')['fallback']);
    }

    public function test_handoff_creates_a_private_request_without_polluting_public_lists_or_stats(): void
    {
        $this->postJson('/api/assistant/handoff', ['question' => 'Kart bakiyem silindi'])->assertUnauthorized();

        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $payload = ['question' => 'Kart bakiyem silindi, ne yapmalıyım?', 'line_code' => 'BRT05', 'transcript' => [
            ['from' => 'user', 'text' => 'Kart bakiyem silindi, ne yapmalıyım?'], ['from' => 'bot', 'text' => 'Bunu tam anlayamadım.'],
        ]];
        $first = $this->postJson('/api/assistant/handoff', $payload)->assertCreated()->json('data');
        $this->assertFalse($first['existing']);

        $c = Complaint::findOrFail($first['complaint_id']);
        $this->assertTrue($c->is_support_request);
        $this->assertSame($user->id, (int) $c->user_id);
        $this->assertSame($this->line->id, (int) $c->line_id);
        $this->assertSame('Beklemede', $c->status);
        $this->assertStringContainsString('Asistan: Bunu tam anlayamadım.', $c->description);
        $this->assertStringStartsWith('Asistan talebi:', $c->title);

        // Aynı kullanıcı için ikinci talep açılmaz, soru mevcut talebe eklenir.
        $again = $this->postJson('/api/assistant/handoff', ['question' => 'Bir de kartı nereden yükleyeceğim'])->assertOk()->json('data');
        $this->assertTrue($again['existing']);
        $this->assertSame($c->id, $again['complaint_id']);
        $this->assertSame(1, Complaint::where('is_support_request', true)->count());
        $this->assertStringContainsString('Bir de kartı nereden', $c->fresh()->description);

        // Başka üyeye ve topluluk listesine görünmez; sahibi görebilir.
        $this->assertSame(0, Complaint::publiclyListed()->count());
        $this->assertTrue($c->isVisibleTo($user));
        $this->assertFalse($c->isVisibleTo(User::factory()->create()));
        // Genel rakamlara katılmaz.
        $this->assertStringContainsString('0 şikayet alındı', $this->ask('bu ay kaç şikayet çözüldü?')['answer']);
    }

    public function test_staff_cannot_use_handoff(): void
    {
        $mod = User::factory()->create();
        $mod->forceFill(['role' => 'admin'])->save();
        Sanctum::actingAs($mod);
        $this->postJson('/api/assistant/handoff', ['question' => 'Kart ücretini nereden öğrenebilirim'])->assertForbidden();
    }

    public function test_support_requests_have_their_own_staff_list_and_stay_out_of_the_complaint_list(): void
    {
        $user = User::factory()->create();
        $mk = function (bool $support, string $title) use ($user) {
            $c = new Complaint();
            $c->forceFill(['user_id' => $user->id, 'title' => $title, 'category' => 'Diğer', 'description' => 'Metin metin metin metin.',
                'status' => 'Beklemede', 'line_id' => $this->line->id, 'is_support_request' => $support])->save();
        };
        $mk(false, 'Gerçek şikayet başlığı');
        $mk(true, 'Asistan talebi: Kart bakiyem silindi');

        $mod = User::factory()->create();
        $mod->forceFill(['role' => 'admin'])->save();
        Sanctum::actingAs($mod);

        $complaints = $this->getJson('/api/admin/complaints')->assertOk()->json('data');
        $this->assertSame(['Gerçek şikayet başlığı'], array_column($complaints, 'title'));

        $support = $this->getJson('/api/admin/complaints?support=1')->assertOk()->json('data');
        $this->assertSame(['Asistan talebi: Kart bakiyem silindi'], array_column($support, 'title'));
        $this->assertTrue($support[0]['is_support_request']);
        $this->assertSame($user->name, $support[0]['user_name']);

        Sanctum::actingAs($user);
        $this->getJson('/api/admin/complaints?support=1')->assertForbidden();
    }
}
