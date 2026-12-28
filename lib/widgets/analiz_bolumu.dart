import 'package:flutter/material.dart';

import '../services/api_service.dart';

/// Analiz ekranındaki "Trend ve çözüm süreleri" bölümü (sunucu hesaplar).
class AnalizBolumu extends StatefulWidget {
  const AnalizBolumu({super.key});

  @override
  State<AnalizBolumu> createState() => _AnalizBolumuState();
}

// Kategorik palet, sabit sıra: gelen = 1. renk, çözülen = 2. renk.
const _gelenRengi = Color(0xFF257DE0);
const _cozulenRengi = Color(0xFFF47230);

class _AnalizBolumuState extends State<AnalizBolumu> {
  int _gun = 30;
  late Future<Analiz> _veri = ApiService().getAnaliz(_gun);
  int? _secili;

  static const _donemler = {7: '7 gün', 30: '30 gün', 90: '3 ay', 365: '1 yıl'};
  static const _aylar = [
    'Oca',
    'Şub',
    'Mar',
    'Nis',
    'May',
    'Haz',
    'Tem',
    'Ağu',
    'Eyl',
    'Eki',
    'Kas',
    'Ara',
  ];

  String _gunAdi(DateTime t) => '${t.day} ${_aylar[t.month - 1]}';
  String _ondalik(double? s) =>
      s == null ? '-' : s.toStringAsFixed(1).replaceAll('.', ',');

  void _donem(int gun) => setState(() {
    _gun = gun;
    _secili = null;
    _veri = ApiService().getAnaliz(gun);
  });

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          'Trend ve çözüm süreleri',
          style: Theme.of(context).textTheme.titleLarge,
        ),
        const SizedBox(height: 8),
        Wrap(
          spacing: 8,
          children: [
            for (final e in _donemler.entries)
              ChoiceChip(
                showCheckmark: false,
                label: Text('Son ${e.value}'),
                selected: _gun == e.key,
                onSelected: (_) => _donem(e.key),
              ),
          ],
        ),
        const SizedBox(height: 8),
        FutureBuilder<Analiz>(
          future: _veri,
          builder: (context, snap) {
            if (snap.connectionState == ConnectionState.waiting) {
              return const Padding(
                padding: EdgeInsets.all(24),
                child: Center(child: CircularProgressIndicator()),
              );
            }
            if (snap.hasError) {
              return Padding(
                padding: const EdgeInsets.all(12),
                child: Row(
                  children: [
                    const Expanded(child: Text('Analiz verileri alınamadı.')),
                    TextButton(
                      onPressed: () => _donem(_gun),
                      child: const Text('Tekrar Dene'),
                    ),
                  ],
                ),
              );
            }
            final a = snap.data!;
            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Row(
                  children: [
                    _kutu('${a.gelen}', 'Gelen'),
                    _kutu('${a.cozulen}', 'Çözülen'),
                    _kutu(_ondalik(a.ortalamaGun), 'Ort. çözüm (gün)'),
                  ],
                ),
                Row(
                  children: [
                    _kutu('${a.acik}', 'Şu an açık'),
                    _kutu(_ondalik(a.ortancaGun), 'Ortanca (gün)'),
                    _kutu(
                      a.enEskiAcikGun == null ? '-' : '${a.enEskiAcikGun}',
                      'En eski açık (gün)',
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                _trend(a),
                _grupKarti('Hatlara göre çözüm süresi', a.hatlar),
                _grupKarti('Kategorilere göre çözüm süresi', a.kategoriler),
                _aracKarti(a.araclar),
                const Padding(
                  padding: EdgeInsets.symmetric(horizontal: 4, vertical: 8),
                  child: Text(
                    'Çözüm süresi, şikayetin yazılmasından "Çözüldü" yapılmasına kadar geçen süredir. '
                    'En yavaş çözülen hat ve kategori en üsttedir. Rapor çıktısı web panelindeki Analiz sekmesinden alınır.',
                    style: TextStyle(fontSize: 12, color: Colors.black54),
                  ),
                ),
              ],
            );
          },
        ),
      ],
    );
  }

  Widget _kutu(String deger, String etiket) => Expanded(
    child: Card(
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 12, horizontal: 6),
        child: Column(
          children: [
            Text(
              deger,
              style: const TextStyle(fontSize: 20, fontWeight: FontWeight.bold),
            ),
            const SizedBox(height: 4),
            FittedBox(
              fit: BoxFit.scaleDown,
              child: Text(
                etiket,
                maxLines: 1,
                style: const TextStyle(fontSize: 12, color: Colors.black54),
              ),
            ),
          ],
        ),
      ),
    ),
  );

  Widget _isaret(Color renk, String metin) => Row(
    mainAxisSize: MainAxisSize.min,
    children: [
      Container(
        width: 10,
        height: 10,
        decoration: BoxDecoration(
          color: renk,
          borderRadius: BorderRadius.circular(3),
        ),
      ),
      const SizedBox(width: 5),
      Text(metin, style: const TextStyle(fontSize: 12)),
    ],
  );

  // İki seri yan yana ince sütunlar; dokunulan günün değerleri üstte yazılır.
  Widget _trend(Analiz a) {
    final enCok = a.trend.fold<int>(
      1,
      (m, t) => [m, t.gelen, t.cozulen].reduce((x, y) => x > y ? x : y),
    );
    final secili = _secili == null || _secili! >= a.trend.length
        ? null
        : a.trend[_secili!];
    final etiketAraligi = (a.trend.length / 5).ceil();
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Gelen ve çözülen (${a.haftalik ? 'haftalık' : 'günlük'})',
              style: const TextStyle(fontWeight: FontWeight.w600),
            ),
            const SizedBox(height: 6),
            Wrap(
              spacing: 14,
              children: [
                _isaret(_gelenRengi, 'Gelen'),
                _isaret(_cozulenRengi, 'Çözülen'),
              ],
            ),
            const SizedBox(height: 6),
            Text(
              secili == null
                  ? 'Ayrıntı için bir sütuna dokunun. En yüksek: $enCok'
                  : '${_gunAdi(secili.tarih)}${a.haftalik ? ' haftası' : ''}: ${secili.gelen} gelen, ${secili.cozulen} çözülen',
              style: const TextStyle(fontSize: 12, color: Colors.black87),
            ),
            const SizedBox(height: 8),
            SizedBox(
              height: 140,
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  for (final (i, t) in a.trend.indexed)
                    Expanded(
                      child: GestureDetector(
                        behavior: HitTestBehavior.opaque,
                        onTap: () =>
                            setState(() => _secili = _secili == i ? null : i),
                        child: Container(
                          color: _secili == i
                              ? Colors.blue.withValues(alpha: 0.07)
                              : null,
                          child: Row(
                            crossAxisAlignment: CrossAxisAlignment.end,
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: [
                              _sutun(t.gelen / enCok, _gelenRengi),
                              const SizedBox(width: 1),
                              _sutun(t.cozulen / enCok, _cozulenRengi),
                            ],
                          ),
                        ),
                      ),
                    ),
                ],
              ),
            ),
            const Divider(height: 1),
            const SizedBox(height: 4),
            Row(
              children: [
                for (final (i, t) in a.trend.indexed)
                  Expanded(
                    child: i % etiketAraligi == 0
                        ? Text(
                            _gunAdi(t.tarih),
                            maxLines: 1,
                            overflow: TextOverflow.visible,
                            softWrap: false,
                            style: const TextStyle(
                              fontSize: 10,
                              color: Colors.black54,
                            ),
                          )
                        : const SizedBox.shrink(),
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _sutun(double oran, Color renk) => Flexible(
    child: FractionallySizedBox(
      heightFactor: oran.clamp(0, 1).toDouble(),
      child: Container(
        constraints: const BoxConstraints(maxWidth: 8),
        decoration: BoxDecoration(
          color: renk,
          borderRadius: const BorderRadius.vertical(top: Radius.circular(3)),
        ),
      ),
    ),
  );

  /// Dönemde en çok şikayet alan araçlar: aynı plakaya tekrar eden şikayetler öne çıkar.
  Widget _aracKarti(List<AnalizArac> araclar) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text(
              'En çok şikayet alan araçlar',
              style: TextStyle(fontWeight: FontWeight.w600),
            ),
            const SizedBox(height: 8),
            if (araclar.isEmpty)
              const Text('Bu dönemde plaka yazılmış şikayet yok.'),
            for (final v in araclar)
              ListTile(
                dense: true,
                contentPadding: EdgeInsets.zero,
                leading: const Icon(Icons.directions_bus_outlined),
                title: Text(
                  v.plaka,
                  style: const TextStyle(fontWeight: FontWeight.bold),
                ),
                subtitle: Text(
                  v.hatlar.isEmpty ? 'Hat bilgisi yok' : 'Hat: ${v.hatlar.join(', ')}',
                ),
                trailing: Text('${v.sikayet} şikayet · ${v.acik} açık'),
              ),
          ],
        ),
      ),
    );
  }

  Widget _grupKarti(String baslik, List<AnalizGrubu> satirlar) {
    final enUzun = satirlar.fold<double>(
      0.1,
      (m, s) => (s.ortalamaGun ?? 0) > m ? s.ortalamaGun! : m,
    );
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(baslik, style: const TextStyle(fontWeight: FontWeight.w600)),
            const SizedBox(height: 8),
            if (satirlar.isEmpty) const Text('Bu dönemde çözülen şikayet yok.'),
            for (final s in satirlar)
              Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: Text(
                            s.ad == null ? s.anahtar : '${s.anahtar} · ${s.ad}',
                            overflow: TextOverflow.ellipsis,
                          ),
                        ),
                        Text(
                          s.ortalamaGun == null
                              ? '-'
                              : '${_ondalik(s.ortalamaGun)} gün',
                          style: const TextStyle(fontWeight: FontWeight.bold),
                        ),
                      ],
                    ),
                    const SizedBox(height: 4),
                    LinearProgressIndicator(
                      value: (s.ortalamaGun ?? 0) / enUzun,
                      minHeight: 8,
                      borderRadius: BorderRadius.circular(6),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      '${s.cozulen} çözüldü · ${s.acik} açık',
                      style: const TextStyle(
                        fontSize: 12,
                        color: Colors.black54,
                      ),
                    ),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }
}
