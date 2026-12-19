import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../models/asistan.dart';
import '../services/api_service.dart';
import '../utils/kurum.dart';
import '../widgets/giris_gerekli.dart';
import 'mesaj_kutusu.dart';

class _Mesaj {
  final bool asistan;
  final String metin;
  final AsistanBaglantisi? baglanti;
  final int? kayitNo;
  bool? oy;
  // Altında "Yetkili ile iletişime geç" butonu çıkar; kullanılınca kapanır.
  bool teklif;
  bool kullanildi = false;

  _Mesaj(
    this.asistan,
    this.metin, [
    this.baglanti,
    this.kayitNo,
    this.teklif = false,
  ]);
}

/// Akıllı Taşıt Asistanı: hat, sefer, şikayet süreci ve iletişim sorularını
/// sunucudaki kendi verimizle yanıtlar (web sitesindekiyle aynı asistan).
class AsistanSayfasi extends StatefulWidget {
  /// Giriş yapmadan göz atma modunda şikayet formu yerine giriş istenir.
  final bool misafir;

  /// Testlerde sahte servis verilebilir.
  final ApiService? api;

  const AsistanSayfasi({super.key, this.misafir = false, this.api});

  @override
  State<AsistanSayfasi> createState() => _AsistanSayfasiState();
}

class _AsistanSayfasiState extends State<AsistanSayfasi> {
  late final ApiService _api = widget.api ?? ApiService();
  final _girdi = TextEditingController();
  final _kaydirma = ScrollController();
  final List<_Mesaj> _mesajlar = [];

  List<String> _oneriler = [];
  Map<String, dynamic>? _baglam;
  bool _bekliyor = false;
  // Arka arkaya cevaplanamayan soru sayısı.
  int _kacirilan = 0;

  @override
  void initState() {
    super.initState();
    _sor('merhaba', goster: false);
  }

  @override
  void dispose() {
    _girdi.dispose();
    _kaydirma.dispose();
    super.dispose();
  }

  Future<void> _sor(String mesaj, {bool goster = true}) async {
    setState(() {
      if (goster) _mesajlar.add(_Mesaj(false, mesaj));
      _bekliyor = true;
      _oneriler = [];
    });
    _asagiKaydir();
    AsistanCevabi cevap;
    try {
      cevap = await _api.asistanSor(mesaj, baglam: _baglam);
      _baglam = cevap.baglam;
    } catch (_) {
      cevap = const AsistanCevabi(
        cevap:
            'Asistana şu an ulaşılamıyor. ${Kurum.ad}’ni ${Kurum.telefon} numarasından arayabilirsiniz.',
        oneriler: [],
      );
    }
    if (!mounted) return;
    _kacirilan = cevap.cevaplanamadi ? _kacirilan + 1 : 0;
    final teklif = _kacirilan >= 2 && cevap.baglanti?.eylem != 'handoff';
    setState(() {
      _mesajlar.add(
        _Mesaj(true, cevap.cevap, cevap.baglanti, cevap.kayitNo, teklif),
      );
      _oneriler = cevap.oneriler;
      _bekliyor = false;
    });
    _asagiKaydir();
  }

  void _asagiKaydir() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_kaydirma.hasClients) {
        _kaydirma.animateTo(
          _kaydirma.position.maxScrollExtent,
          duration: const Duration(milliseconds: 200),
          curve: Curves.easeOut,
        );
      }
    });
  }

  void _gonder() {
    final metin = _girdi.text.trim();
    if (metin.isEmpty || _bekliyor) return;
    _girdi.clear();
    _sor(metin);
  }

  void _yenile() {
    setState(() => _mesajlar.clear());
    _baglam = null;
    _kacirilan = 0;
    _sor('merhaba', goster: false);
  }

  /// Sohbeti özetiyle bir talebe çevirir; yetkili müsait olunca "Mesajlarım"dan yanıt yazar.
  Future<void> _yetkiliyeIlet(_Mesaj m) async {
    if (widget.misafir) {
      girisGerekliGoster(context);
      return;
    }
    setState(() {
      m.kullanildi = true;
      _bekliyor = true;
    });
    final sorular = _mesajlar.where((x) => !x.asistan).toList();
    final soru = sorular.isEmpty
        ? 'Yetkiliyle görüşmek istiyorum'
        : sorular.last.metin;
    final sohbet = _mesajlar
        .skip(_mesajlar.length > 8 ? _mesajlar.length - 8 : 0)
        .map(
          (x) => {
            'from': x.asistan ? 'bot' : 'user',
            'text': x.metin.length > 600 ? x.metin.substring(0, 600) : x.metin,
          },
        )
        .toList();
    try {
      final (_, mevcut) = await _api.asistanYetkiliyeIlet(
        soru: soru,
        sohbet: sohbet,
        hatKodu: _baglam?['line']?.toString(),
      );
      if (!mounted) return;
      setState(() {
        _mesajlar.add(
          _Mesaj(
            true,
            '${mevcut ? 'Zaten açık bir talebiniz var; yeni sorunuzu ona ekledim. ' : 'Talebiniz yetkiliye iletildi. '}'
            'Yetkili müsait olduğunda size dönüş yapacak, beklemeniz yeterli. '
            'Yanıt gelince bildirim alırsınız; “Mesajlarım” bölümünden de okuyabilirsiniz.',
            const AsistanBaglantisi(
              etiket: 'Mesajlarım',
              href: '',
              eylem: 'messages',
            ),
          ),
        );
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        m.kullanildi = false;
        _mesajlar.add(
          _Mesaj(true, e.toString().replaceFirst('Exception: ', '')),
        );
      });
    } finally {
      if (mounted) setState(() => _bekliyor = false);
      _asagiKaydir();
    }
  }

  void _oyVer(_Mesaj m, bool isYaradi) {
    if (m.kayitNo == null || m.oy != null) return;
    setState(() {
      m.oy = isYaradi;
      // Cevap yetmediyse yetkiliye ulaşma seçeneği sunulur.
      if (!isYaradi) {
        _mesajlar.add(
          _Mesaj(
            true,
            'Cevap işinize yaramadıysa bir yetkiliyle iletişime geçebilirsiniz. '
            'Yetkili müsait olduğunda size dönüş yapar; beklemeniz yeterli.',
            null,
            null,
            true,
          ),
        );
      }
    });
    _api.asistanGeriBildirim(m.kayitNo!, isYaradi);
    _asagiKaydir();
  }

  Future<void> _baglantiyiAc(AsistanBaglantisi b) async {
    switch (b.eylem) {
      case 'create':
        if (widget.misafir) {
          girisGerekliGoster(context);
          return;
        }
        await Navigator.pushNamed(
          context,
          '/sikayet-olustur',
          arguments: b.taslak,
        );
      case 'mine':
        if (widget.misafir) {
          girisGerekliGoster(context);
          return;
        }
        await Navigator.pushNamed(context, '/sikayetlerim');
      case 'handoff':
        break; // Buton olarak çizilir (_yetkiliyeIlet).
      case 'messages':
        await Navigator.push(
          context,
          MaterialPageRoute(
            builder: (_) => const MesajKutusuSayfasi(personelMi: false),
          ),
        );
      case 'login':
        await Navigator.pushNamed(context, '/giris');
      default:
        final uri = Uri.tryParse(b.href);
        if (uri != null) {
          await launchUrl(uri, mode: LaunchMode.externalApplication);
        }
    }
  }

  @override
  Widget build(BuildContext context) {
    final renk = Theme.of(context).colorScheme;
    return Scaffold(
      appBar: AppBar(
        title: const Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Akıllı Taşıt Asistanı',
              style: TextStyle(fontWeight: FontWeight.bold),
            ),
            Text(Kurum.ad, style: TextStyle(fontSize: 12)),
          ],
        ),
        actions: [
          IconButton(
            tooltip: 'Sohbeti yenile',
            onPressed: _yenile,
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      body: Column(
        children: [
          Expanded(
            child: ListView(
              controller: _kaydirma,
              padding: const EdgeInsets.all(16),
              children: [
                for (final m in _mesajlar) _balon(m, renk),
                if (_bekliyor)
                  _balon(_Mesaj(true, '● ● ●'), renk, yaziyor: true),
                if (!_bekliyor && _oneriler.isNotEmpty)
                  Wrap(
                    spacing: 8,
                    runSpacing: 4,
                    children: [
                      for (final o in _oneriler)
                        ActionChip(label: Text(o), onPressed: () => _sor(o)),
                    ],
                  ),
              ],
            ),
          ),
          SafeArea(
            top: false,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(12, 8, 12, 4),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: TextField(
                          controller: _girdi,
                          maxLength: 300,
                          textInputAction: TextInputAction.send,
                          onSubmitted: (_) => _gonder(),
                          decoration: const InputDecoration(
                            hintText: 'Sorunuzu yazın…',
                            counterText: '',
                            border: OutlineInputBorder(
                              borderRadius: BorderRadius.all(
                                Radius.circular(28),
                              ),
                            ),
                            contentPadding: EdgeInsets.symmetric(
                              horizontal: 18,
                              vertical: 12,
                            ),
                          ),
                        ),
                      ),
                      const SizedBox(width: 8),
                      IconButton.filled(
                        tooltip: 'Gönder',
                        onPressed: _bekliyor ? null : _gonder,
                        icon: const Icon(Icons.send),
                      ),
                    ],
                  ),
                  const SizedBox(height: 6),
                  Text(
                    'Asistan hata yapabilir. Acil durumlarda ${Kurum.acil}’yi arayın.',
                    style: TextStyle(fontSize: 11, color: Colors.grey.shade600),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _balon(_Mesaj m, ColorScheme renk, {bool yaziyor = false}) {
    final kullanici = !m.asistan;
    return Align(
      alignment: kullanici ? Alignment.centerRight : Alignment.centerLeft,
      child: Container(
        margin: const EdgeInsets.only(bottom: 10),
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
        constraints: BoxConstraints(
          maxWidth: MediaQuery.of(context).size.width * 0.82,
        ),
        decoration: BoxDecoration(
          color: kullanici ? renk.primary : Colors.white,
          border: kullanici ? null : Border.all(color: Colors.grey.shade300),
          borderRadius: BorderRadius.circular(16),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              m.metin,
              semanticsLabel: yaziyor ? 'Yazıyor' : null,
              style: TextStyle(
                color: kullanici ? Colors.white : Colors.black87,
                height: 1.4,
              ),
            ),
            if (m.asistan && m.kayitNo != null)
              Padding(
                padding: const EdgeInsets.only(top: 6),
                child: m.oy == null
                    ? Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Text(
                            'İşe yaradı mı?',
                            style: TextStyle(
                              fontSize: 12,
                              color: Colors.grey.shade600,
                            ),
                          ),
                          IconButton(
                            tooltip: 'Evet, işe yaradı',
                            visualDensity: VisualDensity.compact,
                            iconSize: 18,
                            onPressed: () => _oyVer(m, true),
                            icon: const Icon(Icons.thumb_up_outlined),
                          ),
                          IconButton(
                            tooltip: 'Hayır, işe yaramadı',
                            visualDensity: VisualDensity.compact,
                            iconSize: 18,
                            onPressed: () => _oyVer(m, false),
                            icon: const Icon(Icons.thumb_down_outlined),
                          ),
                        ],
                      )
                    : Text(
                        'Geri bildiriminiz için teşekkürler.',
                        style: TextStyle(
                          fontSize: 12,
                          color: Colors.grey.shade600,
                        ),
                      ),
              ),
            if (m.asistan &&
                !m.kullanildi &&
                (m.teklif || m.baglanti?.eylem == 'handoff'))
              Padding(
                padding: const EdgeInsets.only(top: 8),
                child: FilledButton(
                  style: FilledButton.styleFrom(
                    backgroundColor: const Color(0xFFFFB23F),
                    foregroundColor: const Color(0xFF142C4D),
                  ),
                  onPressed: _bekliyor ? null : () => _yetkiliyeIlet(m),
                  child: const Text('Yetkili ile iletişime geç'),
                ),
              ),
            if (m.baglanti != null && m.baglanti!.eylem != 'handoff')
              Padding(
                padding: const EdgeInsets.only(top: 8),
                child: FilledButton.tonal(
                  onPressed: () => _baglantiyiAc(m.baglanti!),
                  child: Text(m.baglanti!.etiket),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
