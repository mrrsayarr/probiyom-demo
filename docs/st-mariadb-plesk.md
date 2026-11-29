# Probiyom ST · Plesk ve MariaDB geçişi

Teklif editörü `/st/` adresinde açılır. Bağımsız teklif hazırlama ve PDF/Excel dışa aktarma tarayıcıda çalışır. Merkezi arşive kayıt için **Şirket arşivini aç** bağlantısıyla `/st/staff/index.php` adresine geçilir. Çalışan kendi alanını yönetir. Yönetici bütün etkin teklifleri görüp yönetir ve yeni teklifleri kendi çalışma alanında oluşturur. Silme işlemi geri alınabilir arşivleme olarak uygulanır. Müşteriye gönderilen özel bağlantı yalnızca ilgili teklifi ve PDF çıktısını açar.

Yeni teklifler MariaDB'nin benzersiz sıra numarasıyla `ST-…` biçiminde numaralanır. Aynı alanda e-posta kırpılıp küçük harfe çevrilerek müşteri bulunur veya oluşturulur. Yeni kayıtta 30 günlük bağlantı üretilir. **Yeni bağlantı** önceki bağlantıyı iptal eder. Müşteri değiştirilirse önceki bağlantılar iptal edilir. Silinen teklif bağlantısı çalışmaz. Bağlantının kendisi yalnızca üretildiğinde gösterilir. Paylaşan kişi, bağlantıyı ilettiği kişilere teklif erişimi vermiş olur.

## Plesk adımları

1. **Yedek ve sürüm.** Mevcut `httpdocs/st/` ve `private/probiyom-st/` dizinlerini ayrı bir özel konuma yedekleyin. `data/.deleted/` varsa onu da kopyalayın. phpMyAdmin'de hedefin boş olduğunu ve `SELECT VERSION()` sonucunun MariaDB 10.5.29 olduğunu kontrol edin. Mümkünse ilk prova için ayrı bir test veritabanı kullanın.
2. **Şema ve özel dosyalar.** phpMyAdmin'de boş hedefe `scripts/st-database-schema.sql` dosyasını aktarın. Plesk Dosya Yöneticisi'nde `httpdocs` dışındaki `private/probiyom-st/` içine `scripts/st-pdo.php` ve `scripts/st-staff-auth.php` dosyalarını koyun. `st-db-config.example.php` dosyasını burada `database.php` adıyla kaydedin ve şifreyi Plesk'te girin. Üretim değerleri `localhost`, `3306`, `probiyom_st`, `st_app`. PHP'de `pdo_mysql` etkin olmalı ve PHP bu dosyaları okuyabilmeli.
3. **Çalışan erişimi.** Plesk'te **Password-Protected Directories** bölümünden yalnızca `/st/staff` dizinini koruyun. Her çalışan ve Latif Bey için dizin kullanıcıları oluşturun. Bunlar panel hesaplarından ayrıdır. `st-staff.example.php` dosyasını özel dizinde `staff.php` olarak kaydedip dizin kullanıcı adlarını rol ve çalışma alanlarıyla eşleştirin. Gerçek hesabın `REMOTE_USER` ve `AUTH_TYPE=Basic` olarak PHP'ye iletildiğini test adımında doğrulayın. [Plesk dizin koruması](https://docs.plesk.com/en-US/obsidian/customer-guide/websites-and-domains/restricting-access-to-content.65152/)
4. **Veri aktarımı.** Yazmayı durdurun ve güncel JSON yedeği alın. Aşağıdaki komutla SQL aktarım dosyası üretin. phpMyAdmin'de ayrı test hedefinde içeri alın ve araçtaki sayıları veritabanıyla karşılaştırın. Ardından karar verilen boş hedefte tekrarlayın. Aktarılan teklifler müşteriye otomatik atanmaz ve bağlantıları oluşmaz. Çalışma alanı bilinmeyen kayıtlar yalnızca yöneticiye görünür. Silinmiş kayıtlar silinmiş olarak saklanır.
5. **Yayın ve kabul testi.** Plesk paketindeki `st/index.html`, `st/api.php`, `st/share.php`, `st/staff/index.php` ve `st/staff/api.php` dosyalarını aynı klasör yapısıyla `httpdocs/st/` altında birlikte yayınlayın. Yedek betikleri ve config örnekleri web dizinine yüklenmez. Yönetici ve iki ayrı çalışanla aşağıdaki kontrolleri tamamlayın. Bir sorun çıkarsa yazma kapalıyken eski uygulama dosyalarına dönün. Yeni MariaDB yazmaları başladıysa geri dönüşten önce onları ayrıca yedekleyin.

```powershell
php scripts/st-migrate-json.php "C:\ozel-yedek\data" "C:\ozel-yedek\teklifler.sql"
```

Bu aktarım için yerel MariaDB, SSH veya zamanlanmış görev gerekmez. SQL dosyası müşteri verisi içerir. Özel dizinde tutun. Komut var olan çıktının üzerine yazmaz, geçersiz girdide dosya oluşturmaz ve kaynak JSON dosyalarını değiştirmez. Aynı SQL çıktısını aynı hedefe ikinci kez aktarmayın. Bir içe aktarma yarıda kalırsa hedefi inceleyin ve temiz bir test hedefinden başlayın.

```sql
SELECT deleted_at IS NOT NULL AS silinmis, COUNT(*) AS adet
FROM offers WHERE legacy_id IS NOT NULL GROUP BY silinmis;
SELECT COUNT(*) AS alan_incelemesi
FROM offers WHERE legacy_id IS NOT NULL AND workspace IS NULL;
```

## Plesk üzerinde doğrulanacaklar

- Korumasız tarayıcıda `/st/staff/index.php` ve `/st/staff/api.php?action=list` kimlik doğrulaması ister. Dizin hesabıyla liste açılır. PHP doğrulanmış kimliği alamazsa API erişimi kapalı tutar. Bir çalışan diğer alanı görmez. Yönetici tüm alanları görür ve teklifleri yönetir.
- İki eşzamanlı yeni teklif farklı numara alır. Aynı teklif iki sekmeden güncellendiğinde eski sürüm reddedilir. Aynı müşteri e-postası yalnızca ilgili çalışma alanında eşleşir. Geçersiz JSON ve alan dışı müşteri ilişkisi MariaDB tarafından reddedilir.
- Bir müşteri bağlantısı gizli sekmede açılır ve PDF alınabilir. Bağlantı yenileme, iptal, süre dolumu, müşteri değişikliği ve teklif silme sonrası eski bağlantı reddedilir. Personel ekranında katalog, fiyat hesaplama, PDF ve Excel kontrol edilir.

Yerel kontroller için `node scripts/check-st-mariadb-local.cjs`, `php scripts/check-st-db-config.php` ve `php scripts/check-st-staff-auth.php` çalıştırılabilir. PHP PATH'te yoksa Node testi için `PROBIYOM_TEST_PHP` ayarlayın.
