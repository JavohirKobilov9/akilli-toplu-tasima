import 'package:flutter/material.dart';

import '../models/sikayet.dart';
import '../services/api_service.dart';
import '../widgets/sikayet_arama.dart';
import '../widgets/taslak_banner.dart';
import 'sohbet.dart';
import 'sikayet_detay.dart';

class SikayetlerimSayfasi extends StatefulWidget {
  const SikayetlerimSayfasi({super.key});

  @override
  State<SikayetlerimSayfasi> createState() => _SikayetlerimSayfasiState();
}

class _SikayetlerimSayfasiState extends State<SikayetlerimSayfasi> {
  final ApiService _apiService = ApiService();

  late Future<List<Sikayet>> _sikayetler;

  // Belediyeden gelen okunmamış mesaj sayıları: {şikayetId: sayı}
  Map<int, int> _okunmamis = {};

  @override
  void initState() {
    super.initState();

    _sikayetler = _apiService.getMyComplaints();
    _okunmamisYukle();
  }

  void _yenile() {
    setState(() {
      _sikayetler = _apiService.getMyComplaints();
    });
    _okunmamisYukle();
  }

  Future<void> _okunmamisYukle() async {
    try {
      final sayilar = await _apiService.getUnreadMessageCounts();
      if (mounted) setState(() => _okunmamis = sayilar);
    } catch (_) {
      // Rozet gösterilemezse liste yine çalışır.
    }
  }

  Future<void> _mesajlaraGit(Sikayet sikayet) async {
    await Navigator.push(
      context,
      MaterialPageRoute(
        builder: (context) => SohbetSayfasi(
          complaintId: sikayet.id,
          baslik: sikayet.baslik,
          personelMi: false,
        ),
      ),
    );
    if (mounted) _okunmamisYukle();
  }

  Future<void> _detayaGit(Sikayet sikayet) async {
    await Navigator.push(
      context,
      MaterialPageRoute(
        builder: (context) => SikayetDetaySayfasi(sikayet: sikayet),
      ),
    );

    if (!mounted) return;

    _yenile();
  }

  Future<void> _sikayetSil(Sikayet sikayet) async {
    final onay = await showDialog<bool>(
      context: context,
      builder: (context) {
        return AlertDialog(
          title: const Text('Şikayeti Sil'),
          content: const Text(
            'Bu şikayeti silmek istediğinizden '
            'emin misiniz?\n\n'
            'Bu işlem geri alınamaz.',
          ),
          actions: [
            TextButton(
              onPressed: () {
                Navigator.pop(context, false);
              },
              child: const Text('Vazgeç'),
            ),
            FilledButton(
              onPressed: () {
                Navigator.pop(context, true);
              },
              child: const Text('Sil'),
            ),
          ],
        );
      },
    );

    if (onay != true) return;

    try {
      await _apiService.deleteComplaint(sikayet.id);

      if (!mounted) return;

      _yenile();

      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Şikayet başarıyla silindi.')),
      );
    } catch (e) {
      if (!mounted) return;

      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text('Şikayet silinemedi: $e')));
    }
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

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Şikayetlerim'),
        actions: [
          IconButton(onPressed: _yenile, icon: const Icon(Icons.refresh)),
        ],
      ),
      body: Column(
        children: [
          // İnternet yokken kaydedilen taslaklar burada gösterilir.
          TaslakBanner(onSent: _yenile),
          Expanded(child: _liste()),
        ],
      ),
    );
  }

  String _arama = '';
  String _durumFiltresi = 'Tümü';

  Widget _filtreAlani(int sonucSayisi) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SikayetAramaKutusu(onChanged: (v) => setState(() => _arama = v)),
          const SizedBox(height: 8),
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: Row(
              children: [
                for (final durum in const [
                  'Tümü',
                  'Beklemede',
                  'İnceleniyor',
                  'Çözüldü',
                  'Reddedildi',
                ])
                  Padding(
                    padding: const EdgeInsets.only(right: 8),
                    child: ChoiceChip(
                      label: Text(durum),
                      selected: _durumFiltresi == durum,
                      onSelected: (_) => setState(() => _durumFiltresi = durum),
                    ),
                  ),
              ],
            ),
          ),
          if (sonucSayisi == 0)
            const Padding(
              padding: EdgeInsets.only(top: 16),
              child: Center(child: Text('Bu filtrelerde şikayet bulunamadı.')),
            ),
        ],
      ),
    );
  }

  Widget _liste() {
    return FutureBuilder<List<Sikayet>>(
      future: _sikayetler,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator());
        }

        if (snapshot.hasError) {
          return const Center(
            child: Text('Şikayetler yüklenirken hata oluştu.'),
          );
        }

        final tumu = snapshot.data ?? [];

        if (tumu.isEmpty) {
          return const Center(child: Text('Henüz şikayetiniz bulunmuyor.'));
        }

        // Arama ve durum filtresi (çözülenler burada durur, herkese açık listelerden çıkar).
        final sikayetler = tumu
            .where(
              (s) =>
                  (_durumFiltresi == 'Tümü' || s.durum == _durumFiltresi) &&
                  sikayetAramaEslesir(s, _arama),
            )
            .toList();

        return RefreshIndicator(
          onRefresh: () async {
            _yenile();
          },
          child: ListView.builder(
            padding: const EdgeInsets.all(16),
            itemCount: sikayetler.length + 1,
            itemBuilder: (context, index) {
              if (index == 0) return _filtreAlani(sikayetler.length);
              final sikayet = sikayetler[index - 1];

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
                                sikayet.durum,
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

                        Text(
                          sikayet.aciklama,
                          maxLines: 3,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(color: Colors.grey),
                        ),

                        const SizedBox(height: 12),

                        Wrap(
                          spacing: 8,
                          runSpacing: 8,
                          children: [
                            Chip(label: Text(sikayet.kategori)),
                            Chip(label: Text('Hat ${sikayet.hat}')),
                            if (sikayet.durak.isNotEmpty)
                              Chip(label: Text(sikayet.durak)),
                            if (sikayet.cozumPuani != null)
                              Chip(label: Text('★ ${sikayet.cozumPuani}/5')),
                            // Personel çözüm bildirdi; şikayet edenin onayı bekleniyor.
                            if (sikayet.durum == 'Çözüldü' &&
                                sikayet.cozumDurumu == 'pending')
                              Chip(
                                avatar: const Icon(Icons.hourglass_top, size: 16),
                                label: const Text('Onayınız bekleniyor'),
                                backgroundColor: Colors.orange.shade100,
                              ),
                          ],
                        ),

                        const SizedBox(height: 10),

                        Row(
                          children: [
                            Expanded(
                              child: Text(
                                'Tarih: '
                                '${sikayet.tarih.day}.'
                                '${sikayet.tarih.month}.'
                                '${sikayet.tarih.year}',
                                style: const TextStyle(
                                  fontSize: 12,
                                  color: Colors.grey,
                                ),
                              ),
                            ),

                            TextButton.icon(
                              onPressed: () => _mesajlaraGit(sikayet),
                              icon: Badge(
                                isLabelVisible:
                                    (_okunmamis[sikayet.id] ?? 0) > 0,
                                label: Text('${_okunmamis[sikayet.id] ?? 0}'),
                                child: const Icon(Icons.chat_bubble_outline),
                              ),
                              label: const Text('Mesajlar'),
                            ),

                            TextButton.icon(
                              onPressed: () {
                                _sikayetSil(sikayet);
                              },
                              icon: const Icon(
                                Icons.delete_outline,
                                color: Colors.red,
                              ),
                              label: const Text(
                                'Sil',
                                style: TextStyle(color: Colors.red),
                              ),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ),
              );
            },
          ),
        );
      },
    );
  }
}
