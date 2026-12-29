<?php
declare(strict_types=1);

// Yalnızca yerel denemeler için: .yerel-veri veritabanına örnek adaylar ekler.
// "sil" ile çalıştırılırsa sadece bu örnekleri siler.
putenv('TERCIH_VERI=' . dirname(__DIR__) . '/.yerel-veri');
require dirname(__DIR__) . '/public/tercih-ortak.php';

$db = veritabani();
$db->beginTransaction();
$silinen = $db->exec("DELETE FROM aday WHERE ip_ozeti = 'ornek'");
$eklenen = 0;
if (($argv[1] ?? '') !== 'sil') {
    $ekle = $db->prepare("INSERT INTO aday (kod_ozeti, sinav, unvan, puan, tercihler, ip_ozeti, olusturma, guncelleme) VALUES (?, ?, ?, ?, ?, 'ornek', ?, ?)");
    foreach (['gys', 'ud'] as $sinav) {
        $unvanlar = [];
        foreach (kadrolar($sinav) as $kadro) {
            $unvanlar[$kadro['title']][] = $kadro['id'];
        }
        uasort($unvanlar, fn(array $a, array $b): int => count($b) <=> count($a));
        foreach (array_slice($unvanlar, 0, 4, true) as $unvan => $idler) {
            // Rekabet oluşsun diye adaylar az sayıda kadroya yığılır.
            shuffle($idler);
            $idler = array_slice($idler, 0, 40);
            for ($i = random_int(30, 60); $i > 0; $i--) {
                shuffle($idler);
                $zaman = time() - random_int(0, 10 * 86400);
                $ekle->execute([hash('sha256', random_bytes(16)), $sinav, $unvan, random_int(6000, 9800), json_encode(array_slice($idler, 0, random_int(1, 8))), $zaman, $zaman]);
                $eklenen++;
            }
        }
    }
}
$db->commit();
echo "Silinen örnek: $silinen, eklenen örnek: $eklenen\n";
