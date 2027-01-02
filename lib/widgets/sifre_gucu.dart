import 'package:flutter/material.dart';

import '../models/sifre_gucu.dart';

/// Yeni şifre alanının altında "zayıf / orta / güçlü" çubuğu gösterir.
class SifreGucuGostergesi extends StatelessWidget {
  final TextEditingController controller;

  const SifreGucuGostergesi({super.key, required this.controller});

  static const _renkler = [
    Color(0xFFD9E0EC),
    Color(0xFFD32F2F),
    Color(0xFFF9A825),
    Color(0xFF2E7D32),
  ];

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<TextEditingValue>(
      valueListenable: controller,
      builder: (context, deger, _) {
        final g = sifreGucu(deger.text);
        if (g.duzey == 0) return const SizedBox.shrink();
        return Padding(
          padding: const EdgeInsets.only(top: 8),
          child: Row(
            children: [
              for (var i = 1; i <= 3; i++)
                Expanded(
                  child: Container(
                    height: 6,
                    margin: EdgeInsets.only(right: i < 3 ? 4 : 0),
                    decoration: BoxDecoration(
                      color: i <= g.duzey ? _renkler[g.duzey] : _renkler[0],
                      borderRadius: BorderRadius.circular(3),
                    ),
                  ),
                ),
              const SizedBox(width: 10),
              Text(
                g.etiket,
                style: TextStyle(
                  color: _renkler[g.duzey],
                  fontWeight: FontWeight.w600,
                  fontSize: 13,
                ),
              ),
            ],
          ),
        );
      },
    );
  }
}
