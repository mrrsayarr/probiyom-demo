# Probiyom ST ortak teklif arşivi

Ekip, [web uygulamasında](https://www.probiyom.com/st/) veya indirilen HTML’de **Kayıtlı Teklifler → Ortak Sunucu Ayarları** bölümüne `https://www.probiyom.com/st/api.php` adresini ve şirketin ortak anahtarını girer. **Kaydet ve Bağlan** ayarları bu tarayıcıda saklar. Aynı anahtarla tüm ekip arşivdeki tüm teklifleri görebilir. Müşteriye kendi teklifinin PDF’i gönderilir.

Ortak silme varsayılan olarak kapalıdır. Açmak için ayrı, en az 32 karakterlik rastgele bir anahtar oluşturup yalnız SHA-256 özetini özel `config.json` dosyasına `delete_key_sha256` alanında ekleyin. Normal erişim anahtarını bu amaçla tekrar kullanmayın. Silme anahtarı tarayıcı ayarlarına kaydedilmez. **Kayıtlı Teklifler → Sil** ile kaldırılan dosya `data/.deleted/` içine taşınır. Günlük aktif arşiv yedeği bu klasörü kapsamaz. Geri almak için arşive yazmayı durdurup ilgili dosyayı `data/` klasörüne taşıyın ve Plesk kullanıcısının dosyayı okuyabildiğini doğrulayın.

İki kişi aynı teklifi açarsa, güncel uygulama eski kopyanın daha yeni kaydın üzerine yazmasını engeller ve kullanıcıdan arşivdeki güncel teklifi açmasını ister. Bu kontrolü kullanabilmek için indirilen HTML dosyalarını da güncelleyin.

İndirilen HTML’yi önce tarayıcıda açıp aynı HTTPS API’ye bağlanmayı deneyin. Tarayıcı dosya bağlantısını engellerse, Node.js bulunan bilgisayarda `serve-st-local.cjs` ile HTML’yi yalnızca kendi bilgisayarınıza sunun:

```powershell
node .\serve-st-local.cjs ".\Probiyom_Teklif.html"
```

[Yerel uygulamayı](http://127.0.0.1:7084/) açıp Plesk’teki HTTPS API adresini girin. Yerel sunucu yalnız HTML’yi açar. Teklifler yine Plesk’e gider. PDF ve Excel için kullanılan mevcut tarayıcı kütüphaneleri ilk yüklemede internet gerektirir.

## Plesk’e geçiş

1. Sitenin kaynak dalına ortak anahtar sürümünü alın. `npm run build:plesk` ve `npm run test:seo` geçtikten sonra `mrrsayarr/probiyom-demo` deposunun `plesk` dalını Plesk’te yayınlayın. `httpdocs/st/` altında `index.html` ve `api.php` dosyalarının bulunduğunu kontrol edin. PHP dosyasının adresi `https://www.probiyom.com/st/api.php` olmalıdır. Statik Worker paketi PHP dosyasını içermez.
2. `httpdocs` dışındaki `private/probiyom-st/config.json` dosyasındaki `key_sha256` alanını ve `private/probiyom-st/data/` klasörünü koruyun. PHP’ye yapılandırmayı okuma ve veri klasörüne yazma yetkisi verin. Anahtarın kendisini kaynak dosyalarına koymayın.
3. Canlı HTTPS üzerinde anahtarsız liste isteğinin 401 döndüğünü, özel dosyanın URL ile 404 verdiğini ve doğru anahtarla ekip kayıtlarının açıldığını kontrol edin.

## Günlük yedek

`scripts/st-archive.php` dosyasını Plesk’te `private/probiyom-st/st-archive.php` konumuna yükleyin. Plesk’te alan adının **Scheduled Tasks → Add Task → Run a PHP script** seçeneğini kullanın. Bu betiği PHP 8.3 ile, arşiv dosyalarına erişebilen alan adı kullanıcısı altında, örneğin her gece çalıştırın. Önce **Run Now** ile doğrulayın. [Plesk zamanlanmış görev kılavuzu](https://docs.plesk.com/en-US/obsidian/administrator-guide/website-management/scheduling-tasks.65207/)

Yedekleme `private/probiyom-st/backups/` altında tarihli bir klasör oluşturur. Dosyaları yazma kilidi altında kopyalar. Anahtar özetini taşıyan `config.json` bu teklif yedeğine dahil edilmez. Sunucu kaybına karşı özel yedeklerin bir kopyasını ayrıca saklayın.

## Geri yükleme

Geri yüklemeyi önce ayrı ve boş bir `private/probiyom-st` klasöründe deneyin. Komut mevcut `data/` klasörüne dokunmaz:

```text
php st-archive.php restore /ayri-test/private/probiyom-st /sunucu/private/probiyom-st/backups/YEDEK
```

Oluşan `data/` içindeki teklif sayısını ve birkaç kaydı doğrulayın. Canlı arşivi değiştirmek gerekirse yazmayı durdurun, eski `data/` klasörünü ayrı bir konuma yedekleyin ve doğruladığınız kopyayı alan adı kullanıcısının okuyup yazabileceği şekilde yerleştirin. Mevcut `config.json` dosyasını koruyun.

## Yerel otomatik test

`node scripts/check-st-archive.cjs` komutu, geçici iki PHP sunucusu ve boş test arşivi kullanır. PHP çalıştırılabilir dosyası PATH’te yoksa `PROBIYOM_TEST_PHP` ortam değişkenini onun tam yoluna ayarlayın.
