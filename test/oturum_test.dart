import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'package:akilli_toplu_tasima/services/oturum.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('Anahtarsız 401 (yanlış şifre) ve 200 oturum süresi dolmuş sayılmaz', () {
    expect(Oturum.kontrolEt({'Accept': 'application/json'}, 401), isFalse);
    expect(Oturum.kontrolEt(null, 401), isFalse);
    expect(
      Oturum.kontrolEt({'Authorization': 'Bearer abc'}, 200),
      isFalse,
    );
    expect(
      Oturum.kontrolEt({'Authorization': 'Bearer abc'}, 403),
      isFalse,
    );
  });

  test('Anahtarla gönderilen istek 401 alırsa kayıtlı anahtar silinir', () async {
    SharedPreferences.setMockInitialValues({'auth_token': 'eski-anahtar'});

    expect(Oturum.kontrolEt({'Authorization': 'Bearer eski-anahtar'}, 401), isTrue);
    await Future<void>.delayed(const Duration(milliseconds: 50));

    final prefs = await SharedPreferences.getInstance();
    expect(prefs.getString('auth_token'), isNull);
  });
}
