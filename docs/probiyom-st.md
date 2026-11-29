# Probiyom ST · İzole teklif arşivi

Bu belge önceki JSON sürümünü açıklar. Yeni MariaDB sürümü için [Plesk kurulum ve aktarım kılavuzunu](st-mariadb-plesk.md) kullanın.

Web uygulaması `https://www.probiyom.com/st/` adresinde kalır. Arşiv işlemleri `https://www.probiyom.com/st/api.php` üzerinden gerçekleşir. **Ortak Sunucu Ayarları → Kişisel erişim tokenı → Kaydet ve Bağlan** adımlarını kullanın. Çalışan kendi tekliflerini okuyabilir, oluşturabilir, güncelleyebilir ve geri alınabilir biçimde silebilir. Yönetici tokenı tüm kayıtları salt okunur açar. PDF ve Excel, yetkili teklif verisinden tarayıcıda üretilir. Arşivden açılan teklif dışa aktarılmadan önce erişim yeniden doğrulanır.

Bir tokenı farklı cihazlarda kullanmak aynı çalışma alanını açar. Token bu sayfanın belleğinde kalır, sayfa yenilenince yeniden girilir. Tarayıcı betikleri ve eklentilerinin bellekteki sırları da okuyabileceğini dikkate alın. Tokenı URL’ye, mesaj ekranına, GitHub’a veya HTML’ye yazmayın. PDF dosyasının alıcısına arşiv tokenı göndermeyin.

## Token oluşturma ve iptal

`scripts/st-tokens.php` dosyasını Plesk’te web kökü dışındaki `private/probiyom-st/` dizinine yükleyin. PHP 8.3 CLI ile alan adı kullanıcısı olarak çalıştırın. Çalışanlar için farklı çalışma alanı adları seçin. Aynı çalışma alanına yeni token vermek, o alanın tekliflerine erişimi yeniden tanımlar.

```sh
php st-tokens.php issue /var/www/vhosts/probiyom.com/private/probiyom-st ekip-a employee
php st-tokens.php issue /var/www/vhosts/probiyom.com/private/probiyom-st latif admin
php st-tokens.php list /var/www/vhosts/probiyom.com/private/probiyom-st
php st-tokens.php revoke /var/www/vhosts/probiyom.com/private/probiyom-st TOKEN_KIMLIGI
```

`issue` tokenı bir kez gösterir. Kişiye güvenli kanaldan iletin. `list` token değerini veya özetini göstermez. İptal, yalnızca seçilen tokenın sonraki isteklerini durdurur. Dosya `tokens.json` içindeki özetleri doğrulayan PHP API, çalışma alanını yalnız bu sunucu kaydından belirler. PHP kullanıcısına `tokens.json` için okuma, `data/` için yazma izni gerekir.

## Var olan arşivin geçişi ve Plesk yayını

1. Yazmayı geçici olarak durdurun ve `private/probiyom-st/data/` dizininin eksiksiz kopyasını alın. Varsa `.deleted/` klasörünü de ayrıca kopyalayın. Geçişi gerçek verilerin kontrollü bir kopyasıyla, web’den erişilemeyen bir test ortamında deneyin.
2. Var olan JSON dosyalarını ve kimliklerini koruyun. Üst seviyede `workspace` alanı bulunmayan dosyalar yalnız yöneticiye **Geçiş incelemesi** olarak görünür. Doğrulanmış sahip eşleştirmesi olmadan hiçbir kayıt çalışana atanmaz. Elle atama yapılacaksa yazma kapalıyken ayrı kopyada sadece üst düzey `workspace` alanını kesinleşen çalışma alanıyla doldurun. Kimliği, ürünleri, fiyatları, eskiden kaydedilen zaman bilgilerini ve toplamları koruyun.
3. Sonuçları kayıt sayısı ve örnek içerikle doğrulayın. Plesk paketindeki `st/index.html` ve `st/api.php` dosyalarını birlikte yayımlayın. `mrrsayarr/probiyom-demo` için Plesk yayın dalı `plesk`; hedef `httpdocs/st/`. Ana site statik kalır.
4. Plesk’in HTTPS üzerinden PHP’ye `Authorization` başlığını ve HTTPS durumunu geçirdiğini sahte test tokenıyla doğrulayın. İki çalışan ve yöneticiyle liste/detay, yetkisiz erişim ve iptal testi yapın. Eski ortak anahtar özetini taşıyan `config.json` dosyasını erişime kapalı bir yedeğe kaldırın; sunucuda eski ortak erişim sağlayan PHP kopyası bırakmayın.
5. Geçişten önce durdurduğunuz yazmayı doğrulamadan sonra açın. Doğrulama başarısızsa yazma kapalıyken yedek kopyaya dönün. Ortak anahtarlı eski API’yi erişime açmak ayrı bir erişim kararıdır.

## Yerel HTML

`file://` tarayıcı kökeni `null` olduğundan API bu kökene izin vermez. İndirilen HTML’yi Node.js bulunan bilgisayarda yalnız döngü adresine sunun:

```powershell
node .\serve-st-local.cjs ".\Probiyom_Teklif.html"
```

`http://127.0.0.1:7084/` adresini açın. Yerel sunucu yalnız HTML’yi sunar. Arşiv ve token istekleri Plesk’teki HTTPS API’ye gider. Ürün kataloğu HTML’de kalır. İnternet yokken ortak arşiv açılmaz.

## Günlük yedek ve geri yükleme

`scripts/st-archive.php` dosyasını `private/probiyom-st/` içine yerleştirin. Plesk **Scheduled Tasks → Run a PHP script** ile PHP 8.3 seçip günlük çalıştırın. Önce **Run Now** ile test edin. Yedek, kayıt izinlerini veya tokenları değiştirmeden aktif teklifleri, çalışma alanı bilgisiyle birlikte `private/probiyom-st/backups/` altına kopyalar. [Plesk zamanlanmış görevleri](https://docs.plesk.com/en-US/obsidian/administrator-guide/website-management/scheduling-tasks.65207/)

```sh
php st-archive.php restore /ayri-test/private/probiyom-st /sunucu/private/probiyom-st/backups/YEDEK
```

Geri yükleme boş hedef ister. `tokens.json` ve `data/.deleted/` aktif teklif yedeğine dahil değildir; bunları ayrı özel yedekte koruyun. Token kaydını eski yedekten geri getirirseniz iptal edilen tokenlar yeniden çalışabilir. Geçerli iptalleri koruyun veya tokenları yeniden üretin.

Yerel kontroller: `node scripts/check-st-isolation.cjs` ve `node scripts/check-st-archive.cjs`. PHP PATH’te yoksa `PROBIYOM_TEST_PHP` ile çalıştırılabilir dosyayı belirtin.
