import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;

import '../models/plaka.dart';
import '../models/sikayet.dart';
import '../services/api_service.dart';
import '../services/push_notification_service.dart';
import '../widgets/complaint_media.dart';
import 'sikayet_konum.dart';
import '../widgets/dahili_notlar.dart';
import '../widgets/resmi_yanit.dart';
import '../widgets/sikayet_arama.dart';
import '../widgets/sikayet_gecmisi.dart';
import '../widgets/sure_filtresi.dart';
import 'mesaj_kutusu.dart';
import 'sohbet.dart';
import 'yardimci_yoneticiler.dart';
import 'harita.dart';
import 'hat_sorumlulari.dart';
import 'hat_yonetimi.dart';
import 'puan_rozetler.dart';
import 'asistan_talepleri.dart';
import 'asistan_yonetimi.dart';
import 'super_admin_analiz.dart';

class AdminAnaSayfa extends StatefulWidget {
  const AdminAnaSayfa({super.key});

  @override
  State<AdminAnaSayfa> createState() => _AdminAnaSayfaState();
}

class _AdminAnaSayfaState extends State<AdminAnaSayfa> {
  final ApiService _apiService = ApiService();

  late Future<List<Sikayet>> _sikayetlerFuture;
  String _rol = 'admin';
  String _kullaniciAdi = '';
  Map<int, int> _okunmamis = {};
  // Cevap bekleyen asistan talepleri (araç rozeti).
  int _bekleyenTalep = 0;
  bool _cikisYapiliyor = false;

  // Hem admin hem de super_admin bu durum filtrelerini kullanabilir.
  static const List<String> _durumFiltreleri = [
    'Tümü',
    'Beklemede',
    'İnceleniyor',
    'Çözüldü',
    'Reddedildi',
  ];
  String _secilenFiltre = 'Tümü';
  String _arama = '';
  // Şikayetin geldiği zaman: 'all' | 'day' | 'week' | 'month'
  String _sure = 'all';
  // Yalnızca öncelikli (acil kelime ya da çok destek alan) şikayetler.
  bool _sadeceOncelikli = false;

  int? _kullaniciId;
  // true: yalnızca sorumlu olduğum ve sorumlusu olmayan hatların şikayetleri.
  bool _sadeceBenimHatlarim = false;

  Timer? _yenilemeZamanlayicisi;

  @override
  void initState() {
    super.initState();
    _sikayetlerFuture = _verileriGetir();

    // Personelin cihazı da bildirim alabilsin (kullanıcıdan gelen yeni mesajlar).
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) PushNotificationService.instance.start();
    });
    PushNotificationService.instance.changes.addListener(_okunmamisYenile);
    // Okunmamış mesaj rozeti birkaç on saniyede bir kendiliğinden güncellenir.
    _yenilemeZamanlayicisi = Timer.periodic(
      const Duration(seconds: 30),
      (_) => _okunmamisYenile(),
    );
  }

  @override
  void dispose() {
    _yenilemeZamanlayicisi?.cancel();
    PushNotificationService.instance.changes.removeListener(_okunmamisYenile);
    super.dispose();
  }

  Future<void> _okunmamisYenile() async {
    try {
      final sayilar = await _apiService.getUnreadMessageCounts();
      if (mounted) setState(() => _okunmamis = sayilar);
    } catch (_) {
      // Rozet güncellenemezse mevcut değer kalır.
    }
  }

  Future<List<Sikayet>> _verileriGetir() async {
    final kullanici = await _apiService.getMe();
    final rol = kullanici['role']?.toString() ?? 'user';

    // Bu ekranın istemci korumasıdır.
    // Asıl güvenlik Laravel API'deki admin middleware'idir.
    if (rol != 'admin' && rol != 'super_admin') {
      throw Exception('Bu sayfa için yönetici yetkisi gerekiyor.');
    }

    // İlk açılışta personel kendi hatlarını, yönetici tüm şikayetleri görür.
    final ilkAcilis = _kullaniciId == null;
    _rol = rol;
    _kullaniciId = int.tryParse('${kullanici['id']}');
    if (ilkAcilis) _sadeceBenimHatlarim = rol == 'admin';
    _kullaniciAdi = kullanici['name']?.toString() ?? '';

    // Okunmamış mesaj sayıları alınamazsa liste yine de açılır.
    try {
      _okunmamis = await _apiService.getUnreadMessageCounts();
    } catch (_) {
      _okunmamis = {};
    }
    try {
      final talepler = await _apiService.getAsistanTalepleri();
      _bekleyenTalep = talepler.where(talepAcikMi).length;
    } catch (_) {
      _bekleyenTalep = 0;
    }
    return _apiService.getAdminSikayetler();
  }

  void _yenile() {
    setState(() {
      _sikayetlerFuture = _verileriGetir();
    });
  }

  Future<void> _profiliAc() async {
    await Navigator.pushNamed(context, '/profil');

    if (!mounted) return;
    // Profilde ad değiştirilmişse panelde de güncel adı göster.
    _yenile();
  }

  // Personel hesaplarını yalnızca başyönetici yönetir (API de aynı kuralı uygular).
  Future<void> _yardimciYoneticileriAc() async {
    if (_rol != 'super_admin') return;

    await Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (context) =>
            YardimciYoneticilerSayfasi(yoneticiMi: _rol == 'super_admin'),
      ),
    );
  }

  // Şikayet detayından durum güncellenirse listeyi ve sayaçları yenile.
  Future<void> _sikayetDetayiniAc(Sikayet sikayet) async {
    final guncellendi = await Navigator.of(context).push<bool>(
      MaterialPageRoute<bool>(
        builder: (context) => _AdminSikayetDetaySayfasi(
          sikayet: sikayet,
          yoneticiMi: _rol == 'super_admin',
        ),
      ),
    );

    if (!mounted) return;

    // Mesajlaşmadan dönünce okunmamış sayıları da yenile.
    _yenile();
    if (guncellendi == true) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Şikayet durumu güncellendi.')),
      );
    }
  }

  Future<void> _cikisYap() async {
    if (_cikisYapiliyor) return;

    setState(() {
      _cikisYapiliyor = true;
    });

    try {
      await _apiService.logout();
    } catch (_) {
      // Sunucu geçici olarak erişilemezse yerel oturumu kapat.
      await _apiService.clearToken();
    }

    if (!mounted) return;

    Navigator.pushNamedAndRemoveUntil(context, '/giris', (route) => false);
  }

  Widget _sayac(String etiket, int sayi) {
    return Expanded(
      child: Card(
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 16, horizontal: 4),
          child: Column(
            children: [
              Text(
                '$sayi',
                style: const TextStyle(
                  fontSize: 23,
                  fontWeight: FontWeight.bold,
                ),
              ),
              const SizedBox(height: 6),
              // Dar kartta kelime bölünmesin: tek satır, gerekirse küçülür.
              FittedBox(
                fit: BoxFit.scaleDown,
                child: Text(
                  etiket,
                  maxLines: 1,
                  softWrap: false,
                  style: const TextStyle(fontSize: 12),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Belediye Paneli'),
        actions: [
          IconButton(
            tooltip: 'Profil',
            onPressed: _profiliAc,
            icon: const Icon(Icons.account_circle_outlined),
          ),
          IconButton(
            tooltip: 'Yenile',
            onPressed: _yenile,
            icon: const Icon(Icons.refresh),
          ),
          IconButton(
            tooltip: 'Çıkış Yap',
            onPressed: _cikisYapiliyor ? null : _cikisYap,
            icon: const Icon(Icons.logout),
          ),
        ],
      ),
      body: FutureBuilder<List<Sikayet>>(
        future: _sikayetlerFuture,
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const Center(child: CircularProgressIndicator());
          }

          if (snapshot.hasError) {
            return Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Icon(Icons.error_outline, size: 42),
                    const SizedBox(height: 12),
                    Text('${snapshot.error}', textAlign: TextAlign.center),
                    const SizedBox(height: 12),
                    ElevatedButton(
                      onPressed: _yenile,
                      child: const Text('Yeniden Dene'),
                    ),
                    TextButton(
                      onPressed: _cikisYapiliyor ? null : _cikisYap,
                      child: const Text('Çıkış Yap'),
                    ),
                  ],
                ),
              ),
            );
          }

          final sikayetler = snapshot.data ?? <Sikayet>[];
          final bekleyen = sikayetler
              .where((sikayet) => sikayet.durum == 'Beklemede')
              .length;
          final incelenen = sikayetler
              .where((sikayet) => sikayet.durum == 'İnceleniyor')
              .length;
          final cozulmus = sikayetler
              .where((sikayet) => sikayet.durum == 'Çözüldü')
              .length;
          final reddedilen = sikayetler
              .where((sikayet) => sikayet.durum == 'Reddedildi')
              .length;
          final filtrelenmisSikayetler = sikayetler
              .where(
                (sikayet) =>
                    (_secilenFiltre == 'Tümü' ||
                        sikayet.durum == _secilenFiltre) &&
                    (!_sadeceBenimHatlarim ||
                        sikayet.sorumluId == null ||
                        sikayet.sorumluId == _kullaniciId) &&
                    sureIcinde(sikayet.tarih.toLocal(), _sure) &&
                    (!_sadeceOncelikli || sikayet.oncelikliMi) &&
                    sikayetAramaEslesir(sikayet, _arama),
              )
              .toList();

          return RefreshIndicator(
            onRefresh: () async {
              _yenile();
              await _sikayetlerFuture;
            },
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.all(16),
              children: [
                // Kullanıcı bilgisi: rol adı belediye çalışanlarına göre.
                ListTile(
                  leading: const Icon(Icons.admin_panel_settings),
                  title: Text(
                    _rol == 'super_admin' ? 'Başyönetici' : 'Moderatör',
                  ),
                  subtitle: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      if (_kullaniciAdi.trim().isNotEmpty) Text(_kullaniciAdi),
                      const Text('Bartın toplu taşıma şikayetleri'),
                    ],
                  ),
                ),

                // Araçlar: iki sütunlu kısa yollar.
                const SizedBox(height: 8),
                Text('Araçlar', style: Theme.of(context).textTheme.titleMedium),
                const SizedBox(height: 8),
                LayoutBuilder(
                  builder: (context, kutu) {
                    final genislik = (kutu.maxWidth - 10) / 2;
                    Widget arac(
                      IconData ikon,
                      String baslik,
                      VoidCallback ac, {
                      int rozet = 0,
                    }) {
                      return SizedBox(
                        width: genislik,
                        child: Card(
                          margin: EdgeInsets.zero,
                          child: InkWell(
                            borderRadius: BorderRadius.circular(12),
                            onTap: ac,
                            child: Padding(
                              padding: const EdgeInsets.symmetric(
                                horizontal: 12,
                                vertical: 16,
                              ),
                              child: Row(
                                children: [
                                  Badge(
                                    isLabelVisible: rozet > 0,
                                    label: Text(rozet > 99 ? '99+' : '$rozet'),
                                    child: Icon(ikon, color: Colors.indigo),
                                  ),
                                  const SizedBox(width: 10),
                                  Expanded(
                                    child: Text(
                                      baslik,
                                      style: const TextStyle(
                                        fontWeight: FontWeight.w600,
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          ),
                        ),
                      );
                    }

                    return Wrap(
                      spacing: 10,
                      runSpacing: 10,
                      children: [
                        arac(
                          Icons.map_outlined,
                          'Şikayet Haritası',
                          () => Navigator.of(context).push(
                            MaterialPageRoute<void>(
                              builder: (context) => const HaritaScreen(),
                            ),
                          ),
                        ),
                        arac(
                          Icons.bar_chart,
                          'Analizler',
                          () => Navigator.of(context).push(
                            MaterialPageRoute<void>(
                              builder: (context) =>
                                  const SuperAdminAnalizSayfasi(),
                            ),
                          ),
                        ),
                        // Kullanıcılarla yazışmalar; okunmamış mesaj sayısı rozetle.
                        arac(Icons.forum_outlined, 'Mesajlar', () async {
                          await Navigator.of(context).push(
                            MaterialPageRoute<void>(
                              builder: (_) =>
                                  const MesajKutusuSayfasi(personelMi: true),
                            ),
                          );
                          if (mounted) _yenile();
                        }, rozet: _okunmamis.values.fold(0, (a, b) => a + b)),
                        // Asistandan "yetkili ile iletişime geç" ile gelen, cevap bekleyen kişiler.
                        arac(
                          Icons.support_agent,
                          'Asistan Talepleri',
                          () async {
                            await Navigator.of(context).push(
                              MaterialPageRoute<void>(
                                builder: (_) => const AsistanTalepleriSayfasi(),
                              ),
                            );
                            if (mounted) _yenile();
                          },
                          rozet: _bekleyenTalep,
                        ),
                        arac(
                          Icons.workspace_premium_outlined,
                          'Puan ve Rozetler',
                          () => Navigator.of(context).push(
                            MaterialPageRoute<void>(
                              builder: (_) => PuanRozetlerSayfasi(
                                yoneticiMi: _rol == 'super_admin',
                              ),
                            ),
                          ),
                        ),
                        arac(
                          Icons.route_outlined,
                          'Hat Yönetimi',
                          () => Navigator.of(context).push(
                            MaterialPageRoute<void>(
                              builder: (_) => const HatYonetimiSayfasi(),
                            ),
                          ),
                        ),
                        // Personel hesaplarını yalnızca başyönetici yönetir.
                        if (_rol == 'super_admin')
                          arac(
                            Icons.supervisor_account_outlined,
                            'Moderatör Yönetimi',
                            _yardimciYoneticileriAc,
                          ),
                        // Asistanın cevaplayamadığı sorular ve hazır cevaplar: yalnızca başyönetici.
                        if (_rol == 'super_admin')
                          arac(
                            Icons.smart_toy_outlined,
                            'Asistan',
                            () => Navigator.of(context).push(
                              MaterialPageRoute<void>(
                                builder: (_) => const AsistanYonetimiSayfasi(),
                              ),
                            ),
                          ),
                        // Hangi personelin hangi hatlara baktığını yalnızca Yönetici belirler.
                        if (_rol == 'super_admin')
                          arac(
                            Icons.alt_route,
                            'Hat Sorumluları',
                            () => Navigator.of(context).push(
                              MaterialPageRoute<void>(
                                builder: (_) => const HatSorumlulariSayfasi(),
                              ),
                            ),
                          ),
                      ],
                    );
                  },
                ),

                const SizedBox(height: 20),
                Text(
                  'Şikayet Durumu',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                const SizedBox(height: 8),
                Row(
                  children: [
                    _sayac('Beklemede', bekleyen),
                    _sayac('İnceleniyor', incelenen),
                    _sayac('Çözüldü', cozulmus),
                    _sayac('Reddedildi', reddedilen),
                  ],
                ),
                const SizedBox(height: 20),
                Text(
                  'Şikayetler (${filtrelenmisSikayetler.length}/${sikayetler.length})',
                  style: Theme.of(context).textTheme.titleLarge,
                ),
                const SizedBox(height: 12),
                SikayetAramaKutusu(
                  onChanged: (v) => setState(() => _arama = v),
                ),
                const SizedBox(height: 8),
                // Hangi şikayetler: kendi hatlarım (+ sorumlusuz hatlar) ya da hepsi.
                Row(
                  children: [
                    ChoiceChip(
                      label: const Text('Hatlarım'),
                      selected: _sadeceBenimHatlarim,
                      onSelected: (_) =>
                          setState(() => _sadeceBenimHatlarim = true),
                    ),
                    const SizedBox(width: 8),
                    ChoiceChip(
                      label: const Text('Tüm hatlar'),
                      selected: !_sadeceBenimHatlarim,
                      onSelected: (_) =>
                          setState(() => _sadeceBenimHatlarim = false),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                // Küçük telefon ekranlarında sekmeler yatay kaydırılabilir.
                SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  child: Row(
                    children: _durumFiltreleri.map((durum) {
                      final secili = _secilenFiltre == durum;
                      final sayi = switch (durum) {
                        'Beklemede' => bekleyen,
                        'İnceleniyor' => incelenen,
                        'Çözüldü' => cozulmus,
                        'Reddedildi' => reddedilen,
                        _ => sikayetler.length,
                      };
                      return Padding(
                        padding: const EdgeInsets.only(right: 8),
                        child: ChoiceChip(
                          label: Text('$durum ($sayi)'),
                          selected: secili,
                          onSelected: (_) {
                            setState(() {
                              _secilenFiltre = durum;
                            });
                          },
                        ),
                      );
                    }).toList(),
                  ),
                ),
                const SizedBox(height: 8),
                // Şikayetin geldiği zaman
                SureCipleri(
                  secili: _sure,
                  onChanged: (s) => setState(() => _sure = s),
                ),
                Align(
                  alignment: Alignment.centerLeft,
                  child: FilterChip(
                    avatar: const Icon(Icons.priority_high, size: 18),
                    label: Text(
                      'Yalnızca öncelikliler '
                      '(${sikayetler.where((s) => s.oncelikliMi).length})',
                    ),
                    selected: _sadeceOncelikli,
                    showCheckmark: false,
                    onSelected: (v) => setState(() => _sadeceOncelikli = v),
                  ),
                ),
                SonucSayisi(
                  sureSayiMetni(filtrelenmisSikayetler.length, _sure),
                ),
                if (filtrelenmisSikayetler.isEmpty)
                  Padding(
                    padding: const EdgeInsets.all(16),
                    child: Text(
                      _sure != 'all'
                          ? '${sureCumlesi[_sure]} bu filtrelerde şikayet yok.'
                          : _secilenFiltre == 'Tümü'
                          ? 'Henüz şikayet bulunmuyor.'
                          : '$_secilenFiltre durumunda şikayet bulunmuyor.',
                      textAlign: TextAlign.center,
                    ),
                  ),
                ...filtrelenmisSikayetler.map(
                  (sikayet) => Card(
                    child: ListTile(
                      title: Text(sikayet.baslik),
                      subtitle: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            '${sikayet.hat}'
                            '${sikayet.sorumluAdi != null ? '  •  Sorumlu: ${sikayet.sorumluAdi}' : ''}\n'
                            '${sikayet.kategori} • ${sikayet.durum}'
                            '${sikayet.destekSayisi > 0 ? ' • ${sikayet.destekSayisi} destek' : ''}'
                            '${sikayet.cozumPuani != null ? ' • ★ ${sikayet.cozumPuani}/5' : ''}',
                          ),
                          if (sikayet.oncelikliMi)
                            Container(
                              margin: const EdgeInsets.only(top: 4),
                              padding: const EdgeInsets.symmetric(
                                horizontal: 8,
                                vertical: 2,
                              ),
                              decoration: BoxDecoration(
                                color: const Color(0xFFFDECEA),
                                borderRadius: BorderRadius.circular(12),
                              ),
                              child: Text(
                                '⚠ Öncelikli · '
                                '${sikayet.oncelikNedenleri.join(', ')}',
                                style: const TextStyle(
                                  color: Color(0xFFA3271B),
                                  fontSize: 12,
                                  fontWeight: FontWeight.bold,
                                ),
                              ),
                            ),
                        ],
                      ),
                      isThreeLine: true,
                      leading: const Icon(Icons.assignment_outlined),
                      // Okunmamış kullanıcı mesajı varsa rozet gösterilir.
                      trailing: (_okunmamis[sikayet.id] ?? 0) > 0
                          ? Badge(
                              label: Text('${_okunmamis[sikayet.id]}'),
                              child: const Icon(Icons.chat_bubble_outline),
                            )
                          : const Icon(Icons.chevron_right),
                      onTap: () => _sikayetDetayiniAc(sikayet),
                    ),
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}

// Şikayet detay ve durum düzenleme ekranı.
// Ayrı bir route veya başka dosya değiştirmek gerekmez.
class _AdminSikayetDetaySayfasi extends StatefulWidget {
  const _AdminSikayetDetaySayfasi({
    required this.sikayet,
    this.yoneticiMi = false,
  });

  final Sikayet sikayet;
  final bool yoneticiMi;

  @override
  State<_AdminSikayetDetaySayfasi> createState() =>
      _AdminSikayetDetaySayfasiState();
}

class _AdminSikayetDetaySayfasiState extends State<_AdminSikayetDetaySayfasi> {
  final ApiService _apiService = ApiService();
  static const List<String> _tanimliDurumlar = [
    'Beklemede',
    'İnceleniyor',
    'Çözüldü',
    'Reddedildi',
  ];

  // Sunucudan tanınmayan bir durum gelirse listeye eklenir; yanlışlıkla
  // "Beklemede" gibi gösterilip üzerine yazılmaz.
  late final List<String> _durumlar = [
    ..._tanimliDurumlar,
    if (!_tanimliDurumlar.contains(widget.sikayet.durum)) widget.sikayet.durum,
  ];

  late String _secilenDurum;
  bool _kaydediliyor = false;
  String? _hataMesaji;
  String? _guncelYanit;

  @override
  void initState() {
    super.initState();
    _secilenDurum = widget.sikayet.durum;
    _guncelYanit = widget.sikayet.resmiYanit;
  }

  String _tarihMetni(DateTime tarih) {
    final yerel = tarih.toLocal();
    String iki(int sayi) => sayi.toString().padLeft(2, '0');

    return '${iki(yerel.day)}.${iki(yerel.month)}.${yerel.year} '
        '${iki(yerel.hour)}:${iki(yerel.minute)}';
  }

  // Çözüm notu ve ret gerekçesi penceresi: yazılan metin şikayet edene gösterilir.
  Future<String?> _metinIste({
    required String baslik,
    required String aciklama,
    required String ornek,
    required String onayMetni,
    String baslangic = '',
  }) async {
    final controller = TextEditingController(text: baslangic);
    String? hata;
    final sonuc = await showDialog<String>(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, setDialog) => AlertDialog(
          title: Text(baslik),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(aciklama),
              const SizedBox(height: 12),
              TextField(
                controller: controller,
                autofocus: true,
                maxLines: 4,
                maxLength: 500,
                decoration: InputDecoration(
                  border: const OutlineInputBorder(),
                  hintText: ornek,
                  errorText: hata,
                ),
              ),
            ],
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(context),
              child: const Text('Vazgeç'),
            ),
            FilledButton(
              onPressed: () {
                final metin = controller.text.trim();
                if (metin.length < 5) {
                  setDialog(() => hata = 'En az 5 karakter yazın.');
                  return;
                }
                Navigator.pop(context, metin);
              },
              child: Text(onayMetni),
            ),
          ],
        ),
      ),
    );
    controller.dispose();
    return sonuc;
  }

  Future<void> _durumuKaydet() async {
    if (_kaydediliyor) return;

    if (_secilenDurum == widget.sikayet.durum) {
      Navigator.of(context).pop(false);
      return;
    }

    // Çözüldü işaretlerken kullanıcıya gösterilecek bir çözüm notu yazılır.
    String? cozumNotu;
    if (_secilenDurum == 'Çözüldü') {
      // Daha önce yazılmış resmi yanıt çözüm notu olarak hazır gelir.
      final yanit = _guncelYanit ?? '';
      cozumNotu = await _metinIste(
        baslik: 'Çözüm notu',
        aciklama:
            'Ne yapıldı? Bu not şikayet edene gösterilir; kullanıcı '
            'sorunun çözüldüğünü onaylar ya da şikayeti yeniden açar.',
        ornek: 'Örn: Hat sorumlusu uyarıldı, sefer saatleri düzeltildi.',
        onayMetni: 'Çözüldü olarak kaydet',
        baslangic: yanit.length > 500 ? yanit.substring(0, 500) : yanit,
      );
      if (cozumNotu == null || !mounted) return;
    }

    // Reddetmek için şikayet edene gösterilecek gerekçe zorunludur.
    String? retGerekcesi;
    if (_secilenDurum == 'Reddedildi') {
      retGerekcesi = await _metinIste(
        baslik: 'Ret gerekçesi',
        aciklama:
            'Bu gerekçe şikayet edene gösterilir. Reddedilen şikayet '
            'herkese açık listeden çıkar.',
        ornek: 'Örn: Aynı konuda daha önce kayıt açılmış.',
        onayMetni: 'Reddet',
      );
      if (retGerekcesi == null || !mounted) return;
    }

    setState(() {
      _kaydediliyor = true;
      _hataMesaji = null;
    });

    try {
      final token = await _apiService.getToken();
      if (token == null || token.isEmpty) {
        throw Exception('Oturum bulunamadı. Lütfen tekrar giriş yapın.');
      }

      final response = await http.patch(
        Uri.parse(
          '${_apiService.baseUrl}/complaints/${widget.sikayet.id}/status',
        ),
        headers: {
          'Accept': 'application/json',
          'Content-Type': 'application/json',
          'Authorization': 'Bearer $token',
        },
        body: jsonEncode({
          'status': _secilenDurum,
          'resolution_note': ?cozumNotu,
          'moderator_reply': ?retGerekcesi,
        }),
      );

      if (response.statusCode == 200) {
        if (!mounted) return;
        Navigator.of(context).pop(true);
        return;
      }

      String? sunucuMesaji;
      try {
        final data = jsonDecode(response.body);
        if (data is Map<String, dynamic>) {
          sunucuMesaji = data['message']?.toString();
          final errors = data['errors'];
          if (errors is Map && errors.isNotEmpty) {
            final ilk = errors.values.first;
            if (ilk is List && ilk.isNotEmpty) {
              sunucuMesaji = ilk.first.toString();
            }
          }
        }
      } catch (_) {
        // JSON dışında cevaplarda durum koduyla hata göstereceğiz.
      }

      if (response.statusCode == 401) {
        throw Exception('Oturum sona ermiş. Yeniden giriş yapın.');
      }
      if (response.statusCode == 403) {
        throw Exception(
          'Şikayet durumunu değiştirmek için yönetici yetkisi gerekir.',
        );
      }

      throw Exception(
        sunucuMesaji ??
            'Şikayet durumu güncellenemedi (HTTP ${response.statusCode}).',
      );
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _hataMesaji = e.toString().replaceFirst('Exception: ', '');
      });
    } finally {
      if (mounted) {
        setState(() {
          _kaydediliyor = false;
        });
      }
    }
  }

  Widget _bilgiSatiri(String baslik, String deger) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(baslik, style: const TextStyle(fontWeight: FontWeight.w600)),
          const SizedBox(height: 4),
          Text(deger.isEmpty ? '-' : deger),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final sikayet = widget.sikayet;

    return Scaffold(
      appBar: AppBar(title: const Text('Şikayet Detayı')),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        sikayet.baslik,
                        style: Theme.of(context).textTheme.titleLarge,
                      ),
                      const SizedBox(height: 8),
                      _bilgiSatiri('Şikayet No', '#${sikayet.id}'),
                      _bilgiSatiri('Kategori', sikayet.kategori),
                      _bilgiSatiri('Hat', sikayet.hat),
                      _bilgiSatiri('Durak', sikayet.durak),
                      if (sikayet.aracPlakasi != null)
                        _bilgiSatiri(
                          'Araç plakası',
                          plakaBicimle(sikayet.aracPlakasi),
                        ),

                      _bilgiSatiri('Şikayet Sahibi', sikayet.kullaniciAdi),
                      _bilgiSatiri(
                        'Kullanıcı Türü',
                        sikayet.misafirMi
                            ? 'Misafir Kullanıcı'
                            : 'Kayıtlı Kullanıcı',
                      ),
                      if (sikayet.kullaniciEmail != null)
                        _bilgiSatiri('E-posta', sikayet.kullaniciEmail!),
                      if (sikayet.kullaniciTelefon != null)
                        _bilgiSatiri(
                          'Telefon Numarası',
                          sikayet.kullaniciTelefon!,
                        ),

                      _bilgiSatiri('Tarih', _tarihMetni(sikayet.tarih)),
                      _bilgiSatiri('Mevcut durum', sikayet.durum),
                      _bilgiSatiri(
                        'İlgilenen',
                        sikayet.moderatorAdi ?? 'Henüz kimse işlem yapmadı',
                      ),
                      if (sikayet.cozumNotu != null)
                        _bilgiSatiri('Çözüm notu', sikayet.cozumNotu!),
                      if (sikayet.durum == 'Çözüldü' &&
                          sikayet.cozumDurumu != null)
                        _bilgiSatiri(
                          'Kullanıcı onayı',
                          switch (sikayet.cozumDurumu) {
                            'pending' => 'Bekleniyor',
                            'confirmed' => 'Onayladı',
                            'auto_closed' => '7 gün yanıt gelmedi, kapandı',
                            _ => '-',
                          },
                        ),
                      if (sikayet.cozumPuani != null)
                        _bilgiSatiri('Çözüm puanı', '★ ${sikayet.cozumPuani}/5'),
                      const Divider(height: 26),
                      Text(
                        'Açıklama',
                        style: Theme.of(context).textTheme.titleMedium,
                      ),
                      const SizedBox(height: 8),
                      Text(sikayet.aciklama),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: 16),
              // Resmi yanıt: şikayet eden görür (aşağıdaki dahili notlardan farklıdır).
              ResmiYanitDuzenleyici(
                complaintId: sikayet.id,
                mevcutYanit: _guncelYanit,
                onSaved: (yanit) => setState(() => _guncelYanit = yanit),
              ),
              const SizedBox(height: 16),
              // Şikayet geçmişi: durum değişiklikleri ve değiştiren moderatör.
              // Yanıt kaydedilince geçmiş yeniden yüklenir.
              SikayetGecmisi(
                key: ValueKey(_guncelYanit),
                complaintId: sikayet.id,
              ),
              const SizedBox(height: 16),
              // Şikayet sahibiyle özel mesajlaşma (yalnızca hesaplı kullanıcılar).
              Card(
                child: sikayet.mesajlasilabilir
                    ? ListTile(
                        leading: const Icon(Icons.chat_bubble_outline),
                        title: const Text('Şikayet Sahibiyle Mesajlaş'),
                        subtitle: const Text(
                          'Şikayetle ilgili bilgi iste veya sonucu bildir',
                        ),
                        trailing: const Icon(Icons.chevron_right),
                        onTap: () => Navigator.push(
                          context,
                          MaterialPageRoute<void>(
                            builder: (_) => SohbetSayfasi(
                              complaintId: sikayet.id,
                              baslik: sikayet.baslik,
                              personelMi: true,
                            ),
                          ),
                        ),
                      )
                    : const ListTile(
                        leading: Icon(Icons.chat_bubble_outline),
                        title: Text('Mesajlaşma yok'),
                        subtitle: Text(
                          'Bu şikayet için mesajlaşma yapılamaz (eski misafir şikayeti).',
                        ),
                      ),
              ),
              const SizedBox(height: 16),
              // Dahili notlar: yalnızca personel görür; şikayet edene ve misafire gösterilmez.
              DahiliNotlar(
                complaintId: sikayet.id,
                yoneticiMi: widget.yoneticiMi,
              ),
              const SizedBox(height: 16),
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      ComplaintMedia(complaint: sikayet),
                      if (sikayet.latitude != null && sikayet.longitude != null)
                        OutlinedButton.icon(
                          onPressed: () => Navigator.push(
                            context,
                            MaterialPageRoute<void>(
                              builder: (_) => SikayetKonumSayfasi(
                                latitude: sikayet.latitude!,
                                longitude: sikayet.longitude!,
                              ),
                            ),
                          ),
                          icon: const Icon(Icons.location_on_outlined),
                          label: const Text('Şikayet Konumunu Göster'),
                        ),
                      Text(
                        'Şikayet Durumunu Değiştir',
                        style: Theme.of(context).textTheme.titleMedium,
                      ),
                      const SizedBox(height: 16),
                      DropdownButtonFormField<String>(
                        initialValue: _secilenDurum,
                        isExpanded: true,
                        decoration: const InputDecoration(
                          labelText: 'Yeni durum',
                          border: OutlineInputBorder(),
                          prefixIcon: Icon(Icons.edit_note),
                        ),
                        items: _durumlar
                            .map(
                              (durum) => DropdownMenuItem<String>(
                                value: durum,
                                child: Text(durum),
                              ),
                            )
                            .toList(),
                        onChanged: _kaydediliyor
                            ? null
                            : (value) {
                                if (value == null) return;
                                setState(() {
                                  _secilenDurum = value;
                                  _hataMesaji = null;
                                });
                              },
                      ),
                      if (_hataMesaji != null) ...[
                        const SizedBox(height: 12),
                        Text(
                          _hataMesaji!,
                          style: TextStyle(
                            color: Theme.of(context).colorScheme.error,
                          ),
                        ),
                      ],
                      const SizedBox(height: 16),
                      SizedBox(
                        height: 48,
                        child: FilledButton.icon(
                          onPressed: _kaydediliyor ? null : _durumuKaydet,
                          icon: _kaydediliyor
                              ? const SizedBox(
                                  width: 18,
                                  height: 18,
                                  child: CircularProgressIndicator(
                                    strokeWidth: 2,
                                  ),
                                )
                              : const Icon(Icons.save_outlined),
                          label: Text(
                            _kaydediliyor ? 'Kaydediliyor...' : 'Durumu Kaydet',
                          ),
                        ),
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
