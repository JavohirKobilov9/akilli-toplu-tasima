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

export const telLink = (no: string) => `tel:+90${no.replace(/\D/g, "").replace(/^0/, "")}`;
