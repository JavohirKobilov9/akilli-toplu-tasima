import 'package:flutter/material.dart';

import '../models/complaint_message.dart';
import '../utils/hat_renkleri.dart';

/// Sohbetin üstünde sabit duran şikayet kartı. Kapalıyken az yer kaplar,
/// dokununca ayrıntılar açılır. Dahili notlar ve moderatör kimliği içermez.
class SikayetOzetKarti extends StatefulWidget {
  final ComplaintSummary sikayet;

  const SikayetOzetKarti({super.key, required this.sikayet});

  @override
  State<SikayetOzetKarti> createState() => _SikayetOzetKartiState();
}

class _SikayetOzetKartiState extends State<SikayetOzetKarti> {
  bool _acik = false;

  Color _durumRengi(String durum) => switch (durum) {
    'Çözüldü' => Colors.green,
    'İnceleniyor' => Colors.orange,
    'Reddedildi' => Colors.red,
    _ => Colors.blueGrey,
  };

  String _tarih(DateTime? t) {
    if (t == null) return '';
    String iki(int n) => n.toString().padLeft(2, '0');
    return '${iki(t.day)}.${iki(t.month)}.${t.year}';
  }

  Widget _satir(String etiket, String deger) => Padding(
    padding: const EdgeInsets.only(top: 6),
    child: Text.rich(
      TextSpan(
        children: [
          TextSpan(
            text: '$etiket: ',
            style: const TextStyle(fontWeight: FontWeight.w600),
          ),
          TextSpan(text: deger),
        ],
      ),
      style: const TextStyle(fontSize: 13),
    ),
  );

  @override
  Widget build(BuildContext context) {
    final s = widget.sikayet;
    final hat = [s.lineCode, s.lineName].whereType<String>().join(' · ');

    return Material(
      color: Theme.of(context).colorScheme.surface,
      elevation: 2,
      child: InkWell(
        onTap: () => setState(() => _acik = !_acik),
        child: Container(
          width: double.infinity,
          decoration: BoxDecoration(
            border: Border(
              left: BorderSide(color: hatRengi(s.lineCode), width: 5),
            ),
          ),
          padding: const EdgeInsets.fromLTRB(12, 8, 8, 8),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Icon(Icons.circle, size: 12, color: hatRengi(s.lineCode)),
                  const SizedBox(width: 6),
                  Expanded(
                    child: Text(
                      hat.isEmpty ? 'Hat bilgisi yok' : hat,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 13,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ),
                  const SizedBox(width: 6),
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 8,
                      vertical: 2,
                    ),
                    decoration: BoxDecoration(
                      color: _durumRengi(s.status).withValues(alpha: 0.14),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Text(
                      s.status,
                      style: TextStyle(
                        fontSize: 12,
                        color: _durumRengi(s.status),
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ),
                ],
              ),
              Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          s.title,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                        ),
                        Text(
                          [
                            s.category,
                            _tarih(s.createdAt),
                          ].where((x) => x.isNotEmpty).join(' · '),
                          style: const TextStyle(
                            fontSize: 12,
                            color: Colors.grey,
                          ),
                        ),
                      ],
                    ),
                  ),
                  Icon(_acik ? Icons.expand_less : Icons.expand_more),
                ],
              ),
              if (_acik)
                // Uzun açıklama klavye açıkken taşmasın diye kaydırılabilir.
                ConstrainedBox(
                  constraints: BoxConstraints(
                    maxHeight: MediaQuery.sizeOf(context).height * 0.22,
                  ),
                  child: SingleChildScrollView(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        _satir('Şikayet No', '#${s.id}'),
                        if (s.stopName != null) _satir('Durak', s.stopName!),
                        _satir('Açıklama', s.description),
                        if (s.officialReply != null)
                          _satir(
                            s.status == 'Reddedildi'
                                ? 'Ret gerekçesi'
                                : 'Resmi yanıt',
                            s.officialReply!,
                          ),
                        if (s.mediaType != null)
                          _satir(
                            'Ek',
                            s.mediaType == 'video'
                                ? 'Video var'
                                : 'Fotoğraf var',
                          ),
                      ],
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}
