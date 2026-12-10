<?php

namespace Database\Seeders;

/**
 * Örnek verideki çözüm yanıtları: yanıt, şikayetin konusuyla uyumlu olsun diye başlığa göre seçilir.
 */
class SyntheticReplies
{
    private const BY_TITLE = [
        'Sabah seferi geç kalıyor' => 'Sabah seferinin kalkış saati yeniden düzenlendi.',
        'Sabah seferi gecikiyor' => 'Sabah seferinin kalkış saati yeniden düzenlendi.',
        'Akşam seferleri seyrek' => 'Akşam saatlerine ek sefer konuldu.',
        'Otobüs erken geçiyor' => 'Sürücüler duraklardan saatinden önce ayrılmamaları konusunda uyarıldı.',
        'Hafta sonu bekleme süresi' => 'Hafta sonu sefer aralıkları yeniden düzenlendi.',
        'Otobüs seferinde gecikme yaşandı' => 'Sefer kayıtları incelendi ve kalkış saatleri yeniden düzenlendi.',
        'İş çıkışına ek sefer' => 'İş çıkışı saatine bir ek sefer konuldu.',
        'Araç aşırı kalabalık' => 'Yoğun saatlere ek sefer konuldu.',
        'Araçta aşırı yolcu yoğunluğu vardı' => 'Yoğun saatlere ek sefer konuldu.',
        'Durağa sığmıyoruz' => 'Sabah saatlerine ek sefer konuldu.',
        'Koltuklar kirli' => 'İlgili aracın koltukları temizlendi ve temizlik çizelgesi güncellendi.',
        'Araç içinde koku var' => 'Araç temizlenip havalandırıldı, temizlik çizelgesi güncellendi.',
        'Camlar çok kirli' => 'İlgili aracın camları temizlendi ve temizlik çizelgesi güncellendi.',
        'Otobüsün temizliği yetersizdi' => 'İlgili araç temizlendi ve temizlik çizelgesi güncellendi.',
        'Durağa sundurma gerekli' => 'Durağa sundurma yapılması için bakım ekibi yönlendirildi.',
        'Durak aydınlatması yetersiz' => 'Durak aydınlatması için bakım ekibi yönlendirildi.',
        'Durak tabelası okunmuyor' => 'Durak tabelası yenilendi.',
        'Durakta oturma yeri yok' => 'Durağa bank konulması için bakım ekibi yönlendirildi.',
        'Durakta yolcu bilgilendirmesi yetersizdi' => 'Durağa güncel sefer saatleri asıldı.',
        'Kapı erken kapandı' => 'Sürücüyle görüşüldü; kapıları kapatmadan önce kontrol etmesi istendi.',
        'Ani frenler' => 'Sürücüyle görüşüldü ve gerekli uyarı yapıldı.',
        'Durakta durulmadı' => 'Sürücüyle görüşüldü ve duraklarda durulması konusunda uyarıldı.',
        'Şoförün yolcularla iletişimi yetersizdi' => 'Sürücüyle görüşüldü ve gerekli uyarı yapıldı.',
        'Güzergah uzatılsa' => 'Güzergah talebiniz değerlendirildi ve ulaşım planına eklendi.',
        'Aktarma saatleri uymuyor' => 'Aktarma saatleri birbiriyle uyumlu olacak şekilde düzenlendi.',
        'Güzergah değişikliği duyurulmadı' => 'Güzergah değişikliği duraklarda ve internet sitesinde duyuruldu.',
        'Güzergah hakkında bilgilendirme eksikti' => 'Güncel güzergah bilgisi duraklarda duyuruldu.',
        'Klima çalışmıyor' => 'Aracın kliması bakıma alındı ve onarıldı.',
        'Kart okuyucu arızalı' => 'Arızalı kart okuyucu yenisiyle değiştirildi.',
        'Tekerlekli sandalye rampası' => 'Araçların rampaları kontrol edildi, arızalı olan onarıldı.',
        'Bebek arabasıyla binmek zor' => 'Sürücüler, bebek arabasıyla binen yolculara yardımcı olmaları konusunda bilgilendirildi.',
        'Durak anonsu isteği' => 'Araç içi durak anonsu talebiniz ilgili birime iletildi ve planlamaya alındı.',
        'Toplu taşıma hizmetiyle ilgili öneri' => 'Öneriniz değerlendirildi ve sefer planlamasına not edildi.',
        'Saat çizelgesi için teşekkür' => 'Güzel geri bildiriminiz için teşekkür ederiz.',
        'Temiz araç için teşekkür' => 'Güzel geri bildiriminiz temizlik ekibimize iletildi.',
        'Güler yüzlü sürücü' => 'Teşekkürünüz sürücümüze iletildi.',
    ];

    public static function solution(string $title): string
    {
        return self::BY_TITLE[$title] ?? 'Bildiriminiz incelendi ve gerekli düzenleme yapıldı.';
    }
}
