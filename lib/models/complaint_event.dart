/// Şikayet geçmişindeki bir satır: oluşturulma veya durum değişikliği.
class ComplaintEvent {
  final String type; // 'created' | 'status_changed'
  final String? fromStatus;
  final String? toStatus;
  final String? actorName; // yalnızca personele gelir
  final String? note; // çözüm notu (herkese açık) ya da kullanıcının açıklaması (personele)
  final DateTime? createdAt;

  const ComplaintEvent({
    required this.type,
    this.fromStatus,
    this.toStatus,
    this.actorName,
    this.note,
    this.createdAt,
  });

  factory ComplaintEvent.fromJson(Map<String, dynamic> json) {
    return ComplaintEvent(
      type: json['type']?.toString() ?? '',
      fromStatus: json['from_status']?.toString(),
      toStatus: json['to_status']?.toString(),
      actorName: json['actor_name']?.toString(),
      note: json['note']?.toString(),
      createdAt:
          DateTime.tryParse(json['created_at']?.toString() ?? '')?.toLocal(),
    );
  }
}
