// Platformun bağlı olduğu kurum ve iletişim bilgileri (bartin.bel.tr).
// Web tarafındaki src/lib/kurum.ts ile aynı tutulmalı.
class Kurum {
  Kurum._();

  static const ad = 'Bartın Belediyesi';
  static const platform = 'Akıllı Taşıt';
  static const aciklama = 'Toplu Taşıma Şikayet ve Öneri Platformu';
  static const adres =
      'Kemerköprü Mahallesi, Elmalık Sokak No:1, 74100 Merkez/Bartın';
  static const telefon = '0378 227 10 25';
  static const eposta = 'bartinbelediyesi@bartin.bel.tr';
  static const web = 'https://www.bartin.bel.tr';
  static const acil = '112';

  /// 112 gibi kısa numaralar olduğu gibi, diğerleri +90 ile aranır.
  static Uri telUri(String no) {
    final rakam = no.replaceAll(RegExp(r'\D'), '');
    if (rakam.length <= 4) return Uri(scheme: 'tel', path: rakam);
    return Uri(
      scheme: 'tel',
      path: '+90${rakam.replaceFirst(RegExp(r'^0'), '')}',
    );
  }

  static Uri get epostaUri => Uri(scheme: 'mailto', path: eposta);

  static Uri get haritaUri => Uri.https('www.google.com', '/maps/search/', {
    'api': '1',
    'query':
        'Bartın Belediyesi, Kemerköprü Mahallesi Elmalık Sokak No:1, Bartın',
  });
}
