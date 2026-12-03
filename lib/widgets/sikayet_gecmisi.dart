import 'package:flutter/material.dart';

import '../models/complaint_event.dart';
import '../services/api_service.dart';

/// Şikayet geçmişi (zaman çizelgesi): oluşturulma ve durum değişiklikleri.
class SikayetGecmisi extends StatefulWidget {
  final int complaintId;

  const SikayetGecmisi({super.key, required this.complaintId});

  @override
  State<SikayetGecmisi> createState() => _SikayetGecmisiState();
}

class _SikayetGecmisiState extends State<SikayetGecmisi> {
  late final Future<List<ComplaintEvent>> _olaylar;

  @override
  void initState() {
    super.initState();
    _olaylar = ApiService().getTimeline(widget.complaintId);
  }

  String _tarih(DateTime? t) {
    if (t == null) return '';
    String iki(int n) => n.toString().padLeft(2, '0');
    return '${iki(t.day)}.${iki(t.month)}.${t.year} ${iki(t.hour)}:${iki(t.minute)}';
  }

  Color _renk(String? durum) => switch (durum) {
    'Çözüldü' => Colors.green,
    'Reddedildi' => Colors.red,
    'İnceleniyor' => Colors.blue,
    _ => Colors.orange,
  };

  String _baslik(ComplaintEvent e) {
    if (e.type == 'created') return 'Şikayet oluşturuldu';
    if (e.type == 'moderator_reply') return 'Resmi yanıt yazıldı';
    if (e.type == 'resolution_confirmed') return 'Kullanıcı çözümü onayladı';
    if (e.type == 'resolution_rejected') return 'Kullanıcı: sorun devam ediyor';
    if (e.type == 'resolution_auto_closed') {
      return '7 gün yanıt gelmedi, şikayet kapandı';
    }
    return '${e.fromStatus ?? '-'} → ${e.toStatus ?? '-'}';
  }

  // Notun ne olduğu olayın türüne göre adlandırılır.
  String _notEtiketi(ComplaintEvent e) {
    if (e.type == 'resolution_rejected') return 'Açıklama';
    if (e.type == 'moderator_reply') return 'Yanıt';
    return e.toStatus == 'Reddedildi' ? 'Ret gerekçesi' : 'Çözüm notu';
  }

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Şikayet Geçmişi',
              style: Theme.of(context).textTheme.titleMedium,
            ),
            const SizedBox(height: 10),
            FutureBuilder<List<ComplaintEvent>>(
              future: _olaylar,
              builder: (context, snapshot) {
                if (snapshot.connectionState == ConnectionState.waiting) {
                  return const Padding(
                    padding: EdgeInsets.all(8),
                    child: Center(child: CircularProgressIndicator()),
                  );
                }
                if (snapshot.hasError) {
                  return const Text('Geçmiş şu an alınamadı.');
                }
                final olaylar = snapshot.data ?? const <ComplaintEvent>[];
                return Column(
                  children: [
                    for (var i = 0; i < olaylar.length; i++)
                      Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Column(
                            children: [
                              Container(
                                width: 12,
                                height: 12,
                                margin: const EdgeInsets.only(top: 4),
                                decoration: BoxDecoration(
                                  color: _renk(olaylar[i].toStatus),
                                  shape: BoxShape.circle,
                                ),
                              ),
                              if (i != olaylar.length - 1)
                                Container(
                                  width: 2,
                                  height: 38,
                                  color: Colors.grey.shade300,
                                ),
                            ],
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Padding(
                              padding: const EdgeInsets.only(bottom: 10),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    _baslik(olaylar[i]),
                                    style: const TextStyle(
                                      fontWeight: FontWeight.w600,
                                    ),
                                  ),
                                  Text(
                                    [
                                      _tarih(olaylar[i].createdAt),
                                      if (olaylar[i].actorName != null)
                                        olaylar[i].actorName!,
                                    ].join(' • '),
                                    style: const TextStyle(
                                      fontSize: 12,
                                      color: Colors.grey,
                                    ),
                                  ),
                                  if (olaylar[i].note != null &&
                                      olaylar[i].note!.isNotEmpty)
                                    Text(
                                      '${_notEtiketi(olaylar[i])}: ${olaylar[i].note}',
                                      style: const TextStyle(fontSize: 13),
                                    ),
                                ],
                              ),
                            ),
                          ),
                        ],
                      ),
                  ],
                );
              },
            ),
          ],
        ),
      ),
    );
  }
}
