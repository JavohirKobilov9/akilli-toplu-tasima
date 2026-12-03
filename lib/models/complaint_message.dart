/// Şikayet eden ile belediye personeli arasındaki tek bir mesaj.
class ComplaintMessage {
  final int id;
  final int complaintId;
  final String body;
  final String senderRole; // 'user' veya 'staff'
  final String senderName;
  final bool isMine;
  final DateTime? readAt;
  final DateTime? createdAt;

  const ComplaintMessage({
    required this.id,
    required this.complaintId,
    required this.body,
    required this.senderRole,
    required this.senderName,
    required this.isMine,
    this.readAt,
    this.createdAt,
  });

  factory ComplaintMessage.fromJson(Map<String, dynamic> json) {
    return ComplaintMessage(
      id: int.tryParse('${json['id']}') ?? 0,
      complaintId: int.tryParse('${json['complaint_id']}') ?? 0,
      body: json['body']?.toString() ?? '',
      senderRole: json['sender_role']?.toString() ?? 'user',
      senderName: json['sender_name']?.toString() ?? '',
      isMine: json['is_mine'] == true,
      readAt: DateTime.tryParse(json['read_at']?.toString() ?? '')?.toLocal(),
      createdAt: DateTime.tryParse(json['created_at']?.toString() ?? '')
          ?.toLocal(),
    );
  }
}

/// Sohbetin üstünde sabit duran şikayet özeti.
class ComplaintSummary {
  final int id;
  final String title;
  final String category;
  final String status;
  final String description;
  final DateTime? createdAt;
  final String? lineCode;
  final String? lineName;
  final String? stopName;
  final String? officialReply;
  final String? mediaType;

  const ComplaintSummary({
    required this.id,
    required this.title,
    required this.category,
    required this.status,
    required this.description,
    this.createdAt,
    this.lineCode,
    this.lineName,
    this.stopName,
    this.officialReply,
    this.mediaType,
  });

  factory ComplaintSummary.fromJson(Map<String, dynamic> json) {
    String? text(String key) {
      final value = json[key]?.toString().trim();
      return (value == null || value.isEmpty) ? null : value;
    }

    return ComplaintSummary(
      id: int.tryParse('${json['id']}') ?? 0,
      title: text('title') ?? 'Şikayet',
      category: text('category') ?? '',
      status: text('status') ?? '',
      description: text('description') ?? '',
      createdAt: DateTime.tryParse(json['created_at']?.toString() ?? '')
          ?.toLocal(),
      lineCode: text('line_code'),
      lineName: text('line_name'),
      stopName: text('stop_name'),
      officialReply: text('moderator_reply'),
      mediaType: text('media_type'),
    );
  }
}

/// Bir sohbet yenilemesinde gelen mesajlar ve güncel şikayet özeti.
class ChatUpdate {
  final List<ComplaintMessage> messages;
  final ComplaintSummary? complaint;

  const ChatUpdate({required this.messages, this.complaint});

  factory ChatUpdate.fromJson(Map<String, dynamic> json) {
    final summary = json['complaint'];
    return ChatUpdate(
      messages: (json['data'] as List<dynamic>)
          .map((e) => ComplaintMessage.fromJson(e as Map<String, dynamic>))
          .toList(),
      // Eski API sürümünde özet yoktur; sohbet yine çalışır.
      complaint: summary is Map<String, dynamic>
          ? ComplaintSummary.fromJson(summary)
          : null,
    );
  }
}

/// Mesaj kutusundaki bir konuşma özeti (şikayet başına tek konuşma).
class ConversationSummary {
  final int complaintId;
  final String title;
  final String? status;
  final bool isGuest;
  final int unread;
  final String lastBody;
  final String lastSenderRole;
  final DateTime? lastAt;

  const ConversationSummary({
    required this.complaintId,
    required this.title,
    this.status,
    required this.isGuest,
    required this.unread,
    required this.lastBody,
    required this.lastSenderRole,
    this.lastAt,
  });

  factory ConversationSummary.fromJson(Map<String, dynamic> json) {
    return ConversationSummary(
      complaintId: int.tryParse('${json['complaint_id']}') ?? 0,
      title: json['title']?.toString() ?? 'Şikayet',
      status: json['status']?.toString(),
      isGuest: json['is_guest'] == true,
      unread: int.tryParse('${json['unread']}') ?? 0,
      lastBody: json['last_body']?.toString() ?? '',
      lastSenderRole: json['last_sender_role']?.toString() ?? '',
      lastAt: DateTime.tryParse(json['last_at']?.toString() ?? '')?.toLocal(),
    );
  }
}
