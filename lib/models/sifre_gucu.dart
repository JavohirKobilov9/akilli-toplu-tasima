/// Şifre gücü göstergesi için basit puanlama. Yalnızca yol gösterir;
/// zorunlu kural sunucudadır (en az 6 karakter). Düzey: 0 boş, 1 zayıf, 2 orta, 3 güçlü.
({int duzey, String etiket}) sifreGucu(String sifre) {
  if (sifre.isEmpty) return (duzey: 0, etiket: '');
  const yaygin = [
    '123456', '1234567', '12345678', '123456789', '111111', '000000',
    'password', 'qwerty', 'sifre', 'şifre', 'parola', 'bartin', 'bartın', '74740',
  ];
  final kucuk = sifre.replaceAll('I', 'ı').replaceAll('İ', 'i').toLowerCase();
  final zayif = sifre.length < 6 ||
      sifre.split('').toSet().length <= 2 ||
      yaygin.any((y) => kucuk == y || (kucuk.startsWith(y) && sifre.length <= y.length + 2));
  var puan = 0;
  if (sifre.length >= 6) puan++;
  if (sifre.length >= 8) puan++;
  if (sifre.length >= 12) puan++;
  if (RegExp(r'\p{Ll}', unicode: true).hasMatch(sifre) &&
      RegExp(r'\p{Lu}', unicode: true).hasMatch(sifre)) {
    puan++;
  }
  if (RegExp(r'\d').hasMatch(sifre)) puan++;
  if (RegExp(r'[^\p{L}\d]', unicode: true).hasMatch(sifre)) puan++;
  if (zayif || puan <= 2) return (duzey: 1, etiket: 'Zayıf');
  if (puan <= 4) return (duzey: 2, etiket: 'Orta');
  return (duzey: 3, etiket: 'Güçlü');
}
