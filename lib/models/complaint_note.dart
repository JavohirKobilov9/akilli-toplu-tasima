/// Belediye personelinin şikayet üzerine bıraktığı dahili not (kullanıcı görmez).
class ComplaintNote {
  final int id;
  final String body;
  final String authorName;
  final bool isMine;
  final DateTime? createdAt;

  const ComplaintNote({
    required this.id,
    required this.body,
    required this.authorName,
    required this.isMine,
    this.createdAt,
  });

  factory ComplaintNote.fromJson(Map<String, dynamic> json) {
    return ComplaintNote(
      id: int.tryParse('${json['id']}') ?? 0,
      body: json['body']?.toString() ?? '',
      authorName: json['author_name']?.toString() ?? '',
      isMine: json['is_mine'] == true,
      createdAt: DateTime.tryParse(json['created_at']?.toString() ?? '')
          ?.toLocal(),
    );
  }
}
