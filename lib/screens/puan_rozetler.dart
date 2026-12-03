import 'package:flutter/material.dart';

import '../services/api_service.dart';

/// Puan ve rozetler. Moderatör kendi puanlarını anonim görür (kim / hangi şikayet yok);
/// başyönetici bütün moderatörleri, değerlendirmenin kimden ve hangi şikayet için olduğuyla görür.
class PuanRozetlerSayfasi extends StatefulWidget {
  final bool yoneticiMi;

  const PuanRozetlerSayfasi({super.key, required this.yoneticiMi});

  @override
  State<PuanRozetlerSayfasi> createState() => _PuanRozetlerSayfasiState();
}

class _PuanRozetlerSayfasiState extends State<PuanRozetlerSayfasi> {
  late Future<dynamic> _veri;

  // Değerlendirme listesi: sıralama ve süzme (istemcide).
  String _siralama = 'yeni'; // yeni | eski | yuksek | dusuk
  int _puan = 0; // 0 = tümü, 1-5 = o puan, -1 = düşük (1-2)
  bool _yorumlu = false;

  static const _siralamalar = {
    'yeni': 'Yeniden eskiye',
    'eski': 'Eskiden yeniye',
    'yuksek': 'Puan: yüksekten düşüğe',
    'dusuk': 'Puan: düşükten yükseğe',
  };

  bool get _suzuluyor => _puan != 0 || _yorumlu;

  List<Degerlendirme> _uygula(List<Degerlendirme> liste) {
    final secilen = liste.where((d) {
      if (_puan == -1 && d.puan > 2) return false;
      if (_puan > 0 && d.puan != _puan) return false;
      final yorumYok = d.yorum == null || d.yorum!.trim().isEmpty;
      return !(_yorumlu && yorumYok);
    }).toList();
    final sira = {for (var i = 0; i < liste.length; i++) liste[i]: i};
    int zaman(Degerlendirme a, Degerlendirme b) =>
        (b.tarih ?? DateTime(0)).compareTo(a.tarih ?? DateTime(0));
    secilen.sort((a, b) {
      final fark = switch (_siralama) {
        'eski' => -zaman(a, b),
        'yuksek' => b.puan != a.puan ? b.puan - a.puan : zaman(a, b),
        'dusuk' => a.puan != b.puan ? a.puan - b.puan : zaman(a, b),
        _ => zaman(a, b),
      };
      // Eşitlerde gelen sıra korunur (moderatörde aynı günün kayıtları karışık kalır).
      return fark != 0 ? fark : sira[a]!.compareTo(sira[b]!);
    });
    return secilen;
  }

  Widget _filtreler({required int gosterilen, required int toplam}) {
    return Card(
      margin: const EdgeInsets.only(bottom: 12, top: 4),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            DropdownButtonFormField<String>(
              initialValue: _siralama,
              isExpanded: true,
              decoration: const InputDecoration(
                labelText: 'Sıralama',
                prefixIcon: Icon(Icons.sort),
                border: OutlineInputBorder(),
                isDense: true,
              ),
              items: [
                for (final e in _siralamalar.entries)
                  DropdownMenuItem(value: e.key, child: Text(e.value)),
              ],
              onChanged: (v) => setState(() => _siralama = v ?? 'yeni'),
            ),
            const SizedBox(height: 10),
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  for (final secenek in [0, 5, 4, 3, 2, 1, -1])
                    Padding(
                      padding: const EdgeInsets.only(right: 6),
                      child: ChoiceChip(
                        showCheckmark: false,
                        label: Text(switch (secenek) {
                          0 => 'Tümü',
                          -1 => 'Düşük (1-2)',
                          _ => '$secenek ★',
                        }),
                        selected: _puan == secenek,
                        onSelected: (_) => setState(() => _puan = secenek),
                      ),
                    ),
                ],
              ),
            ),
            const SizedBox(height: 4),
            Row(
              children: [
                FilterChip(
                  label: const Text('Yalnızca yorumlu'),
                  selected: _yorumlu,
                  onSelected: (v) => setState(() => _yorumlu = v),
                ),
                const Spacer(),
                Text(
                  _suzuluyor
                      ? '$gosterilen / $toplam değerlendirme'
                      : '$toplam değerlendirme',
                  style: TextStyle(
                    color: Theme.of(context).colorScheme.primary,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ],
            ),
            if (_suzuluyor || _siralama != 'yeni')
              Align(
                alignment: Alignment.centerRight,
                child: TextButton(
                  onPressed: () => setState(() {
                    _siralama = 'yeni';
                    _puan = 0;
                    _yorumlu = false;
                  }),
                  child: const Text('Sıfırla'),
                ),
              ),
          ],
        ),
      ),
    );
  }

  @override
  void initState() {
    super.initState();
    _veri = _getir();
  }

  Future<dynamic> _getir() => widget.yoneticiMi
      ? ApiService().getModeratorPerformanslari()
      : ApiService().getPerformansim();

  Future<void> _yenile() async {
    final yeni = _getir();
    setState(() => _veri = yeni);
    await yeni.catchError((_) => null);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Puan ve Rozetler'),
        actions: [
          IconButton(
            tooltip: 'Yenile',
            onPressed: _yenile,
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      body: FutureBuilder<dynamic>(
        future: _veri,
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snapshot.hasError) {
            return Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Text(
                      'Puan bilgisi alınamadı.',
                      textAlign: TextAlign.center,
                    ),
                    const SizedBox(height: 12),
                    FilledButton(
                      onPressed: _yenile,
                      child: const Text('Tekrar Dene'),
                    ),
                  ],
                ),
              ),
            );
          }
          return RefreshIndicator(
            onRefresh: _yenile,
            child: widget.yoneticiMi
                ? _tumModeratorler(snapshot.data as List<ModeratorPerformansi>)
                : _benim(snapshot.data as ModeratorPerformansi),
          );
        },
      ),
    );
  }

  Widget _benim(ModeratorPerformansi p) {
    final liste = _uygula(p.sonDegerlendirmeler);
    final enCok = p.dagilim.values.fold<int>(1, (a, b) => b > a ? b : a);
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.all(16),
      children: [
        Row(
          children: [
            _kutu(_ondalik(p.ortalama), 'Ortalama puan'),
            _kutu('${p.degerlendirmeSayisi}', 'Değerlendirme'),
          ],
        ),
        const SizedBox(height: 8),
        Row(
          children: [
            _kutu('${p.onayliCozum}', 'Onaylanan çözüm'),
            _kutu(_ondalik(p.ilkYanitSaat), 'Ort. ilk yanıt (saat)'),
          ],
        ),
        const SizedBox(height: 16),
        _baslik('Rozetlerim'),
        _rozetler(p),
        const SizedBox(height: 16),
        _baslik('Puan dağılımı'),
        for (final puan in [5, 4, 3, 2, 1])
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 3),
            child: Row(
              children: [
                SizedBox(width: 64, child: Text('$puan yıldız')),
                Expanded(
                  child: LinearProgressIndicator(
                    value: (p.dagilim[puan] ?? 0) / enCok,
                    minHeight: 10,
                    borderRadius: BorderRadius.circular(6),
                  ),
                ),
                SizedBox(
                  width: 32,
                  child: Text(
                    '${p.dagilim[puan] ?? 0}',
                    textAlign: TextAlign.right,
                  ),
                ),
              ],
            ),
          ),
        const SizedBox(height: 16),
        _baslik('Değerlendirmeler'),
        const Text(
          'Değerlendirmeler anonimdir; kimin ve hangi şikayet için verdiği gösterilmez.',
          style: TextStyle(fontSize: 12, color: Colors.black54),
        ),
        if (p.sonDegerlendirmeler.isEmpty)
          const Padding(
            padding: EdgeInsets.symmetric(vertical: 12),
            child: Text('Henüz değerlendirme yok.'),
          )
        else
          _filtreler(
            gosterilen: liste.length,
            toplam: p.sonDegerlendirmeler.length,
          ),
        if (p.sonDegerlendirmeler.isNotEmpty && liste.isEmpty)
          const Padding(
            padding: EdgeInsets.symmetric(vertical: 12),
            child: Text('Bu filtrelere uyan değerlendirme yok.'),
          ),
        for (final d in liste) _degerlendirme(d),
      ],
    );
  }

  Widget _tumModeratorler(List<ModeratorPerformansi> liste) {
    if (liste.isEmpty) {
      return ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        children: const [
          Padding(
            padding: EdgeInsets.all(32),
            child: Text('Henüz moderatör yok.', textAlign: TextAlign.center),
          ),
        ],
      );
    }
    final listeler = [for (final m in liste) _uygula(m.sonDegerlendirmeler)];
    final toplam = liste.fold<int>(
      0,
      (n, m) => n + m.sonDegerlendirmeler.length,
    );
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.all(16),
      children: [
        // Bütün moderatörlerin değerlendirme listelerine uygulanır.
        _filtreler(
          gosterilen: listeler.fold<int>(0, (n, l) => n + l.length),
          toplam: toplam,
        ),
        for (final (i, m) in liste.indexed)
          Card(
            margin: const EdgeInsets.only(bottom: 14),
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    m.ad + (m.aktif ? '' : ' (pasif)'),
                    style: const TextStyle(
                      fontSize: 17,
                      fontWeight: FontWeight.bold,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    'Ortalama ${_ondalik(m.ortalama)} / 5 · '
                    '${m.degerlendirmeSayisi} değerlendirme · '
                    '${m.onayliCozum} onaylı çözüm',
                    style: const TextStyle(color: Colors.black54),
                  ),
                  const SizedBox(height: 10),
                  _rozetler(m),
                  ExpansionTile(
                    tilePadding: EdgeInsets.zero,
                    title: Text(
                      listeler[i].length == m.sonDegerlendirmeler.length
                          ? 'Değerlendirmeler (${m.sonDegerlendirmeler.length})'
                          : 'Değerlendirmeler (${listeler[i].length} / ${m.sonDegerlendirmeler.length})',
                    ),
                    children: [
                      if (m.sonDegerlendirmeler.isEmpty)
                        const Text('Henüz değerlendirme yok.')
                      else if (listeler[i].isEmpty)
                        const Text('Bu filtrelere uyan değerlendirme yok.'),
                      for (final d in listeler[i]) _degerlendirme(d),
                    ],
                  ),
                ],
              ),
            ),
          ),
      ],
    );
  }

  Widget _degerlendirme(Degerlendirme d) {
    final dusuk = d.puan <= 2;
    return Container(
      margin: const EdgeInsets.only(top: 8),
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(
        color: dusuk ? Colors.red.shade50 : Colors.grey.shade100,
        borderRadius: BorderRadius.circular(10),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Text(
                '${'★' * d.puan}${'☆' * (5 - d.puan)}',
                style: TextStyle(color: Colors.amber.shade800, fontSize: 16),
              ),
              const Spacer(),
              Text(
                _tarih(d.tarih),
                style: const TextStyle(fontSize: 12, color: Colors.black54),
              ),
            ],
          ),
          // Kişi ve şikayet yalnızca başyöneticiye gelir.
          if (d.kullaniciAdi != null)
            Text(
              '${d.kullaniciAdi} · #${d.sikayetId} ${d.sikayetBasligi ?? ''}',
              style: const TextStyle(fontWeight: FontWeight.w600),
            ),
          Text(
            d.yorum ?? 'Yorum yazılmamış',
            style: d.yorum == null
                ? const TextStyle(
                    color: Colors.black45,
                    fontStyle: FontStyle.italic,
                  )
                : null,
          ),
        ],
      ),
    );
  }

  Widget _rozetler(ModeratorPerformansi p) {
    return Wrap(
      spacing: 8,
      runSpacing: 8,
      children: [
        for (final r in p.rozetler)
          // Kilitli rozetin ilerleme yazısı uzun; kesilmesin diye alt satıra kayar.
          Tooltip(
            message: r.aciklama,
            child: Container(
              constraints: BoxConstraints(
                maxWidth: MediaQuery.sizeOf(context).width - 48,
              ),
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
              decoration: BoxDecoration(
                color: r.kazanildi
                    ? Colors.amber.shade100
                    : Colors.grey.shade200,
                borderRadius: BorderRadius.circular(12),
                border: Border.all(
                  color: r.kazanildi
                      ? Colors.amber.shade300
                      : Colors.grey.shade300,
                ),
              ),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(r.kazanildi ? '🏅' : '🔒'),
                  const SizedBox(width: 8),
                  Flexible(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text(
                          r.ad,
                          style: TextStyle(
                            fontSize: 13,
                            fontWeight: FontWeight.w600,
                            color: r.kazanildi
                                ? Colors.black87
                                : Colors.black54,
                          ),
                        ),
                        if (!r.kazanildi)
                          Text(
                            r.ilerleme,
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
          ),
      ],
    );
  }

  Widget _kutu(String deger, String etiket) => Expanded(
    child: Card(
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              deger,
              style: const TextStyle(fontSize: 24, fontWeight: FontWeight.bold),
            ),
            Text(etiket, style: const TextStyle(color: Colors.black54)),
          ],
        ),
      ),
    ),
  );

  Widget _baslik(String metin) => Padding(
    padding: const EdgeInsets.only(bottom: 8),
    child: Text(
      metin,
      style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
    ),
  );

  String _ondalik(double? sayi) =>
      sayi == null ? '-' : sayi.toStringAsFixed(1).replaceAll('.', ',');

  String _tarih(DateTime? t) => t == null
      ? ''
      : '${t.day.toString().padLeft(2, '0')}.${t.month.toString().padLeft(2, '0')}.${t.year}';
}
