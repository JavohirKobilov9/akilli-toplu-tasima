import 'package:akilli_toplu_tasima/models/sifre_gucu.dart';
import 'package:akilli_toplu_tasima/models/telefon.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('Telefon +90 biçiminde gösterilir', () {
    for (final t in ['5551234567', '05551234567', '905551234567', '+90 555 123 45 67']) {
      expect(telefonBicimle(t), '+90 555 123 45 67', reason: t);
    }
    expect(telefonBicimle('12345'), '12345');
    expect(telefonBicimle(null), '');
  });

  test('Şifre gücü: zayıf, orta, güçlü', () {
    expect(sifreGucu('').duzey, 0);
    expect(sifreGucu('123456').etiket, 'Zayıf');
    expect(sifreGucu('abc').etiket, 'Zayıf');
    expect(sifreGucu('aaaaaaaaaaaa').etiket, 'Zayıf');
    expect(sifreGucu('kitap123').etiket, 'Orta');
    expect(sifreGucu('Bartin2026!').etiket, 'Güçlü');
  });
}
