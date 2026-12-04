import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../utils/kurum.dart';

/// Platformun hangi kuruma ait olduğunu ve belediyeye nasıl ulaşılacağını gösterir.
class HakkindaSayfasi extends StatelessWidget {
  const HakkindaSayfasi({super.key});

  Future<void> _ac(BuildContext context, Uri uri) async {
    final acildi = await launchUrl(uri, mode: LaunchMode.externalApplication);
    if (!acildi && context.mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Bu bağlantı cihazınızda açılamadı.')),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Hakkında ve İletişim')),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          Container(
            padding: const EdgeInsets.all(22),
            decoration: BoxDecoration(
              color: Colors.indigo,
              borderRadius: BorderRadius.circular(20),
            ),
            child: const Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Icon(
                  Icons.account_balance_outlined,
                  color: Colors.white,
                  size: 40,
                ),
                SizedBox(height: 12),
                Text(
                  Kurum.ad,
                  style: TextStyle(
                    color: Colors.white,
                    fontSize: 22,
                    fontWeight: FontWeight.bold,
                  ),
                ),
                SizedBox(height: 4),
                Text(
                  '${Kurum.platform} · ${Kurum.aciklama}',
                  style: TextStyle(color: Colors.white70, fontSize: 14),
                ),
                SizedBox(height: 14),
                Text(
                  'Toplu taşımada yaşadığınız sorunları buradan bildirebilir, '
                  'şikayetinizin hangi aşamada olduğunu takip edebilirsiniz. '
                  'Bildirimleriniz ilgili birimlerimiz tarafından incelenir.',
                  style: TextStyle(
                    color: Colors.white,
                    fontSize: 14,
                    height: 1.4,
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 20),
          const Text(
            'İletişim',
            style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
          ),
          const SizedBox(height: 8),
          Card(
            elevation: 0,
            child: Column(
              children: [
                ListTile(
                  leading: const Icon(
                    Icons.location_on_outlined,
                    color: Colors.indigo,
                  ),
                  title: const Text('Adres'),
                  subtitle: const Text(Kurum.adres),
                  trailing: const Icon(Icons.map_outlined),
                  onTap: () => _ac(context, Kurum.haritaUri),
                ),
                const Divider(height: 1),
                ListTile(
                  leading: const Icon(
                    Icons.phone_outlined,
                    color: Colors.indigo,
                  ),
                  title: const Text('Telefon'),
                  subtitle: const Text(Kurum.telefon),
                  trailing: const Icon(Icons.call),
                  onTap: () => _ac(context, Kurum.telUri(Kurum.telefon)),
                ),
                const Divider(height: 1),
                ListTile(
                  leading: const Icon(Icons.mail_outline, color: Colors.indigo),
                  title: const Text('E-posta'),
                  subtitle: const Text(Kurum.eposta),
                  onTap: () => _ac(context, Kurum.epostaUri),
                ),
                const Divider(height: 1),
                ListTile(
                  leading: const Icon(Icons.language, color: Colors.indigo),
                  title: const Text('Web sitesi'),
                  subtitle: const Text('www.bartin.bel.tr'),
                  onTap: () => _ac(context, Uri.parse(Kurum.web)),
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          Card(
            elevation: 0,
            color: Colors.red.shade50,
            child: ListTile(
              leading: Icon(
                Icons.emergency_outlined,
                color: Colors.red.shade700,
              ),
              title: const Text('Acil durumlar'),
              subtitle: const Text(
                'Kaza, yaralanma veya can güvenliğini tehdit eden durumlarda '
                'şikayet yerine hemen ${Kurum.acil}’yi arayın.',
              ),
              trailing: Icon(Icons.call, color: Colors.red.shade700),
              onTap: () => _ac(context, Kurum.telUri(Kurum.acil)),
            ),
          ),
          const SizedBox(height: 24),
          Center(
            child: Text(
              '© 2026 ${Kurum.ad}',
              style: TextStyle(color: Colors.grey.shade600, fontSize: 12),
            ),
          ),
        ],
      ),
    );
  }
}
