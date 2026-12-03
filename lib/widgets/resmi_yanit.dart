import 'package:flutter/material.dart';

import '../services/api_service.dart';

/// Şikayet edenin ve misafirin gördüğü resmi yanıt. Moderatörün adı gösterilmez.
class ResmiYanitKarti extends StatelessWidget {
  final String yanit;

  /// true ise metin ret gerekçesidir.
  final bool reddedildi;

  const ResmiYanitKarti({
    super.key,
    required this.yanit,
    this.reddedildi = false,
  });

  @override
  Widget build(BuildContext context) {
    final renk = reddedildi ? Colors.red : Colors.blue;
    return Card(
      color: renk.shade50,
      child: ListTile(
        leading: Icon(
          reddedildi ? Icons.block : Icons.mark_email_read_outlined,
          color: renk,
        ),
        title: Text(
          reddedildi ? 'Ret gerekçesi' : 'Belediyenin resmi yanıtı',
          style: const TextStyle(fontWeight: FontWeight.bold),
        ),
        subtitle: Text(yanit),
      ),
    );
  }
}

/// Moderatörün resmi yanıt yazdığı kutu. Dahili notlardan farklı olarak kullanıcı görür.
class ResmiYanitDuzenleyici extends StatefulWidget {
  final int complaintId;
  final String? mevcutYanit;
  final ValueChanged<String> onSaved;

  const ResmiYanitDuzenleyici({
    super.key,
    required this.complaintId,
    required this.mevcutYanit,
    required this.onSaved,
  });

  @override
  State<ResmiYanitDuzenleyici> createState() => _ResmiYanitDuzenleyiciState();
}

class _ResmiYanitDuzenleyiciState extends State<ResmiYanitDuzenleyici> {
  late final TextEditingController _yazi = TextEditingController(
    text: widget.mevcutYanit ?? '',
  );
  late String _kayitli = widget.mevcutYanit ?? '';
  bool _kaydediliyor = false;
  String? _hata;

  @override
  void dispose() {
    _yazi.dispose();
    super.dispose();
  }

  Future<void> _kaydet() async {
    final metin = _yazi.text.trim();
    setState(() {
      _kaydediliyor = true;
      _hata = null;
    });
    try {
      await ApiService().resmiYanitKaydet(widget.complaintId, metin);
      if (!mounted) return;
      setState(() => _kayitli = metin);
      widget.onSaved(metin);
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(const SnackBar(content: Text('Resmi yanıt kaydedildi.')));
    } catch (e) {
      if (!mounted) return;
      setState(() => _hata = e.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => _kaydediliyor = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final metin = _yazi.text.trim();
    final kaydedilebilir =
        !_kaydediliyor && metin.length >= 5 && metin != _kayitli;

    return Card(
      color: Colors.blue.shade50,
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    'Resmi yanıt',
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                ),
                const Chip(
                  label: Text('Kullanıcı görür'),
                  visualDensity: VisualDensity.compact,
                ),
              ],
            ),
            const SizedBox(height: 8),
            TextField(
              controller: _yazi,
              minLines: 3,
              maxLines: 6,
              maxLength: 1000,
              onChanged: (_) => setState(() {}),
              decoration: const InputDecoration(
                hintText: 'Şikayet edene gösterilecek yanıtı yaz...',
                border: OutlineInputBorder(),
              ),
            ),
            if (_hata != null)
              Text(_hata!, style: const TextStyle(color: Colors.red)),
            FilledButton.icon(
              onPressed: kaydedilebilir ? _kaydet : null,
              icon: const Icon(Icons.send),
              label: Text(
                _kaydediliyor
                    ? 'Kaydediliyor...'
                    : _kayitli.isEmpty
                    ? 'Yanıtı gönder'
                    : 'Yanıtı güncelle',
              ),
            ),
          ],
        ),
      ),
    );
  }
}
