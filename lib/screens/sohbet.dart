import 'dart:async';

import 'package:flutter/material.dart';

import '../models/complaint_message.dart';
import '../services/api_service.dart';
import '../widgets/puan_karti.dart';
import '../widgets/sikayet_ozet_karti.dart';
import 'hazir_cevaplar.dart';

/// Bir şikayet için şikayet eden ile belediye personeli arasındaki sohbet.
/// Mesajlar birkaç saniyede bir otomatik yenilenir.
class SohbetSayfasi extends StatefulWidget {
  final int complaintId;
  final String baslik;

  /// true: belediye personeli görüyor, false: şikayet eden görüyor.
  final bool personelMi;

  /// Hesapsız misafirin takip kodu. Verilirse oturum yerine bu kodla yazışılır.
  final String? misafirToken;

  const SohbetSayfasi({
    super.key,
    required this.complaintId,
    required this.baslik,
    required this.personelMi,
    this.misafirToken,
  });

  @override
  State<SohbetSayfasi> createState() => _SohbetSayfasiState();
}

class _SohbetSayfasiState extends State<SohbetSayfasi>
    with WidgetsBindingObserver {
  static const _yenilemeSuresi = Duration(seconds: 4);

  final _api = ApiService();
  final _yazi = TextEditingController();
  final _kaydirma = ScrollController();

  final List<ComplaintMessage> _mesajlar = [];
  ComplaintSummary? _ozet;
  Timer? _zamanlayici;
  bool _ilkYukleme = true;
  bool _gonderiliyor = false;
  bool _yenileniyor = false;
  String? _hata;

  int get _sonId => _mesajlar.isEmpty ? 0 : _mesajlar.last.id;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _yenile();
    _zamanlayici = Timer.periodic(_yenilemeSuresi, (_) => _yenile());
  }

  @override
  void dispose() {
    _zamanlayici?.cancel();
    WidgetsBinding.instance.removeObserver(this);
    _yazi.dispose();
    _kaydirma.dispose();
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) _yenile();
  }

  // Yalnızca yeni mesajları getirir.
  Future<void> _yenile() async {
    if (_yenileniyor || !mounted) return;
    if (WidgetsBinding.instance.lifecycleState != AppLifecycleState.resumed &&
        !_ilkYukleme) {
      return;
    }
    _yenileniyor = true;
    try {
      final yeni = await _api.getMessages(
        widget.complaintId,
        afterId: _sonId,
        misafirToken: widget.misafirToken,
      );
      if (!mounted) return;
      setState(() {
        _hata = null;
        _ilkYukleme = false;
        _ozet = yeni.complaint ?? _ozet;
        _ekle(yeni.messages);
      });
      if (yeni.messages.isNotEmpty) _alta();
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _ilkYukleme = false;
        _hata = e.toString().replaceFirst('Exception: ', '');
      });
    } finally {
      _yenileniyor = false;
    }
  }

  void _ekle(List<ComplaintMessage> liste) {
    final mevcut = _mesajlar.map((m) => m.id).toSet();
    _mesajlar.addAll(liste.where((m) => !mevcut.contains(m.id)));
    _mesajlar.sort((a, b) => a.id.compareTo(b.id));
  }

  void _alta() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_kaydirma.hasClients) {
        _kaydirma.animateTo(
          _kaydirma.position.maxScrollExtent,
          duration: const Duration(milliseconds: 250),
          curve: Curves.easeOut,
        );
      }
    });
  }

  Future<void> _gonder() async {
    final metin = _yazi.text.trim();
    if (metin.isEmpty || _gonderiliyor) return;

    setState(() {
      _gonderiliyor = true;
      _hata = null;
    });
    try {
      final mesaj = await _api.sendMessage(
        widget.complaintId,
        metin,
        misafirToken: widget.misafirToken,
      );
      if (!mounted) return;
      _yazi.clear();
      setState(() => _ekle([mesaj]));
      _alta();
    } catch (e) {
      if (!mounted) return;
      setState(() => _hata = e.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => _gonderiliyor = false);
    }
  }

  Future<void> _hazirCevapSec() async {
    final secilen = await showModalBottomSheet<String>(
      context: context,
      isScrollControlled: true,
      builder: (context) => SafeArea(
        child: ListView(
          shrinkWrap: true,
          padding: const EdgeInsets.symmetric(vertical: 8),
          children: [
            const Padding(
              padding: EdgeInsets.fromLTRB(16, 8, 16, 8),
              child: Text(
                'Hazır cevaplar',
                style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
              ),
            ),
            for (final cevap in hazirCevaplar)
              ListTile(
                leading: const Icon(Icons.reply_outlined),
                title: Text(cevap),
                onTap: () => Navigator.pop(context, cevap),
              ),
          ],
        ),
      ),
    );
    if (secilen == null || !mounted) return;
    // Varsa yazılmakta olan metne eklenir, yoksa kutuya yazılır.
    final mevcut = _yazi.text.trim();
    _yazi.text = mevcut.isEmpty ? secilen : '$mevcut $secilen';
    _yazi.selection = TextSelection.collapsed(offset: _yazi.text.length);
  }

  String _saat(DateTime? t) {
    if (t == null) return '';
    final bugun = DateTime.now();
    final saat =
        '${t.hour.toString().padLeft(2, '0')}:${t.minute.toString().padLeft(2, '0')}';
    if (t.year == bugun.year && t.month == bugun.month && t.day == bugun.day) {
      return saat;
    }
    return '${t.day.toString().padLeft(2, '0')}.${t.month.toString().padLeft(2, '0')} $saat';
  }

  @override
  Widget build(BuildContext context) {
    final renk = Theme.of(context).colorScheme;

    return Scaffold(
      appBar: AppBar(
        title: Text(
          widget.baslik,
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
        ),
      ),
      body: Column(
        children: [
          // Hangi şikayet hakkında yazışıldığı üstte sabit durur.
          if (_ozet != null) SikayetOzetKarti(sikayet: _ozet!),
          Container(
            width: double.infinity,
            color: renk.secondaryContainer,
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
            child: Text(
              widget.personelMi
                  ? 'Şikayet sahibiyle bu şikayet hakkında yazışıyorsun.'
                  : 'Moderatörle bu şikayet hakkında yazışabilirsin.',
              style: const TextStyle(fontSize: 13),
            ),
          ),
          Expanded(
            child: _ilkYukleme
                ? const Center(child: CircularProgressIndicator())
                : _mesajlar.isEmpty
                ? Center(
                    child: Padding(
                      padding: const EdgeInsets.all(24),
                      child: Text(
                        _hata ?? 'Henüz mesaj yok. İlk mesajı sen yaz.',
                        textAlign: TextAlign.center,
                      ),
                    ),
                  )
                : ListView.builder(
                    controller: _kaydirma,
                    padding: const EdgeInsets.all(12),
                    itemCount: _mesajlar.length,
                    itemBuilder: (context, i) => _balon(_mesajlar[i], renk),
                  ),
          ),
          if (_hata != null && _mesajlar.isNotEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 14),
              child: Text(_hata!, style: const TextStyle(color: Colors.red)),
            ),
          // Şikayet sahibi, karşılıklı mesajlaşmadan sonra moderatöre puan verebilir.
          if (!widget.personelMi)
            PuanKarti(
              complaintId: widget.complaintId,
              mesajSayisi: _mesajlar.length,
            ),
          SafeArea(
            top: false,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(10, 6, 10, 8),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  // Personel için hazır cevaplar: seçilen metin kutuya yazılır.
                  if (widget.personelMi)
                    IconButton(
                      tooltip: 'Hazır cevaplar',
                      onPressed: _hazirCevapSec,
                      icon: const Icon(Icons.quickreply_outlined),
                    ),
                  Expanded(
                    child: TextField(
                      controller: _yazi,
                      minLines: 1,
                      maxLines: 4,
                      maxLength: 1000,
                      textInputAction: TextInputAction.newline,
                      decoration: const InputDecoration(
                        hintText: 'Mesajını yaz...',
                        counterText: '',
                        border: OutlineInputBorder(),
                        isDense: true,
                      ),
                    ),
                  ),
                  const SizedBox(width: 8),
                  IconButton.filled(
                    tooltip: 'Gönder',
                    onPressed: _gonderiliyor ? null : _gonder,
                    icon: _gonderiliyor
                        ? const SizedBox(
                            width: 18,
                            height: 18,
                            child: CircularProgressIndicator(strokeWidth: 2),
                          )
                        : const Icon(Icons.send),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _balon(ComplaintMessage m, ColorScheme renk) {
    final benim = m.isMine;
    return Align(
      alignment: benim ? Alignment.centerRight : Alignment.centerLeft,
      child: Container(
        margin: const EdgeInsets.symmetric(vertical: 4),
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
        constraints: BoxConstraints(
          maxWidth: MediaQuery.of(context).size.width * 0.78,
        ),
        decoration: BoxDecoration(
          color: benim ? renk.primaryContainer : renk.surfaceContainerHighest,
          borderRadius: BorderRadius.circular(14),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (!benim)
              Text(
                m.senderName,
                style: const TextStyle(
                  fontSize: 11,
                  fontWeight: FontWeight.w600,
                ),
              ),
            Text(m.body),
            const SizedBox(height: 2),
            Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  _saat(m.createdAt),
                  style: const TextStyle(fontSize: 10, color: Colors.grey),
                ),
                if (benim) ...[
                  const SizedBox(width: 4),
                  Icon(
                    m.readAt != null ? Icons.done_all : Icons.done,
                    size: 14,
                    color: m.readAt != null ? Colors.blue : Colors.grey,
                  ),
                ],
              ],
            ),
          ],
        ),
      ),
    );
  }
}
