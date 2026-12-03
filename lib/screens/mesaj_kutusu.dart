import 'package:flutter/material.dart';

import '../models/complaint_message.dart';
import '../models/sikayet.dart';
import '../services/api_service.dart';
import '../utils/hat_renkleri.dart';
import 'sohbet.dart';

/// Mesajı olan şikayetlerin kutusu. Kullanıcı kendi konuşmalarını, personel tüm
/// konuşmaları görür. Okunmamış mesajlar rozetle gösterilir.
class MesajKutusuSayfasi extends StatefulWidget {
  final bool personelMi;

  const MesajKutusuSayfasi({super.key, required this.personelMi});

  @override
  State<MesajKutusuSayfasi> createState() => _MesajKutusuSayfasiState();
}

class _MesajKutusuSayfasiState extends State<MesajKutusuSayfasi> {
  final _api = ApiService();
  late Future<List<ConversationSummary>> _liste;

  @override
  void initState() {
    super.initState();
    _liste = _api.getConversations();
  }

  Future<void> _yenile() async {
    final yeni = _api.getConversations();
    setState(() => _liste = yeni);
    await yeni.catchError((_) => <ConversationSummary>[]);
  }

  Future<void> _ac(ConversationSummary c) async {
    await Navigator.push(
      context,
      MaterialPageRoute<void>(
        builder: (_) => SohbetSayfasi(
          complaintId: c.complaintId,
          baslik: c.title,
          personelMi: widget.personelMi,
        ),
      ),
    );
    if (mounted) _yenile();
  }

  // Kullanıcı kendi şikayetlerinden birini seçerek konuşma başlatır; hat böylece
  // şikayetten gelir, ayrıca seçilmez ve yanlış moderatöre gitmez.
  Future<void> _yeniMesaj() async {
    final secilen = await showModalBottomSheet<Sikayet>(
      context: context,
      isScrollControlled: true,
      builder: (context) => SafeArea(
        child: ConstrainedBox(
          constraints: BoxConstraints(
            maxHeight: MediaQuery.sizeOf(context).height * 0.7,
          ),
          child: FutureBuilder<List<Sikayet>>(
            future: _api.getMyComplaints(),
            builder: (context, snapshot) {
              if (snapshot.connectionState == ConnectionState.waiting) {
                return const Padding(
                  padding: EdgeInsets.all(32),
                  child: Center(child: CircularProgressIndicator()),
                );
              }
              final sikayetler = snapshot.data ?? const <Sikayet>[];
              if (snapshot.hasError || sikayetler.isEmpty) {
                return Padding(
                  padding: const EdgeInsets.all(24),
                  child: Text(
                    snapshot.hasError
                        ? 'Şikayetlerin alınamadı. İnternet bağlantını kontrol et.'
                        : 'Henüz şikayetin yok. Mesaj yazmak için önce şikayet oluştur.',
                    textAlign: TextAlign.center,
                  ),
                );
              }
              return ListView(
                shrinkWrap: true,
                children: [
                  const Padding(
                    padding: EdgeInsets.fromLTRB(16, 16, 16, 8),
                    child: Text(
                      'Hangi şikayetin hakkında yazacaksın?',
                      style: TextStyle(
                        fontWeight: FontWeight.bold,
                        fontSize: 16,
                      ),
                    ),
                  ),
                  for (final s in sikayetler)
                    ListTile(
                      leading: Icon(Icons.circle, color: hatRengi(s.hat)),
                      title: Text(
                        s.baslik,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                      subtitle: Text(
                        '${s.hat} • ${s.durum}',
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                      ),
                      onTap: () => Navigator.pop(context, s),
                    ),
                ],
              );
            },
          ),
        ),
      ),
    );
    if (secilen == null || !mounted) return;

    await Navigator.push(
      context,
      MaterialPageRoute<void>(
        builder: (_) => SohbetSayfasi(
          complaintId: secilen.id,
          baslik: secilen.baslik,
          personelMi: false,
        ),
      ),
    );
    if (mounted) _yenile();
  }

  String _zaman(DateTime? t) {
    if (t == null) return '';
    final simdi = DateTime.now();
    final saat =
        '${t.hour.toString().padLeft(2, '0')}:${t.minute.toString().padLeft(2, '0')}';
    if (t.year == simdi.year && t.month == simdi.month && t.day == simdi.day) {
      return saat;
    }
    return '${t.day.toString().padLeft(2, '0')}.${t.month.toString().padLeft(2, '0')}';
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(widget.personelMi ? 'Mesajlar' : 'Mesajlarım'),
        actions: [
          IconButton(
            tooltip: 'Yenile',
            onPressed: _yenile,
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      floatingActionButton: widget.personelMi
          ? null
          : FloatingActionButton.extended(
              onPressed: _yeniMesaj,
              icon: const Icon(Icons.edit_outlined),
              label: const Text('Yeni mesaj'),
            ),
      body: FutureBuilder<List<ConversationSummary>>(
        future: _liste,
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snapshot.hasError) {
            return Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Text(
                  snapshot.error.toString().replaceFirst('Exception: ', ''),
                  textAlign: TextAlign.center,
                ),
              ),
            );
          }
          final liste = snapshot.data ?? const <ConversationSummary>[];
          if (liste.isEmpty) {
            return Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Text(
                  widget.personelMi
                      ? 'Henüz mesajlaşma yok.'
                      : 'Henüz mesajın yok. "Yeni mesaj" düğmesiyle bir '
                            'şikayetini seçip yazabilirsin.',
                  textAlign: TextAlign.center,
                ),
              ),
            );
          }
          return RefreshIndicator(
            onRefresh: _yenile,
            child: ListView.separated(
              padding: const EdgeInsets.all(12),
              itemCount: liste.length,
              separatorBuilder: (_, _) => const SizedBox(height: 4),
              itemBuilder: (context, i) {
                final c = liste[i];
                final benimSonMesajim = widget.personelMi
                    ? c.lastSenderRole == 'staff'
                    : c.lastSenderRole == 'user';
                return Card(
                  child: ListTile(
                    leading: CircleAvatar(
                      child: Icon(
                        c.isGuest
                            ? Icons.person_outline
                            : Icons.chat_bubble_outline,
                      ),
                    ),
                    title: Text(
                      c.title,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(
                        fontWeight: c.unread > 0 ? FontWeight.bold : null,
                      ),
                    ),
                    subtitle: Text(
                      '${benimSonMesajim ? 'Sen: ' : ''}${c.lastBody}',
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                    ),
                    trailing: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      crossAxisAlignment: CrossAxisAlignment.end,
                      children: [
                        Text(
                          _zaman(c.lastAt),
                          style: const TextStyle(fontSize: 11),
                        ),
                        if (c.unread > 0) ...[
                          const SizedBox(height: 4),
                          Badge(label: Text('${c.unread}')),
                        ],
                      ],
                    ),
                    onTap: () => _ac(c),
                  ),
                );
              },
            ),
          );
        },
      ),
    );
  }
}
