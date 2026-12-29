<?php
declare(strict_types=1);

require __DIR__ . '/tercih-ortak.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Daha az adayın seçtiği kadroda taban puan, kişiyi ele verebileceği için herkese açık özette gizlenir.
const TABAN_ICIN_EN_AZ_ADAY = 3;
// Birkaç adaylı unvanda özet, tek bir kişinin tercih listesini açığa çıkarır.
const OZET_ICIN_EN_AZ_ADAY = 5;

final class GecersizIstek extends Exception {}

function kodOzeti(mixed $kod): string
{
    $temiz = is_string($kod) ? preg_replace('/[^A-Z0-9]/', '', strtoupper($kod)) : '';
    return hash('sha256', $temiz);
}

function kodUret(): string
{
    $harfler = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $kod = '';
    for ($i = 0; $i < 12; $i++) {
        $kod .= ($i > 0 && $i % 4 === 0 ? '-' : '') . $harfler[random_int(0, 31)];
    }
    return $kod;
}

function adayBul(mixed $kod): array
{
    $sorgu = veritabani()->prepare('SELECT * FROM aday WHERE kod_ozeti = ?');
    $sorgu->execute([kodOzeti($kod)]);
    $aday = $sorgu->fetch();
    if ($aday === false) {
        throw new GecersizIstek('Bu kodla bir kayıt bulunamadı.', 404);
    }
    $aday['tercihler'] = json_decode($aday['tercihler'], true, 512, JSON_THROW_ON_ERROR);
    return $aday;
}

function dogrula(array $istek): array
{
    $sinav = $istek['sinav'] ?? null;
    $unvan = $istek['unvan'] ?? null;
    $puan = $istek['puan'] ?? null;
    $tercihler = $istek['tercihler'] ?? null;
    if (!in_array($sinav, ['gys', 'ud'], true) || !is_string($unvan)) {
        throw new GecersizIstek('Sınav türünü ve unvanı seçin.');
    }
    if ((!is_int($puan) && !is_float($puan)) || $puan < 60 || $puan > 100) {
        throw new GecersizIstek('Puan 60 ile 100 arasında olmalı.');
    }
    if (!is_array($tercihler) || !array_is_list($tercihler) || $tercihler === [] || count($tercihler) > TERCIH_SINIRI) {
        throw new GecersizIstek('1 ile ' . TERCIH_SINIRI . ' arasında tercih seçin.');
    }
    $kadrolar = kadrolar($sinav);
    $gorulen = [];
    foreach ($tercihler as $kadro) {
        if (!is_int($kadro) || isset($gorulen[$kadro]) || ($kadrolar[$kadro]['title'] ?? null) !== $unvan) {
            throw new GecersizIstek('Tercih listesinde geçersiz bir kadro var.');
        }
        $gorulen[$kadro] = true;
    }
    return [$sinav, $unvan, (int) round($puan * 100), json_encode($tercihler, JSON_THROW_ON_ERROR)];
}

function kaydet(array $istek): array
{
    [$sinav, $unvan, $puan, $tercihler] = dogrula($istek);
    $db = veritabani();
    if (!empty($istek['kod'])) {
        $aday = adayBul($istek['kod']);
        $db->prepare('UPDATE aday SET sinav = ?, unvan = ?, puan = ?, tercihler = ?, guncelleme = ? WHERE id = ?')
            ->execute([$sinav, $unvan, $puan, $tercihler, time(), $aday['id']]);
        return ['kod' => $istek['kod']] + sonuc(adayBul($istek['kod']));
    }
    // Site Cloudflare arkasında; REMOTE_ADDR adayın değil Cloudflare'in adresi olabilir.
    $ip = hash('sha256', 'gys-tercih|' . ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? ''));
    $kod = kodUret();
    $db->exec('BEGIN IMMEDIATE');
    try {
        $sorgu = $db->prepare('SELECT COUNT(*) FROM aday WHERE ip_ozeti = ? AND olusturma > ?');
        $sorgu->execute([$ip, time() - 86400]);
        if ((int) $sorgu->fetchColumn() >= GUNLUK_KAYIT_SINIRI) {
            throw new GecersizIstek('Bu ağdan bugün çok fazla kayıt yapıldı. Yarın tekrar deneyin.', 429);
        }
        $db->prepare('INSERT INTO aday (kod_ozeti, sinav, unvan, puan, tercihler, ip_ozeti, olusturma, guncelleme) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([kodOzeti($kod), $sinav, $unvan, $puan, $tercihler, $ip, time(), time()]);
        $db->exec('COMMIT');
    } catch (Throwable $hata) {
        $db->exec('ROLLBACK');
        throw $hata;
    }
    return ['kod' => $kod] + sonuc(adayBul($kod));
}

function sonuc(array $aday): array
{
    $kadrolar = kadrolar($aday['sinav']);
    $adaylar = adaylar($aday['sinav'], $aday['unvan']);
    $yerlesim = yerlestir($adaylar, $kadrolar);
    $puanlar = array_column($adaylar, 'puan');

    $tercihEdenler = [];
    foreach ($adaylar as $diger) {
        foreach ($diger['tercihler'] as $kadro) {
            $tercihEdenler[$kadro][] = $diger['puan'];
        }
    }
    $durumlar = [];
    foreach ($aday['tercihler'] as $kadro) {
        $doldu = ($yerlesim['dolu'][$kadro] ?? 0) >= ($kadrolar[$kadro]['quota'] ?? 0);
        $durumlar[] = [
            'id' => $kadro,
            'tercihEden' => count($tercihEdenler[$kadro]),
            'sira' => siraNo($tercihEdenler[$kadro], $aday['puan']),
            'yerlesen' => $yerlesim['dolu'][$kadro] ?? 0,
            // Kontenjan dolmadıysa taban puan henüz oluşmamıştır.
            'taban' => $doldu && isset($yerlesim['taban'][$kadro]) ? $yerlesim['taban'][$kadro] / 100 : null,
        ];
    }
    $siralama = [];
    foreach ($adaylar as $diger) {
        $siralama[] = [
            'no' => $diger['id'],
            'sira' => siraNo($puanlar, $diger['puan']),
            'puan' => $diger['puan'] / 100,
            'yerlesti' => $yerlesim['yerlesen'][$diger['id']] !== null,
        ];
    }
    return [
        'no' => $aday['id'],
        'sinav' => $aday['sinav'],
        'unvan' => $aday['unvan'],
        'puan' => $aday['puan'] / 100,
        'tercihler' => $aday['tercihler'],
        'sira' => siraNo($puanlar, $aday['puan']),
        'toplam' => count($adaylar),
        'esit' => count(array_keys($puanlar, $aday['puan'], true)) - 1,
        'yerlesen' => $yerlesim['yerlesen'][$aday['id']],
        'durumlar' => $durumlar,
        'siralama' => $siralama,
    ];
}

/** Herkese açık özeti gösterilebilen unvanlar ve aday sayıları. */
function gruplar(): array
{
    return veritabani()->query('SELECT sinav, unvan, COUNT(*) AS aday FROM aday GROUP BY sinav, unvan HAVING COUNT(*) >= ' . OZET_ICIN_EN_AZ_ADAY . ' ORDER BY aday DESC, unvan')->fetchAll();
}

/** Bir unvanda tercih edilen kadroların herkese açık özeti; tek tek aday bilgisi içermez. */
function ozet(mixed $sinav, mixed $unvan): array
{
    if (!in_array($sinav, ['gys', 'ud'], true) || !is_string($unvan)) {
        throw new GecersizIstek('Sınav türünü ve unvanı seçin.');
    }
    $kadrolar = kadrolar($sinav);
    $adaylar = adaylar($sinav, $unvan);
    if (count($adaylar) < OZET_ICIN_EN_AZ_ADAY) {
        throw new GecersizIstek('Bu unvanda özet için henüz yeterli aday yok.');
    }
    $yerlesim = yerlestir($adaylar, $kadrolar);
    $sayilar = array_count_values(array_merge([], ...array_column($adaylar, 'tercihler')));
    arsort($sayilar);
    $satirlar = [];
    foreach ($sayilar as $id => $tercihEden) {
        if (!isset($kadrolar[$id])) {
            continue;
        }
        $kadro = $kadrolar[$id];
        $yerlesen = $yerlesim['dolu'][$id] ?? 0;
        $doldu = $yerlesen >= $kadro['quota'];
        $gizli = $doldu && $tercihEden < TABAN_ICIN_EN_AZ_ADAY;
        $satirlar[] = [
            'il' => $kadro['city'],
            'ilce' => $kadro['district'],
            'birim' => $kadro['unit'],
            'kontenjan' => $kadro['quota'],
            'tercihEden' => $tercihEden,
            'yerlesen' => $yerlesen,
            'taban' => $doldu && !$gizli ? $yerlesim['taban'][$id] / 100 : null,
            'tabanGizli' => $gizli,
        ];
    }
    return ['kadrolar' => $satirlar];
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        throw new GecersizIstek('Desteklenmeyen istek.', 405);
    }
    $istek = json_decode((string) file_get_contents('php://input', false, null, 0, 20000), true);
    if (!is_array($istek)) {
        throw new GecersizIstek('Geçersiz istek.');
    }
    switch ($istek['islem'] ?? null) {
        case 'kaydet':
            $yanit = kaydet($istek);
            break;
        case 'getir':
            $yanit = sonuc(adayBul($istek['kod'] ?? null));
            break;
        case 'gruplar':
            $yanit = ['gruplar' => gruplar()];
            break;
        case 'ozet':
            $yanit = ozet($istek['sinav'] ?? null, $istek['unvan'] ?? null);
            break;
        case 'sil':
            veritabani()->prepare('DELETE FROM aday WHERE id = ?')->execute([adayBul($istek['kod'] ?? null)['id']]);
            $yanit = ['silindi' => true];
            break;
        default:
            throw new GecersizIstek('Geçersiz işlem.');
    }
    echo json_encode($yanit, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
} catch (GecersizIstek $hata) {
    http_response_code($hata->getCode() ?: 422);
    echo json_encode(['hata' => $hata->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $hata) {
    error_log('tercih.php: ' . $hata->getMessage());
    http_response_code(500);
    echo json_encode(['hata' => 'Tercih sistemi şu anda kullanılamıyor.'], JSON_UNESCAPED_UNICODE);
}
