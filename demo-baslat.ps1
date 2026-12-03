<#
  Sunum (demo) için her şeyi tek komutla başlatır.

  Kullanım (proje klasöründe, PowerShell):
    .\demo-baslat.ps1            # API, zamanlanmış işler ve web sitesini açar
    .\demo-baslat.ps1 -Tazele    # ayrıca son 30 günün demo verisini tazeler

  Zaten açık olan sunucu tekrar açılmaz. Her sunucu kendi penceresinde çalışır;
  kapatmak için o pencereyi kapatman yeterli.
#>
param(
    [switch]$Tazele
)

$ErrorActionPreference = 'Stop'
$kok = $PSScriptRoot
$api = Join-Path $kok 'akilli_toplu_tasima_api'
$web = Join-Path $kok 'akilli_toplu_tasima_web'

function Yaz-Durum([string]$metin, [string]$renk = 'Gray') { Write-Host $metin -ForegroundColor $renk }

function Port-Acik([int]$port) {
    $null -ne (Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue)
}

function Pencerede-Calistir([string]$baslik, [string]$klasor, [string]$komut) {
    $betik = "`$Host.UI.RawUI.WindowTitle = '$baslik'; Set-Location '$klasor'; $komut"
    Start-Process powershell -ArgumentList '-NoExit', '-Command', $betik | Out-Null
}

Yaz-Durum "`n=== Akıllı Toplu Taşıma - demo başlatılıyor ===`n" 'Cyan'

# 1) Veritabanı
$pg = Get-Service -Name 'postgresql*' -ErrorAction SilentlyContinue | Select-Object -First 1
if (-not $pg) {
    Yaz-Durum '! PostgreSQL servisi bulunamadı. Veritabanının açık olduğundan emin ol.' 'Yellow'
} elseif ($pg.Status -ne 'Running') {
    Yaz-Durum "! PostgreSQL ($($pg.Name)) kapalı. Hizmetler'den başlat ya da yönetici PowerShell'de: Start-Service $($pg.Name)" 'Red'
    exit 1
} else {
    Yaz-Durum "✓ PostgreSQL açık ($($pg.Name))" 'Green'
}

# 2) API (telefon da bağlanabilsin diye 0.0.0.0)
if (Port-Acik 8000) {
    Yaz-Durum '✓ API zaten açık (8000)' 'Green'
} else {
    Pencerede-Calistir 'API (8000)' $api 'php artisan serve --host=0.0.0.0 --port=8000'
    Yaz-Durum '→ API başlatıldı: http://127.0.0.1:8000' 'Green'
}

# 3) Zamanlanmış işler: 7 gün yanıtsız çözümü kapatma, gece temizlikleri
$zamanlayici = Get-CimInstance Win32_Process -Filter "Name='php.exe'" -ErrorAction SilentlyContinue |
    Where-Object { $_.CommandLine -match 'schedule:work' }
if ($zamanlayici) {
    Yaz-Durum '✓ Zamanlanmış işler zaten çalışıyor' 'Green'
} else {
    Pencerede-Calistir 'Zamanlanmış işler' $api 'php artisan schedule:work'
    Yaz-Durum '→ Zamanlanmış işler başlatıldı (schedule:work)' 'Green'
}

# 4) Web sitesi ve yönetim paneli
if (Port-Acik 3000) {
    Yaz-Durum '✓ Web sitesi zaten açık (3000)' 'Green'
} else {
    Pencerede-Calistir 'Web (3000)' $web 'npm run dev'
    Yaz-Durum '→ Web sitesi başlatıldı: http://localhost:3000' 'Green'
}

# 5) Demo verisini tazele (isteğe bağlı)
if ($Tazele) {
    Yaz-Durum '→ Son 30 günün demo verisi tazeleniyor...' 'Cyan'
    Push-Location $api
    try { php artisan db:seed --class=RecentActivitySeeder --force } finally { Pop-Location }
}

# 6) USB ile bağlı telefon: telefondaki 127.0.0.1:8000 bilgisayardaki API'ye yönlenir
$adb = Join-Path $env:LOCALAPPDATA 'Android\Sdk\platform-tools\adb.exe'
if (Test-Path $adb) {
    $cihazlar = & $adb devices | Select-Object -Skip 1 | Where-Object { $_ -match '\tdevice$' }
    if ($cihazlar) {
        foreach ($satir in $cihazlar) {
            $seri = ($satir -split "`t")[0]
            & $adb -s $seri reverse tcp:8000 tcp:8000 | Out-Null
            Yaz-Durum "✓ Telefon/emülatör bağlandı: $seri (adb reverse 8000)" 'Green'
        }
    } else {
        Yaz-Durum '- USB ile bağlı telefon yok (telefonu bağlayınca betiği tekrar çalıştır)' 'DarkGray'
    }
} else {
    Yaz-Durum '- adb bulunamadı; telefon bağlantısı atlandı' 'DarkGray'
}

Yaz-Durum "`nHazır. Site: http://localhost:3000   Panel: http://localhost:3000/yonetim`n" 'Cyan'
