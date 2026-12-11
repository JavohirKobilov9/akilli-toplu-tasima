<?php

namespace Tests\Feature;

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
}
