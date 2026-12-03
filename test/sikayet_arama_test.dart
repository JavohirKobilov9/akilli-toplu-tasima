import 'package:akilli_toplu_tasima/models/sikayet.dart';
import 'package:akilli_toplu_tasima/widgets/sikayet_arama.dart';
import 'package:flutter_test/flutter_test.dart';

Sikayet _sikayet(String baslik, String aciklama, String kategori) =>
    Sikayet.fromJson({
      'id': 1,
      'title': baslik,
      'description': aciklama,
      'category': kategori,
      'status': 'Beklemede',
      'created_at': '2026-11-12T10:00:00Z',
      'line': {'code': 'BRT25', 'name': 'Diş Hastanesi'},
    });

void main() {
  final s = _sikayet('İstasyonda gecikme', 'Otobüs yirmi dakika geç geldi', 'Sefer Gecikmesi');

  test('empty search matches everything', () {
    expect(sikayetAramaEslesir(s, ''), isTrue);
    expect(sikayetAramaEslesir(s, '   '), isTrue);
  });

  test('search ignores Turkish upper/lower case differences', () {
    expect(sikayetAramaEslesir(s, 'İSTASYON'), isTrue);
    expect(sikayetAramaEslesir(s, 'istasyonda'), isTrue);
    expect(sikayetAramaEslesir(s, 'GECİKME'), isTrue);
  });

  test('all words must match and fields include line and category', () {
    expect(sikayetAramaEslesir(s, 'otobüs dakika'), isTrue);
    expect(sikayetAramaEslesir(s, 'brt25'), isTrue);
    expect(sikayetAramaEslesir(s, 'sefer gecikmesi'), isTrue);
    expect(sikayetAramaEslesir(s, 'otobüs temizlik'), isFalse);
  });
}
