import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'push_notification_service.dart';

/// Giriş anahtarının süresi dolunca (sunucu 401 döner) kullanıcıyı tek yerden girişe yönlendirir.
class Oturum {
  Oturum._();

  static bool _isleniyor = false;

  static Future<void> suresiDoldu() async {
    if (_isleniyor) return;
    _isleniyor = true;
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.remove('auth_token');

      final navigator = PushNotificationService.navigatorKey.currentState;
      final context = PushNotificationService.navigatorKey.currentContext;
      navigator?.pushNamedAndRemoveUntil('/giris', (_) => false);
      if (context != null && context.mounted) {
        ScaffoldMessenger.maybeOf(context)?.showSnackBar(
          const SnackBar(
            content: Text('Oturum süreniz doldu. Lütfen tekrar giriş yapın.'),
          ),
        );
      }
    } finally {
      // Yönlendirme bittikten sonra yeniden tetiklenebilsin.
      Future.delayed(const Duration(seconds: 2), () => _isleniyor = false);
    }
  }

  /// Oturum anahtarıyla gönderilmiş bir istek 401 aldıysa süre dolmuştur.
  /// (Anahtarsız istekler, örneğin yanlış şifre, bunu tetiklemez.)
  /// Süre doldu sayıldıysa true döner.
  static bool kontrolEt(Map<String, String>? headers, int statusCode) {
    final doldu =
        statusCode == 401 && (headers?.containsKey('Authorization') ?? false);
    if (doldu) suresiDoldu();
    return doldu;
  }
}
