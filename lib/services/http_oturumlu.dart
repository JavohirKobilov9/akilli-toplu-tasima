// package:http ile aynı kullanım; tek fark: oturum anahtarıyla giden bir istek
// 401 alırsa kullanıcı otomatik olarak giriş ekranına yönlendirilir (bkz. oturum.dart).
import 'package:http/http.dart' as h;

import 'oturum.dart';

export 'package:http/http.dart' show MultipartFile, MultipartRequest, Response;

Future<h.Response> _kontrol(Map<String, String>? headers, Future<h.Response> istek) async {
  final response = await istek;
  Oturum.kontrolEt(headers, response.statusCode);
  return response;
}

Future<h.Response> get(Uri url, {Map<String, String>? headers}) =>
    _kontrol(headers, h.get(url, headers: headers));

Future<h.Response> post(Uri url, {Map<String, String>? headers, Object? body}) =>
    _kontrol(headers, h.post(url, headers: headers, body: body));

Future<h.Response> put(Uri url, {Map<String, String>? headers, Object? body}) =>
    _kontrol(headers, h.put(url, headers: headers, body: body));

Future<h.Response> patch(Uri url, {Map<String, String>? headers, Object? body}) =>
    _kontrol(headers, h.patch(url, headers: headers, body: body));

Future<h.Response> delete(Uri url, {Map<String, String>? headers, Object? body}) =>
    _kontrol(headers, h.delete(url, headers: headers, body: body));
