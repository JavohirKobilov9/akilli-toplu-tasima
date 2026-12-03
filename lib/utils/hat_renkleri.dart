import 'package:flutter/material.dart';

/// Her hattın rengi (BRT01 - BRT26). Harita pinleri ve sohbet kartı aynı paleti kullanır.
const Map<String, Color> hatRenkleri = {
  'BRT01': Color(0xFFE53935),
  'BRT02': Color(0xFF1E88E5),
  'BRT03': Color(0xFF43A047),
  'BRT04': Color(0xFFFB8C00),
  'BRT05': Color(0xFF8E24AA),
  'BRT06': Color(0xFF00ACC1),
  'BRT07': Color(0xFFD81B60),
  'BRT08': Color(0xFF7CB342),
  'BRT09': Color(0xFF5E35B1),
  'BRT10': Color(0xFFF4511E),
  'BRT11': Color(0xFF00897B),
  'BRT12': Color(0xFF3949AB),
  'BRT13': Color(0xFFAFB42B),
  'BRT14': Color(0xFF6D4C41),
  'BRT15': Color(0xFF039BE5),
  'BRT16': Color(0xFFF9A825),
  'BRT17': Color(0xFFAD1457),
  'BRT18': Color(0xFF2E7D32),
  'BRT19': Color(0xFF546E7A),
  'BRT20': Color(0xFF0D47A1),
  'BRT21': Color(0xFF9E9D24),
  'BRT22': Color(0xFF00695C),
  'BRT23': Color(0xFF6A1B9A),
  'BRT24': Color(0xFFFF8A80),
  'BRT25': Color(0xFF9575CD),
  'BRT26': Color(0xFFA1887F),
};

/// "BRT05" ya da "BRT05 - Orduyeri..." metninden hat rengini bulur; bilinmiyorsa gri.
Color hatRengi(String? hat) {
  final eslesme = RegExp(
    r'BRT\s*0*(\d{1,2})',
    caseSensitive: false,
  ).firstMatch(hat ?? '');
  if (eslesme == null) return Colors.blueGrey;
  return hatRenkleri['BRT${eslesme.group(1)!.padLeft(2, '0')}'] ??
      Colors.blueGrey;
}
