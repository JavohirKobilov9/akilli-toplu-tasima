/// Otobüs plakası: il kodu (01-81) + 1-3 harf + 2-4 rakam. Sunucudaki kuralla aynıdır.
/// Boşluk, tire ve nokta ile küçük harf fark etmez. Geçersizse null; geçerliyse "74ABC123".
String? plakaNormallestir(String girdi) {
  final sade = girdi
      .replaceAll(RegExp(r'[\s.\-_]+'), '')
      .replaceAll('i', 'I')
      .replaceAll('ı', 'I')
      .toUpperCase();
  return RegExp(r'^(0[1-9]|[1-7][0-9]|8[01])[A-Z]{1,3}[0-9]{2,4}$').hasMatch(sade)
      ? sade
      : null;
}

/// "74ABC123" -> "74 ABC 123"
String plakaBicimle(String? saklanan) {
  final m = RegExp(r'^(\d{2})([A-Z]{1,3})(\d{2,4})$').firstMatch(saklanan ?? '');
  return m == null ? (saklanan ?? '') : '${m[1]} ${m[2]} ${m[3]}';
}
