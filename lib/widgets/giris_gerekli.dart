import 'package:flutter/material.dart';

/// Girişsiz ziyaretçi şikayet içeriğine dokunduğunda gösterilir.
/// Şikayet hakkında hiçbir bilgi göstermez; giriş ya da kayıt ekranına yönlendirir.
Future<void> girisGerekliGoster(BuildContext context) async {
  final secim = await showDialog<String>(
    context: context,
    builder: (context) => AlertDialog(
      icon: const Icon(Icons.lock_outline),
      title: const Text('Kayıt olmanız lazım'),
      content: const Text(
        'Şikayetleri görebilmek ve şikayet göndermek için kayıt olmanız '
        'gerekiyor. Hesabınız varsa giriş yapabilirsiniz.',
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context),
          child: const Text('Vazgeç'),
        ),
        TextButton(
          onPressed: () => Navigator.pop(context, '/giris'),
          child: const Text('Giriş Yap'),
        ),
        FilledButton(
          onPressed: () => Navigator.pop(context, '/kayit'),
          child: const Text('Kayıt Ol'),
        ),
      ],
    ),
  );
  if (secim == null || !context.mounted) return;
  if (secim == '/giris') {
    Navigator.pushNamedAndRemoveUntil(context, '/giris', (route) => false);
  } else {
    Navigator.pushNamed(context, secim);
  }
}
