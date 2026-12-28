import 'package:flutter/material.dart';

import '../models/sikayet.dart';
import '../services/api_service.dart';
import 'sohbet.dart';

const _onEk = 'Asistan talebi: ';

/// "3 sa 20 dk", "2 gün 4 sa" gibi bekleme süresi.
String beklemeMetni(DateTime baslangic, DateTime simdi) {
  final dakika = simdi.difference(baslangic).inMinutes;
  if (dakika < 60) return '${dakika < 0 ? 0 : dakika} dk';
  final saat = dakika ~/ 60;
  if (saat < 24) return '$saat sa ${dakika % 60} dk';
  return '${saat ~/ 24} gün ${saat % 24} sa';
}

bool talepAcikMi(Sikayet s) => s.durum == 'Beklemede' || s.durum == 'İnceleniyor';

/// Açık talepler önce, en uzun bekleyen en üstte; kapananlar sonra, yeniden eskiye.
List<Sikayet> taleplerSirala(List<Sikayet> liste) {
  final kopya = [...liste];
  kopya.sort((a, b) {
    final acikA = talepAcikMi(a), acikB = talepAcikMi(b);
    if (acikA != acikB) return acikA ? -1 : 1;
    return acikA ? a.tarih.compareTo(b.tarih) : b.tarih.compareTo(a.tarih);
  });
  return kopya;
}

/// Asistandan "yetkili ile iletişime geç" ile gelen talepler: cevap bekleyen kişiler.
class AsistanTalepleriSayfasi extends StatefulWidget {
  final ApiService? api;

  const AsistanTalepleriSayfasi({super.key, this.api});

  @override
  State<AsistanTalepleriSayfasi> createState() => _AsistanTalepleriSayfasiState();
}

class _AsistanTalepleriSayfasiState extends State<AsistanTalepleriSayfasi> {
  late final ApiService _api = widget.api ?? ApiService();
  List<Sikayet>? _talepler;
  String? _hata;

  @override
  void initState() {
    super.initState();
    _yukle();
  }

  Future<void> _yukle() async {
    try {
      final liste = await _api.getAsistanTalepleri();
      if (!mounted) return;
      setState(() {
        _talepler = taleplerSirala(liste);
        _hata = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _talepler ??= [];
        _hata = e.toString().replaceFirst('Exception: ', '');
      });
    }
  }

  Future<void> _ac(Sikayet s) async {
    await Navigator.push(
      context,
      MaterialPageRoute<void>(
        builder: (_) => SohbetSayfasi(
          complaintId: s.id,
          baslik: s.baslik,
          personelMi: true,
        ),
      ),
    );
    if (mounted) _yukle();
  }

  Future<void> _kapat(Sikayet s) async {
    final not = TextEditingController(
      text: 'Talebiniz yanıtlanmıştır. İlginiz için teşekkür ederiz.',
    );
    final onay = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Talebi kapat'),
        content: TextField(
          controller: not,
          maxLength: 500,
          minLines: 2,
          maxLines: 4,
          decoration: const InputDecoration(
            labelText: 'Kapanış notu (kullanıcıya gösterilir)',
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Vazgeç'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Kapat'),
          ),
        ],
      ),
    );
    if (onay != true || not.text.trim().length < 3) return;
    try {
      await _api.asistanTalebiniKapat(s.id, not.text.trim());
      if (!mounted) return;
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(const SnackBar(content: Text('Talep kapatıldı.')));
      _yukle();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString().replaceFirst('Exception: ', ''))),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final liste = _talepler;
    final simdi = DateTime.now();
    return Scaffold(
      appBar: AppBar(
        title: const Text('Asistan Talepleri'),
        actions: [
          IconButton(
            tooltip: 'Yenile',
            onPressed: _yukle,
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: _yukle,
        child: ListView(
          padding: const EdgeInsets.all(12),
          children: [
            if (_hata != null)
              Card(
                color: Colors.red.shade50,
                child: Padding(padding: const EdgeInsets.all(12), child: Text(_hata!)),
              ),
            if (liste == null)
              const Center(child: Padding(padding: EdgeInsets.all(24), child: CircularProgressIndicator())),
            if (liste != null && liste.isEmpty && _hata == null)
              const Padding(
                padding: EdgeInsets.all(24),
                child: Center(child: Text('Asistandan gelen talep yok.')),
              ),
            for (final s in liste ?? const <Sikayet>[])
              Card(
                child: ListTile(
                  onTap: () => _ac(s),
                  title: Text(
                    s.baslik.startsWith(_onEk) ? s.baslik.substring(_onEk.length) : s.baslik,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                  ),
                  subtitle: Text(
                    '${s.kullaniciAdi} · ${s.durum}\n'
                    '${talepAcikMi(s) ? '${beklemeMetni(s.tarih, simdi)} bekliyor' : 'Kapandı'}',
                  ),
                  isThreeLine: true,
                  trailing: talepAcikMi(s)
                      ? IconButton(
                          tooltip: 'Talebi kapat',
                          onPressed: () => _kapat(s),
                          icon: const Icon(Icons.check_circle_outline),
                        )
                      : const Icon(Icons.done_all, color: Colors.green),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
