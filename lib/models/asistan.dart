/// Şikayet formunu önceden doldurmak için asistanın hazırladığı taslak.
class SikayetTaslagi {
  final String baslik;
  final String aciklama;
  final String kategori;
  final String? hatKodu;

  const SikayetTaslagi({
    required this.baslik,
    required this.aciklama,
    required this.kategori,
    this.hatKodu,
  });

  factory SikayetTaslagi.fromJson(Map<String, dynamic> json) => SikayetTaslagi(
    baslik: json['title']?.toString() ?? '',
    aciklama: json['description']?.toString() ?? '',
    kategori: json['category']?.toString() ?? '',
    hatKodu: json['line_code']?.toString(),
  );
}

class AsistanBaglantisi {
  final String etiket;
  final String href;
  // create | login | mine | url
  final String eylem;
  final SikayetTaslagi? taslak;

  const AsistanBaglantisi({
    required this.etiket,
    required this.href,
    required this.eylem,
    this.taslak,
  });

  factory AsistanBaglantisi.fromJson(Map<String, dynamic> json) =>
      AsistanBaglantisi(
        etiket: json['label']?.toString() ?? '',
        href: json['href']?.toString() ?? '',
        eylem: json['action']?.toString() ?? 'url',
        taslak: json['draft'] is Map<String, dynamic>
            ? SikayetTaslagi.fromJson(json['draft'] as Map<String, dynamic>)
            : null,
      );
}

class AsistanCevabi {
  final String cevap;
  final List<String> oneriler;
  final AsistanBaglantisi? baglanti;
  // "peki yarın?" gibi devam soruları için sunucuya geri gönderilir.
  final Map<String, dynamic>? baglam;
  // Geri bildirim (👍/👎) için kayıt numarası; otomatik karşılamada yoktur.
  final int? kayitNo;
  // Soru cevaplanamadı mı (arka arkaya iki kez olursa yetkiliye iletme önerilir).
  final bool cevaplanamadi;

  const AsistanCevabi({
    required this.cevap,
    required this.oneriler,
    this.baglanti,
    this.baglam,
    this.kayitNo,
    this.cevaplanamadi = false,
  });

  factory AsistanCevabi.fromJson(Map<String, dynamic> json) => AsistanCevabi(
    cevap: json['answer']?.toString() ?? '',
    oneriler: (json['suggestions'] as List? ?? const [])
        .map((e) => e.toString())
        .toList(),
    baglanti: json['link'] is Map<String, dynamic>
        ? AsistanBaglantisi.fromJson(json['link'] as Map<String, dynamic>)
        : null,
    baglam: json['context'] is Map<String, dynamic>
        ? json['context'] as Map<String, dynamic>
        : null,
    kayitNo: json['log_id'] is int ? json['log_id'] as int : null,
    cevaplanamadi: json['fallback'] == true,
  );
}
