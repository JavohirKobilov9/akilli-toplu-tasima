import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;

import '../services/admin_line_service.dart';
import '../services/api_service.dart';

/// Yönetici: hangi hattın şikayetleriyle hangi belediye personelinin ilgileneceğini belirler.
/// "Eşit dağıt" hatları personele art arda, eşit bloklar halinde böler (örnek: 26 hat, 5 personel → 6,5,5,5,5).
class HatSorumlulariSayfasi extends StatefulWidget {
  const HatSorumlulariSayfasi({super.key});

  @override
  State<HatSorumlulariSayfasi> createState() => _HatSorumlulariSayfasiState();
}

class _HatSorumlulariSayfasiState extends State<HatSorumlulariSayfasi> {
  final _api = ApiService();
  final _hatServisi = AdminLineService();

  List<Map<String, dynamic>> _hatlar = [];
  List<Map<String, dynamic>> _personel = [];
  bool _yukleniyor = true;
  bool _islemde = false;
  String? _hata;

  @override
  void initState() {
    super.initState();
    _yukle();
  }

  Future<Map<String, String>> _headers() async {
    final token = await _api.getToken();
    if (token == null || token.isEmpty) throw Exception('Lütfen giriş yapın.');
    return {
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      'Authorization': 'Bearer $token',
    };
  }

  String _mesaj(http.Response r, String varsayilan) {
    try {
      final d = jsonDecode(r.body);
      if (d is Map && d['message'] is String) return d['message'] as String;
    } catch (_) {}
    return '$varsayilan (HTTP ${r.statusCode})';
  }

  Future<void> _yukle() async {
    setState(() {
      _yukleniyor = true;
      _hata = null;
    });
    try {
      final hatlar = await _hatServisi.list();
      final r = await http.get(
        Uri.parse('${_api.baseUrl}/super-admin/admins'),
        headers: await _headers(),
      );
      if (r.statusCode != 200) {
        throw Exception(_mesaj(r, 'Moderatör listesi alınamadı.'));
      }
      final personel = (jsonDecode(r.body)['data'] as List)
          .map((e) => Map<String, dynamic>.from(e as Map))
          .where((p) => p['status'] == 'Aktif')
          .toList();
      if (!mounted) return;
      setState(() {
        _hatlar = hatlar;
        _personel = personel;
        _yukleniyor = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _yukleniyor = false;
        _hata = e.toString().replaceFirst('Exception: ', '');
      });
    }
  }

  Future<void> _ata(Map<String, dynamic> hat, int? personelId) async {
    setState(() => _islemde = true);
    try {
      final r = await http.put(
        Uri.parse('${_api.baseUrl}/super-admin/lines/${hat['id']}/responsible'),
        headers: await _headers(),
        body: jsonEncode({'user_id': personelId}),
      );
      if (r.statusCode != 200) throw Exception(_mesaj(r, 'Atama yapılamadı.'));
      await _yukle();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString().replaceFirst('Exception: ', ''))),
      );
    } finally {
      if (mounted) setState(() => _islemde = false);
    }
  }

  Future<void> _esitDagit() async {
    final onay = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Eşit dağıt'),
        content: Text(
          '${_hatlar.length} hat, ${_personel.length} moderatöre art arda eşit '
          'bloklar halinde dağıtılacak. Şu anki atamalar değişir. Devam edilsin mi?',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Vazgeç'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Dağıt'),
          ),
        ],
      ),
    );
    if (onay != true) return;

    setState(() => _islemde = true);
    try {
      final r = await http.post(
        Uri.parse('${_api.baseUrl}/super-admin/lines/distribute-evenly'),
        headers: await _headers(),
      );
      if (r.statusCode != 200) throw Exception(_mesaj(r, 'Dağıtılamadı.'));
      await _yukle();
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Hatlar moderatörlere dağıtıldı.')),
      );
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(e.toString().replaceFirst('Exception: ', ''))),
      );
    } finally {
      if (mounted) setState(() => _islemde = false);
    }
  }

  int _hatSayisi(int personelId) =>
      _hatlar.where((h) => h['responsible_user_id'] == personelId).length;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Hat Sorumluları'),
        actions: [
          IconButton(
            tooltip: 'Yenile',
            onPressed: _yukleniyor ? null : _yukle,
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      body: _yukleniyor
          ? const Center(child: CircularProgressIndicator())
          : _hata != null
          ? Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Text(_hata!, textAlign: TextAlign.center),
              ),
            )
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                const Text(
                  'Her hattın şikayetleriyle ilgilenecek bir moderatör '
                  'seç. Moderatör şikayet listesinde varsayılan olarak yalnızca '
                  'kendi hatlarını (ve sorumlusu olmayan hatları) görür.',
                ),
                const SizedBox(height: 12),
                FilledButton.icon(
                  onPressed: (_islemde || _personel.isEmpty)
                      ? null
                      : _esitDagit,
                  icon: const Icon(Icons.balance),
                  label: const Text('Hatları eşit dağıt'),
                ),
                if (_personel.isEmpty)
                  const Padding(
                    padding: EdgeInsets.only(top: 12),
                    child: Text(
                      'Henüz aktif moderatör yok. Önce Moderatör Yönetimi\'nden moderatör ekle.',
                    ),
                  ),
                const SizedBox(height: 12),
                Wrap(
                  spacing: 8,
                  runSpacing: 4,
                  children: [
                    for (final p in _personel)
                      Chip(
                        avatar: const Icon(Icons.person_outline, size: 16),
                        label: Text(
                          '${p['name']}: ${_hatSayisi(p['id'] as int)} hat',
                        ),
                      ),
                  ],
                ),
                const SizedBox(height: 12),
                for (final hat in _hatlar)
                  Card(
                    child: ListTile(
                      title: Text('${hat['code']} - ${hat['name']}'),
                      trailing: SizedBox(
                        width: 160,
                        child: DropdownButton<int?>(
                          isExpanded: true,
                          value:
                              _personel.any(
                                (p) => p['id'] == hat['responsible_user_id'],
                              )
                              ? hat['responsible_user_id'] as int?
                              : null,
                          hint: const Text('Atanmamış'),
                          items: [
                            const DropdownMenuItem<int?>(
                              value: null,
                              child: Text('Atanmamış'),
                            ),
                            for (final p in _personel)
                              DropdownMenuItem<int?>(
                                value: p['id'] as int,
                                child: Text(
                                  '${p['name']}',
                                  overflow: TextOverflow.ellipsis,
                                ),
                              ),
                          ],
                          onChanged: _islemde ? null : (id) => _ata(hat, id),
                        ),
                      ),
                    ),
                  ),
              ],
            ),
    );
  }
}
