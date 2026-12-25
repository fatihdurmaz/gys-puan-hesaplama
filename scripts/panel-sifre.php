<?php
declare(strict_types=1);

// Panel şifresinin özetini public/tercih-ayar.php dosyasına yazar.
echo 'Yeni panel şifresi (en az 8 karakter): ';
$sifre = trim((string) fgets(STDIN));
if (strlen($sifre) < 8) {
    fwrite(STDERR, "Şifre en az 8 karakter olmalı.\n");
    exit(1);
}
$dosya = $argv[1] ?? dirname(__DIR__) . '/public/tercih-ayar.php';
$ayar = ['panel_sifre_ozeti' => password_hash($sifre, PASSWORD_DEFAULT)];
file_put_contents($dosya, "<?php\nreturn " . var_export($ayar, true) . ";\n");
echo "Kaydedildi: $dosya\n";
