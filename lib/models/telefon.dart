/// Ekranda telefon her zaman "+90 555 123 45 67" biçiminde gösterilir.
/// Saklanan değer 5551234567, 05551234567 ya da 905551234567 olabilir; tanınmazsa olduğu gibi döner.
String telefonBicimle(String? telefon) {
  if (telefon == null || telefon.isEmpty) return '';
  var rakamlar = telefon.replaceAll(RegExp(r'\D+'), '');
  if (rakamlar.startsWith('90') && rakamlar.length == 12) {
    rakamlar = rakamlar.substring(2);
  } else if (rakamlar.startsWith('0') && rakamlar.length == 11) {
    rakamlar = rakamlar.substring(1);
  }
  final m = RegExp(r'^(\d{3})(\d{3})(\d{2})(\d{2})$').firstMatch(rakamlar);
  return m == null ? telefon : '+90 ${m[1]} ${m[2]} ${m[3]} ${m[4]}';
}
