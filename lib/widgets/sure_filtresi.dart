import 'package:flutter/material.dart';

/// Ortak süre filtresi: topluluk listesi, personel listesi ve harita aynı seçenekleri kullanır.
/// Değerler API ile aynıdır: 'all' | 'day' | 'week' | 'month'.
const sureSecenekleri = {
  'all': 'Tümü',
  'day': '24 saat',
  'week': '7 gün',
  'month': '30 gün',
};

const sureCumlesi = {
  'day': 'Son 24 saatte',
  'week': 'Son 7 günde',
  'month': 'Son 30 günde',
};

const _sureSaat = {'day': 24, 'week': 24 * 7, 'month': 24 * 30};

bool sureIcinde(DateTime tarih, String sure, {DateTime? simdi}) {
  final saat = _sureSaat[sure];
  if (saat == null) return true;
  return (simdi ?? DateTime.now()).difference(tarih).inMinutes <= saat * 60;
}

/// "Son 7 günde 31 şikayet" / "Toplam 255 şikayet"
String sureSayiMetni(int sayi, String sure, {String ne = 'şikayet'}) {
  final cumle = sureCumlesi[sure];
  return cumle == null ? 'Toplam $sayi $ne' : '$cumle $sayi $ne';
}

class SureCipleri extends StatelessWidget {
  final String secili;
  final ValueChanged<String> onChanged;

  /// "Tümü" seçeneği gizlenir (çözülenler en çok 30 gün listelenir).
  final bool tumuGizli;

  const SureCipleri({super.key, required this.secili, required this.onChanged, this.tumuGizli = false});

  @override
  Widget build(BuildContext context) {
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      child: Row(
        children: [
          for (final e in sureSecenekleri.entries.where((e) => !(tumuGizli && e.key == 'all')))
            Padding(
              padding: const EdgeInsets.only(right: 8),
              child: ChoiceChip(
                label: Text(e.value),
                showCheckmark: false,
                selected: secili == e.key,
                onSelected: (_) => onChanged(e.key),
              ),
            ),
        ],
      ),
    );
  }
}

/// Listenin üstündeki sonuç sayısı satırı.
class SonucSayisi extends StatelessWidget {
  final String metin;

  const SonucSayisi(this.metin, {super.key});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Text(
        metin,
        style: TextStyle(
          color: Theme.of(context).colorScheme.primary,
          fontWeight: FontWeight.w700,
        ),
      ),
    );
  }
}
