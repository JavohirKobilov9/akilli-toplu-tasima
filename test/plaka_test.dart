import 'package:akilli_toplu_tasima/models/plaka.dart';
import 'package:akilli_toplu_tasima/models/sikayet.dart';
import 'package:akilli_toplu_tasima/services/api_service.dart';
import 'package:akilli_toplu_tasima/widgets/sikayet_arama.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('Plaka tek biçime çevrilir, geçersizler reddedilir', () {
    expect(plakaNormallestir(' 74 abc-123 '), '74ABC123');
    expect(plakaNormallestir('74.a.1234'), '74A1234');
    expect(plakaBicimle('74ABC123'), '74 ABC 123');
    for (final kotu in ['ABC123', '99 ABC 123', '74 ABC 1', '74 ABCD 123', '74 ÇAB 123', '74 123 ABC']) {
      expect(plakaNormallestir(kotu), isNull, reason: kotu);
    }
  });

  test('Şikayet plakayı okur ve plakayla aranabilir', () {
    final s = Sikayet.fromJson({
      'id': 5,
      'title': 'Otobüs durakta durmadı',
      'description': 'Yolcuları almadan geçti.',
      'category': 'Diğer',
      'status': 'Beklemede',
      'created_at': '2026-12-20T10:00:00Z',
      'vehicle_plate': '74ABC123',
    });
    expect(s.aracPlakasi, '74ABC123');
    expect(sikayetAramaEslesir(s, '74 abc 123'), isTrue);
    expect(sikayetAramaEslesir(s, 'abc'), isTrue);
    expect(sikayetAramaEslesir(s, '74 XYZ'), isFalse);
  });

  test('Analizde en çok şikayet alan araçlar okunur', () {
    final a = Analiz.fromJson({
      'days': 30,
      'grouping': 'day',
      'summary': {'created': 4, 'resolved': 1, 'open_now': 3},
      'trend': [],
      'resolution_by_line': [],
      'resolution_by_category': [],
      'complaints_by_vehicle': [
        {'plate': '74 ABC 123', 'complaints': 3, 'open': 2, 'lines': ['BRT1']},
      ],
    });
    expect(a.araclar.single.plaka, '74 ABC 123');
    expect(a.araclar.single.sikayet, 3);
    expect(a.araclar.single.hatlar, ['BRT1']);
  });
}
