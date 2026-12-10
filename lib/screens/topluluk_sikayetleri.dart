import 'package:flutter/material.dart';

import '../models/line.dart';
import '../models/sikayet.dart';
import '../services/api_service.dart';
import '../widgets/sikayet_arama.dart';
import '../widgets/sure_filtresi.dart';
import 'sikayet_detay.dart';
import 'sikayet_konum.dart';

class ToplulukSikayetleriSayfasi extends StatefulWidget {
  const ToplulukSikayetleriSayfasi({super.key});

  @override
  State<ToplulukSikayetleriSayfasi> createState() =>
      _ToplulukSikayetleriSayfasiState();
}

class _ToplulukSikayetleriSayfasiState
    extends State<ToplulukSikayetleriSayfasi> {
  final ApiService _apiService = ApiService();

  late Future<ToplulukSonucu> _sikayetler;

  // 'current' = Güncel, 'resolved' = Çözülenler
  String _sekme = 'current';
  // Güncelde eski ama çözülmemiş şikayetler kaybolmasın diye varsayılan "Tümü"dür.
  String _sure = 'all';

  bool get _cozulenler => _sekme == 'resolved';

  Future<ToplulukSonucu> _getir() =>
      _apiService.getToplulukSikayetleri(sekme: _sekme, sure: _sure);

  void _sekmeDegistir(String sekme) {
    if (sekme == _sekme) return;
    setState(() {
      _sekme = sekme;
      _sure = sekme == 'resolved' ? 'month' : 'all';
      _secilenHat = 'Tüm Hatlar';
      _sikayetler = _getir();
    });
  }

  void _sureDegistir(String sure) {
    if (sure == _sure) return;
    setState(() {
      _sure = sure;
      _sikayetler = _getir();
    });
  }

  String _tarih(DateTime t) =>
      '${t.day.toString().padLeft(2, '0')}.${t.month.toString().padLeft(2, '0')}.${t.year}';

  String _bosMetin(bool hatSecili) {
    final nerede = hatSecili ? 'bu hatta ' : '';
    final ne = _cozulenler ? 'çözülen şikayet' : 'şikayet';
    final zaman = sureCumlesi[_sure];
    return zaman == null
        ? 'Henüz $nerede$ne bulunmuyor.'
        : '$zaman $nerede$ne yok.';
  }

  Widget _ustKisim() {
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SegmentedButton<String>(
            segments: const [
              ButtonSegment(
                value: 'current',
                label: Text('Güncel'),
                icon: Icon(Icons.campaign_outlined),
              ),
              ButtonSegment(
                value: 'resolved',
                label: Text('Çözülenler'),
                icon: Icon(Icons.check_circle_outline),
              ),
            ],
            selected: {_sekme},
            onSelectionChanged: (s) => _sekmeDegistir(s.first),
          ),
          const SizedBox(height: 8),
          SureCipleri(secili: _sure, onChanged: _sureDegistir, tumuGizli: _cozulenler),
          if (_cozulenler)
            const Text(
              'Çözülen şikayetler 30 gün sonra arşive kaldırılır.',
              style: TextStyle(fontSize: 12, color: Colors.grey),
            ),
        ],
      ),
    );
  }

  Widget _ozetSatiri(ToplulukSonucu sonuc) {
    if (sonuc.sonOtuzGundeCozulen == 0) return const SizedBox.shrink();
    final ort = sonuc.ortalamaCozumGunu;
    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: Colors.green.shade50,
        borderRadius: BorderRadius.circular(10),
      ),
      child: Row(
        children: [
          Icon(Icons.verified_outlined, color: Colors.green.shade700),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              'Son 30 günde ${sonuc.sonOtuzGundeCozulen} şikayet çözüldü'
              '${ort == null ? '' : ' · ortalama ${ort.toStringAsFixed(1).replaceAll('.', ',').replaceAll(',0', '')} günde'}',
              style: TextStyle(
                color: Colors.green.shade800,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
        ],
      ),
    );
  }

  // Filtrede şikayeti olmayanlar dahil bütün hatlar gösterilir.
  List<Line> _tumHatlar = [];

  String _secilenHat = 'Tüm Hatlar';
  String _arama = '';

  @override
  void initState() {
    super.initState();
    _sikayetler = _getir();
    _hatlariGetir();
  }

  Future<void> _hatlariGetir() async {
    try {
      final hatlar = await _apiService.getLines();
      if (mounted) setState(() => _tumHatlar = hatlar);
    } catch (_) {
      // Hatlar alınamazsa filtre, listedeki şikayetlerin hatlarıyla çalışır.
    }
  }

  void _yenile() {
    setState(() {
      _sikayetler = _getir();
    });
    if (_tumHatlar.isEmpty) _hatlariGetir();
  }

  // Oturum yoksa ya da süresi dolduysa eski anahtar silinip giriş ekranına dönülür.
  Future<void> _girisYap() async {
    await _apiService.clearToken();
    if (!mounted) return;
    Navigator.pushNamedAndRemoveUntil(context, '/giris', (route) => false);
  }

  Widget _hataGorunumu(Object? hata) {
    final oturumHatasi = hata is OturumGerekli;
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(
              oturumHatasi ? Icons.lock_outline : Icons.cloud_off,
              size: 48,
              color: Colors.blueGrey,
            ),
            const SizedBox(height: 12),
            Text(
              oturumHatasi
                  ? 'Oturumunuz sona ermiş. Şikayetleri görmek için tekrar giriş yapın.'
                  : 'Şikayetler yüklenemedi. Bağlantınızı kontrol edip tekrar deneyin.',
              textAlign: TextAlign.center,
            ),
            const SizedBox(height: 16),
            FilledButton(
              onPressed: oturumHatasi ? _girisYap : _yenile,
              child: Text(oturumHatasi ? 'Giriş Yap' : 'Tekrar Dene'),
            ),
          ],
        ),
      ),
    );
  }

  Color _durumRengi(String durum) {
    switch (durum) {
      case 'İnceleniyor':
        return Colors.orange;
      case 'Çözüldü':
        return Colors.green;
      case 'Reddedildi':
        return Colors.red;
      default:
        return Colors.blueGrey;
    }
  }

  void _detayaGit(Sikayet sikayet) {
    Navigator.push(
      context,
      MaterialPageRoute(
        builder: (context) => SikayetDetaySayfasi(sikayet: sikayet),
      ),
    );
  }

  void _haritadaGoster(Sikayet sikayet) {
    if (sikayet.latitude == null || sikayet.longitude == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Bu şikayet için konum bilgisi bulunmuyor.'),
        ),
      );
      return;
    }

    Navigator.push(
      context,
      MaterialPageRoute(
        builder: (context) => SikayetKonumSayfasi(
          latitude: sikayet.latitude!,
          longitude: sikayet.longitude!,
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Topluluk Şikayetleri'),
        actions: [
          IconButton(onPressed: _yenile, icon: const Icon(Icons.refresh)),
        ],
      ),
      body: Column(
        children: [
          _ustKisim(),
          Expanded(child: _liste()),
        ],
      ),
    );
  }

  Widget _liste() {
    return FutureBuilder<ToplulukSonucu>(
      future: _sikayetler,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator());
        }

        if (snapshot.hasError) {
          return _hataGorunumu(snapshot.error);
        }

        final sonuc = snapshot.data!;
        final tumSikayetler = sonuc.sikayetler;

        final hatSayilari = <String, int>{};
        for (final sikayet in tumSikayetler) {
          if (sikayet.hat.trim().isEmpty) continue;
          hatSayilari.update(sikayet.hat, (n) => n + 1, ifAbsent: () => 1);
        }

        final hatlar = <String>{
          for (final hat in _tumHatlar) '${hat.code} - ${hat.name}',
          ...hatSayilari.keys,
        }.toList()..sort();

        final aktifHat =
            _secilenHat != 'Tüm Hatlar' && !hatlar.contains(_secilenHat)
            ? 'Tüm Hatlar'
            : _secilenHat;

        final hatFiltreli = aktifHat == 'Tüm Hatlar'
            ? tumSikayetler
            : tumSikayetler
                  .where((sikayet) => sikayet.hat == aktifHat)
                  .toList();

        final filtrelenmisSikayetler = hatFiltreli
            .where((s) => sikayetAramaEslesir(s, _arama))
            .toList();

        return RefreshIndicator(
          onRefresh: () async {
            _yenile();
          },
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              _ozetSatiri(sonuc),
              SikayetAramaKutusu(onChanged: (v) => setState(() => _arama = v)),
              const SizedBox(height: 12),
              DropdownButtonFormField<String>(
                initialValue: aktifHat,
                isExpanded: true,
                decoration: const InputDecoration(
                  labelText: 'Şikayetlerini görmek istediğiniz hat',
                  border: OutlineInputBorder(),
                  prefixIcon: Icon(Icons.filter_alt_outlined),
                ),
                items: [
                  const DropdownMenuItem(
                    value: 'Tüm Hatlar',
                    child: Text('Tüm Hatlar'),
                  ),
                  ...hatlar.map(
                    (hat) => DropdownMenuItem(
                      value: hat,
                      // Uzun hat adı kısalsa da şikayet sayısı görünür kalır.
                      child: Row(
                        children: [
                          Expanded(
                            child: Text(hat, overflow: TextOverflow.ellipsis),
                          ),
                          Text(' (${hatSayilari[hat] ?? 0})'),
                        ],
                      ),
                    ),
                  ),
                ],
                onChanged: (value) {
                  if (value == null) {
                    return;
                  }

                  setState(() {
                    _secilenHat = value;
                  });
                },
              ),

              const SizedBox(height: 10),
              if (filtrelenmisSikayetler.isNotEmpty)
                SonucSayisi(
                  sureSayiMetni(
                    filtrelenmisSikayetler.length,
                    _sure,
                    ne: _cozulenler ? 'çözülen şikayet' : 'şikayet',
                  ),
                ),
              const SizedBox(height: 6),

              if (filtrelenmisSikayetler.isEmpty)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 40),
                  child: Center(
                    child: Text(
                      _arama.trim().isNotEmpty
                          ? 'Bu filtrelerde şikayet bulunamadı.'
                          : _bosMetin(aktifHat != 'Tüm Hatlar'),
                      textAlign: TextAlign.center,
                    ),
                  ),
                )
              else
                ...filtrelenmisSikayetler.map((sikayet) {
                  return Card(
                    margin: const EdgeInsets.only(bottom: 14),
                    clipBehavior: Clip.antiAlias,
                    child: InkWell(
                      onTap: () {
                        _detayaGit(sikayet);
                      },
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              children: [
                                Expanded(
                                  child: Text(
                                    sikayet.baslik,
                                    style: const TextStyle(
                                      fontSize: 18,
                                      fontWeight: FontWeight.bold,
                                    ),
                                  ),
                                ),
                                Container(
                                  padding: const EdgeInsets.symmetric(
                                    horizontal: 10,
                                    vertical: 6,
                                  ),
                                  decoration: BoxDecoration(
                                    color: _durumRengi(sikayet.durum)
                                        .withValues(alpha: 0.12),
                                    borderRadius: BorderRadius.circular(20),
                                  ),
                                  child: Text(
                                    _cozulenler
                                        ? '✓ Çözüldü${sikayet.cozumGunu == null
                                              ? ''
                                              : sikayet.cozumGunu == 0
                                              ? ' · aynı gün'
                                              : ' · ${sikayet.cozumGunu} günde'}'
                                        : sikayet.durum,
                                    style: TextStyle(
                                      color: _durumRengi(sikayet.durum),
                                      fontWeight: FontWeight.bold,
                                      fontSize: 12,
                                    ),
                                  ),
                                ),
                              ],
                            ),

                            const SizedBox(height: 10),

                            Row(
                              children: [
                                const Icon(
                                  Icons.person_outline,
                                  size: 18,
                                  color: Colors.grey,
                                ),
                                const SizedBox(width: 6),
                                Expanded(
                                  child: Text(
                                    sikayet.kullaniciAdi,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(
                                      fontWeight: FontWeight.w600,
                                    ),
                                  ),
                                ),
                                Text(
                                  _cozulenler && sikayet.cozumTarihi != null
                                      ? 'Çözüldü: ${_tarih(sikayet.cozumTarihi!)}'
                                      : _tarih(sikayet.tarih.toLocal()),
                                  style: const TextStyle(
                                    fontSize: 12,
                                    color: Colors.grey,
                                  ),
                                ),
                              ],
                            ),

                            const SizedBox(height: 10),

                            Text(
                              sikayet.aciklama,
                              maxLines: 3,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(color: Colors.grey),
                            ),
                            if (sikayet.cozumPuani != null)
                              Text(
                                '★ ${sikayet.cozumPuani}/5',
                                style: TextStyle(
                                  color: Colors.amber.shade900,
                                  fontWeight: FontWeight.w600,
                                ),
                              ),

                            const SizedBox(height: 14),

                            Wrap(
                              spacing: 8,
                              runSpacing: 8,
                              children: [
                                Chip(
                                  avatar: const Icon(
                                    Icons.category_outlined,
                                    size: 18,
                                  ),
                                  label: Text(sikayet.kategori),
                                ),
                                Chip(
                                  avatar: const Icon(
                                    Icons.directions_bus_outlined,
                                    size: 18,
                                  ),
                                  label: Text('Hat ${sikayet.hat}'),
                                ),
                                Chip(
                                  avatar: const Icon(
                                    Icons.location_on_outlined,
                                    size: 18,
                                  ),
                                  label: Text(sikayet.durak),
                                ),
                              ],
                            ),

                            const SizedBox(height: 10),

                            if (sikayet.latitude != null &&
                                sikayet.longitude != null)
                              Align(
                                alignment: Alignment.centerLeft,
                                child: OutlinedButton.icon(
                                  onPressed: () {
                                    _haritadaGoster(sikayet);
                                  },
                                  icon: const Icon(Icons.map_outlined),
                                  label: const Text('Haritada Gör'),
                                ),
                              ),

                            const SizedBox(height: 6),

                            Row(
                              mainAxisAlignment: MainAxisAlignment.end,
                              children: [
                                const Icon(
                                  Icons.forum_outlined,
                                  size: 17,
                                  color: Colors.grey,
                                ),
                                const SizedBox(width: 5),
                                Text(
                                  _cozulenler
                                      ? 'Yorumları oku'
                                      : 'Yorumlar ve 👍 / 👎',
                                  style: const TextStyle(color: Colors.grey),
                                ),
                                const Icon(
                                  Icons.chevron_right,
                                  color: Colors.grey,
                                ),
                              ],
                            ),
                          ],
                        ),
                      ),
                    ),
                  );
                }),
            ],
          ),
        );
      },
    );
  }
}
