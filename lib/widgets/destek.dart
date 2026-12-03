import 'package:flutter/material.dart';

import '../models/sikayet.dart';
import '../screens/sikayet_detay.dart';
import '../services/api_service.dart';

/// "Ben de yaşıyorum" butonu: aynı sorunu yaşayan üye şikayeti destekler
/// (tekrar basınca geri alır).
class DestekButonu extends StatefulWidget {
  final int sikayetId;
  final int sayi;
  final bool destekledim;
  final bool kompakt;

  const DestekButonu({
    super.key,
    required this.sikayetId,
    required this.sayi,
    required this.destekledim,
    this.kompakt = false,
  });

  @override
  State<DestekButonu> createState() => _DestekButonuState();
}

class _DestekButonuState extends State<DestekButonu> {
  late int _sayi = widget.sayi;
  late bool _destekledim = widget.destekledim;
  bool _isleniyor = false;

  Future<void> _degistir() async {
    setState(() => _isleniyor = true);
    try {
      final d = await ApiService().destekle(widget.sikayetId, !_destekledim);
      if (!mounted) return;
      setState(() {
        _sayi = d.sayi;
        _destekledim = d.benDestekledim;
      });
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString().replaceFirst('Exception: ', ''))),
      );
    } finally {
      if (mounted) setState(() => _isleniyor = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final etiket = _destekledim ? 'Destekledin' : 'Ben de yaşıyorum';
    final ikon = Icon(
      _destekledim ? Icons.check_circle : Icons.front_hand_outlined,
      size: 18,
    );
    final buton = _destekledim
        ? FilledButton.icon(
            onPressed: _isleniyor ? null : _degistir,
            icon: ikon,
            label: Text(etiket),
          )
        : OutlinedButton.icon(
            onPressed: _isleniyor ? null : _degistir,
            icon: ikon,
            label: Text(etiket),
          );
    return Wrap(
      spacing: 10,
      runSpacing: 4,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        buton,
        Text(
          '$_sayi kişi destekledi',
          style: TextStyle(
            color: Colors.grey.shade700,
            fontSize: widget.kompakt ? 12 : 14,
          ),
        ),
      ],
    );
  }
}

/// Şikayet formunda hat ve kategori seçilince aynı sorunu bildiren açık
/// şikayetleri gösterir; kullanıcı yenisini yazmak yerine destekleyebilir.
class BenzerSikayetlerKarti extends StatefulWidget {
  final int? hatId;
  final String? kategori;
  final int? durakId;
  final double? latitude;
  final double? longitude;

  const BenzerSikayetlerKarti({
    super.key,
    required this.hatId,
    required this.kategori,
    this.durakId,
    this.latitude,
    this.longitude,
  });

  @override
  State<BenzerSikayetlerKarti> createState() => _BenzerSikayetlerKartiState();
}

class _BenzerSikayetlerKartiState extends State<BenzerSikayetlerKarti> {
  List<BenzerSikayet> _liste = [];
  int _istek = 0;

  @override
  void initState() {
    super.initState();
    _getir();
  }

  @override
  void didUpdateWidget(BenzerSikayetlerKarti eski) {
    super.didUpdateWidget(eski);
    if (eski.hatId != widget.hatId ||
        eski.kategori != widget.kategori ||
        eski.durakId != widget.durakId ||
        eski.latitude != widget.latitude ||
        eski.longitude != widget.longitude) {
      _getir();
    }
  }

  Future<void> _getir() async {
    final hatId = widget.hatId;
    final kategori = widget.kategori;
    final no = ++_istek;
    if (hatId == null || kategori == null) {
      if (_liste.isNotEmpty) setState(() => _liste = []);
      return;
    }
    try {
      final sonuc = await ApiService().getBenzerSikayetler(
        hatId: hatId,
        kategori: kategori,
        durakId: widget.durakId,
        latitude: widget.latitude,
        longitude: widget.longitude,
      );
      // Arada seçim değiştiyse eski yanıt yok sayılır.
      if (!mounted || no != _istek) return;
      setState(() => _liste = sonuc);
    } catch (_) {
      if (mounted && no == _istek) setState(() => _liste = []);
    }
  }

  Future<void> _ac(BenzerSikayet b) async {
    try {
      final Sikayet s = await ApiService().getComplaint(b.id);
      if (!mounted) return;
      await Navigator.push(
        context,
        MaterialPageRoute(builder: (_) => SikayetDetaySayfasi(sikayet: s)),
      );
      _getir();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString().replaceFirst('Exception: ', ''))),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_liste.isEmpty) return const SizedBox.shrink();
    return Container(
      margin: const EdgeInsets.only(bottom: 16),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: const Color(0xFFFFF8E6),
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: const Color(0xFFF0C36D)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Row(
            children: [
              Icon(Icons.info_outline, color: Color(0xFF8A5A00)),
              SizedBox(width: 8),
              Expanded(
                child: Text(
                  'Bu sorun daha önce bildirilmiş olabilir',
                  style: TextStyle(fontWeight: FontWeight.bold),
                ),
              ),
            ],
          ),
          const SizedBox(height: 6),
          const Text(
            'Sizinki de aynıysa yenisini yazmak yerine destekleyebilirsiniz; '
            'destek arttıkça şikayet personelin listesinde öne çıkar.',
            style: TextStyle(fontSize: 13),
          ),
          for (final b in _liste) ...[
            const SizedBox(height: 10),
            Material(
              color: Colors.white,
              borderRadius: BorderRadius.circular(8),
              child: InkWell(
                borderRadius: BorderRadius.circular(8),
                onTap: () => _ac(b),
                child: Padding(
                  padding: const EdgeInsets.all(10),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        b.baslik,
                        style: const TextStyle(
                          fontWeight: FontWeight.bold,
                          color: Color(0xFF1A4F9C),
                        ),
                      ),
                      Text(
                        [
                          b.konum,
                          b.durum,
                          if (b.tarih != null)
                            '${b.tarih!.day}.${b.tarih!.month}.${b.tarih!.year}',
                        ].whereType<String>().join(' · '),
                        style: TextStyle(
                          fontSize: 12,
                          color: Colors.grey.shade700,
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(b.aciklama, style: const TextStyle(fontSize: 13)),
                      const SizedBox(height: 6),
                      DestekButonu(
                        key: ValueKey('destek-${b.id}-${b.destekSayisi}'),
                        sikayetId: b.id,
                        sayi: b.destekSayisi,
                        destekledim: b.destekledimMi,
                        kompakt: true,
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }
}
