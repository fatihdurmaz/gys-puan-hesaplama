<?php
declare(strict_types=1);

// tercih.php ve panel.php tarafından kullanılan ortak işlevler.

const TERCIH_SINIRI = 30;
const GUNLUK_KAYIT_SINIRI = 30; // Aynı kurum ağından birçok aday girebilir.

function veritabani(): PDO
{
    static $db = null;
    if ($db !== null) {
        return $db;
    }
    $klasor = getenv('TERCIH_VERI') ?: __DIR__ . '/tercih-veri';
    if (!is_dir($klasor) && !mkdir($klasor, 0700, true) && !is_dir($klasor)) {
        throw new RuntimeException('Veri klasörü oluşturulamadı.');
    }
    // Kilit, aynı anda gelen ilk isteklerin iki ayrı veritabanı oluşturmasını önler.
    $kilit = fopen($klasor . '/.kilit', 'c');
    if ($kilit === false || !flock($kilit, LOCK_EX)) {
        throw new RuntimeException('Veri klasörü kilitlenemedi.');
    }
    if (!is_file($klasor . '/.htaccess')) {
        file_put_contents($klasor . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
        file_put_contents($klasor . '/index.html', '');
    }
    // .htaccess desteklemeyen sunucularda da adres tahmin edilemesin diye dosya adı rastgeledir.
    $dosya = glob($klasor . '/*.sqlite')[0] ?? $klasor . '/' . bin2hex(random_bytes(16)) . '.sqlite';
    $db = new PDO('sqlite:' . $dosya, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    $db->exec('CREATE TABLE IF NOT EXISTS aday (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        kod_ozeti TEXT NOT NULL UNIQUE,
        sinav TEXT NOT NULL,
        unvan TEXT NOT NULL,
        puan INTEGER NOT NULL,
        tercihler TEXT NOT NULL,
        ip_ozeti TEXT NOT NULL,
        olusturma INTEGER NOT NULL,
        guncelleme INTEGER NOT NULL
    )');
    flock($kilit, LOCK_UN);
    fclose($kilit);
    return $db;
}

/** Kadroları kimliğe göre döndürür. */
function kadrolar(string $sinav): array
{
    static $bellek = [];
    if (!isset($bellek[$sinav])) {
        $liste = json_decode((string) file_get_contents(__DIR__ . "/{$sinav}_kadrolar.json"), true, 512, JSON_THROW_ON_ERROR);
        $bellek[$sinav] = array_column($liste, null, 'id');
    }
    return $bellek[$sinav];
}

/** Bir unvanın adayları, yüksek puandan düşüğe. Puan, yüzle çarpılmış tam sayıdır. */
function adaylar(string $sinav, string $unvan): array
{
    $sorgu = veritabani()->prepare('SELECT * FROM aday WHERE sinav = ? AND unvan = ? ORDER BY puan DESC, id ASC');
    $sorgu->execute([$sinav, $unvan]);
    return array_map(function (array $aday): array {
        $aday['tercihler'] = json_decode($aday['tercihler'], true, 512, JSON_THROW_ON_ERROR);
        return $aday;
    }, $sorgu->fetchAll());
}

/**
 * Herkesi puan sırasıyla, boş kontenjanı kalan ilk tercihine yerleştirir.
 * Eşit puanda önce kaydolan önce yerleşir; arayüz eşitliği ayrıca belirtir.
 */
function yerlestir(array $adaylar, array $kadrolar): array
{
    $dolu = [];
    $taban = [];
    $yerlesen = [];
    foreach ($adaylar as $aday) {
        $yerlesen[$aday['id']] = null;
        foreach ($aday['tercihler'] as $kadro) {
            if (isset($kadrolar[$kadro]) && ($dolu[$kadro] ?? 0) < $kadrolar[$kadro]['quota']) {
                $dolu[$kadro] = ($dolu[$kadro] ?? 0) + 1;
                $taban[$kadro] = $aday['puan'];
                $yerlesen[$aday['id']] = $kadro;
                break;
            }
        }
    }
    return ['yerlesen' => $yerlesen, 'dolu' => $dolu, 'taban' => $taban];
}

/** Aynı puandakilere aynı sırayı verir. */
function siraNo(array $puanlar, int $puan): int
{
    return 1 + count(array_filter($puanlar, fn(int $diger): bool => $diger > $puan));
}
