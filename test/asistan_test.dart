import 'package:flutter_test/flutter_test.dart';

import 'package:akilli_toplu_tasima/models/asistan.dart';

void main() {
  test('Asistan cevabı, taslaklı bağlantı ve bağlam ayrıştırılır', () {
    final cevap = AsistanCevabi.fromJson({
      'answer': 'Anlattığınız konu “Araç Temizliği” kategorisine uygun görünüyor.',
      'suggestions': ['Şikayetim ne zaman cevaplanır?'],
      'link': {
        'label': 'Şikayet formunu aç',
        'href': '/sikayetler?yeni=1',
        'action': 'create',
        'draft': {
          'title': 'Otobüs çok kirliydi',
          'description': 'BRT05 otobüsü çok kirliydi, koltuklar pis',
          'category': 'Araç Temizliği',
          'line_code': 'BRT05',
        },
      },
      'context': {'line': 'BRT05'},
      'log_id': 42,
    });

    expect(cevap.oneriler, hasLength(1));
    expect(cevap.baglam, {'line': 'BRT05'});
    expect(cevap.kayitNo, 42);
    expect(cevap.baglanti?.eylem, 'create');
    expect(cevap.baglanti?.taslak?.kategori, 'Araç Temizliği');
    expect(cevap.baglanti?.taslak?.hatKodu, 'BRT05');
  });

  test('Bağlantı, taslak ve bağlam olmadan da ayrıştırılır', () {
    final cevap = AsistanCevabi.fromJson({
      'answer': 'Merhaba!',
      'suggestions': <String>[],
      'context': null,
    });
    expect(cevap.baglanti, isNull);
    expect(cevap.baglam, isNull);
    expect(cevap.kayitNo, isNull);
  });
}
