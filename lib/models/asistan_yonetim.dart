/// Başyöneticinin asistan ekranında gördüğü modeller (web paneliyle aynı alanlar).
class SoruOzeti {
  final String soru;
  final String norm;
  final int adet;

  const SoruOzeti({required this.soru, required this.norm, required this.adet});

  factory SoruOzeti.fromJson(Map<String, dynamic> json) => SoruOzeti(
    soru: json['question']?.toString() ?? '',
    norm: json['norm']?.toString() ?? '',
    adet: (json['count'] as num?)?.toInt() ?? 0,
  );
}

class AsistanOzeti {
  final int gun;
  final int toplam;
  final int cevaplanan;
  final int cevaplanamayan;
  final int olumlu;
  final int olumsuz;
  final List<SoruOzeti> cevaplanamayanlar;
  final List<SoruOzeti> isYaramayanlar;
  final List<SoruOzeti> sikSorulanlar;

  const AsistanOzeti({
    required this.gun,
    required this.toplam,
    required this.cevaplanan,
    required this.cevaplanamayan,
    required this.olumlu,
    required this.olumsuz,
    required this.cevaplanamayanlar,
    required this.isYaramayanlar,
    required this.sikSorulanlar,
  });

  /// Cevaplanan soruların yüzdesi; soru yoksa null.
  int? get cevaplamaYuzdesi =>
      toplam == 0 ? null : (cevaplanan / toplam * 100).round();

  factory AsistanOzeti.fromJson(Map<String, dynamic> json) {
    List<SoruOzeti> liste(String anahtar) => (json[anahtar] as List? ?? const [])
        .map((e) => SoruOzeti.fromJson(e as Map<String, dynamic>))
        .toList();
    int sayi(String anahtar) => (json[anahtar] as num?)?.toInt() ?? 0;
    return AsistanOzeti(
      gun: sayi('days'),
      toplam: sayi('total'),
      cevaplanan: sayi('answered'),
      cevaplanamayan: sayi('unanswered'),
      olumlu: sayi('helpful_up'),
      olumsuz: sayi('helpful_down'),
      cevaplanamayanlar: liste('unanswered_questions'),
      isYaramayanlar: liste('disliked_questions'),
      sikSorulanlar: liste('popular_questions'),
    );
  }
}

/// Belediyenin panelden yazdığı hazır cevap.
class HazirAsistanCevabi {
  final int? id;
  final String baslik;
  final String anahtarlar;
  final String cevap;
  final bool yayinda;

  const HazirAsistanCevabi({
    this.id,
    required this.baslik,
    required this.anahtarlar,
    required this.cevap,
    this.yayinda = true,
  });

  factory HazirAsistanCevabi.fromJson(Map<String, dynamic> json) =>
      HazirAsistanCevabi(
        id: (json['id'] as num?)?.toInt(),
        baslik: json['title']?.toString() ?? '',
        anahtarlar: json['keywords']?.toString() ?? '',
        cevap: json['answer']?.toString() ?? '',
        yayinda: json['is_active'] != false,
      );

  Map<String, dynamic> toJson() => {
    'title': baslik,
    'keywords': anahtarlar,
    'answer': cevap,
    'is_active': yayinda,
  };
}
