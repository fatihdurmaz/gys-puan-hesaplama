<?php
declare(strict_types=1);

require __DIR__ . '/tercih-ortak.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');

$ayarDosyasi = getenv('TERCIH_AYAR') ?: __DIR__ . '/tercih-ayar.php';
$sifreOzeti = is_file($ayarDosyasi) ? (require $ayarDosyasi)['panel_sifre_ozeti'] ?? null : null;

session_name('tercih_panel');
session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Strict',
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'use_strict_mode' => true,
]);
$_SESSION['anahtar'] ??= bin2hex(random_bytes(16));

function e(mixed $deger): string
{
    return htmlspecialchars((string) $deger, ENT_QUOTES, 'UTF-8');
}

function kadroAdi(?array $kadro): string
{
    return $kadro === null ? 'Listede olmayan kadro' : implode(' · ', array_filter([$kadro['city'], $kadro['district'], $kadro['unit']]));
}

/** Adresteki filtreler; tanınmayan değerler varsayılana döner. */
function filtreler(): array
{
    $al = fn(string $ad): string => is_string($_GET[$ad] ?? null) ? trim($_GET[$ad]) : '';
    return [
        'grup' => $al('grup'),
        'durum' => in_array($al('durum'), ['yerlesen', 'yerlesemeyen'], true) ? $al('durum') : '',
        'no' => ltrim(preg_replace('/\D/', '', $al('no')), '0'),
        'sirala' => $al('sirala') === 'yeni' ? 'yeni' : '',
        'sayfa' => max(1, (int) $al('sayfa')),
    ];
}

/** Filtreleri koruyan panel adresi. */
function adres(array $filtre): string
{
    if ($filtre['sayfa'] === 1) {
        $filtre['sayfa'] = '';
    }
    $sorgu = http_build_query(array_filter($filtre, fn(mixed $deger): bool => $deger !== ''));
    return 'panel.php' . ($sorgu === '' ? '' : '?' . $sorgu);
}

function grupAdi(array $grup): string
{
    return ($grup['sinav'] === 'gys' ? 'GYS' : 'UD') . ' · ' . $grup['unvan'];
}

const SAYFA_BOYUTU = 25;
$filtre = filtreler();
$hata = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['anahtar'], (string) ($_POST['anahtar'] ?? ''))) {
        http_response_code(403);
        exit('Oturum süresi doldu. Sayfayı yenileyin.');
    }
    $islem = $_POST['islem'] ?? '';
    if ($islem === 'giris') {
        if (is_string($sifreOzeti) && password_verify((string) ($_POST['sifre'] ?? ''), $sifreOzeti)) {
            session_regenerate_id(true);
            $_SESSION['giris'] = true;
        } else {
            sleep(1);
            $hata = 'Şifre hatalı.';
        }
    } elseif (!empty($_SESSION['giris'])) {
        if ($islem === 'sil') {
            veritabani()->prepare('DELETE FROM aday WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        } elseif ($islem === 'cikis') {
            $_SESSION = [];
            session_destroy();
        }
    }
    if ($hata === '') {
        header('Location: ' . ($islem === 'cikis' ? 'panel.php' : adres($filtre)));
        exit;
    }
}
$giris = $sifreOzeti !== null && !empty($_SESSION['giris']);
$anahtar = '<input type="hidden" name="anahtar" value="' . e($_SESSION['anahtar']) . '">';
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>Tercih paneli</title>
<style>
body{font:15px/1.5 -apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;color:#1e293b;background:#f7f9fc;margin:0;padding:24px}
main{max-width:1100px;margin:auto}h1{font-size:24px;margin:0}
header{display:flex;justify-content:space-between;align-items:center;gap:16px}
.tablo{overflow-x:auto;background:#fff;border:1px solid #dfe5ef;border-radius:12px}
table{border-collapse:collapse;width:100%;min-width:720px}th,td{text-align:left;padding:10px 14px;border-bottom:1px solid #edf1f6;vertical-align:top}
th{font-size:13px;color:#64748b;font-weight:600}tr:last-child td{border-bottom:0}ol{margin:8px 0 0;padding-left:22px}summary{cursor:pointer;color:#2354b2}
button{font:inherit;border:1px solid #dfe5ef;background:#fff;border-radius:8px;padding:6px 12px;cursor:pointer}.sil{color:#b42318}
.giris{max-width:320px;margin:12vh auto;display:grid;gap:12px}.giris input{font:inherit;padding:10px;border:1px solid #cbd5e1;border-radius:8px}
.filtre{display:grid;grid-template-columns:minmax(0,2fr) repeat(3,minmax(0,1fr)) auto;gap:12px;align-items:end;margin:24px 0 16px}.filtre label{display:grid;gap:5px;font-size:13px;color:#64748b;min-width:0}
.filtre select,.filtre input{font:inherit;font-size:16px;box-sizing:border-box;width:100%;height:42px;padding:0 10px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;color:#1e293b}.filtre button{height:42px;background:#1944a5;border-color:#1944a5;color:#fff}
.ozet{display:flex;gap:16px;margin:0 0 10px;color:#64748b}a{color:#2354b2}
.sayfalar{display:flex;align-items:center;justify-content:center;gap:16px;margin-top:16px}.sayfalar a{padding:8px 14px;border:1px solid #dfe5ef;border-radius:8px;background:#fff;text-decoration:none}
@media(max-width:760px){body{padding:16px}.filtre{grid-template-columns:1fr 1fr}.filtre label:first-child,.filtre button{grid-column:1/-1}}
.hata{color:#b42318;margin:0}.yerlesti{color:#17623f}
</style>
</head>
<body><main>
<?php if ($sifreOzeti === null): ?>
<h1>Panel şifresi ayarlanmamış</h1>
<p>Bilgisayarınızda <code>npm run panel-sifre</code> komutunu çalıştırın ve oluşan <code>tercih-ayar.php</code> dosyasını bu dosyanın yanına yükleyin.</p>
<?php elseif (!$giris): ?>
<form method="post" class="giris"><h1>Tercih paneli</h1><?= $anahtar ?><input type="hidden" name="islem" value="giris">
<label for="sifre">Şifre</label><input id="sifre" name="sifre" type="password" autocomplete="current-password" required autofocus>
<?php if ($hata !== ''): ?><p class="hata" role="alert"><?= e($hata) ?></p><?php endif ?><button>Giriş yap</button></form>
<?php else:
    $gruplar = veritabani()->query('SELECT sinav, unvan, COUNT(*) AS adet FROM aday GROUP BY sinav, unvan ORDER BY adet DESC, unvan')->fetchAll();
    $saat = new DateTimeZone('Europe/Istanbul');
    // Sıra ve yerleşme unvandaki tüm adaylara göre hesaplanır; durum, no ve sayfa sonra uygulanır.
    $satirlar = [];
    $puanlar = [];
    foreach ($gruplar as $grup) {
        $grupKimligi = $grup['sinav'] . '|' . $grup['unvan'];
        if ($filtre['grup'] !== '' && $filtre['grup'] !== $grupKimligi) {
            continue;
        }
        $adaylar = adaylar($grup['sinav'], $grup['unvan']);
        $yerlesen = yerlestir($adaylar, kadrolar($grup['sinav']))['yerlesen'];
        $puanlar[$grupKimligi] = array_column($adaylar, 'puan');
        foreach ($adaylar as $aday) {
            $kadro = $yerlesen[$aday['id']];
            if (($filtre['durum'] === '' || ($filtre['durum'] === 'yerlesen') === ($kadro !== null))
                && ($filtre['no'] === '' || $filtre['no'] === (string) $aday['id'])) {
                $satirlar[] = $aday + ['kadro' => $kadro, 'grup' => $grupKimligi];
            }
        }
    }
    if ($filtre['sirala'] === 'yeni') {
        usort($satirlar, fn(array $a, array $b): int => $b['guncelleme'] <=> $a['guncelleme'] ?: $b['id'] <=> $a['id']);
    }
    $bulunan = count($satirlar);
    $sayfaSayisi = max(1, (int) ceil($bulunan / SAYFA_BOYUTU));
    // Son sayfadaki son aday silinince bir önceki sayfa gösterilir.
    $filtre['sayfa'] = min($filtre['sayfa'], $sayfaSayisi);
    $baslangic = ($filtre['sayfa'] - 1) * SAYFA_BOYUTU;
    $satirlar = array_slice($satirlar, $baslangic, SAYFA_BOYUTU);
    $filtreli = $filtre['grup'] . $filtre['durum'] . $filtre['no'] !== '';
?>
<header><h1>Kayıtlı adaylar: <?= array_sum(array_column($gruplar, 'adet')) ?></h1><form method="post"><?= $anahtar ?><button name="islem" value="cikis">Çıkış</button></form></header>
<?php if ($gruplar === []): ?><p>Henüz kayıt yok.</p><?php else: ?>
<form method="get" action="panel.php" class="filtre">
<label>Unvan<select name="grup" onchange="this.form.submit()"><option value="">Tüm unvanlar</option><?php foreach ($gruplar as $grup): $deger = $grup['sinav'] . '|' . $grup['unvan']; ?><option value="<?= e($deger) ?>"<?= $deger === $filtre['grup'] ? ' selected' : '' ?>><?= e(grupAdi($grup)) ?> (<?= (int) $grup['adet'] ?>)</option><?php endforeach ?></select></label>
<label>Durum<select name="durum" onchange="this.form.submit()"><?php foreach (['' => 'Tümü', 'yerlesen' => 'Yerleşen', 'yerlesemeyen' => 'Yerleşemeyen'] as $deger => $ad): ?><option value="<?= $deger ?>"<?= $deger === $filtre['durum'] ? ' selected' : '' ?>><?= $ad ?></option><?php endforeach ?></select></label>
<label>Sıralama<select name="sirala" onchange="this.form.submit()"><option value="">Unvan ve puan</option><option value="yeni"<?= $filtre['sirala'] === 'yeni' ? ' selected' : '' ?>>Son güncelleme</option></select></label>
<label>Aday no<input name="no" type="search" inputmode="numeric" value="<?= e($filtre['no']) ?>"></label>
<button>Ara</button></form>
<p class="ozet"><span><?= $bulunan === 0 ? 'Bu filtreye uyan aday yok.' : ($baslangic + 1) . '–' . ($baslangic + count($satirlar)) . ' / ' . $bulunan . ' aday' ?></span><?php if ($filtreli): ?><a href="panel.php">Filtreleri temizle</a><?php endif ?></p>
<?php if ($bulunan > 0): ?>
<div class="tablo"><table><thead><tr><th>Sıra</th><th>Aday</th><th>Unvan</th><th>Puan</th><th>Tahmini yerleşme ve tercihler</th><th>Son güncelleme</th><th></th></tr></thead><tbody>
<?php foreach ($satirlar as $aday): $kadro = $aday['kadro']; $kadrolar = kadrolar($aday['sinav']); ?>
<tr><td><?= siraNo($puanlar[$aday['grup']], $aday['puan']) ?></td><td>#<?= (int) $aday['id'] ?></td><td><?= e(grupAdi($aday)) ?></td><td><?= number_format($aday['puan'] / 100, 2, ',', '.') ?></td>
<td><?php if ($kadro !== null): ?><span class="yerlesti"><?= array_search($kadro, $aday['tercihler'], true) + 1 ?>. tercih: <?= e(kadroAdi($kadrolar[$kadro] ?? null)) ?></span><?php else: ?>Yerleşemiyor<?php endif ?>
<details><summary><?= count($aday['tercihler']) ?> tercih</summary><ol><?php foreach ($aday['tercihler'] as $id): ?><li><?= e(kadroAdi($kadrolar[$id] ?? null)) ?></li><?php endforeach ?></ol></details></td>
<td><?= (new DateTime('@' . $aday['guncelleme']))->setTimezone($saat)->format('d.m.Y H:i') ?></td>
<td><form method="post" action="<?= e(adres($filtre)) ?>" onsubmit="return confirm('Aday #<?= (int) $aday['id'] ?> silinsin mi?')"><?= $anahtar ?><input type="hidden" name="id" value="<?= (int) $aday['id'] ?>"><button class="sil" name="islem" value="sil">Sil</button></form></td></tr>
<?php endforeach ?>
</tbody></table></div>
<?php if ($sayfaSayisi > 1): ?><nav class="sayfalar" aria-label="Sayfalar">
<?php if ($filtre['sayfa'] > 1): ?><a href="<?= e(adres(['sayfa' => $filtre['sayfa'] - 1] + $filtre)) ?>">← Önceki</a><?php endif ?>
<span>Sayfa <?= $filtre['sayfa'] ?> / <?= $sayfaSayisi ?></span>
<?php if ($filtre['sayfa'] < $sayfaSayisi): ?><a href="<?= e(adres(['sayfa' => $filtre['sayfa'] + 1] + $filtre)) ?>">Sonraki →</a><?php endif ?>
</nav><?php endif ?>
<?php endif; endif; endif ?>
</main></body></html>
