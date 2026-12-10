# Sunum (Demo) Rehberi

Akıllı Toplu Taşıma Şikayet ve Analiz Platformu'nu sunarken izlenecek adımlar.

## 1. Sunumdan bir gün önce

- [ ] **Demo hesapları hazır.** Gerçekçi isimler kullan; şifreleri bir kağıda yaz.
  - **Vatandaş:** mobil uygulamadan ya da sitedeki "Kayıt ol" ekranından normal kayıt.
  - **Moderatör:** önce normal kayıt, sonra başyönetici olarak *Yönetim Paneli → Moderatör Yönetimi*'nden moderatör yetkisi ver ve ona birkaç hat ata (*Hatlar*).
  - **Başyönetici:** mevcut başyönetici hesabı.
- [ ] **Telefona APK kur** (aşağıdaki "Telefon bağlantısı" bölümü).
- [ ] **Bütün akışı bir kez baştan sona dene** (aşağıdaki senaryo).
- [ ] **Projeyi GitHub'a gönder** (`git push`), yedek olarak da APK'yı bir USB belleğe kopyala.

## 2. Sunum günü, başlamadan önce

```powershell
.\demo-baslat.ps1 -Tazele
```

Bu komut:

- PostgreSQL'in açık olduğunu kontrol eder.
- API'yi (8000), zamanlanmış işleri (`schedule:work`) ve web sitesini (3000) ayrı pencerelerde açar. Zaten açık olanı tekrar açmaz.
- `-Tazele` ile son 30 günün demo verisini tazeler; grafikler ve "son 30 gün" özetleri dolu görünür.
- USB ile bağlı telefonu API'ye bağlar (`adb reverse`).

Kontrol listesi:

- [ ] `http://localhost:3000` açılıyor, haritada pinler görünüyor.
- [ ] `http://localhost:3000/yonetim` paneline giriş yapılabiliyor.
- [ ] Telefonda uygulama açılıyor, topluluk şikayetleri yükleniyor.
- [ ] Bilgisayarın uyku modu ve bildirimleri kapalı, ekran parlaklığı yüksek.
- [ ] Tarayıcıda gereksiz sekmeler kapalı; panel ve site ayrı pencerelerde hazır.

## 3. Telefon bağlantısı (USB, önerilen)

Telefon `localhost`'u kendisi sanar. USB kablo ve `adb reverse` ile telefondaki `127.0.0.1:8000`, bilgisayardaki API'ye yönlenir. IP adresi ya da güvenlik duvarı ayarı gerekmez; sunum yerinin Wi‑Fi'ı da önemli olmaz.

1. Telefonda **Geliştirici seçenekleri → USB hata ayıklama** açık olsun; kabloyla bağla ve "izin ver" de.
2. APK'yı bu adresle derle (proje klasöründe, bir kez):
   ```powershell
   flutter build apk --release --dart-define=API_BASE_URL=http://127.0.0.1:8000/api --dart-define-from-file=firebase-client.json
   ```
   `firebase-client.json` olmadan da uygulama çalışır, ama telefona **anlık bildirim** (push) gelmez; bildirimler yalnızca uygulamanın içindeki Bildirimler ekranında görünür.
3. Telefona yükle:
   ```powershell
   & "$env:LOCALAPPDATA\Android\Sdk\platform-tools\adb.exe" install -r build\app\outputs\flutter-apk\app-release.apk
   ```
4. `.\demo-baslat.ps1`'i çalıştır. "Telefon/emülatör bağlandı" yazısını gör.

> Kablo çıkarsa ya da telefon yeniden başlarsa `.\demo-baslat.ps1`'i tekrar çalıştır. Bağlantı yeniden kurulur, açık sunuculara dokunulmaz.

## 4. Sunum senaryosu (yaklaşık 10–12 dakika)

| # | Kim | Nerede | Ne gösterilir |
|---|-----|--------|---------------|
| 1 | — | Site ana sayfa | Proje amacı, canlı şikayet haritası, süre filtresi (24 saat / 7 gün / 30 gün) |
| 2 | Vatandaş | Telefon | Topluluk şikayetleri: **Güncel / Çözülenler** sekmeleri, "son 30 günde X şikayet çözüldü" özeti |
| 3 | Vatandaş | Telefon → Şikayet oluştur | Başlık yazarken **kategori önerisi**; hat seçince **"Bu sorun daha önce bildirilmiş olabilir"** uyarısı ve **"Ben de yaşıyorum"** desteği |
| 4 | Vatandaş | Telefon | Yeni bir şikayet gönder. Örnek: *"Arka kapı erken kapanıyor"* / *"Okul çıkışında arka kapı biz inmeden kapandı, bir öğrenci kapıya sıkıştı."* |
| 5 | Moderatör | Web paneli | Şikayet listede **⚠ Öncelikli** rozetiyle görünür; "Yalnızca öncelikliler" filtresi |
| 6 | Moderatör | Web paneli | Şikayeti aç: vatandaşla **mesajlaşma**, **dahili not**, resmi yanıt; durumu **Çözüldü** yap ve çözüm notu yaz |
| 7 | Vatandaş | Telefon | Bildirim gelir; **"Evet, çözüldü"** ile onay; çözümü **puanla** (yıldız, çözülen şikayette görünür) |
| 8 | Başyönetici | Web paneli → Analiz | Gelen ve çözülen trendi, hat ve kategoriye göre çözüm süreleri, **CSV / PDF rapor** |
| 9 | Başyönetici | Web paneli → Puan ve Rozetler | Moderatör puanları, rozetler, sıralama ve filtreler |
| 10 | — | — | Özet: vatandaş katılımı, hızlı çözüm, ölçülebilir hizmet kalitesi |

İpuçları:

- 3. ve 4. adımda konum izni sorulursa **izin ver**.
- 6. adımda çözüm notunu önceden düşün. Örnek: *"Aracın kapı sensörü servis ekibince ayarlandı, sürücüye bilgilendirme yapıldı."*
- Bir adım takılırsa paneldeki **Yenile** düğmesine bas; olmazsa bir sonraki adıma geç.

## 5. Sorun çıkarsa

| Belirti | Çözüm |
|---------|-------|
| Telefonda "sunucuya ulaşılamadı" | Kabloyu kontrol et, `.\demo-baslat.ps1`'i tekrar çalıştır |
| Web açılmıyor | "Web (3000)" penceresinde hata var mı bak; kapatıp betiği tekrar çalıştır |
| Giriş yapılamıyor | Şifreyi kontrol et; gerekirse "Şifremi unuttum" yerine yedek hesabı kullan |
| Grafikler boş görünüyor | `.\demo-baslat.ps1 -Tazele` |
| Telefon hiç çalışmıyor | Aynı akışı web sitesinden (`/sikayetler`) vatandaş hesabıyla göster |
