import 'package:flutter/material.dart';

import '../models/complaint_note.dart';
import '../services/api_service.dart';

/// Dahili notlar: yalnızca belediye personelinin gördüğü, şikayet edene ve misafire
/// hiçbir zaman gösterilmeyen notlar. Vardiya değişse ya da başka biri devralsa bilgi kaybolmaz.
class DahiliNotlar extends StatefulWidget {
  final int complaintId;

  /// Yönetici başkasının notunu da silebilir.
  final bool yoneticiMi;

  const DahiliNotlar({
    super.key,
    required this.complaintId,
    this.yoneticiMi = false,
  });

  @override
  State<DahiliNotlar> createState() => _DahiliNotlarState();
}

class _DahiliNotlarState extends State<DahiliNotlar> {
  final _api = ApiService();
  final _yazi = TextEditingController();

  List<ComplaintNote> _notlar = [];
  bool _yukleniyor = true;
  bool _gonderiliyor = false;
  String? _hata;

  @override
  void initState() {
    super.initState();
    _yukle();
  }

  @override
  void dispose() {
    _yazi.dispose();
    super.dispose();
  }

  Future<void> _yukle() async {
    try {
      final notlar = await _api.getNotes(widget.complaintId);
      if (!mounted) return;
      setState(() {
        _notlar = notlar;
        _yukleniyor = false;
        _hata = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _yukleniyor = false;
        _hata = e.toString().replaceFirst('Exception: ', '');
      });
    }
  }

  Future<void> _ekle() async {
    final metin = _yazi.text.trim();
    if (metin.isEmpty || _gonderiliyor) return;
    setState(() {
      _gonderiliyor = true;
      _hata = null;
    });
    try {
      final not = await _api.addNote(widget.complaintId, metin);
      if (!mounted) return;
      _yazi.clear();
      setState(() => _notlar = [..._notlar, not]);
    } catch (e) {
      if (!mounted) return;
      setState(() => _hata = e.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => _gonderiliyor = false);
    }
  }

  Future<void> _sil(ComplaintNote not) async {
    try {
      await _api.deleteNote(not.id);
      if (!mounted) return;
      setState(() => _notlar = _notlar.where((n) => n.id != not.id).toList());
    } catch (e) {
      if (!mounted) return;
      setState(() => _hata = e.toString().replaceFirst('Exception: ', ''));
    }
  }

  String _tarih(DateTime? t) {
    if (t == null) return '';
    String iki(int n) => n.toString().padLeft(2, '0');
    return '${iki(t.day)}.${iki(t.month)} ${iki(t.hour)}:${iki(t.minute)}';
  }

  @override
  Widget build(BuildContext context) {
    return Card(
      color: Colors.amber.shade50,
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                const Icon(Icons.lock_outline, size: 18),
                const SizedBox(width: 8),
                Text(
                  'Dahili notlar',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                const Spacer(),
                const Chip(
                  label: Text('Kullanıcı görmez'),
                  visualDensity: VisualDensity.compact,
                ),
              ],
            ),
            const SizedBox(height: 6),
            if (_yukleniyor)
              const Padding(
                padding: EdgeInsets.all(8),
                child: Center(child: CircularProgressIndicator()),
              )
            else if (_notlar.isEmpty)
              const Text('Henüz not yok. Ekibin için bir not bırak.'),
            for (final n in _notlar)
              ListTile(
                contentPadding: EdgeInsets.zero,
                dense: true,
                title: Text(n.body),
                subtitle: Text('${n.authorName} • ${_tarih(n.createdAt)}'),
                trailing: (n.isMine || widget.yoneticiMi)
                    ? IconButton(
                        tooltip: 'Notu sil',
                        icon: const Icon(Icons.delete_outline),
                        onPressed: () => _sil(n),
                      )
                    : null,
              ),
            if (_hata != null)
              Padding(
                padding: const EdgeInsets.only(top: 6),
                child: Text(_hata!, style: const TextStyle(color: Colors.red)),
              ),
            const SizedBox(height: 8),
            Row(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                Expanded(
                  child: TextField(
                    controller: _yazi,
                    minLines: 1,
                    maxLines: 4,
                    maxLength: 1000,
                    decoration: const InputDecoration(
                      hintText: 'Not yaz (kullanıcıya gitmez)...',
                      counterText: '',
                      border: OutlineInputBorder(),
                      isDense: true,
                    ),
                  ),
                ),
                const SizedBox(width: 8),
                IconButton.filled(
                  tooltip: 'Notu ekle',
                  onPressed: _gonderiliyor ? null : _ekle,
                  icon: const Icon(Icons.add),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
