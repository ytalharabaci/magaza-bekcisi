<?php
/**
 * Örnek wp-config.php satırları.
 *
 * İstediklerinizi "That's all, stop editing!" satırının üstüne ekleyin. Bu dosya wp-config.php
 * yerine geçmez. Dosyada zaten olan bir satırı ikinci kez eklemeyin, baştaki "<?php" satırını almayın.
 */

// Bellek sınırları. Sunucunuzun memory_limit değerini aşmayın.
define( 'WP_MEMORY_LIMIT', '256M' );
define( 'WP_MAX_MEMORY_LIMIT', '512M' );

// Yönetim panelinde HTTPS zorunlu, küçük WordPress güncellemeleri otomatik.
define( 'FORCE_SSL_ADMIN', true );
define( 'WP_AUTO_UPDATE_CORE', 'minor' );

// Zamanlanmış işler. ÖNCE sunucuda wp-cron.php dosyasını 5 dakikada bir çalıştıran görevi kurun,
// yoksa sipariş e-postaları gibi işler durur. Sonra baştaki // işaretini silin.
// define( 'DISABLE_WP_CRON', true );

// Veritabanı şişmesin.
define( 'WP_POST_REVISIONS', 5 );
define( 'EMPTY_TRASH_DAYS', 14 );

// Hatalar müşteriye görünmesin. Sorun ararken WP_DEBUG değerini true yapın ve günlüğü
// site klasörünün dışına yazdırın.
define( 'WP_DEBUG', false );
define( 'WP_DEBUG_DISPLAY', false );
// define( 'WP_DEBUG_LOG', '/home/kullanici/logs/wp-errors.log' );

// Yurt dışındayken panele giremiyorsanız açın, dönünce silin.
// define( 'MAGAZA_BEKCISI_ALLOW_FOREIGN', true );

// Hatalı şifre yüzünden kilitlendiyseniz açın, girince silin.
// define( 'MAGAZA_BEKCISI_UNLOCK', true );
