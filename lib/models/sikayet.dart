class Sikayet {
  final int id;
  final String baslik;
  final String kategori;
  final String aciklama;
  final String hat;
  final String durak;
  final String durum;
  final DateTime tarih;

  final String kullaniciAdi;

  // Yalnızca yönetici API'sinden gelen bilgiler.
  final String? kullaniciEmail;
  final String? kullaniciTelefon;
  final bool misafirMi;
  final bool kayitliMi;
  final bool mesajlasilabilir;

  // Çözüm: personelin notu ve kullanıcı onayının durumu (pending, confirmed, auto_closed).
  final String? cozumNotu;
  final String? cozumDurumu;

  // Şikayet edene gösterilen resmi yanıt; moderatör adı yalnızca yönetici API'sinde gelir.
  final String? resmiYanit;
  final String? moderatorAdi;
  final int? kullaniciId;

  // Şikayetin hattından sorumlu belediye personeli (yalnızca yönetici API'sinde gelir).
  final int? sorumluId;
  final String? sorumluAdi;
  final bool sentetikMi;

  final double? latitude;
  final double? longitude;

  /// Şikayet edilen otobüsün plakası ("74ABC123"); yazılmadıysa null.
  final String? aracPlakasi;
  final String? mediaPath;
  final String? mediaType;
  // Yalnızca "Çözülenler" sekmesinde gelir.
  final DateTime? cozumTarihi;
  final int? cozumGunu;
  // "Ben de yaşıyorum" desteği.
  final int destekSayisi;

  /// Sahibinin çözüme verdiği 1-5 puan; verilmediyse null.
  final int? cozumPuani;
  final bool destekledimMi;
  // Yalnızca personel listesinde: öncelik nedenleri (açık şikayetlerde).
  final List<String> oncelikNedenleri;

  bool get oncelikliMi => oncelikNedenleri.isNotEmpty;

  /// Çözümü kapanmış (onay beklemeyen) şikayet yalnızca okunur.
  bool get kapandiMi => durum == 'Çözüldü' && cozumDurumu != 'pending';

  bool get hasMedia => mediaPath?.trim().isNotEmpty == true;

  bool get isVideo =>
      mediaType == 'video' ||
      (mediaType == null &&
          RegExp(
            r'\.(mp4|mov|3gp)$',
            caseSensitive: false,
          ).hasMatch(mediaPath ?? ''));

  Uri? mediaUri(Uri apiBase) {
    final path = mediaPath?.trim();
    if (path == null || !path.startsWith('complaints/')) return null;
    final segments = path.split('/');
    if (segments.any(
      (segment) =>
          segment.isEmpty ||
          segment == '.' ||
          segment == '..' ||
          segment.contains('\\'),
    )) {
      return null;
    }
    if (id <= 0) return null;
    // Dosya oturum başlığıyla korumalı API'den alınır; herkese açık storage bağlantısı kullanılmaz.
    final apiPath = apiBase.path.replaceFirst(RegExp(r'/+$'), '');
    return apiBase.replace(
      path: '$apiPath/complaints/$id/media',
      query: null,
      fragment: null,
    );
  }

  Sikayet({
    required this.id,
    required this.baslik,
    required this.kategori,
    required this.aciklama,
    required this.hat,
    required this.durak,
    required this.durum,
    required this.tarih,
    required this.kullaniciAdi,
    this.kullaniciEmail,
    this.kullaniciTelefon,
    this.misafirMi = false,
    this.kayitliMi = false,
    this.mesajlasilabilir = false,
    this.cozumNotu,
    this.cozumDurumu,
    this.resmiYanit,
    this.moderatorAdi,
    this.kullaniciId,
    this.sorumluId,
    this.sorumluAdi,
    this.sentetikMi = false,
    this.latitude,
    this.longitude,
    this.mediaPath,
    this.mediaType,
    this.cozumTarihi,
    this.cozumGunu,
    this.destekSayisi = 0,
    this.cozumPuani,
    this.destekledimMi = false,
    this.oncelikNedenleri = const [],
    this.aracPlakasi,
  });

  factory Sikayet.fromJson(Map<String, dynamic> json) {
    String hatAdi = 'Hat bilgisi yok';
    String durakAdi = 'Durak bilgisi yok';

    if (json['line'] is Map<String, dynamic>) {
      final line = json['line'] as Map<String, dynamic>;

      final code = line['code']?.toString() ?? '';
      final name = line['name']?.toString() ?? '';

      if (code.isNotEmpty && name.isNotEmpty) {
        hatAdi = '$code - $name';
      } else if (code.isNotEmpty) {
        hatAdi = code;
      }
    } else if (json['line'] is String && (json['line'] as String).isNotEmpty) {
      hatAdi = json['line'];
    }

    if (json['stop'] is Map<String, dynamic>) {
      final stop = json['stop'] as Map<String, dynamic>;

      final name = stop['name']?.toString() ?? '';

      if (name.isNotEmpty) {
        durakAdi = name;
      }
    } else if (json['stop'] is String && (json['stop'] as String).isNotEmpty) {
      durakAdi = json['stop'];
    }

    String? nullableText(dynamic value) {
      if (value == null) return null;
      final text = value.toString().trim();
      return text.isEmpty ? null : text;
    }

    return Sikayet(
      id: json['id'] is int
          ? json['id'] as int
          : int.tryParse(json['id']?.toString() ?? '') ?? 0,
      baslik: json['title']?.toString() ?? '',
      kategori: json['category']?.toString() ?? '',
      aciklama: json['description']?.toString() ?? '',
      hat: hatAdi,
      durak: durakAdi,
      durum: json['status']?.toString() ?? 'Beklemede',
      tarih: json['created_at'] != null
          ? DateTime.tryParse(json['created_at'].toString()) ?? DateTime.now()
          : DateTime.now(),
      kullaniciAdi: json['user_display_name']?.toString() ?? 'Kullanıcı',
      aracPlakasi: nullableText(json['vehicle_plate']),
      cozumNotu: nullableText(json['resolution_note']),
      cozumDurumu: nullableText(json['resolution_state']),
      resmiYanit: nullableText(json['moderator_reply']),
      moderatorAdi: nullableText(json['moderator_name']),
      kullaniciId: int.tryParse('${json['user_id']}'),
      sorumluId: int.tryParse('${json['responsible_id']}'),
      sorumluAdi: nullableText(json['responsible_name']),
      kullaniciEmail: nullableText(json['user_email']),
      kullaniciTelefon: nullableText(json['user_phone']),
      misafirMi: json['is_guest'] == true,
      kayitliMi: json['user_id'] != null,
      // Hesaplı sahip ya da takip kodu verilmiş misafir (yalnızca yönetici API'sinde gelir).
      mesajlasilabilir: json['can_message'] == true || json['user_id'] != null,
      sentetikMi: json['is_synthetic'] == true,
      mediaPath: nullableText(json['media_path']),
      mediaType: nullableText(json['media_type']),
      cozumTarihi: DateTime.tryParse('${json['resolved_on']}')?.toLocal(),
      cozumGunu: int.tryParse('${json['resolution_days']}'),
      destekSayisi: int.tryParse('${json['support_count']}') ?? 0,
      cozumPuani: int.tryParse('${json['rating_score']}'),
      destekledimMi: json['supported_by_me'] == true,
      oncelikNedenleri: json['urgent_reasons'] is List
          ? (json['urgent_reasons'] as List).map((e) => e.toString()).toList()
          : const [],
      latitude: json['latitude'] != null
          ? double.tryParse(json['latitude'].toString())
          : null,
      longitude: json['longitude'] != null
          ? double.tryParse(json['longitude'].toString())
          : null,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'title': baslik,
      'category': kategori,
      'description': aciklama,
      'line': hat,
      'stop': durak,
      'status': durum,
      'created_at': tarih.toIso8601String(),
      'user_display_name': kullaniciAdi,
      'vehicle_plate': aracPlakasi,
      'is_synthetic': sentetikMi,
      'latitude': latitude,
      'longitude': longitude,
      'media_path': mediaPath,
      'media_type': mediaType,
    };
  }
}
