import 'package:akilli_toplu_tasima/models/sikayet.dart';
import 'package:akilli_toplu_tasima/widgets/resmi_yanit.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

Sikayet _sikayet(Map<String, dynamic> ek) => Sikayet.fromJson({
  'id': 1,
  'title': 'Otobüs gecikti',
  'description': 'Otobüs duraktan geç geldi.',
  'category': 'Sefer Gecikmesi',
  'status': 'Reddedildi',
  'created_at': '2026-11-27T10:00:00Z',
  ...ek,
});

void main() {
  test('official reply and moderator name are read from the API', () {
    final s = _sikayet({
      'moderator_reply': 'Mükerrer kayıt.',
      'moderator_name': 'Ayşe',
    });

    expect(s.durum, 'Reddedildi');
    expect(s.resmiYanit, 'Mükerrer kayıt.');
    expect(s.moderatorAdi, 'Ayşe');
  });

  test('older responses without the new fields still parse', () {
    final s = _sikayet({});

    expect(s.resmiYanit, isNull);
    expect(s.moderatorAdi, isNull);
  });

  testWidgets('reply card labels a rejection differently', (tester) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: Column(
            children: [
              ResmiYanitKarti(yanit: 'İnceleniyor.'),
              ResmiYanitKarti(yanit: 'Mükerrer kayıt.', reddedildi: true),
            ],
          ),
        ),
      ),
    );

    expect(find.text('Belediyenin resmi yanıtı'), findsOneWidget);
    expect(find.text('Ret gerekçesi'), findsOneWidget);
    expect(find.text('Mükerrer kayıt.'), findsOneWidget);
  });
}
