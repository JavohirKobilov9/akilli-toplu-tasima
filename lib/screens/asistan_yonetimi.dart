import 'package:flutter/material.dart';

import '../models/asistan_yonetim.dart';
import '../services/api_service.dart';

/// Başyönetici için asistan yönetimi: soru istatistikleri, cevaplanamayan sorular
/// ve belediyenin hazır cevapları (web panelindeki "Asistan" sekmesiyle aynı).
class AsistanYonetimiSayfasi extends StatefulWidget {
  final ApiService? api;

  const AsistanYonetimiSayfasi({super.key, this.api});

  @override
  State<AsistanYonetimiSayfasi> createState() => _AsistanYonetimiSayfasiState();
}

class _AsistanYonetimiSayfasiState extends State<AsistanYonetimiSayfasi> {
  late final ApiService _api = widget.api ?? ApiService();
  AsistanOzeti? _ozet;
  List<HazirAsistanCevabi>? _cevaplar;
  String? _hata;
  bool _mesgul = false;

  @override
  void initState() {
    super.initState();
    _yukle();
  }

  Future<void> _yukle() async {
    try {
      final ozet = await _api.asistanOzeti();
      final cevaplar = await _api.asistanHazirCevaplar();
      if (!mounted) return;
      setState(() {
        _ozet = ozet;
        _cevaplar = cevaplar;
        _hata = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _cevaplar ??= [];
        _hata = e.toString().replaceFirst('Exception: ', '');
      });
    }
  }

  Future<void> _calistir(Future<void> Function() islem, String tamam) async {
    setState(() => _mesgul = true);
    try {
      await islem();
      if (!mounted) return;
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(tamam)));
      await _yukle();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString().replaceFirst('Exception: ', ''))),
      );
    } finally {
      if (mounted) setState(() => _mesgul = false);
    }
  }

  /// Ekleme/düzenleme formu. Cevaplanamayan sorudan açılırsa soru forma taşınır.
  Future<void> _formAc({HazirAsistanCevabi? mevcut, String? soru}) async {
    final baslik = TextEditingController(
      text: mevcut?.baslik ?? (soru != null && soru.length > 100 ? soru.substring(0, 100) : soru ?? ''),
    );
    final anahtar = TextEditingController(
      text: mevcut?.anahtarlar ?? soru?.toLowerCase() ?? '',
    );
    final cevap = TextEditingController(text: mevcut?.cevap ?? '');
    var yayinda = mevcut?.yayinda ?? true;
    final anahtarForm = GlobalKey<FormState>();

    final kaydet = await showDialog<bool>(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, setLocal) => AlertDialog(
          title: Text(mevcut == null ? 'Hazır cevap ekle' : 'Hazır cevabı düzenle'),
          content: SingleChildScrollView(
            child: Form(
              key: anahtarForm,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  TextFormField(
                    controller: baslik,
                    maxLength: 100,
                    decoration: const InputDecoration(labelText: 'Başlık'),
                    validator: (v) =>
                        (v ?? '').trim().isEmpty ? 'Başlık girin.' : null,
                  ),
                  TextFormField(
                    controller: anahtar,
                    maxLength: 500,
                    decoration: const InputDecoration(
                      labelText: 'Anahtar sözcükler',
                      helperText: 'Virgülle ayırın: kayıp eşya, unuttum',
                    ),
                    validator: (v) => (v ?? '').trim().length < 3
                        ? 'En az bir anahtar sözcük girin.'
                        : null,
                  ),
                  TextFormField(
                    controller: cevap,
                    maxLength: 1000,
                    minLines: 3,
                    maxLines: 6,
                    decoration: const InputDecoration(labelText: 'Cevap'),
                    validator: (v) => (v ?? '').trim().length < 5
                        ? 'Cevap en az 5 karakter olmalı.'
                        : null,
                  ),
                  SwitchListTile(
                    contentPadding: EdgeInsets.zero,
                    title: const Text('Yayında'),
                    value: yayinda,
                    onChanged: (v) => setLocal(() => yayinda = v),
                  ),
                ],
              ),
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(context, false),
              child: const Text('Vazgeç'),
            ),
            FilledButton(
              onPressed: () {
                if (anahtarForm.currentState!.validate()) {
                  Navigator.pop(context, true);
                }
              },
              child: const Text('Kaydet'),
            ),
          ],
        ),
      ),
    );
    if (kaydet != true) return;
    final yeni = HazirAsistanCevabi(
      id: mevcut?.id,
      baslik: baslik.text.trim(),
      anahtarlar: anahtar.text.trim(),
      cevap: cevap.text.trim(),
      yayinda: yayinda,
    );
    await _calistir(
      () => _api.asistanCevapKaydet(yeni),
      mevcut == null ? 'Cevap eklendi.' : 'Cevap güncellendi.',
    );
  }

  Future<void> _sil(HazirAsistanCevabi c) async {
    final onay = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Hazır cevap silinsin mi?'),
        content: Text(c.baslik),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Vazgeç'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Sil'),
          ),
        ],
      ),
    );
    if (onay == true && c.id != null) {
      await _calistir(() => _api.asistanCevapSil(c.id!), 'Cevap silindi.');
    }
  }

  Widget _sayi(String etiket, String deger) => Expanded(
    child: Column(
      children: [
        Text(
          deger,
          style: const TextStyle(fontSize: 20, fontWeight: FontWeight.bold),
        ),
        Text(etiket, style: const TextStyle(fontSize: 11), textAlign: TextAlign.center),
      ],
    ),
  );

  Widget _sorular(String baslik, String ipucu, List<SoruOzeti> liste, {bool islemli = true}) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(baslik, style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
            Text(ipucu, style: TextStyle(fontSize: 12, color: Colors.grey.shade700)),
            const SizedBox(height: 8),
            if (liste.isEmpty) const Text('Kayıt yok.'),
            for (final q in liste)
              ListTile(
                contentPadding: EdgeInsets.zero,
                title: Text(q.soru),
                subtitle: Text('${q.adet} kez'),
                trailing: islemli
                    ? Wrap(
                        children: [
                          TextButton(
                            onPressed: _mesgul ? null : () => _formAc(soru: q.soru),
                            child: const Text('Cevap yaz'),
                          ),
                          TextButton(
                            onPressed: _mesgul
                                ? null
                                : () => _calistir(
                                    () => _api.asistanSoruKapat(q.norm),
                                    'Soru ele alındı olarak işaretlendi.',
                                  ),
                            child: const Text('Gerek yok'),
                          ),
                        ],
                      )
                    : null,
              ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final ozet = _ozet;
    final cevaplar = _cevaplar;
    return Scaffold(
      appBar: AppBar(
        title: const Text('Asistan Yönetimi'),
        actions: [
          IconButton(
            tooltip: 'Yenile',
            onPressed: _yukle,
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: _mesgul ? null : () => _formAc(),
        icon: const Icon(Icons.add),
        label: const Text('Hazır cevap'),
      ),
      body: RefreshIndicator(
        onRefresh: _yukle,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 90),
          children: [
            if (_hata != null)
              Card(
                color: Colors.red.shade50,
                child: Padding(padding: const EdgeInsets.all(12), child: Text(_hata!)),
              ),
            if (ozet == null && _hata == null)
              const Center(child: Padding(padding: EdgeInsets.all(24), child: CircularProgressIndicator())),
            if (ozet != null) ...[
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(14),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('Son ${ozet.gun} gün', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                      const SizedBox(height: 10),
                      Row(
                        children: [
                          _sayi('Sorulan soru', '${ozet.toplam}'),
                          _sayi('Cevaplanan', ozet.cevaplamaYuzdesi == null ? '-' : '%${ozet.cevaplamaYuzdesi}'),
                          _sayi('Cevaplanamayan', '${ozet.cevaplanamayan}'),
                          _sayi('Geri bildirim', '👍 ${ozet.olumlu}  👎 ${ozet.olumsuz}'),
                        ],
                      ),
                    ],
                  ),
                ),
              ),
              _sorular('Cevaplanamayan sorular', 'Asistanın anlayamadığı sorular. Sık sorulanlara hazır cevap yazın.', ozet.cevaplanamayanlar),
              _sorular('İşe yaramadı denen cevaplar', 'Kullanıcıların 👎 verdiği sorular.', ozet.isYaramayanlar),
              _sorular('En çok sorulanlar', 'Asistanın cevapladığı sık sorular.', ozet.sikSorulanlar, islemli: false),
            ],
            Card(
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text('Hazır cevaplar', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                    const SizedBox(height: 6),
                    if (cevaplar == null) const LinearProgressIndicator(),
                    if (cevaplar != null && cevaplar.isEmpty) const Text('Henüz hazır cevap eklenmedi.'),
                    for (final c in cevaplar ?? const <HazirAsistanCevabi>[])
                      ListTile(
                        contentPadding: EdgeInsets.zero,
                        title: Text(c.baslik),
                        subtitle: Text('${c.anahtarlar}\n${c.cevap}${c.yayinda ? '' : '\n(Kapalı)'}'),
                        isThreeLine: true,
                        trailing: Wrap(
                          children: [
                            IconButton(tooltip: 'Düzenle', onPressed: _mesgul ? null : () => _formAc(mevcut: c), icon: const Icon(Icons.edit_outlined)),
                            IconButton(tooltip: 'Sil', onPressed: _mesgul ? null : () => _sil(c), icon: const Icon(Icons.delete_outline)),
                          ],
                        ),
                      ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
