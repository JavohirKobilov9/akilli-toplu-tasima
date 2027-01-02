import 'dart:convert';

import '../models/complaint_comment.dart';

import '../models/complaint_event.dart';

import '../models/complaint_note.dart';

import '../models/complaint_message.dart';

import 'http_oturumlu.dart' as http;

import 'package:shared_preferences/shared_preferences.dart';

import '../models/asistan.dart';
import '../models/asistan_yonetim.dart';

import '../models/line.dart';

import '../models/line_schedule.dart';

import '../models/sikayet.dart';

import '../models/stop.dart';

/// Şikayet içeriği istendiğinde oturum yoksa ya da süresi dolduysa fırlatılır.
class OturumGerekli implements Exception {
  const OturumGerekli();

  @override
  String toString() => 'Oturum bulunamadı. Lütfen tekrar giriş yapın.';
}

/// Personel analizi (GET /admin/analytics).
/// Dönemde şikayet alan bir araç (plaka yazılmış şikayetlerden).
class AnalizArac {
  final String plaka;
  final int sikayet;
  final int acik;
  final List<String> hatlar;

  const AnalizArac(this.plaka, this.sikayet, this.acik, this.hatlar);

  factory AnalizArac.fromJson(Map<String, dynamic> j) => AnalizArac(
    '${j['plate']}',
    int.tryParse('${j['complaints']}') ?? 0,
    int.tryParse('${j['open']}') ?? 0,
    [for (final h in (j['lines'] as List? ?? const [])) '$h'],
  );
}

class AnalizGrubu {
  final String anahtar;
  final String? ad;
  final int cozulen;
  final double? ortalamaGun;
  final int acik;

  const AnalizGrubu(
    this.anahtar,
    this.ad,
    this.cozulen,
    this.ortalamaGun,
    this.acik,
  );

  factory AnalizGrubu.fromJson(Map<String, dynamic> j) => AnalizGrubu(
    '${j['key']}',
    j['name']?.toString(),
    int.tryParse('${j['resolved']}') ?? 0,
    double.tryParse('${j['average_days']}'),
    int.tryParse('${j['open']}') ?? 0,
  );
}

class AnalizTrend {
  final DateTime tarih;
  final int gelen;
  final int cozulen;

  const AnalizTrend(this.tarih, this.gelen, this.cozulen);
}

class Analiz {
  final int gun;
  final bool haftalik;
  final int gelen;
  final int cozulen;
  final double? ortalamaGun;
  final double? ortancaGun;
  final int acik;
  final int? enEskiAcikGun;
  final List<AnalizTrend> trend;
  final List<AnalizGrubu> hatlar;
  final List<AnalizGrubu> kategoriler;
  final List<AnalizArac> araclar;

  const Analiz({
    required this.gun,
    required this.haftalik,
    required this.gelen,
    required this.cozulen,
    required this.ortalamaGun,
    required this.ortancaGun,
    required this.acik,
    required this.enEskiAcikGun,
    required this.trend,
    required this.hatlar,
    required this.kategoriler,
    this.araclar = const [],
  });

  factory Analiz.fromJson(Map<String, dynamic> j) {
    final o = j['summary'] as Map<String, dynamic>;
    List<AnalizGrubu> grup(String k) => [
      for (final g in j[k] as List<dynamic>)
        AnalizGrubu.fromJson(g as Map<String, dynamic>),
    ];
    return Analiz(
      gun: int.tryParse('${j['days']}') ?? 30,
      haftalik: j['grouping'] == 'week',
      gelen: int.tryParse('${o['created']}') ?? 0,
      cozulen: int.tryParse('${o['resolved']}') ?? 0,
      ortalamaGun: double.tryParse('${o['average_resolution_days']}'),
      ortancaGun: double.tryParse('${o['median_resolution_days']}'),
      acik: int.tryParse('${o['open_now']}') ?? 0,
      enEskiAcikGun: int.tryParse('${o['oldest_open_days']}'),
      trend: [
        for (final t in j['trend'] as List<dynamic>)
          AnalizTrend(
            DateTime.parse('${(t as Map)['date']}'),
            int.tryParse('${t['created']}') ?? 0,
            int.tryParse('${t['resolved']}') ?? 0,
          ),
      ],
      hatlar: grup('resolution_by_line'),
      kategoriler: grup('resolution_by_category'),
      araclar: [
        for (final a in (j['complaints_by_vehicle'] as List? ?? const []))
          AnalizArac.fromJson(a as Map<String, dynamic>),
      ],
    );
  }
}

/// Formda gösterilen benzer (aynı hat ve kategoride açık) şikayet.
class BenzerSikayet {
  final int id;
  final String baslik;
  final String aciklama;
  final String durum;
  final DateTime? tarih;
  final String? durakAdi;
  final bool ayniDurak;
  final int? mesafeMetre;
  final int destekSayisi;
  final bool destekledimMi;

  BenzerSikayet({
    required this.id,
    required this.baslik,
    required this.aciklama,
    required this.durum,
    this.tarih,
    this.durakAdi,
    this.ayniDurak = false,
    this.mesafeMetre,
    this.destekSayisi = 0,
    this.destekledimMi = false,
  });

  factory BenzerSikayet.fromJson(Map<String, dynamic> j) => BenzerSikayet(
    id: int.tryParse('${j['id']}') ?? 0,
    baslik: j['title']?.toString() ?? '',
    aciklama: j['description']?.toString() ?? '',
    durum: j['status']?.toString() ?? '',
    tarih: DateTime.tryParse('${j['created_at']}')?.toLocal(),
    durakAdi: j['stop_name']?.toString(),
    ayniDurak: j['same_stop'] == true,
    mesafeMetre: int.tryParse('${j['distance_m']}'),
    destekSayisi: int.tryParse('${j['support_count']}') ?? 0,
    destekledimMi: j['supported_by_me'] == true,
  );

  /// "Aynı durak", "120 m uzakta" ya da durak adı.
  String? get konum => ayniDurak
      ? 'Aynı durak'
      : (mesafeMetre != null && mesafeMetre! <= 1000)
      ? '$mesafeMetre m uzakta'
      : durakAdi;
}

/// Destek işleminden sonraki güncel durum.
class DestekDurumu {
  final int sayi;
  final bool benDestekledim;
  const DestekDurumu(this.sayi, this.benDestekledim);
}

class ToplulukSonucu {
  final List<Sikayet> sikayetler;
  final int sonOtuzGundeCozulen;
  final double? ortalamaCozumGunu;

  const ToplulukSonucu({
    required this.sikayetler,
    required this.sonOtuzGundeCozulen,
    required this.ortalamaCozumGunu,
  });
}

class Rozet {
  final String ad;
  final String aciklama;
  final bool kazanildi;
  final String ilerleme;

  const Rozet(this.ad, this.aciklama, this.kazanildi, this.ilerleme);

  factory Rozet.fromJson(Map<String, dynamic> j) => Rozet(
    '${j['name']}',
    '${j['description']}',
    j['earned'] == true,
    '${j['progress']}',
  );
}

/// Kişi ve şikayet bilgisi yalnızca başyöneticiye gelir; moderatöre null'dur.
class Degerlendirme {
  final int puan;
  final String? yorum;
  final DateTime? tarih;
  final String? kullaniciAdi;
  final int? sikayetId;
  final String? sikayetBasligi;

  const Degerlendirme({
    required this.puan,
    this.yorum,
    this.tarih,
    this.kullaniciAdi,
    this.sikayetId,
    this.sikayetBasligi,
  });

  factory Degerlendirme.fromJson(Map<String, dynamic> j) => Degerlendirme(
    puan: int.tryParse('${j['score']}') ?? 0,
    yorum: j['comment']?.toString(),
    tarih: DateTime.tryParse('${j['rated_at'] ?? j['rated_on']}')?.toLocal(),
    kullaniciAdi: j['user_name']?.toString(),
    sikayetId: int.tryParse('${j['complaint_id']}'),
    sikayetBasligi: j['complaint_title']?.toString(),
  );
}

class ModeratorPerformansi {
  final String ad;
  final bool aktif;
  final int degerlendirmeSayisi;
  final double? ortalama;
  final Map<int, int> dagilim;
  final int onayliCozum;
  final double? ilkYanitSaat;
  final List<Rozet> rozetler;
  final List<Degerlendirme> sonDegerlendirmeler;

  const ModeratorPerformansi({
    required this.ad,
    required this.aktif,
    required this.degerlendirmeSayisi,
    required this.ortalama,
    required this.dagilim,
    required this.onayliCozum,
    required this.ilkYanitSaat,
    required this.rozetler,
    required this.sonDegerlendirmeler,
  });

  factory ModeratorPerformansi.fromJson(Map<String, dynamic> j) =>
      ModeratorPerformansi(
        ad: j['name']?.toString() ?? '',
        aktif: j['active'] != false,
        degerlendirmeSayisi: int.tryParse('${j['rating_count']}') ?? 0,
        ortalama: double.tryParse('${j['average']}'),
        dagilim: {
          for (final d in (j['distribution'] as List<dynamic>? ?? []))
            int.tryParse('${(d as Map)['score']}') ?? 0:
                int.tryParse('${d['count']}') ?? 0,
        },
        onayliCozum: int.tryParse('${j['confirmed_resolutions']}') ?? 0,
        ilkYanitSaat: double.tryParse('${j['average_first_reply_hours']}'),
        rozetler: [
          for (final r in (j['badges'] as List<dynamic>? ?? []))
            Rozet.fromJson(r as Map<String, dynamic>),
        ],
        sonDegerlendirmeler: [
          for (final r in (j['recent'] as List<dynamic>? ?? []))
            Degerlendirme.fromJson(r as Map<String, dynamic>),
        ],
      );
}

/// Şikayet sahibinin moderatör puanlama durumu.
class PuanDurumu {
  final bool puanVerilebilir;
  final int? puan;
  final String? yorum;
  final String moderatorAdi;
  final List<String> rozetler;

  const PuanDurumu({
    required this.puanVerilebilir,
    required this.puan,
    required this.yorum,
    required this.moderatorAdi,
    required this.rozetler,
  });

  factory PuanDurumu.fromJson(Map<String, dynamic> json) {
    final puan = json['rating'] as Map<String, dynamic>?;
    final moderator = json['moderator'] as Map<String, dynamic>?;
    return PuanDurumu(
      puanVerilebilir: json['can_rate'] == true,
      puan: int.tryParse('${puan?['score']}'),
      yorum: puan?['comment']?.toString(),
      moderatorAdi: moderator?['name']?.toString() ?? 'Moderatör',
      rozetler: [
        for (final r in (moderator?['badges'] as List<dynamic>? ?? [])) '$r',
      ],
    );
  }
}

class ApiService {
  Future<Map<String, dynamic>> getNotifications({int page = 1}) async {
    final response = await http.get(
      Uri.parse('$baseUrl/notifications?page=$page'),
      headers: {
        'Accept': 'application/json',
        'Authorization': 'Bearer ${await getToken()}',
      },
    );
    if (response.statusCode != 200) {
      throw Exception('Bildirimler alınamadı. Lütfen tekrar deneyin.');
    }
    return jsonDecode(response.body) as Map<String, dynamic>;
  }

  Future<void> markNotificationRead(int id) async {
    final response = await http.patch(
      Uri.parse('$baseUrl/notifications/$id/read'),
      headers: {
        'Accept': 'application/json',
        'Authorization': 'Bearer ${await getToken()}',
      },
    );
    if (response.statusCode != 200) throw Exception('Bildirim güncellenemedi.');
  }

  Future<Sikayet> getComplaint(int id) async {
    final response = await http.get(
      Uri.parse('$baseUrl/complaints/$id'),
      headers: await _okumaHeaders(),
    );
    if (response.statusCode == 401) throw const OturumGerekli();
    if (response.statusCode == 404) {
      throw Exception('Bu şikayet artık mevcut değil.');
    }
    if (response.statusCode != 200) throw Exception('Şikayet alınamadı.');
    return Sikayet.fromJson(
      jsonDecode(response.body)['data'] as Map<String, dynamic>,
    );
  }

  Future<void> registerPushDevice(String deviceToken) async {
    final token = await getToken();
    if (token == null) return;
    final response = await http.post(
      Uri.parse('$baseUrl/push-devices'),
      headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'Authorization': 'Bearer $token',
      },
      body: jsonEncode({'token': deviceToken}),
    );
    if (response.statusCode != 200) {
      throw Exception('Telefon bildirim kaydı yapılamadı.');
    }
  }

  final String baseUrl = const String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'http://10.0.2.2:8000/api',
  );

  Future<Map<String, dynamic>> uploadProfilePhoto(String filePath) async {
    final token = await getToken();

    if (token == null || token.isEmpty) {
      throw Exception('Oturum bulunamadı.');
    }

    final request = http.MultipartRequest(
      'POST',

      Uri.parse('$baseUrl/profile/photo'),
    );

    request.headers.addAll({
      'Accept': 'application/json',

      'Authorization': 'Bearer $token',
    });

    request.files.add(await http.MultipartFile.fromPath('photo', filePath));

    final streamedResponse = await request.send();

    final response = await http.Response.fromStream(streamedResponse);

    final Map<String, dynamic> data = jsonDecode(response.body);

    if (response.statusCode == 200) {
      return data;
    }

    throw Exception(
      'HTTP Kod: ${response.statusCode}\n'
      'Cevap: ${response.body}',
    );
  }

  Future<void> deleteProfilePhoto() async {
    final token = await getToken();

    if (token == null || token.isEmpty) {
      throw Exception('Oturum bulunamadı.');
    }

    final response = await http.delete(
      Uri.parse('$baseUrl/profile/photo'),

      headers: {'Accept': 'application/json', 'Authorization': 'Bearer $token'},
    );

    final Map<String, dynamic> data = jsonDecode(response.body);

    if (response.statusCode == 200) {
      return;
    }

    throw Exception(data['message'] ?? 'Profil fotoğrafı silinemedi.');
  }

  Future<Map<String, dynamic>> updateProfile({required String name}) async {
    final token = await getToken();

    if (token == null || token.isEmpty) {
      throw Exception('Oturum bulunamadı.');
    }

    final response = await http.patch(
      Uri.parse('$baseUrl/profile'),

      headers: {
        'Accept': 'application/json',

        'Content-Type': 'application/json',

        'Authorization': 'Bearer $token',
      },

      body: jsonEncode({'name': name}),
    );

    final Map<String, dynamic> data = jsonDecode(response.body);

    if (response.statusCode == 200) {
      return data;
    }

    throw Exception(data['message'] ?? 'Profil güncellenemedi.');
  }

  Future<void> requestEmailChangeCode({
    required String email,

    required String currentPassword,
  }) async {
    final token = await getToken();

    if (token == null || token.isEmpty) {
      throw Exception('Oturum bulunamadı.');
    }

    final response = await http.post(
      Uri.parse('$baseUrl/profile/email/request-code'),

      headers: {
        'Accept': 'application/json',

        'Content-Type': 'application/json',

        'Authorization': 'Bearer $token',
      },

      body: jsonEncode({'email': email, 'current_password': currentPassword}),
    );

    final Map<String, dynamic> data = jsonDecode(response.body);

    if (response.statusCode == 200) {
      return;
    }

    throw Exception(data['message'] ?? 'Doğrulama kodu gönderilemedi.');
  }

  Future<Map<String, dynamic>> confirmEmailChange({
    required String code,
  }) async {
    final token = await getToken();

    if (token == null || token.isEmpty) {
      throw Exception('Oturum bulunamadı.');
    }

    final response = await http.post(
      Uri.parse('$baseUrl/profile/email/confirm'),

      headers: {
        'Accept': 'application/json',

        'Content-Type': 'application/json',

        'Authorization': 'Bearer $token',
      },

      body: jsonEncode({'code': code}),
    );

    final Map<String, dynamic> data = jsonDecode(response.body);

    if (response.statusCode == 200) {
      return data;
    }

    throw Exception(data['message'] ?? 'E-posta doğrulanamadı.');
  }

  Future<void> deleteComplaint(int complaintId) async {
    final token = await getToken();

    if (token == null || token.isEmpty) {
      throw Exception('Oturum bulunamadı.');
    }

    final response = await http.delete(
      Uri.parse('$baseUrl/complaints/$complaintId'),

      headers: {'Accept': 'application/json', 'Authorization': 'Bearer $token'},
    );

    final Map<String, dynamic> data = jsonDecode(response.body);

    if (response.statusCode == 200) {
      return;
    }

    throw Exception(data['message'] ?? 'Şikayet silinemedi.');
  }

  Future<List<Sikayet>> getMyComplaints() async {
    final token = await getToken();

    if (token == null || token.isEmpty) {
      throw Exception('Oturum bulunamadı. Lütfen tekrar giriş yapın.');
    }

    final response = await http.get(
      Uri.parse('$baseUrl/my-complaints'),

      headers: {'Accept': 'application/json', 'Authorization': 'Bearer $token'},
    );

    if (response.statusCode == 200) {
      final Map<String, dynamic> jsonData = jsonDecode(response.body);

      final List<dynamic> data = jsonData['data'];

      return data
          .map((item) => Sikayet.fromJson(item as Map<String, dynamic>))
          .toList();
    }

    throw Exception(
      'Şikayetleriniz alınamadı.\n'
      'Kod: ${response.statusCode}\n'
      'Cevap: ${response.body}',
    );
  }

  String? _token;

  Future<void> saveToken(String token) async {
    _token = token;

    final prefs = await SharedPreferences.getInstance();

    await prefs.setString('auth_token', token);
  }

  Future<String?> getToken() async {
    if (_token != null) {
      return _token;
    }

    final prefs = await SharedPreferences.getInstance();

    _token = prefs.getString('auth_token');

    return _token;
  }

  Future<void> clearToken() async {
    _token = null;

    final prefs = await SharedPreferences.getInstance();

    await prefs.remove('auth_token');
  }

  Future<Map<String, dynamic>> login(String identifier, String password) async {
    final response = await http.post(
      Uri.parse('$baseUrl/login'),

      headers: {
        'Accept': 'application/json',

        'Content-Type': 'application/json',
      },

      body: jsonEncode({'identifier': identifier, 'password': password}),
    );

    final Map<String, dynamic> data = jsonDecode(response.body);

    if (response.statusCode == 200) {
      final String token = data['token'];

      await saveToken(token);

      return data;
    }

    if (response.statusCode == 423) {
      return {
        'success': false,

        'must_reset_password': true,

        'message': data['message'] ?? 'Şifrenizi yenilemeniz gerekiyor.',
      };
    }

    throw Exception(data['message'] ?? 'E-posta/telefon veya şifre hatalı.');
  }

  Future<Map<String, dynamic>> register(
    String name,

    String? email,

    String? phone,

    String password,
  ) async {
    final response = await http.post(
      Uri.parse('$baseUrl/register'),

      headers: {
        'Accept': 'application/json',

        'Content-Type': 'application/json',
      },

      body: jsonEncode({
        'name': name,

        'email': email,

        'phone': phone,

        'password': password,
      }),
    );

    final Map<String, dynamic> data = jsonDecode(response.body);

    if (response.statusCode == 201) {
      final String token = data['token'];

      await saveToken(token);

      return data;
    }

    throw Exception(data['message'] ?? 'Kayıt oluşturulamadı.');
  }

  Future<Map<String, String>> _okumaHeaders() async {
    final token = await getToken();
    return {
      'Accept': 'application/json',
      if (token != null && token.isNotEmpty) 'Authorization': 'Bearer $token',
    };
  }

  /// Girişsiz de alınabilen harita pinleri: yalnızca konum, kategori, hat kodu ve numara.
  Future<List<Sikayet>> getHaritaPinleri({String sure = 'all'}) async {
    final response = await http.get(
      Uri.parse('$baseUrl/map/complaints')
          .replace(queryParameters: sure == 'all' ? null : {'period': sure}),
      headers: {'Accept': 'application/json'},
    );
    if (response.statusCode != 200) {
      throw Exception(
        'Harita pinleri alınamadı (HTTP ${response.statusCode}).',
      );
    }
    final data = jsonDecode(response.body)['data'] as List<dynamic>;
    return data.map((e) {
      final pin = e as Map<String, dynamic>;
      return Sikayet.fromJson({...pin, 'line': pin['line_code']});
    }).toList();
  }

  /// Topluluk listesi: yalnızca giriş yapmış üyeler.
  /// Topluluk listesi. sekme: 'current' | 'resolved'; sure: 'all' | 'day' | 'week' | 'month'.
  /// Aynı hat ve kategoride açık şikayetler (en fazla 5; yakındakiler önce).
  Future<List<BenzerSikayet>> getBenzerSikayetler({
    required int hatId,
    required String kategori,
    int? durakId,
    double? latitude,
    double? longitude,
  }) async {
    final response = await http.get(
      Uri.parse('$baseUrl/complaints/similar').replace(
        queryParameters: {
          'line_id': '$hatId',
          'category': kategori,
          if (durakId != null) 'stop_id': '$durakId',
          if (latitude != null && longitude != null) ...{
            'latitude': '$latitude',
            'longitude': '$longitude',
          },
        },
      ),
      headers: await _mesajHeaders(),
    );
    if (response.statusCode != 200) return [];
    final list = jsonDecode(response.body)['data'] as List;
    return list
        .map((e) => BenzerSikayet.fromJson(e as Map<String, dynamic>))
        .toList();
  }

  /// "Ben de yaşıyorum" desteği verir (destekle=true) ya da geri alır.
  Future<DestekDurumu> destekle(int sikayetId, bool destekle) async {
    final uri = Uri.parse('$baseUrl/complaints/$sikayetId/support');
    final headers = await _mesajHeaders();
    final response = destekle
        ? await http.post(uri, headers: headers)
        : await http.delete(uri, headers: headers);
    if (response.statusCode != 200) {
      throw Exception(_mesajHatasi(response, 'Destek kaydedilemedi.'));
    }
    final data = jsonDecode(response.body)['data'] as Map<String, dynamic>;
    return DestekDurumu(
      int.tryParse('${data['support_count']}') ?? 0,
      data['supported_by_me'] == true,
    );
  }

  /// Akıllı Taşıt Asistanı. Giriş yapılmışsa oturum anahtarı da gönderilir;
  /// böylece "şikayetlerim ne durumda?" gibi sorular kişiye özel cevaplanır.
  Future<AsistanCevabi> asistanSor(
    String mesaj, {
    Map<String, dynamic>? baglam,
  }) async {
    final token = await getToken();
    final response = await http.post(
      Uri.parse('$baseUrl/assistant'),
      headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        if (token != null && token.isNotEmpty) 'Authorization': 'Bearer $token',
      },
      body: jsonEncode({'message': mesaj, 'context': ?baglam}),
    );
    if (response.statusCode != 200) {
      throw Exception('Asistana ulaşılamadı.');
    }
    return AsistanCevabi.fromJson(
      jsonDecode(response.body)['data'] as Map<String, dynamic>,
    );
  }

  /// Personel: asistandan "yetkili ile iletişime geç" ile gelen talepler.
  Future<List<Sikayet>> getAsistanTalepleri() async {
    final response = await http.get(
      Uri.parse('$baseUrl/admin/complaints?support=1'),
      headers: await _mesajHeaders(),
    );
    if (response.statusCode != 200) {
      throw Exception(_mesajHatasi(response, 'Talepler alınamadı.'));
    }
    return (jsonDecode(response.body)['data'] as List)
        .map((e) => Sikayet.fromJson(e as Map<String, dynamic>))
        .toList();
  }

  /// Talebi "Çözüldü" yapar; not kullanıcıya gösterilir.
  Future<void> asistanTalebiniKapat(int id, String not) async {
    final response = await http.patch(
      Uri.parse('$baseUrl/complaints/$id/status'),
      headers: await _mesajHeaders(),
      body: jsonEncode({'status': 'Çözüldü', 'resolution_note': not}),
    );
    if (response.statusCode != 200) {
      throw Exception(_mesajHatasi(response, 'Talep kapatılamadı.'));
    }
  }

  // ---- Asistan yönetimi (yalnızca başyönetici) ----

  Future<AsistanOzeti> asistanOzeti() async {
    final response = await http.get(
      Uri.parse('$baseUrl/super-admin/assistant/summary'),
      headers: await _mesajHeaders(),
    );
    if (response.statusCode != 200) {
      throw Exception(_mesajHatasi(response, 'Asistan özeti alınamadı.'));
    }
    return AsistanOzeti.fromJson(
      jsonDecode(response.body)['data'] as Map<String, dynamic>,
    );
  }

  Future<List<HazirAsistanCevabi>> asistanHazirCevaplar() async {
    final response = await http.get(
      Uri.parse('$baseUrl/super-admin/assistant/answers'),
      headers: await _mesajHeaders(),
    );
    if (response.statusCode != 200) {
      throw Exception(_mesajHatasi(response, 'Hazır cevaplar alınamadı.'));
    }
    return (jsonDecode(response.body)['data'] as List)
        .map((e) => HazirAsistanCevabi.fromJson(e as Map<String, dynamic>))
        .toList();
  }

  Future<void> asistanCevapKaydet(HazirAsistanCevabi cevap) async {
    final url = '$baseUrl/super-admin/assistant/answers';
    final headers = await _mesajHeaders();
    final body = jsonEncode(cevap.toJson());
    final response = cevap.id == null
        ? await http.post(Uri.parse(url), headers: headers, body: body)
        : await http.put(Uri.parse('$url/${cevap.id}'), headers: headers, body: body);
    if (response.statusCode != 200 && response.statusCode != 201) {
      throw Exception(_mesajHatasi(response, 'Cevap kaydedilemedi.'));
    }
  }

  Future<void> asistanCevapSil(int id) async {
    final response = await http.delete(
      Uri.parse('$baseUrl/super-admin/assistant/answers/$id'),
      headers: await _mesajHeaders(),
    );
    if (response.statusCode != 200) {
      throw Exception(_mesajHatasi(response, 'Cevap silinemedi.'));
    }
  }

  /// Soruyu "ele alındı" yapar; cevaplanamayan listesinden kalkar.
  Future<void> asistanSoruKapat(String norm) async {
    final response = await http.post(
      Uri.parse('$baseUrl/super-admin/assistant/handle'),
      headers: await _mesajHeaders(),
      body: jsonEncode({'norm': norm}),
    );
    if (response.statusCode != 200) {
      throw Exception(_mesajHatasi(response, 'Soru işaretlenemedi.'));
    }
  }

  /// "Yetkili ile iletişime geç": sohbet özetiyle bir talep açılır (giriş gerekir).
  /// Dönen: (talep numarası, zaten açık talep var mıydı).
  Future<(int, bool)> asistanYetkiliyeIlet({
    required String soru,
    required List<Map<String, String>> sohbet,
    String? hatKodu,
  }) async {
    final response = await http.post(
      Uri.parse('$baseUrl/assistant/handoff'),
      headers: await _mesajHeaders(),
      body: jsonEncode({
        'question': soru,
        'transcript': sohbet,
        'line_code': ?hatKodu,
      }),
    );
    if (response.statusCode != 200 && response.statusCode != 201) {
      throw Exception(_mesajHatasi(response, 'Talep iletilemedi.'));
    }
    final data = jsonDecode(response.body)['data'] as Map<String, dynamic>;
    return ((data['complaint_id'] as num).toInt(), data['existing'] == true);
  }

  /// Asistan cevabına 👍 / 👎 (panelde cevaplanamayanlar ve işe yaramayanlar görünür).
  Future<void> asistanGeriBildirim(int kayitNo, bool isYaradi) async {
    try {
      await http.post(
        Uri.parse('$baseUrl/assistant/feedback'),
        headers: {'Accept': 'application/json', 'Content-Type': 'application/json'},
        body: jsonEncode({'log_id': kayitNo, 'helpful': isYaradi}),
      );
    } catch (_) {
      // Geri bildirim isteğe bağlıdır; hata kullanıcıya gösterilmez.
    }
  }

  /// Başlık/açıklamadaki anahtar kelimelere göre kategori önerisi.
  /// Dönen: (kategori, anahtar kelime) ya da null.
  Future<(String, String)?> kategoriOner(String metin) async {
    final response = await http.post(
      Uri.parse('$baseUrl/complaints/suggest-category'),
      headers: await _mesajHeaders(),
      body: jsonEncode({'text': metin}),
    );
    if (response.statusCode != 200) return null;
    final data = jsonDecode(response.body)['data'] as Map<String, dynamic>;
    final kategori = data['category']?.toString();
    final kelime = data['keyword']?.toString();
    if (kategori == null || kelime == null) return null;
    return (kategori, kelime);
  }

  /// Personel analizi: gun = 7 | 30 | 90 | 365.
  Future<Analiz> getAnaliz(int gun) async {
    final response = await http.get(
      Uri.parse('$baseUrl/admin/analytics?days=$gun'),
      headers: await _mesajHeaders(),
    );
    if (response.statusCode != 200) {
      throw Exception(_mesajHatasi(response, 'Analiz verileri alınamadı.'));
    }
    return Analiz.fromJson(
      jsonDecode(response.body)['data'] as Map<String, dynamic>,
    );
  }

  Future<ToplulukSonucu> getToplulukSikayetleri({
    String sekme = 'current',
    String sure = 'all',
  }) async {
    final response = await http.get(
      Uri.parse('$baseUrl/complaints')
          .replace(queryParameters: {'tab': sekme, 'period': sure}),
      headers: await _okumaHeaders(),
    );
    if (response.statusCode == 401) throw const OturumGerekli();
    if (response.statusCode != 200) {
      throw Exception('Şikayetler alınamadı (${response.statusCode}).');
    }
    final json = jsonDecode(response.body) as Map<String, dynamic>;
    final ozet = json['summary'] as Map<String, dynamic>?;
    return ToplulukSonucu(
      sikayetler: [
        for (final item in json['data'] as List<dynamic>)
          Sikayet.fromJson(item as Map<String, dynamic>),
      ],
      sonOtuzGundeCozulen:
          int.tryParse('${ozet?['resolved_last_30_days']}') ?? 0,
      ortalamaCozumGunu: double.tryParse('${ozet?['average_resolution_days']}'),
    );
  }

  Future<List<Sikayet>> getSikayetler({String sure = 'all'}) async {
    final response = await http.get(
      Uri.parse('$baseUrl/complaints')
          .replace(queryParameters: sure == 'all' ? null : {'period': sure}),
      headers: await _okumaHeaders(),
    );

    if (response.statusCode == 401) throw const OturumGerekli();

    if (response.statusCode == 200) {
      final Map<String, dynamic> jsonData = jsonDecode(response.body);

      final List<dynamic> data = jsonData['data'];

      return data
          .map((item) => Sikayet.fromJson(item as Map<String, dynamic>))
          .toList();
    }

    throw Exception(
      'Şikayetler alınamadı.\n'
      'Kod: ${response.statusCode}\n'
      'Cevap: ${response.body}',
    );
  }
  // bitis

  Future<List<Sikayet>> getAdminSikayetler() async {
    final token = await getToken();

    if (token == null || token.isEmpty) {
      throw Exception('Oturum bulunamadı. Lütfen tekrar giriş yapın.');
    }

    final response = await http.get(
      Uri.parse('$baseUrl/admin/complaints'),
      headers: {'Accept': 'application/json', 'Authorization': 'Bearer $token'},
    );

    if (response.statusCode == 200) {
      final Map<String, dynamic> jsonData = jsonDecode(response.body);

      final List<dynamic> data = jsonData['data'];

      return data
          .map((item) => Sikayet.fromJson(item as Map<String, dynamic>))
          .toList();
    }

    if (response.statusCode == 401) {
      throw Exception('Oturum süresi dolmuş. Tekrar giriş yapın.');
    }

    if (response.statusCode == 403) {
      throw Exception('Bu işlem için yönetici yetkisi gerekiyor.');
    }

    throw Exception(
      'Yönetici şikayetleri alınamadı. '
      'HTTP ${response.statusCode}',
    );
  }

  // Şikayeti isteğe bağlı fotoğraf veya video ile Laravel API'ye gönderir.
  Future<bool> sikayetOlustur({
    String baslik = '',
    required String kategori,
    required String aciklama,
    required int lineId,
    int? stopId,
    String? aracPlakasi,
    double? latitude,
    double? longitude,
    String? mediaPath,
  }) async {
    final token = await getToken();

    if (token == null || token.isEmpty) {
      throw Exception('Oturum bulunamadı. Lütfen tekrar giriş yapın.');
    }

    final request = http.MultipartRequest(
      'POST',
      Uri.parse('$baseUrl/complaints'),
    );

    request.headers.addAll({
      'Accept': 'application/json',
      'Authorization': 'Bearer $token',
    });

    // Multipart alanlarında tüm değerler metin olmalıdır.
    request.fields.addAll({
      'category': kategori,
      'description': aciklama,
      'line_id': lineId.toString(),
      // Başlık artık istenmez; boşsa sunucu kategori ve hat kodundan üretir.
      if (baslik.trim().isNotEmpty) 'title': baslik.trim(),
    });

    if (stopId != null) {
      request.fields['stop_id'] = stopId.toString();
    }
    if (aracPlakasi != null && aracPlakasi.isNotEmpty) {
      request.fields['vehicle_plate'] = aracPlakasi;
    }
    if (latitude != null) {
      request.fields['latitude'] = latitude.toString();
    }
    if (longitude != null) {
      request.fields['longitude'] = longitude.toString();
    }

    // Fotoğraf/video zorunlu değil; seçildiyse tek dosya eklenir.
    if (mediaPath != null && mediaPath.trim().isNotEmpty) {
      request.files.add(await http.MultipartFile.fromPath('media', mediaPath));
    }

    // Content-Type başlığını manuel eklemiyoruz:
    // MultipartRequest gerekli boundary değerini kendi ayarlar.
    final streamedResponse = await request.send();
    final response = await http.Response.fromStream(streamedResponse);

    if (response.statusCode == 201) {
      return true;
    }

    String errorMessage = 'Şikayet gönderilemedi.';
    try {
      final decoded = jsonDecode(response.body);
      if (decoded is Map<String, dynamic>) {
        final errors = decoded['errors'];
        if (errors is Map && errors.isNotEmpty) {
          final firstError = errors.values.first;
          if (firstError is List && firstError.isNotEmpty) {
            errorMessage = firstError.first.toString();
          }
        } else if (decoded['message'] is String) {
          errorMessage = decoded['message'] as String;
        }
      }
    } catch (_) {
      // Sunucu JSON dışı hata döndürürse genel mesajı göster.
    }

    throw Exception('$errorMessage (HTTP ${response.statusCode})');
  }

  // ---- Şikayet mesajlaşması (şikayet eden <-> belediye personeli) ----

  Future<Map<String, String>> _mesajHeaders() async {
    final token = await getToken();
    if (token == null || token.isEmpty) {
      throw Exception('Oturum bulunamadı. Lütfen tekrar giriş yapın.');
    }
    return {
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      'Authorization': 'Bearer $token',
    };
  }

  /// Moderatörün kendi puan özeti (değerlendirmeler anonim).
  Future<ModeratorPerformansi> getPerformansim() async {
    final response = await http.get(
      Uri.parse('$baseUrl/moderator/performance'),
      headers: await _mesajHeaders(),
    );
    if (response.statusCode != 200) {
      throw Exception(_mesajHatasi(response, 'Puan bilgisi alınamadı.'));
    }
    return ModeratorPerformansi.fromJson(
      jsonDecode(response.body)['data'] as Map<String, dynamic>,
    );
  }

  /// Başyönetici: bütün moderatörlerin özeti ve ayrıntılı değerlendirmeleri.
  Future<List<ModeratorPerformansi>> getModeratorPerformanslari() async {
    final response = await http.get(
      Uri.parse('$baseUrl/super-admin/moderator-performance'),
      headers: await _mesajHeaders(),
    );
    if (response.statusCode != 200) {
      throw Exception(_mesajHatasi(response, 'Puan bilgisi alınamadı.'));
    }
    return [
      for (final m in jsonDecode(response.body)['data'] as List<dynamic>)
        ModeratorPerformansi.fromJson(m as Map<String, dynamic>),
    ];
  }

  Future<PuanDurumu> getPuanDurumu(int complaintId) async {
    final response = await http.get(
      Uri.parse('$baseUrl/complaints/$complaintId/rating'),
      headers: await _mesajHeaders(),
    );
    if (response.statusCode != 200) {
      throw Exception(_mesajHatasi(response, 'Puan bilgisi alınamadı.'));
    }
    return PuanDurumu.fromJson(
      jsonDecode(response.body)['data'] as Map<String, dynamic>,
    );
  }

  Future<PuanDurumu> puanVer(
    int complaintId, {
    required int puan,
    String yorum = '',
  }) async {
    final response = await http.post(
      Uri.parse('$baseUrl/complaints/$complaintId/rating'),
      headers: await _mesajHeaders(),
      body: jsonEncode({'score': puan, if (yorum.isNotEmpty) 'comment': yorum}),
    );
    if (response.statusCode != 200) {
      throw Exception(_mesajHatasi(response, 'Puan kaydedilemedi.'));
    }
    return PuanDurumu.fromJson(
      jsonDecode(response.body)['data'] as Map<String, dynamic>,
    );
  }

  String _mesajHatasi(http.Response response, String varsayilan) {
    try {
      final decoded = jsonDecode(response.body);
      if (decoded is Map<String, dynamic>) {
        final errors = decoded['errors'];
        if (errors is Map && errors.isNotEmpty) {
          final first = errors.values.first;
          if (first is List && first.isNotEmpty) return first.first.toString();
        }
        if (decoded['message'] is String) return decoded['message'] as String;
      }
    } catch (_) {}
    return '$varsayilan (HTTP ${response.statusCode})';
  }

  // Hesapsız misafir takip koduyla (X-Guest-Token), hesaplı kullanıcı oturumla yazışır.
  Future<Map<String, String>> _mesajHeadersFor(String? misafirToken) async {
    if (misafirToken == null) return _mesajHeaders();
    return {
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      'X-Guest-Token': misafirToken,
    };
  }

  String _mesajYolu(int complaintId, String? misafirToken) =>
      misafirToken == null
      ? '$baseUrl/complaints/$complaintId/messages'
      : '$baseUrl/guest/complaints/$complaintId/messages';

  /// [afterId] verilirse yalnızca daha yeni mesajlar gelir (yenileme için).
  Future<ChatUpdate> getMessages(
    int complaintId, {
    int afterId = 0,
    String? misafirToken,
  }) async {
    final response = await http.get(
      Uri.parse('${_mesajYolu(complaintId, misafirToken)}?after_id=$afterId'),
      headers: await _mesajHeadersFor(misafirToken),
    );
    if (response.statusCode != 200) {
      throw Exception(_mesajHatasi(response, 'Mesajlar alınamadı.'));
    }
    return ChatUpdate.fromJson(
      jsonDecode(response.body) as Map<String, dynamic>,
    );
  }

  Future<ComplaintMessage> sendMessage(
    int complaintId,
    String body, {
    String? misafirToken,
  }) async {
    final response = await http.post(
      Uri.parse(_mesajYolu(complaintId, misafirToken)),
      headers: await _mesajHeadersFor(misafirToken),
      body: jsonEncode({'body': body}),
    );
    if (response.statusCode != 201) {
      throw Exception(_mesajHatasi(response, 'Mesaj gönderilemedi.'));
    }
    return ComplaintMessage.fromJson(
      jsonDecode(response.body)['data'] as Map<String, dynamic>,
    );
  }

  /// Durumu değiştirmeden şikayet edene resmi yanıt yazar (moderatör / başyönetici).
  Future<void> resmiYanitKaydet(int complaintId, String yanit) async {
    final response = await http.patch(
      Uri.parse('$baseUrl/complaints/$complaintId/reply'),
      headers: await _mesajHeaders(),
      body: jsonEncode({'moderator_reply': yanit}),
    );
    if (response.statusCode != 200) {
      throw Exception(_mesajHatasi(response, 'Yanıt kaydedilemedi.'));
    }
  }

  // ---- Dahili notlar (yalnızca belediye personeli) ----

  Future<List<ComplaintNote>> getNotes(int complaintId) async {
    final response = await http.get(
      Uri.parse('$baseUrl/complaints/$complaintId/notes'),
      headers: await _mesajHeaders(),
    );
    if (response.statusCode != 200) {
      throw Exception(_mesajHatasi(response, 'Notlar alınamadı.'));
    }
    final data = jsonDecode(response.body)['data'] as List<dynamic>;
    return data
        .map((e) => ComplaintNote.fromJson(e as Map<String, dynamic>))
        .toList();
  }

  Future<ComplaintNote> addNote(int complaintId, String body) async {
    final response = await http.post(
      Uri.parse('$baseUrl/complaints/$complaintId/notes'),
      headers: await _mesajHeaders(),
      body: jsonEncode({'body': body}),
    );
    if (response.statusCode != 201) {
      throw Exception(_mesajHatasi(response, 'Not eklenemedi.'));
    }
    return ComplaintNote.fromJson(
      jsonDecode(response.body)['data'] as Map<String, dynamic>,
    );
  }

  Future<void> deleteNote(int noteId) async {
    final response = await http.delete(
      Uri.parse('$baseUrl/notes/$noteId'),
      headers: await _mesajHeaders(),
    );
    if (response.statusCode != 200) {
      throw Exception(_mesajHatasi(response, 'Not silinemedi.'));
    }
  }

  /// Çözüm onayı: şikayet eden "sorun çözüldü mü?" sorusuna evet/hayır der.
  /// [misafirToken] verilirse hesapsız misafir takip koduyla yanıtlar.
  Future<void> cozumeYanitVer(
    int complaintId, {
    required bool evet,
    String? yorum,
    String? misafirToken,
  }) async {
    final response = await http.post(
      Uri.parse(
        misafirToken == null
            ? '$baseUrl/complaints/$complaintId/resolution'
            : '$baseUrl/guest/complaints/$complaintId/resolution',
      ),
      headers: await _mesajHeadersFor(misafirToken),
      body: jsonEncode({
        'answer': evet ? 'yes' : 'no',
        if (yorum != null && yorum.trim().isNotEmpty) 'comment': yorum.trim(),
      }),
    );
    if (response.statusCode != 200) {
      throw Exception(_mesajHatasi(response, 'Yanıt gönderilemedi.'));
    }
  }

  /// Şikayet geçmişi. Giriş yapmış personel için değiştiren kişinin adı da gelir.
  Future<List<ComplaintEvent>> getTimeline(int complaintId) async {
    final token = await getToken();
    final response = await http.get(
      Uri.parse('$baseUrl/complaints/$complaintId/timeline'),
      headers: {
        'Accept': 'application/json',
        if (token != null && token.isNotEmpty) 'Authorization': 'Bearer $token',
      },
    );
    if (response.statusCode != 200) {
      throw Exception(
        'Şikayet geçmişi alınamadı (HTTP ${response.statusCode}).',
      );
    }
    final data = jsonDecode(response.body)['data'] as List<dynamic>;
    return data
        .map((e) => ComplaintEvent.fromJson(e as Map<String, dynamic>))
        .toList();
  }

  /// Mesaj kutusu: mesajı olan şikayetler, en yeni mesaj üstte.
  Future<List<ConversationSummary>> getConversations() async {
    final response = await http.get(
      Uri.parse('$baseUrl/messages/conversations'),
      headers: await _mesajHeaders(),
    );
    if (response.statusCode != 200) {
      throw Exception(_mesajHatasi(response, 'Mesajlar alınamadı.'));
    }
    final data = jsonDecode(response.body)['data'] as List<dynamic>;
    return data
        .map((e) => ConversationSummary.fromJson(e as Map<String, dynamic>))
        .toList();
  }

  /// Okunmamış mesajı olan şikayetler: {şikayetId: okunmamış sayısı}
  Future<Map<int, int>> getUnreadMessageCounts() async {
    final response = await http.get(
      Uri.parse('$baseUrl/messages/unread'),
      headers: await _mesajHeaders(),
    );
    if (response.statusCode != 200) return {};
    final data = jsonDecode(response.body)['data'] as List<dynamic>;
    return {
      for (final row in data)
        int.tryParse('${(row as Map)['complaint_id']}') ?? 0:
            int.tryParse('${row['count']}') ?? 0,
    };
  }

  Future<List<Line>> getLines() async {
    final response = await http.get(
      Uri.parse('$baseUrl/lines'),

      headers: {'Accept': 'application/json'},
    );

    if (response.statusCode == 200) {
      final Map<String, dynamic> jsonData = jsonDecode(response.body);

      final List<dynamic> data = jsonData['data'];

      return data
          .map((item) => Line.fromJson(item as Map<String, dynamic>))
          .toList();
    }

    throw Exception(
      'Hatlar alınamadı.\n'
      'Kod: ${response.statusCode}\n'
      'Cevap: ${response.body}',
    );
  }

  Future<List<Stop>> getStops(int lineId) async {
    final response = await http.get(
      Uri.parse('$baseUrl/lines/$lineId/stops'),

      headers: {'Accept': 'application/json'},
    );

    if (response.statusCode == 200) {
      final Map<String, dynamic> jsonData = jsonDecode(response.body);

      final List<dynamic> data = jsonData['data'];

      return data
          .map((item) => Stop.fromJson(item as Map<String, dynamic>))
          .toList();
    }

    throw Exception(
      'Duraklar alınamadı.\n'
      'Kod: ${response.statusCode}\n'
      'Cevap: ${response.body}',
    );
  }

  Future<List<LineSchedule>> getSchedules(int lineId) async {
    final response = await http.get(
      Uri.parse('$baseUrl/lines/$lineId/schedules'),

      headers: {'Accept': 'application/json'},
    );

    if (response.statusCode == 200) {
      final Map<String, dynamic> jsonData = jsonDecode(response.body);

      final List<dynamic> data = jsonData['data'];

      return data
          .map((item) => LineSchedule.fromJson(item as Map<String, dynamic>))
          .toList();
    }

    throw Exception(
      'Sefer saatleri alınamadı.\n'
      'Kod: ${response.statusCode}\n'
      'Cevap: ${response.body}',
    );
  }

  Future<List<ComplaintComment>> getComments(int complaintId) async {
    // Yorumlar üyelere özeldir; kullanıcının kendi tepkisi de döner.
    final token = await getToken();

    final response = await http.get(
      Uri.parse('$baseUrl/complaints/$complaintId/comments'),

      headers: {
        'Accept': 'application/json',

        if (token != null && token.isNotEmpty) 'Authorization': 'Bearer $token',
      },
    );

    if (response.statusCode == 200) {
      final Map<String, dynamic> jsonData = jsonDecode(response.body);

      final List<dynamic> data = jsonData['data'];

      return data
          .map(
            (item) => ComplaintComment.fromJson(item as Map<String, dynamic>),
          )
          .toList();
    }

    throw Exception(
      'Yorumlar alınamadı.\n'
      'Kod: ${response.statusCode}\n'
      'Cevap: ${response.body}',
    );
  }

  Future<Map<String, dynamic>> reactToComment({
    required int commentId,

    required String reaction,
  }) async {
    final token = await getToken();

    if (token == null || token.isEmpty) {
      throw Exception('Oturum bulunamadı. Lütfen tekrar giriş yapın.');
    }

    final response = await http.post(
      Uri.parse('$baseUrl/comments/$commentId/reaction'),

      headers: {
        'Accept': 'application/json',

        'Content-Type': 'application/json',

        'Authorization': 'Bearer $token',
      },

      body: jsonEncode({'reaction': reaction}),
    );

    if (response.statusCode == 200) {
      final Map<String, dynamic> jsonData = jsonDecode(response.body);

      return jsonData['data'];
    }

    throw Exception(
      'Oy işlemi başarısız.\n'
      'Kod: ${response.statusCode}\n'
      'Cevap: ${response.body}',
    );
  }

  Future<ComplaintComment> addComment({
    required int complaintId,

    required String comment,
  }) async {
    final token = await getToken();

    if (token == null || token.isEmpty) throw const OturumGerekli();

    final response = await http.post(
      Uri.parse('$baseUrl/complaints/$complaintId/comments'),

      headers: {
        'Accept': 'application/json',

        'Content-Type': 'application/json',

        'Authorization': 'Bearer $token',
      },

      body: jsonEncode({'comment': comment}),
    );

    if (response.statusCode == 201) {
      final Map<String, dynamic> jsonData = jsonDecode(response.body);

      return ComplaintComment.fromJson(jsonData['data']);
    }

    throw Exception(
      'Yorum gönderilemedi.\n'
      'Kod: ${response.statusCode}\n'
      'Cevap: ${response.body}',
    );
  }

  Future<bool> deleteComment(int commentId) async {
    final token = await getToken();

    if (token == null || token.isEmpty) {
      throw Exception('Oturum bulunamadı. Lütfen tekrar giriş yapın.');
    }

    final response = await http.delete(
      Uri.parse('$baseUrl/comments/$commentId'),

      headers: {'Accept': 'application/json', 'Authorization': 'Bearer $token'},
    );

    if (response.statusCode == 200) {
      return true;
    }

    throw Exception(
      'Yorum silinemedi.\n'
      'Kod: ${response.statusCode}\n'
      'Cevap: ${response.body}',
    );
  }

  Future<void> freezeAccount({required String password}) async {
    final token = await getToken();

    if (token == null || token.isEmpty) {
      throw Exception('Oturum bulunamadı. Lütfen tekrar giriş yapın.');
    }

    final response = await http.post(
      Uri.parse('$baseUrl/account/freeze'),
      headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'Authorization': 'Bearer $token',
      },
      body: jsonEncode({'password': password}),
    );

    Map<String, dynamic> data = {};

    try {
      final decoded = jsonDecode(response.body);

      if (decoded is Map<String, dynamic>) {
        data = decoded;
      }
    } catch (_) {}

    if (response.statusCode == 200) {
      await clearToken();
      return;
    }

    throw Exception(data['message'] ?? 'Hesap dondurulamadı.');
  }

  Future<void> deleteAccount({required String password}) async {
    final token = await getToken();

    if (token == null || token.isEmpty) {
      throw Exception('Oturum bulunamadı. Lütfen tekrar giriş yapın.');
    }

    final response = await http.delete(
      Uri.parse('$baseUrl/account'),
      headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'Authorization': 'Bearer $token',
      },
      body: jsonEncode({'password': password}),
    );

    final Map<String, dynamic> data = jsonDecode(response.body);

    if (response.statusCode == 200) {
      await clearToken();
      return;
    }

    throw Exception(data['message'] ?? 'Hesap silinemedi.');
  }

  Future<Map<String, dynamic>> getMe() async {
    final token = await getToken();

    if (token == null || token.isEmpty) {
      throw Exception('Oturum bulunamadı.');
    }

    final response = await http.get(
      Uri.parse('$baseUrl/me'),

      headers: {'Accept': 'application/json', 'Authorization': 'Bearer $token'},
    );

    if (response.statusCode == 200) {
      final Map<String, dynamic> data = jsonDecode(response.body);

      return data['user'];
    }

    if (response.statusCode == 401) {
      await clearToken();

      throw Exception('Oturum süresi sona ermiş.');
    }

    throw Exception(
      'Kullanıcı bilgileri alınamadı.\n'
      'Kod: ${response.statusCode}',
    );
  }

  Future<bool> isLoggedIn() async {
    final token = await getToken();

    if (token == null || token.isEmpty) {
      return false;
    }

    try {
      await getMe();

      return true;
    } catch (_) {
      return false;
    }
  }

  Future<void> logout() async {
    final token = await getToken();

    if (token != null && token.isNotEmpty) {
      await http.post(
        Uri.parse('$baseUrl/logout'),

        headers: {
          'Accept': 'application/json',

          'Authorization': 'Bearer $token',
        },
      );
    }

    await clearToken();
  }

  Future<void> requestPasswordResetCode(String identifier) async {
    final response = await http.post(
      Uri.parse('$baseUrl/forgot-password/request-code'),

      headers: {
        'Accept': 'application/json',

        'Content-Type': 'application/json',
      },

      body: jsonEncode({'identifier': identifier}),
    );

    final Map<String, dynamic> data = jsonDecode(response.body);

    if (response.statusCode == 200) {
      return;
    }

    throw Exception(data['message'] ?? 'Doğrulama kodu gönderilemedi.');
  }

  Future<void> resetPassword({
    required String identifier,

    required String code,

    required String password,
  }) async {
    final response = await http.post(
      Uri.parse('$baseUrl/forgot-password/reset'),

      headers: {
        'Accept': 'application/json',

        'Content-Type': 'application/json',
      },

      body: jsonEncode({
        'identifier': identifier,

        'code': code,

        'password': password,

        'password_confirmation': password,
      }),
    );

    final Map<String, dynamic> data = jsonDecode(response.body);

    if (response.statusCode == 200) {
      return;
    }

    throw Exception(data['message'] ?? 'Şifre yenilenemedi.');
  }

  Future<void> changePassword({
    required String currentPassword,

    required String newPassword,
  }) async {
    final token = await getToken();

    if (token == null || token.isEmpty) {
      throw Exception('Oturum bulunamadı.');
    }

    final response = await http.post(
      Uri.parse('$baseUrl/change-password'),

      headers: {
        'Accept': 'application/json',

        'Content-Type': 'application/json',

        'Authorization': 'Bearer $token',
      },

      body: jsonEncode({
        'current_password': currentPassword,

        'password': newPassword,

        'password_confirmation': newPassword,
      }),
    );

    final Map<String, dynamic> data = jsonDecode(response.body);

    if (response.statusCode == 200) {
      return;
    }

    throw Exception(data['message'] ?? 'Şifre değiştirilemedi.');
  }
}
