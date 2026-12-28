import 'package:flutter/material.dart';

import '../models/plaka.dart';
import '../models/sikayet.dart';

/// Şikayet listelerinde başlık, açıklama, hat, durak ve kategoriye göre arama kutusu.
class SikayetAramaKutusu extends StatelessWidget {
  final ValueChanged<String> onChanged;

  const SikayetAramaKutusu({super.key, required this.onChanged});

  @override
  Widget build(BuildContext context) {
    return TextField(
      onChanged: onChanged,
      textInputAction: TextInputAction.search,
      decoration: const InputDecoration(
        hintText: 'Ara: başlık, açıklama, hat, kategori...',
        prefixIcon: Icon(Icons.search),
        border: OutlineInputBorder(),
        isDense: true,
      ),
    );
  }
}

/// Türkçe büyük/küçük harf farkını (İ, I, ı) gözetmeden kıyaslamak için.
String _sadelestir(String metin) =>
    metin.replaceAll('İ', 'i').replaceAll('I', 'ı').toLowerCase();

/// Arama metni boşsa her şikayet eşleşir; doluysa tüm kelimeler bir alanda geçmelidir.
bool sikayetAramaEslesir(Sikayet s, String arama) {
  final kelimeler = _sadelestir(arama)
      .split(RegExp(r'\s+'))
      .where((k) => k.isNotEmpty);
  if (kelimeler.isEmpty) return true;
  final metin = _sadelestir(
    '${s.baslik} ${s.aciklama} ${s.hat} ${s.durak} ${s.kategori} ${s.kullaniciAdi} ${plakaBicimle(s.aracPlakasi)}',
  );
  return kelimeler.every(metin.contains);
}
