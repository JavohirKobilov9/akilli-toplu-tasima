import 'package:flutter_test/flutter_test.dart';

import 'package:akilli_toplu_tasima/models/asistan_yonetim.dart';

void main() {
  test('Asistan özeti ve yüzde hesabı', () {
    final ozet = AsistanOzeti.fromJson({
      'days': 30,
      'total': 8,
      'answered': 6,
      'unanswered': 2,
      'helpful_up': 3,
      'helpful_down': 1,
      'unanswered_questions': [
        {'question': 'Kuyruk numarası nasıl alınır', 'norm': 'kuyruk numarasi nasil alinir', 'count': 3},
      ],
      'disliked_questions': [],
      'popular_questions': [],
    });
    expect(ozet.cevaplamaYuzdesi, 75);
    expect(ozet.cevaplanamayanlar.single.adet, 3);
    expect(ozet.olumsuz, 1);
  });

  test('Soru yokken yüzde null, eksik alanlar sıfır sayılır', () {
    final ozet = AsistanOzeti.fromJson({});
    expect(ozet.toplam, 0);
    expect(ozet.cevaplamaYuzdesi, isNull);
    expect(ozet.cevaplanamayanlar, isEmpty);
  });

  test('Hazır cevap gidiş-dönüş', () {
    final c = HazirAsistanCevabi.fromJson({
      'id': 7,
      'title': 'Kayıp eşya',
      'keywords': 'kayıp eşya, unuttum',
      'answer': 'Zabıta Müdürlüğü’ne başvurun.',
      'is_active': false,
    });
    expect(c.id, 7);
    expect(c.yayinda, isFalse);
    expect(c.toJson(), {
      'title': 'Kayıp eşya',
      'keywords': 'kayıp eşya, unuttum',
      'answer': 'Zabıta Müdürlüğü’ne başvurun.',
      'is_active': false,
    });
  });
}
