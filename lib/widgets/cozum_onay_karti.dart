import 'package:flutter/material.dart';

import '../services/api_service.dart';

/// "Sorun çözüldü mü?" kartı: personelin çözüm notunu gösterir, şikayet eden evet/hayır der.
/// Hesaplı kullanıcıda oturumla, misafirde [misafirToken] ile yanıtlanır.
class CozumOnayKarti extends StatefulWidget {
  final int complaintId;
  final String? cozumNotu;
  final String? misafirToken;

  /// Yanıt gönderildikten sonra; `evet` çözümün onaylandığını belirtir.
  final void Function(bool evet) onDone;

  const CozumOnayKarti({
    super.key,
    required this.complaintId,
    required this.cozumNotu,
    required this.onDone,
    this.misafirToken,
  });

  @override
  State<CozumOnayKarti> createState() => _CozumOnayKartiState();
}

class _CozumOnayKartiState extends State<CozumOnayKarti> {
  bool _gonderiliyor = false;
  String? _hata;

  Future<void> _yanitla(bool evet) async {
    String? yorum;
    if (!evet) {
      yorum = await _nedenSor();
      if (!mounted) return;
      // Pencere kapatılırsa (vazgeç) hiçbir şey gönderilmez.
      if (yorum == null) return;
    }

    setState(() {
      _gonderiliyor = true;
      _hata = null;
    });
    try {
      await ApiService().cozumeYanitVer(
        widget.complaintId,
        evet: evet,
        yorum: yorum,
        misafirToken: widget.misafirToken,
      );
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            evet
                ? 'Teşekkürler, şikayet kapatıldı.'
                : 'Şikayetin yeniden incelemeye alındı.',
          ),
        ),
      );
      widget.onDone(evet);
    } catch (e) {
      if (!mounted) return;
      setState(() => _hata = e.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => _gonderiliyor = false);
    }
  }

  // "Hayır" derse isteğe bağlı kısa bir açıklama alınır. Boş bırakılırsa '' döner.
  Future<String?> _nedenSor() {
    final controller = TextEditingController();
    return showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Sorun devam ediyor'),
        content: TextField(
          controller: controller,
          maxLines: 3,
          maxLength: 500,
          decoration: const InputDecoration(
            border: OutlineInputBorder(),
            hintText: 'İstersen ne olduğunu kısaca yaz (isteğe bağlı)',
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Vazgeç'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, controller.text),
            child: const Text('Yeniden aç'),
          ),
        ],
      ),
    ).whenComplete(controller.dispose);
  }

  @override
  Widget build(BuildContext context) {
    return Card(
      color: Colors.green.shade50,
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Row(
              children: [
                Icon(Icons.verified_outlined, color: Colors.green),
                SizedBox(width: 8),
                Expanded(
                  child: Text(
                    'Çözüm bildirildi — sorun çözüldü mü?',
                    style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                  ),
                ),
              ],
            ),
            if (widget.cozumNotu != null && widget.cozumNotu!.isNotEmpty) ...[
              const SizedBox(height: 10),
              Text('Belediye notu: ${widget.cozumNotu}'),
            ],
            const SizedBox(height: 6),
            const Text(
              'Yanıt vermezsen şikayet 7 gün sonra kendiliğinden kapanır.',
              style: TextStyle(fontSize: 12, color: Colors.black54),
            ),
            if (_hata != null) ...[
              const SizedBox(height: 8),
              Text(_hata!, style: const TextStyle(color: Colors.red)),
            ],
            const SizedBox(height: 12),
            Row(
              children: [
                Expanded(
                  child: FilledButton.icon(
                    onPressed: _gonderiliyor ? null : () => _yanitla(true),
                    icon: const Icon(Icons.check),
                    label: const Text('Evet, çözüldü'),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: _gonderiliyor ? null : () => _yanitla(false),
                    icon: const Icon(Icons.replay),
                    label: const Text('Hayır, devam'),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
