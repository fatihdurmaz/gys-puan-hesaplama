import './style.css'
import './tercih.css'
import { developerCredit } from './credit.js'
import { pageTabs } from './tabs.js'
import { mulakatimBanner } from './mulakatim.js'

const SINIR = 30
const SAYFA = 60
const $ = s => document.querySelector(s)
const kacis = s => String(s).replace(/[&<>"']/g, c => `&#${c.charCodeAt(0)};`)
const buyuk = s => s.toLocaleUpperCase('tr')
const puanYaz = n => n.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })

// Storage can be unavailable in private windows; the page must still work.
const depo = {
  oku(anahtar) { try { return JSON.parse(localStorage.getItem(anahtar)) } catch { return null } },
  yaz(anahtar, deger) { try { localStorage.setItem(anahtar, JSON.stringify(deger)) } catch { /* yok say */ } },
  sil(anahtar) { try { localStorage.removeItem(anahtar) } catch { /* yok say */ } },
}

$('.header').insertAdjacentHTML('beforeend', developerCredit)
$('.header').insertAdjacentHTML('afterend', pageTabs('./tercih.html'))
$('#kod-form').insertAdjacentHTML('afterend', mulakatimBanner)

const kadroBellegi = {}
let kadrolar = new Map()
let tercihler = []
let gosterilen = SAYFA
let kod = depo.oku('tercih-kod')

async function api(veri) {
  const yanit = await fetch(new URL('tercih.php', document.baseURI), {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(veri),
  })
  const sonuc = await yanit.json().catch(() => null)
  if (!yanit.ok || !sonuc) throw Object.assign(new Error(sonuc?.hata ?? 'Sunucuya ulaşılamadı. Tekrar deneyin.'), { durum: yanit.status })
  return sonuc
}

async function kadrolariYukle(sinav) {
  kadroBellegi[sinav] ??= fetch(new URL(`${sinav}_kadrolar.json`, document.baseURI)).then(yanit => {
    if (!yanit.ok) throw new Error('Kadrolar yüklenemedi. Sayfayı yenileyin.')
    return yanit.json()
  }).catch(hata => { delete kadroBellegi[sinav]; throw hata })
  const liste = await kadroBellegi[sinav]
  if ($('#sinav').value !== sinav) return
  kadrolar = new Map(liste.map(k => [k.id, k]))
  const unvanlar = [...new Set(liste.map(k => k.title))].sort((a, b) => a.localeCompare(b, 'tr'))
  $('#unvan').innerHTML = '<option value="">Unvanınızı seçin</option>' + unvanlar.map(u => `<option>${kacis(u)}</option>`).join('')
}

const unvanKadrolari = () => [...kadrolar.values()].filter(k => k.title === $('#unvan').value)
const kadroMetni = k => `<div class="row-text"><strong>${kacis(k.unit)}</strong><span>${kacis([k.city, k.district].filter(Boolean).join(' / '))} · ${k.quota} kadro</span></div>`

function illeriCiz() {
  const iller = [...new Set(unvanKadrolari().map(k => k.city))].sort((a, b) => a.localeCompare(b, 'tr'))
  $('#il').innerHTML = '<option value="">Tüm iller</option>' + iller.map(il => `<option>${kacis(il)}</option>`).join('')
}

function ciz() {
  const tumu = unvanKadrolari()
  const aranan = buyuk($('#ara').value.trim())
  const il = $('#il').value
  const uygun = tumu.filter(k => (!il || k.city === il) && (!aranan || buyuk(`${k.city} ${k.district ?? ''} ${k.unit}`).includes(aranan)))
  const dolu = tercihler.length >= SINIR

  $('#kadro-ozet').textContent = tumu.length ? `${uygun.reduce((t, k) => t + k.quota, 0).toLocaleString('tr-TR')} kadro` : ''
  $('#kadrolar').innerHTML = uygun.slice(0, gosterilen).map(k => {
    const secili = tercihler.includes(k.id)
    return `<li>${kadroMetni(k)}<button type="button" class="add" data-ekle="${k.id}" ${secili || dolu ? 'disabled' : ''} aria-label="${kacis(k.unit)} kadrosunu ekle">${secili ? 'Eklendi' : 'Ekle'}</button></li>`
  }).join('') || `<li class="empty">${tumu.length ? 'Aramanıza uyan kadro yok.' : 'Kadroları görmek için unvanınızı seçin.'}</li>`
  $('#daha').hidden = uygun.length <= gosterilen

  $('#tercih-ozet').textContent = `${tercihler.length} / ${SINIR}`
  $('#tercihler').innerHTML = tercihler.map((id, i) => `<li><span class="order">${i + 1}</span>${kadroMetni(kadrolar.get(id))}<div class="row-actions"><button type="button" data-tasi="${i}" data-yon="-1" ${i === 0 ? 'disabled' : ''} aria-label="${i + 1}. tercihi yukarı taşı">↑</button><button type="button" data-tasi="${i}" data-yon="1" ${i === tercihler.length - 1 ? 'disabled' : ''} aria-label="${i + 1}. tercihi aşağı taşı">↓</button><button type="button" data-cikar="${i}" aria-label="${i + 1}. tercihi çıkar">×</button></div></li>`).join('') || '<li class="empty">En çok istediğiniz kadrodan başlayarak ekleyin.</li>'
  $('#kaydet').textContent = kod ? 'Güncelle ve sıramı gör' : 'Kaydet ve sıramı gör'
}

function taslakYaz() {
  depo.yaz('tercih-taslak', { sinav: $('#sinav').value, unvan: $('#unvan').value, puan: $('#puan').value, tercihler })
}

async function formuDoldur(kayit) {
  $('#sinav').value = kayit.sinav === 'ud' ? 'ud' : 'gys'
  await kadrolariYukle($('#sinav').value)
  $('#unvan').value = kayit.unvan ?? ''
  if ($('#unvan').selectedIndex < 0) $('#unvan').value = ''
  $('#puan').value = typeof kayit.puan === 'number' ? puanYaz(kayit.puan) : kayit.puan ?? ''
  tercihler = (kayit.tercihler ?? []).filter(id => kadrolar.get(id)?.title === $('#unvan').value)
  illeriCiz()
  ciz()
}

function sonucuCiz(s) {
  const yer = s.tercihler.indexOf(s.yerlesen)
  const kadro = kadrolar.get(s.yerlesen)
  $('#sonuc').innerHTML = `
  <div class="result-head"><div><span class="muted">${kacis(s.unvan)} adayları içinde</span><p class="rank">${s.sira}. <small>/ ${s.toplam} aday</small></p></div>
  <div class="placement ${kadro ? 'placed' : ''}"><strong>${kadro ? `Şu an ${yer + 1}. tercihinize yerleşiyorsunuz` : 'Şu an tercihlerinizden birine yerleşemiyorsunuz'}</strong><span>${kadro ? kacis([kadro.city, kadro.district, kadro.unit].filter(Boolean).join(' · ')) : 'Daha fazla kadro eklemek şansınızı artırabilir.'}</span></div></div>
  ${s.esit ? `<p class="tie">Sizinle aynı puanda ${s.esit} aday daha var. Eşitlikte önce kaydolan önde sayılır; resmî yerleştirmede farklı ölçütler uygulanabilir.</p>` : ''}
  <h3>Tercihlerinizin durumu</h3>
  <div class="table-wrap"><table><thead><tr><th>Tercih</th><th>Kadro</th><th>Yerleşen</th><th>Tercih eden</th><th>Sıranız</th><th>Taban puan</th></tr></thead><tbody>${s.durumlar.map((d, i) => {
    const k = kadrolar.get(d.id)
    return `<tr class="${d.id === s.yerlesen ? 'mine' : ''}"><td>${i + 1}</td><td>${kacis([k.city, k.district, k.unit].filter(Boolean).join(' · '))}</td><td>${d.yerlesen} / ${k.quota}</td><td>${d.tercihEden}</td><td>${d.sira}</td><td>${d.taban === null ? 'Dolmadı' : puanYaz(d.taban)}</td></tr>`
  }).join('')}</tbody></table></div>
  <details><summary>Tüm sıralamayı göster (${s.toplam} aday)</summary><div class="table-wrap ranking"><table><thead><tr><th>Sıra</th><th>Aday</th><th>Puan</th><th>Durum</th></tr></thead><tbody>${s.siralama.map(a => `<tr class="${a.no === s.no ? 'mine' : ''}"><td>${a.sira}</td><td>#${a.no}${a.no === s.no ? ' (siz)' : ''}</td><td>${puanYaz(a.puan)}</td><td>${a.yerlesti ? 'Yerleşiyor' : 'Yerleşemiyor'}</td></tr>`).join('')}</tbody></table></div></details>
  <div class="code-box"><p>Tercih kodunuz: <strong>${kacis(kod)}</strong><br><span class="muted">Başka bir cihazdan tercihlerinizi değiştirmek için bu kodu saklayın.</span></p><button type="button" id="sil" class="danger">Kaydımı sil</button></div>`
  $('#sonuc').hidden = false
  $('#kod-form').hidden = true
}

function hataGoster(secici, mesaj) {
  $(secici).textContent = mesaj
  $(secici).hidden = !mesaj
}

async function kaydiAc(girilen) {
  const kayit = await api({ islem: 'getir', kod: girilen })
  kod = girilen
  depo.yaz('tercih-kod', kod)
  await formuDoldur(kayit)
  sonucuCiz(kayit)
}

$('#sinav').addEventListener('change', async () => {
  try {
    await formuDoldur({ sinav: $('#sinav').value, puan: $('#puan').value })
    taslakYaz()
  } catch (hata) { hataGoster('#hata', hata.message) }
})
$('#unvan').addEventListener('change', () => {
  if (tercihler.length && !confirm('Unvanı değiştirirseniz tercih listeniz temizlenir. Devam edilsin mi?')) {
    $('#unvan').value = kadrolar.get(tercihler[0]).title
    return
  }
  tercihler = []
  gosterilen = SAYFA
  $('#ara').value = ''
  illeriCiz()
  ciz()
  taslakYaz()
})
$('#puan').addEventListener('input', taslakYaz)
for (const [secici, olay] of [['#il', 'change'], ['#ara', 'input']]) $(secici).addEventListener(olay, () => { gosterilen = SAYFA; ciz() })
$('#ara').addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault() })
$('#daha').addEventListener('click', () => { gosterilen += SAYFA; ciz() })
$('#kadrolar').addEventListener('click', e => {
  const id = Number(e.target.closest('[data-ekle]')?.dataset.ekle)
  if (!id || tercihler.includes(id) || tercihler.length >= SINIR) return
  tercihler.push(id)
  ciz()
  taslakYaz()
})
$('#tercihler').addEventListener('click', e => {
  const dugme = e.target.closest('button')
  if (!dugme) return
  if (dugme.dataset.cikar) tercihler.splice(Number(dugme.dataset.cikar), 1)
  else {
    const i = Number(dugme.dataset.tasi)
    const hedef = i + Number(dugme.dataset.yon)
    ;[tercihler[i], tercihler[hedef]] = [tercihler[hedef], tercihler[i]]
  }
  ciz()
  taslakYaz()
})
$('#form').addEventListener('submit', async e => {
  e.preventDefault()
  hataGoster('#hata', '')
  const metin = $('#puan').value.trim().replace(',', '.')
  const puan = Number(metin)
  if (!$('#unvan').value) return hataGoster('#hata', 'Unvanınızı seçin.')
  if (!metin || !(puan >= 60 && puan <= 100)) return hataGoster('#hata', 'Puanınızı 60 ile 100 arasında girin.')
  if (!tercihler.length) return hataGoster('#hata', 'En az bir kadro ekleyin.')
  $('#kaydet').disabled = true
  const istek = { islem: 'kaydet', sinav: $('#sinav').value, unvan: $('#unvan').value, puan, tercihler }
  try {
    const sonuc = await api({ ...istek, kod })
    kod = sonuc.kod
    depo.yaz('tercih-kod', kod)
    depo.sil('tercih-taslak')
    await formuDoldur(sonuc)
    sonucuCiz(sonuc)
    ozetiYenile()
    $('#sonuc').scrollIntoView({ block: 'start' })
  } catch (hata) {
    if (hata.durum === 404 && kod) {
      // Kayıt panelden silinmiş; liste korunur ve yeni kayıt yapılabilir.
      kod = null
      depo.sil('tercih-kod')
      ciz()
      hataGoster('#hata', 'Önceki kaydınız silinmiş. Yeni kayıt için tekrar kaydedin.')
    } else hataGoster('#hata', hata.message)
  } finally { $('#kaydet').disabled = false }
})
$('#kod-form').addEventListener('submit', async e => {
  e.preventDefault()
  hataGoster('#kod-hata', '')
  try { await kaydiAc($('#kod').value.trim().toUpperCase()); depo.sil('tercih-taslak') } catch (hata) { hataGoster('#kod-hata', hata.message) }
})
$('#sonuc').addEventListener('click', async e => {
  if (!e.target.closest('#sil') || !confirm('Kaydınız sıralamadan silinsin mi?')) return
  try {
    await api({ islem: 'sil', kod })
    kod = null
    depo.sil('tercih-kod')
    $('#sonuc').hidden = true
    $('#kod-form').hidden = false
    ozetiYenile()
    ciz()
    taslakYaz()
  } catch (hata) { hataGoster('#hata', hata.message) }
})

// Yapılan tercihler: formdan bağımsızdır, kayıt gerektirmez.
const OZET_SAYFA = 20
let ozetGruplari = []
let ozetKadrolari = []
let ozetGosterilen = OZET_SAYFA

function ozetiCiz() {
  const aranan = buyuk($('#ozet-ara').value.trim())
  const uygun = ozetKadrolari.filter(k => !aranan || buyuk(`${k.il} ${k.ilce ?? ''} ${k.birim}`).includes(aranan))
  $('#ozet-sayi').textContent = `${uygun.length.toLocaleString('tr-TR')} kadro yeri`
  $('#ozet-liste').innerHTML = uygun.length ? `<div class="table-wrap"><table><thead><tr><th>Kadro</th><th>Tercih eden</th><th>Dolan</th><th>Taban puan</th></tr></thead><tbody>${uygun.slice(0, ozetGosterilen).map(k => `<tr><td><div class="row-text"><strong>${kacis(k.birim)}</strong><span>${kacis([k.il, k.ilce].filter(Boolean).join(' / '))}</span></div></td><td>${k.tercihEden}</td><td>${k.yerlesen} / ${k.kontenjan}</td><td>${k.tabanGizli ? 'Gizli' : k.taban === null ? 'Dolmadı' : puanYaz(k.taban)}</td></tr>`).join('')}</tbody></table></div>${uygun.some(k => k.tabanGizli) ? '<p class="muted">3\'ten az adayın tercih ettiği kadrolarda gizlilik için taban puan gösterilmez.</p>' : ''}` : '<p class="muted">Aramanıza uyan tercih yok.</p>'
  $('#ozet-daha').hidden = uygun.length <= ozetGosterilen
}

async function ozetiYukle() {
  const secilen = $('#ozet-unvan').value
  const grup = ozetGruplari[secilen]
  try {
    const { kadrolar: liste } = await api({ islem: 'ozet', sinav: grup.sinav, unvan: grup.unvan })
    if ($('#ozet-unvan').value !== secilen) return
    ozetKadrolari = liste
    ozetGosterilen = OZET_SAYFA
    ozetiCiz()
  } catch (hata) { $('#ozet-liste').innerHTML = `<p class="error" role="alert">${kacis(hata.message)}</p>` }
}

// Kayıt eklenince veya silinince seçili unvan korunarak yenilenir.
async function ozetiYenile() {
  const onceki = ozetGruplari[$('#ozet-unvan').value]
  try {
    ozetGruplari = (await api({ islem: 'gruplar' })).gruplar
  } catch (hata) {
    $('#ozet-liste').innerHTML = `<p class="error" role="alert">${kacis(hata.message)}</p>`
    return
  }
  const bos = !ozetGruplari.length
  $('#yapilan-tercihler .filters').hidden = bos
  if (bos) {
    $('#ozet-sayi').textContent = ''
    $('#ozet-daha').hidden = true
    $('#ozet-liste').innerHTML = '<p class="muted">Henüz tercih yapan yok.</p>'
    return
  }
  $('#ozet-unvan').innerHTML = ozetGruplari.map((g, i) => `<option value="${i}">${g.sinav === 'gys' ? 'GYS' : 'UD'} · ${kacis(g.unvan)} (${g.aday} aday)</option>`).join('')
  $('#ozet-unvan').value = Math.max(0, ozetGruplari.findIndex(g => g.sinav === onceki?.sinav && g.unvan === onceki?.unvan))
  await ozetiYukle()
}

$('#ozet-unvan').addEventListener('change', () => { $('#ozet-ara').value = ''; ozetiYukle() })
$('#ozet-ara').addEventListener('input', () => { ozetGosterilen = OZET_SAYFA; ozetiCiz() })
$('#ozet-daha').addEventListener('click', () => { ozetGosterilen += OZET_SAYFA; ozetiCiz() })
ozetiYenile()

async function basla() {
  const adres = new URLSearchParams(location.search)
  const gelen = { sinav: adres.get('sinav'), puan: Number(adres.get('puan')) }
  const gelenGecerli = ['gys', 'ud'].includes(gelen.sinav) && gelen.puan >= 60 && gelen.puan <= 100
  if (kod) {
    try {
      await kaydiAc(kod)
      const bekleyen = depo.oku('tercih-taslak')
      if (bekleyen) {
        await formuDoldur(bekleyen)
        hataGoster('#hata', 'Kaydedilmemiş değişiklikleriniz geri yüklendi. Sıralamaya yansıması için güncelleyin.')
      }
      if (gelenGecerli && gelen.sinav === $('#sinav').value) $('#puan').value = puanYaz(gelen.puan)
      return
    } catch (hata) {
      if (hata.durum !== 404) hataGoster('#hata', hata.message)
      else { kod = null; depo.sil('tercih-kod') }
    }
  }
  const taslak = depo.oku('tercih-taslak') ?? {}
  await formuDoldur(!gelenGecerli ? taslak : taslak.sinav === gelen.sinav ? { ...taslak, puan: gelen.puan } : gelen)
}
basla().catch(hata => hataGoster('#hata', hata.message))
