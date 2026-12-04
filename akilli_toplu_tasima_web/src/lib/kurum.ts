// Platformun bağlı olduğu kurum ve iletişim bilgileri (bartin.bel.tr). Mobildeki lib/utils/kurum.dart ile aynı tutulmalı.
export const KURUM = {
  ad: "Bartın Belediyesi",
  platform: "Akıllı Taşıt",
  aciklama: "Toplu Taşıma Şikayet ve Öneri Platformu",
  adres: "Kemerköprü Mahallesi, Elmalık Sokak No:1, 74100 Merkez/Bartın",
  telefon: "0378 227 10 25",
  eposta: "bartinbelediyesi@bartin.bel.tr",
  web: "https://www.bartin.bel.tr",
  harita: "https://www.google.com/maps/search/?api=1&query=" +
    encodeURIComponent("Bartın Belediyesi, Kemerköprü Mahallesi Elmalık Sokak No:1, Bartın"),
  acil: "112",
} as const;

// 112 gibi kısa numaralar olduğu gibi, diğerleri +90 ile aranır.
export const telLink = (no: string) => {
  const rakam = no.replace(/\D/g, "");
  return rakam.length <= 4 ? `tel:${rakam}` : `tel:+90${rakam.replace(/^0/, "")}`;
};
