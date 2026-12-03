import 'package:flutter/material.dart';

import '../services/api_service.dart';

const _sozler = ['', 'Çok kötü', 'Kötü', 'Orta', 'İyi', 'Çok iyi'];

/// Sohbette "Moderatörü değerlendir" kartı. Karşılıklı mesajlaşma yoksa görünmez.
class PuanKarti extends StatefulWidget {
  final int complaintId;

  /// Mesaj sayısı; değişince puanlama hakkı yeniden sorulur.
  final int mesajSayisi;

  const PuanKarti({
    super.key,
    required this.complaintId,
    required this.mesajSayisi,
  });

  @override
  State<PuanKarti> createState() => _PuanKartiState();
}

class _PuanKartiState extends State<PuanKarti> {
  PuanDurumu? _durum;

  @override
  void initState() {
    super.initState();
    _getir();
  }

  @override
  void didUpdateWidget(PuanKarti eski) {
    super.didUpdateWidget(eski);
    if (eski.mesajSayisi != widget.mesajSayisi) _getir();
  }

  Future<void> _getir() async {
    try {
      final durum = await ApiService().getPuanDurumu(widget.complaintId);
      if (mounted) setState(() => _durum = durum);
    } catch (_) {
      // Puan bilgisi alınamazsa sohbet etkilenmez; kart gösterilmez.
    }
  }

  Future<void> _puanla() async {
    final durum = _durum;
    if (durum == null) return;
    final yeni = await showModalBottomSheet<PuanDurumu>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (context) =>
          _PuanFormu(complaintId: widget.complaintId, durum: durum),
    );
    if (yeni == null || !mounted) return;
    setState(() => _durum = yeni);
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(content: Text('Teşekkürler, puanın kaydedildi.')),
    );
  }

  @override
  Widget build(BuildContext context) {
    final durum = _durum;
    if (durum == null || !durum.puanVerilebilir) return const SizedBox.shrink();
    final puan = durum.puan;
    return Container(
      margin: const EdgeInsets.fromLTRB(10, 4, 10, 0),
      padding: const EdgeInsets.fromLTRB(12, 4, 4, 4),
      decoration: BoxDecoration(
        color: Colors.amber.shade50,
        border: Border.all(color: Colors.amber.shade300),
        borderRadius: BorderRadius.circular(10),
      ),
      child: Row(
        children: [
          Expanded(
            child: Text(
              puan == null
                  ? '${durum.moderatorAdi} ile görüşmen nasıldı?'
                  : 'Puanın: ${'★' * puan}${'☆' * (5 - puan)}',
              style: const TextStyle(fontSize: 13),
            ),
          ),
          TextButton(
            onPressed: _puanla,
            child: Text(puan == null ? 'Puan ver' : 'Değiştir'),
          ),
        ],
      ),
    );
  }
}

class _PuanFormu extends StatefulWidget {
  final int complaintId;
  final PuanDurumu durum;

  const _PuanFormu({required this.complaintId, required this.durum});

  @override
  State<_PuanFormu> createState() => _PuanFormuState();
}

class _PuanFormuState extends State<_PuanFormu> {
  late int _puan = widget.durum.puan ?? 0;
  late final _yorum = TextEditingController(text: widget.durum.yorum ?? '');
  bool _gonderiliyor = false;
  String? _hata;

  @override
  void dispose() {
    _yorum.dispose();
    super.dispose();
  }

  Future<void> _gonder() async {
    if (_puan < 1) {
      setState(() => _hata = 'Bir puan seçin.');
      return;
    }
    setState(() {
      _gonderiliyor = true;
      _hata = null;
    });
    try {
      final yeni = await ApiService().puanVer(
        widget.complaintId,
        puan: _puan,
        yorum: _yorum.text.trim(),
      );
      if (mounted) Navigator.pop(context, yeni);
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _gonderiliyor = false;
        _hata = e.toString().replaceFirst('Exception: ', '');
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final rozetler = widget.durum.rozetler;
    return SingleChildScrollView(
      padding: EdgeInsets.fromLTRB(
        20,
        0,
        20,
        20 + MediaQuery.of(context).viewInsets.bottom,
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            '${widget.durum.moderatorAdi} ile görüşmeni değerlendir',
            style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
          ),
          if (rozetler.isNotEmpty) ...[
            const SizedBox(height: 8),
            Wrap(
              spacing: 6,
              runSpacing: 6,
              children: [for (final r in rozetler) Chip(label: Text('🏅 $r'))],
            ),
          ],
          const SizedBox(height: 8),
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              for (var n = 1; n <= 5; n++)
                IconButton(
                  tooltip: '$n yıldız, ${_sozler[n]}',
                  iconSize: 38,
                  onPressed: () => setState(() {
                    _puan = n;
                    _hata = null;
                  }),
                  icon: Icon(
                    n <= _puan ? Icons.star : Icons.star_border,
                    color: Colors.amber.shade800,
                  ),
                ),
            ],
          ),
          Text(_sozler[_puan], textAlign: TextAlign.center),
          const SizedBox(height: 12),
          TextField(
            controller: _yorum,
            maxLines: 3,
            maxLength: 500,
            decoration: const InputDecoration(
              border: OutlineInputBorder(),
              hintText: 'İstersen kısa bir yorum yaz (isteğe bağlı)',
            ),
          ),
          if (_hata != null)
            Text(_hata!, style: const TextStyle(color: Colors.red)),
          const SizedBox(height: 8),
          FilledButton(
            onPressed: _gonderiliyor ? null : _gonder,
            child: Text(_gonderiliyor ? 'Gönderiliyor...' : 'Puanı Gönder'),
          ),
        ],
      ),
    );
  }
}
