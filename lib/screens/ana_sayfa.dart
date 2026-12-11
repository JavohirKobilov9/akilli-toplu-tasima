import 'package:flutter/material.dart';

import 'dart:async';

import '../services/api_service.dart';
import '../services/push_notification_service.dart';
import '../utils/kurum.dart';
import '../widgets/giris_gerekli.dart';

import 'asistan.dart';
import 'hakkinda.dart';
import 'harita.dart';
import 'mesaj_kutusu.dart';
import 'sefer_saatleri.dart';
import 'topluluk_sikayetleri.dart';
import 'yakin_duraklar.dart';

class AnaSayfa extends StatefulWidget {
  /// Giriş yapmadan göz atma modu: harita pinleri, hatlar, sefer saatleri ve duraklar.
  /// Şikayet içeriği ve şikayet gönderme giriş gerektirir.
  final bool misafir;

  const AnaSayfa({super.key, this.misafir = false});

  @override
  State<AnaSayfa> createState() => _AnaSayfaState();
}

class _AnaSayfaState extends State<AnaSayfa> with WidgetsBindingObserver {
  int _seciliIndex = 0;
  int _unreadCount = 0;
  int _unreadMessages = 0;
  bool _checkingNotifications = false;
  Timer? _notificationTimer;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    // Misafirin bildirimi/oturumu olmadığı için bildirim kontrolü yapılmaz.
    if (widget.misafir) return;
    PushNotificationService.instance.changes.addListener(_refreshNotifications);
    _refreshNotifications();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) PushNotificationService.instance.start();
    });
    _notificationTimer = Timer.periodic(const Duration(seconds: 30), (_) {
      if (WidgetsBinding.instance.lifecycleState == AppLifecycleState.resumed) {
        _refreshNotifications();
      }
    });
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed && !widget.misafir) {
      _refreshNotifications();
      PushNotificationService.instance.start();
    }
  }

  Future<void> _refreshNotifications() async {
    if (_checkingNotifications) return;
    _checkingNotifications = true;
    try {
      final result = await ApiService().getNotifications();
      if (mounted) setState(() => _unreadCount = result['unread_count'] as int);

      // Belediyeden gelen okunmamış mesajların toplamı ("Mesajlarım" kartı rozeti).
      try {
        final mesajlar = await ApiService().getUnreadMessageCounts();
        if (mounted) {
          setState(
            () => _unreadMessages = mesajlar.values.fold(0, (a, b) => a + b),
          );
        }
      } catch (_) {}
    } catch (_) {
      // Liste ekranı bağlantı hatasında yeniden deneme sunar.
    } finally {
      _checkingNotifications = false;
    }
  }

  @override
  void dispose() {
    _notificationTimer?.cancel();
    WidgetsBinding.instance.removeObserver(this);
    PushNotificationService.instance.changes.removeListener(
      _refreshNotifications,
    );
    super.dispose();
  }

  Future<void> _sayfaDegistir(int index) async {
    if (index == 0) {
      setState(() {
        _seciliIndex = 0;
      });
      return;
    }

    if (index == 1) {
      // Misafirin "Şikayetlerim" ekranı yok; ikinci sekme giriş sayfasına gider.
      if (widget.misafir) {
        _girisSayfasinaDon();
        return;
      }

      setState(() {
        _seciliIndex = 1;
      });

      await Navigator.pushNamed(context, '/sikayetlerim');

      if (!mounted) return;

      setState(() {
        _seciliIndex = 0;
      });
    }
  }

  // Misafir, giriş ekranından geldiği için "Giriş yap" ona geri döndürür.
  void _girisSayfasinaDon() {
    if (Navigator.canPop(context)) {
      Navigator.pop(context);
    } else {
      Navigator.pushNamed(context, '/giris');
    }
  }

  void _sikayetOlustur() {
    if (widget.misafir) {
      girisGerekliGoster(context);
    } else {
      Navigator.pushNamed(context, '/sikayet-olustur');
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(Kurum.platform, style: TextStyle(fontWeight: FontWeight.bold)),
            Text(Kurum.ad, style: TextStyle(fontSize: 12)),
          ],
        ),
        actions: widget.misafir
            ? [
                TextButton.icon(
                  onPressed: _girisSayfasinaDon,
                  icon: const Icon(Icons.login),
                  label: const Text('Giriş yap'),
                ),
              ]
            : [
                IconButton(
                  tooltip: 'Bildirimler',
                  onPressed: () async {
                    await Navigator.pushNamed(context, '/bildirimler');
                    if (mounted) _refreshNotifications();
                  },
                  icon: Badge(
                    isLabelVisible: _unreadCount > 0,
                    label: Text(_unreadCount > 99 ? '99+' : '$_unreadCount'),
                    child: const Icon(Icons.notifications_outlined),
                  ),
                ),
                IconButton(
                  tooltip: 'Profil',
                  onPressed: () {
                    Navigator.pushNamed(context, '/profil');
                  },
                  icon: const Icon(Icons.person_outline),
                ),
              ],
      ),

      body: SingleChildScrollView(
        padding: const EdgeInsets.all(20),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(24),
              decoration: BoxDecoration(
                color: Colors.indigo,
                borderRadius: BorderRadius.circular(24),
              ),
              child: const Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Icon(Icons.directions_bus, size: 40, color: Colors.white),
                      SizedBox(width: 10),
                      Text(
                        Kurum.ad,
                        style: TextStyle(
                          color: Colors.white70,
                          fontSize: 14,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ],
                  ),

                  SizedBox(height: 16),

                  Text(
                    'Toplu taşıma deneyimini\n'
                    'birlikte iyileştirelim.',
                    style: TextStyle(
                      color: Colors.white,
                      fontSize: 23,
                      fontWeight: FontWeight.bold,
                    ),
                  ),

                  SizedBox(height: 10),

                  Text(
                    'Yaşadığın sorunları bildir, '
                    'şehir içi ulaşımın '
                    'geliştirilmesine katkı sağla.',
                    style: TextStyle(color: Colors.white70, fontSize: 15),
                  ),
                ],
              ),
            ),

            const SizedBox(height: 25),

            const Text(
              'Ne yapmak istiyorsun?',
              style: TextStyle(fontSize: 20, fontWeight: FontWeight.bold),
            ),

            const SizedBox(height: 16),

            // ŞİKAYET OLUŞTUR
            _MenuCard(
              icon: Icons.report_problem_outlined,
              title: 'Şikayet Oluştur',
              description: widget.misafir
                  ? 'Şikayet göndermek için giriş yap ya da kayıt ol.'
                  : 'Yaşadığın ulaşım sorununu bildir.',
              onTap: _sikayetOlustur,
            ),

            // BENİM ŞİKAYETLERİM
            if (!widget.misafir) ...[
              const SizedBox(height: 12),
              _MenuCard(
                icon: Icons.list_alt,
                title: 'Şikayetlerim',
                description: 'Sadece kendi gönderdiğin şikayetleri görüntüle.',
                onTap: () => Navigator.pushNamed(context, '/sikayetlerim'),
              ),
            ],

            // MESAJLARIM (hesaplı kullanıcı): belediyeyle yazıştığı şikayetler
            if (!widget.misafir) ...[
              const SizedBox(height: 12),
              _MenuCard(
                icon: Icons.chat_bubble_outline,
                title: 'Mesajlarım',
                badge: _unreadMessages,
                description:
                    'Belediye personeliyle şikayetlerin hakkında yazış.',
                onTap: () async {
                  await Navigator.push(
                    context,
                    MaterialPageRoute<void>(
                      builder: (_) =>
                          const MesajKutusuSayfasi(personelMi: false),
                    ),
                  );
                  if (mounted) _refreshNotifications();
                },
              ),
            ],

            const SizedBox(height: 12),

            // TOPLULUK ŞİKAYETLERİ
            _MenuCard(
              icon: Icons.groups_outlined,
              title: 'Topluluk Şikayetleri',
              description: widget.misafir
                  ? 'Şikayetleri okumak için giriş yap.'
                  : 'Diğer kullanıcıların şikayetlerini gör, yorum yap ve beğen.',
              onTap: () {
                if (widget.misafir) {
                  girisGerekliGoster(context);
                  return;
                }
                Navigator.push(
                  context,
                  MaterialPageRoute(
                    builder: (context) => const ToplulukSikayetleriSayfasi(),
                  ),
                );
              },
            ),

            const SizedBox(height: 12),

            // SEFER SAATLERİ
            _MenuCard(
              icon: Icons.schedule_outlined,
              title: 'Hatlar ve Sefer Saatleri',
              description:
                  'Hatları, durakları ve sefer '
                  'saatlerini görüntüle.',
              onTap: () {
                Navigator.push(
                  context,
                  MaterialPageRoute(
                    builder: (context) => const SeferSaatleriSayfasi(),
                  ),
                );
              },
            ),

            const SizedBox(height: 12),

            // ŞİKAYET HARİTASI
            _MenuCard(
              icon: Icons.map_outlined,
              title: 'Şikayet Haritası',
              description:
                  'Konumlu şikayetleri harita '
                  'üzerinde görüntüle.',
              onTap: () {
                Navigator.push(
                  context,
                  MaterialPageRoute(builder: (context) => const HaritaScreen()),
                );
              },
            ),

            const SizedBox(height: 12),

            // YAKIN DURAKLAR
            _MenuCard(
              icon: Icons.near_me_outlined,
              title: 'Yakın Duraklar',
              description:
                  'Bulunduğun konuma en yakın '
                  'durakları ve hatları gör.',
              onTap: () {
                Navigator.push(
                  context,
                  MaterialPageRoute(
                    builder: (context) => const YakinDuraklarSayfasi(),
                  ),
                );
              },
            ),

            const SizedBox(height: 12),

            // HAKKINDA VE İLETİŞİM
            _MenuCard(
              icon: Icons.account_balance_outlined,
              title: 'Hakkında ve İletişim',
              description:
                  '${Kurum.ad} iletişim bilgileri, adres ve acil durum numarası.',
              onTap: () {
                Navigator.push(
                  context,
                  MaterialPageRoute(
                    builder: (context) => const HakkindaSayfasi(),
                  ),
                );
              },
            ),

            const SizedBox(height: 12),
          ],
        ),
      ),

      floatingActionButton: FloatingActionButton.extended(
        heroTag: 'asistan',
        onPressed: () => Navigator.push(
          context,
          MaterialPageRoute(
            builder: (_) => AsistanSayfasi(misafir: widget.misafir),
          ),
        ),
        icon: const Icon(Icons.smart_toy_outlined),
        label: const Text('Bana sor'),
      ),

      bottomNavigationBar: NavigationBar(
        selectedIndex: _seciliIndex,
        onDestinationSelected: _sayfaDegistir,
        destinations: [
          const NavigationDestination(
            icon: Icon(Icons.home_outlined),
            selectedIcon: Icon(Icons.home),
            label: 'Ana Sayfa',
          ),
          NavigationDestination(
            icon: Icon(widget.misafir ? Icons.login : Icons.list_alt_outlined),
            selectedIcon: Icon(widget.misafir ? Icons.login : Icons.list_alt),
            label: widget.misafir ? 'Giriş Yap' : 'Şikayetlerim',
          ),
        ],
      ),
    );
  }
}

class _MenuCard extends StatelessWidget {
  final IconData icon;
  final String title;
  final String description;
  final VoidCallback onTap;

  /// Okunmamış sayısı; sıfırdan büyükse simgede rozet gösterilir.
  final int badge;

  const _MenuCard({
    required this.icon,
    required this.title,
    required this.description,
    required this.onTap,
    this.badge = 0,
  });

  @override
  Widget build(BuildContext context) {
    return Card(
      elevation: 0,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(16),
        child: Padding(
          padding: const EdgeInsets.all(18),
          child: Row(
            children: [
              Container(
                padding: const EdgeInsets.all(14),
                decoration: BoxDecoration(
                  color: Colors.indigo.withValues(alpha: 0.1),
                  borderRadius: BorderRadius.circular(14),
                ),
                child: Badge(
                  isLabelVisible: badge > 0,
                  label: Text(badge > 99 ? '99+' : '$badge'),
                  child: Icon(icon, color: Colors.indigo, size: 30),
                ),
              ),

              const SizedBox(width: 16),

              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      style: const TextStyle(
                        fontWeight: FontWeight.bold,
                        fontSize: 17,
                      ),
                    ),

                    const SizedBox(height: 4),

                    Text(
                      description,
                      style: const TextStyle(color: Colors.grey),
                    ),
                  ],
                ),
              ),

              const Icon(Icons.arrow_forward_ios, size: 18),
            ],
          ),
        ),
      ),
    );
  }
}
