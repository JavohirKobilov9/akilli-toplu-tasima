import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:akilli_toplu_tasima/models/sikayet.dart';
import 'package:akilli_toplu_tasima/screens/asistan_talepleri.dart';
import 'package:akilli_toplu_tasima/services/api_service.dart';

Sikayet talep(int id, String baslik, String durum, DateTime tarih) =>
    Sikayet.fromJson({
      'id': id,
      'title': baslik,
      'category': 'Diğer',
      'description': 'Metin metin metin.',
      'status': durum,
      'created_at': tarih.toIso8601String(),
      'user_display_name': 'Merve Aydın',
      'is_support_request': true,
    });

class SahteApi extends ApiService {
  final kapatilanlar = <(int, String)>[];
  final liste = <Sikayet>[];

  @override
  Future<List<Sikayet>> getAsistanTalepleri() async => liste;

  @override
  Future<void> asistanTalebiniKapat(int id, String not) async {
    kapatilanlar.add((id, not));
  }
}

void main() {
  test('Bekleme süresi okunaklı yazılır', () {
    final t = DateTime(2026, 12, 20, 10);
    expect(beklemeMetni(t, t.add(const Duration(minutes: 5))), '5 dk');
    expect(beklemeMetni(t, t.add(const Duration(hours: 3, minutes: 20))), '3 sa 20 dk');
    expect(beklemeMetni(t, t.add(const Duration(days: 2, hours: 4))), '2 gün 4 sa');
    expect(beklemeMetni(t, t.subtract(const Duration(minutes: 3))), '0 dk');
  });

  test('Açık talepler önce, en uzun bekleyen en üstte', () {
    final simdi = DateTime(2026, 12, 20, 12);
    final sirali = taleplerSirala([
      talep(1, 'Kapanmış', 'Çözüldü', simdi.subtract(const Duration(days: 3))),
      talep(2, 'Yeni', 'Beklemede', simdi.subtract(const Duration(minutes: 10))),
      talep(3, 'Eski', 'İnceleniyor', simdi.subtract(const Duration(hours: 5))),
    ]);
    expect(sirali.map((s) => s.id), [3, 2, 1]);
  });

  testWidgets('Talepler listelenir ve kapanış notuyla kapatılır', (tester) async {
    final api = SahteApi();
    api.liste.add(talep(9, 'Asistan talebi: Kart bakiyem silindi', 'Beklemede',
        DateTime.now().subtract(const Duration(hours: 2))));
    await tester.pumpWidget(MaterialApp(home: AsistanTalepleriSayfasi(api: api)));
    await tester.pumpAndSettle();

    expect(find.text('Kart bakiyem silindi'), findsOneWidget);
    expect(find.textContaining('Merve Aydın'), findsOneWidget);
    expect(find.textContaining('bekliyor'), findsOneWidget);

    await tester.tap(find.byTooltip('Talebi kapat'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Kapat'));
    await tester.pumpAndSettle();
    expect(api.kapatilanlar.single.$1, 9);
    expect(api.kapatilanlar.single.$2, contains('yanıtlanmıştır'));
  });
}
