import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:akilli_toplu_tasima/models/asistan.dart';
import 'package:akilli_toplu_tasima/models/asistan_yonetim.dart';
import 'package:akilli_toplu_tasima/screens/asistan.dart';
import 'package:akilli_toplu_tasima/screens/asistan_yonetimi.dart';
import 'package:akilli_toplu_tasima/services/api_service.dart';

class SahteApi extends ApiService {
  final sorulanlar = <String>[];
  final geriBildirimler = <(int, bool)>[];
  final kapatilanlar = <String>[];
  final kaydedilenler = <HazirAsistanCevabi>[];
  final silinenler = <int>[];
  bool kapatildiktanSonraBos = false;
  final talepler = <String>[];
  bool talepHatasi = false;

  @override
  Future<AsistanCevabi> asistanSor(String mesaj, {Map<String, dynamic>? baglam}) async {
    sorulanlar.add(mesaj);
    if (mesaj == 'merhaba') {
      return const AsistanCevabi(
        cevap: 'Merhaba! Ben Akıllı Taşıt Asistanı.',
        oneriler: ['Hangi hatlar var?'],
      );
    }
    return const AsistanCevabi(
      cevap: 'BRT01, BRT02 ve diğer hatlar var.',
      oneriler: [],
      kayitNo: 5,
    );
  }

  @override
  Future<(int, bool)> asistanYetkiliyeIlet({
    required String soru,
    required List<Map<String, String>> sohbet,
    String? hatKodu,
  }) async {
    if (talepHatasi) throw Exception('Talep iletilemedi.');
    talepler.add(soru);
    return (77, talepler.length > 1);
  }

  @override
  Future<void> asistanGeriBildirim(int kayitNo, bool isYaradi) async {
    geriBildirimler.add((kayitNo, isYaradi));
  }

  @override
  Future<AsistanOzeti> asistanOzeti() async => AsistanOzeti.fromJson({
    'days': 30,
    'total': 10,
    'answered': 7,
    'unanswered': 3,
    'helpful_up': 2,
    'helpful_down': 1,
    'unanswered_questions': kapatildiktanSonraBos
        ? []
        : [
            {'question': 'Kuyruk numarası nasıl alınır', 'norm': 'kuyruk numarasi nasil alinir', 'count': 3},
          ],
    'disliked_questions': [],
    'popular_questions': [],
  });

  @override
  Future<List<HazirAsistanCevabi>> asistanHazirCevaplar() async => [
    const HazirAsistanCevabi(
      id: 1,
      baslik: 'Kayıp eşya',
      anahtarlar: 'kayıp eşya, unuttum',
      cevap: 'Zabıta Müdürlüğü’ne başvurun.',
    ),
  ];

  @override
  Future<void> asistanSoruKapat(String norm) async {
    kapatilanlar.add(norm);
    kapatildiktanSonraBos = true;
  }

  @override
  Future<void> asistanCevapKaydet(HazirAsistanCevabi cevap) async {
    kaydedilenler.add(cevap);
  }

  @override
  Future<void> asistanCevapSil(int id) async {
    silinenler.add(id);
  }
}

void main() {
  testWidgets('Asistan: 👎 verilince yetkiliye ulaşma teklif edilir ve talep iletilir', (tester) async {
    final api = SahteApi();
    await tester.pumpWidget(MaterialApp(home: AsistanSayfasi(api: api)));
    await tester.pumpAndSettle();

    await tester.tap(find.text('Hangi hatlar var?'));
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Hayır, işe yaramadı'));
    await tester.pumpAndSettle();
    expect(api.geriBildirimler, [(5, false)]);
    expect(find.textContaining('müsait olduğunda size dönüş yapar'), findsOneWidget);

    await tester.tap(find.text('Yetkili ile iletişime geç'));
    await tester.pumpAndSettle();
    expect(api.talepler, ['Hangi hatlar var?']);
    expect(find.textContaining('Talebiniz yetkiliye iletildi'), findsOneWidget);
    expect(find.text('Mesajlarım'), findsOneWidget);
    // Buton kullanıldıktan sonra tekrar çıkmaz.
    expect(find.text('Yetkili ile iletişime geç'), findsNothing);
  });

  testWidgets('Asistan: talep iletilemezse hata gösterilir ve buton geri gelir', (tester) async {
    final api = SahteApi()..talepHatasi = true;
    await tester.pumpWidget(MaterialApp(home: AsistanSayfasi(api: api)));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Hangi hatlar var?'));
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Hayır, işe yaramadı'));
    await tester.pumpAndSettle();

    await tester.tap(find.text('Yetkili ile iletişime geç'));
    await tester.pumpAndSettle();
    expect(find.text('Talep iletilemedi.'), findsOneWidget);
    expect(find.text('Yetkili ile iletişime geç'), findsOneWidget);
  });

  testWidgets('Asistan: karşılama, hazır soru, cevap ve 👍 geri bildirimi', (tester) async {
    final api = SahteApi();
    await tester.pumpWidget(MaterialApp(home: AsistanSayfasi(api: api)));
    await tester.pumpAndSettle();

    expect(find.text('Merhaba! Ben Akıllı Taşıt Asistanı.'), findsOneWidget);
    // Otomatik karşılamada geri bildirim butonu çıkmaz.
    expect(find.byTooltip('Evet, işe yaradı'), findsNothing);

    await tester.tap(find.text('Hangi hatlar var?'));
    await tester.pumpAndSettle();
    expect(find.text('BRT01, BRT02 ve diğer hatlar var.'), findsOneWidget);
    expect(api.sorulanlar, ['merhaba', 'Hangi hatlar var?']);

    await tester.tap(find.byTooltip('Evet, işe yaradı'));
    await tester.pumpAndSettle();
    expect(api.geriBildirimler, [(5, true)]);
    expect(find.text('Geri bildiriminiz için teşekkürler.'), findsOneWidget);
    expect(find.byTooltip('Evet, işe yaradı'), findsNothing);
  });

  testWidgets('Asistan: yazılan soru gönderilir', (tester) async {
    final api = SahteApi();
    await tester.pumpWidget(MaterialApp(home: AsistanSayfasi(api: api)));
    await tester.pumpAndSettle();

    await tester.enterText(find.byType(TextField), 'BRT05 ne zaman kalkıyor?');
    await tester.tap(find.byTooltip('Gönder'));
    await tester.pumpAndSettle();
    expect(api.sorulanlar.last, 'BRT05 ne zaman kalkıyor?');
  });

  testWidgets('Asistan yönetimi: özet, soruyu kapatma ve hazır cevap ekleme', (tester) async {
    final api = SahteApi();
    await tester.pumpWidget(MaterialApp(home: AsistanYonetimiSayfasi(api: api)));
    await tester.pumpAndSettle();

    expect(find.text('%70'), findsOneWidget);
    expect(find.text('Kuyruk numarası nasıl alınır'), findsOneWidget);
    expect(find.text('Kayıp eşya'), findsOneWidget);

    await tester.tap(find.text('Gerek yok'));
    await tester.pumpAndSettle();
    expect(api.kapatilanlar, ['kuyruk numarasi nasil alinir']);
    expect(find.text('Kuyruk numarası nasıl alınır'), findsNothing);

    await tester.tap(find.text('Hazır cevap'));
    await tester.pumpAndSettle();
    final alanlar = find.byType(TextFormField);
    await tester.enterText(alanlar.at(0), 'Kart ücreti');
    await tester.enterText(alanlar.at(1), 'kart ücreti, bilet');
    await tester.enterText(alanlar.at(2), 'Bilet ücretini belediyeden öğrenebilirsiniz.');
    await tester.tap(find.text('Kaydet'));
    await tester.pumpAndSettle();
    expect(api.kaydedilenler.single.baslik, 'Kart ücreti');
    expect(api.kaydedilenler.single.yayinda, isTrue);

    await tester.ensureVisible(find.byTooltip('Sil'));
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip('Sil'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Sil').last);
    await tester.pumpAndSettle();
    expect(api.silinenler, [1]);
  });

  testWidgets('Asistan yönetimi: boş form kaydedilmez', (tester) async {
    final api = SahteApi();
    await tester.pumpWidget(MaterialApp(home: AsistanYonetimiSayfasi(api: api)));
    await tester.pumpAndSettle();

    await tester.tap(find.text('Hazır cevap'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Kaydet'));
    await tester.pumpAndSettle();
    expect(find.text('Başlık girin.'), findsOneWidget);
    expect(api.kaydedilenler, isEmpty);
  });
}
