# Google Maps Scraper (PHP)

Program PHP untuk mengambil data tempat dari hasil pencarian Google Maps:
- Nama tempat
- Nomor telepon
- Alamat
- Website
- URL Google Maps

Script ini otomatis melakukan scroll pada panel hasil pencarian sampai data tidak bertambah lagi (infinite scroll mentok), baru lanjut scrape detail tiap tempat.

## Catatan

Pastikan penggunaan tool ini sesuai Terms of Service Google dan peraturan yang berlaku.

## Requirements

- PHP 8.1+
- Composer
- Chrome + ChromeDriver (Ubuntu tanpa Docker), atau Selenium Server

## Instalasi

```bash
composer install
```

### Opsi A (Ubuntu non-Docker): pakai ChromeDriver lokal

```bash
sudo apt update
sudo apt install -y chromium-chromedriver
```

Jalankan driver:

```bash
chromedriver --port=9515
```

Biarkan terminal ini tetap berjalan saat scraper dipakai.

### Opsi B (Docker): Selenium Standalone Chrome

```bash
docker run -d --name selenium-chrome -p 4444:4444 --shm-size=2g selenium/standalone-chrome:latest
```

## Menjalankan

Contoh:

```bash
php scrape_maps.php --query="toko kue di kabupaten malang"
```

Atau tanpa `--query` (input interaktif):

```bash
php scrape_maps.php --selenium-url=http://127.0.0.1:9515
```

Setelah enter, script akan menampilkan:

```txt
Masukkan query:
```

Opsional parameter:

- `--out-dir=outputs` : folder default untuk semua file hasil
- `--output=hasil.csv` : nama file CSV output
- `--json=hasil.json` : nama file JSON output
- `--xlsx=hasil.xlsx` : nama file Excel output (auto-width kolom)
- `--txt=hasil.txt` : file text format `nomor - nama` (nomor hanya digit)
- `--selenium-url=http://127.0.0.1:9515` : endpoint WebDriver (opsional)
- `--max=50` : batasi jumlah tempat yang di-scrape (0 = tanpa batas)
- `--headless=1` : mode headless (`1/0`, default `1`)

Contoh lengkap:

```bash
php scrape_maps.php \
  --query="toko kue di kabupaten malang" \
  --out-dir=hasil_scrape \
  --output=malang_kue.csv \
  --json=malang_kue.json \
  --xlsx=malang_kue.xlsx \
  --txt=malang_kue.txt \
  --max=0
```

Jika perlu set endpoint manual:

```bash
php scrape_maps.php \
  --query="toko kue di kabupaten malang" \
  --selenium-url=http://127.0.0.1:9515 \
  --headless=1
```

## Struktur Output

Urutan kolom CSV/JSON:

- `name`
- `phone`
- `address`
- `website`
- `maps_url`

Urutan kolom XLSX:

- `name`
- `phone`
- `address`
- `website`
- `maps_url`
- `rating`
- `review_count`

File XLSX otomatis dibuat dengan lebar kolom menyesuaikan isi (auto-width), jadi data lebih mudah dibaca saat dibuka di Excel.

Format TXT:

```txt
Toko roti di jakarta:
1. Toko Roti Ar-Royyan - 085156409999
2. Toko Roti ABA - 017236716371
```

Nomor telepon pada TXT otomatis dibersihkan menjadi digit saja (tanpa `-`, spasi, atau karakter lain).

Default semua output akan dibuat di folder `outputs/` agar file lebih rapi.

## Auto Install ChromeDriver

Kalau ingin auto-install ChromeDriver sesuai versi `google-chrome` yang terpasang:

```bash
./install_chromedriver.sh
```

Script ini akan:
- Deteksi versi Chrome lokal
- Ambil URL ChromeDriver yang cocok dari endpoint resmi Chrome for Testing
- Download + install ke `/usr/local/bin/chromedriver`

Run:
terminal 1
```bash
chromedriver --port=9515
```

tanpa query:
```bash
php scrape_maps.php --selenium-url=http://127.0.0.1:9515
```

dengan query:
```bash
php scrape_maps.php --query="toko kue di jakarta" --selenium-url=http://127.0.0.1:9515
```