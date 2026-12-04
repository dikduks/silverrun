# Polkesma Silver Run 2026 · Lucky Draw

Aplikasi undian doorprize lokal untuk acara 5 Desember 2026 di Kampus Utama Poltekkes Kemenkes Malang. Konsol operator dan layar panggung menggunakan aplikasi Laravel yang sama. Hasil dan riwayat disimpan di MariaDB XAMPP.

| Halaman | Alamat XAMPP |
|---|---|
| Konsol panitia | [localhost/silverrun/](http://localhost/silverrun/) |
| Layar panggung | [localhost/silverrun/stage](http://localhost/silverrun/stage) |
| Kesehatan aplikasi | [localhost/silverrun/up](http://localhost/silverrun/up) |

## Runtime terverifikasi

| Komponen | Versi yang diuji |
|---|---|
| PHP CLI, Apache XAMPP, dan Reverb | 8.4.27 |
| MariaDB XAMPP | 10.4.32, InnoDB |
| Composer | 2.10.3 |
| Laravel, Sanctum, Reverb | 13.44.1, 4.5.0, 1.14.0 |
| PhpSpreadsheet, PHPUnit | 5.12.0, 12.5.45 |
| Node.js, npm | 26.13.0, 11.20.0 |
| React, Vite, TypeScript | 19.3.1, 7.3.8, 5.9.3 |
| Tailwind, GSAP, Echo, canvas-confetti | 4.3.5, 3.15.1, 2.6.3, 1.9.4 |

PhpSpreadsheet menangani berkas XLSX, XLS, dan CSV. Laravel Sanctum menggunakan sesi cookie same-origin dan CSRF. Reverb menyiarkan revisi state melalui private channel, dan Echo memicu pengambilan snapshot. Polling menjaga sinkronisasi saat WebSocket terputus. Semua banner, font, antarmuka, dan efek audio Web Audio tersedia lokal setelah build.

## Menjalankan instalasi di XAMPP

Jika memakai server pengembangan dengan `php artisan serve`, buka [localhost:8000/silver-run](http://localhost:8000/silver-run). Panggung berada di [localhost:8000/silver-run/stage](http://localhost:8000/silver-run/stage). Jika port 8000 dikelola oleh server bersama, server tersebut perlu meneruskan prefiks `/silver-run` ke Silver Run.

Folder instalasi saat ini adalah `C:\xampp\htdocs\silverrun`. Apache dan MariaDB sudah berjalan, basis data `silverrun` sudah dimigrasikan, build produksi sudah tersedia, dan Reverb dikonfigurasi untuk loopback. Basis data resmi hanya berisi konfigurasi acara awal. Buat akun admin pertama dari PowerShell, lalu masuk ke konsol.

```powershell
Set-Location C:\xampp\htdocs\silverrun
C:\xampp\php\php.exe artisan silverrun:user admin@contoh.id --role=admin --name="Panitia Silver Run"
```

Ganti alamat contoh dengan alamat panitia. Perintah meminta kata sandi minimal 4 karakter secara interaktif. Ubah email atau kata sandi admin di **Pengaturan → Akun administrator saya** dengan memasukkan kata sandi saat ini. Untuk akun operator, gunakan **Pengaturan → Akun panitia** atau perintah yang sama dengan `--role=operator`. Opsi `--reset` memperbarui akun dan mengakhiri sesi lamanya.

### Instalasi ulang dari source

1. Siapkan Apache dan MariaDB dari XAMPP, PHP 8.4.x untuk Apache dan CLI, Composer 2, serta Node 22.12+ atau 24 LTS. Pastikan Apache memuat `mod_rewrite` dan folder aplikasi mengizinkan `AllowOverride All`. Untuk virtual host khusus, arahkan DocumentRoot ke folder `public` dan atur `APP_URL` sesuai alamat virtual host.
2. Jalankan `php -v`, `php --ini`, `php -m`, `composer --version`, dan `composer diagnose`. Ekstensi yang diperlukan mencakup PDO/pdo_mysql, mbstring, openssl, curl, fileinfo, DOM, XML/Reader/Writer, SimpleXML, tokenizer, gd, dan zip. Atur `upload_max_filesize` setidaknya 10M dan `post_max_size` lebih besar, misalnya 16M, untuk impor.
3. Buat database kosong `silverrun` dengan `utf8mb4_unicode_ci` dan akun MariaDB khusus aplikasi dengan akses pada database tersebut. Salin `.env.example` ke `.env`. Isi kredensial, `APP_URL`, dan `APP_DEBUG=false`. Pertahankan `APP_KEY` dari instalasi sebelumnya bila memulihkan instalasi yang sama.
4. Jalankan perintah berikut dari folder proyek. Untuk instalasi produksi gunakan dependensi dari lock dan opsi `--no-dev --optimize-autoloader`. Lakukan sebelum memutus akses internet. Siapkan juga `vendor` dan `public/build` bila memindahkan instalasi secara offline.

```powershell
composer validate --strict
composer install --no-dev --optimize-autoloader
composer check-platform-reqs
npm ci
npm run build
php artisan key:generate
php artisan migrate --seed --force
```

`key:generate` hanya untuk instalasi baru. Biarkan nama database yang sudah dipakai oleh aplikasi lain. Jangan jalankan `migrate:fresh` pada database acara.

### Reverb, HDMI, dan LAN

- Untuk laptop tunggal, gunakan `BROADCAST_CONNECTION=reverb`, `REVERB_HOST=127.0.0.1`, `REVERB_PORT=8080`, dan `REVERB_SCHEME=http`. Isi `REVERB_APP_KEY` dan `REVERB_APP_SECRET` dengan nilai acak berbeda pada setiap instalasi. Contoh untuk membuat nilai acak di Windows adalah `php -r "echo bin2hex(random_bytes(24)), PHP_EOL;"`. Jalankan perintah berikut dan biarkan proses aktif. Laravel menyiarkan setelah commit secara sinkron, sehingga tidak diperlukan Redis atau queue worker.

```powershell
C:\xampp\php\php.exe artisan reverb:start --host=127.0.0.1 --port=8080
```

- Untuk dua monitor, klik **Buka Layar Panggung**, pindahkan tab atau jendela ke proyektor, lalu aktifkan audio dan layar penuh melalui tombol di panggung.
- Untuk perangkat lain, buka URL panggung dengan IP LAN server. Dari konsol klik **Pasangkan layar**, buat kode, lalu masukkan kode di perangkat panggung. Kode sekali pakai berlaku lima menit. Akses panggung dapat dicabut dari dialog yang sama.
- Untuk WebSocket melalui LAN, jalankan Reverb dengan `--host=0.0.0.0`, tambahkan IP LAN ke `REVERB_ALLOWED_ORIGINS`, dan batasi port 80 dan 8080 ke jaringan panitia. Gunakan IP LAN untuk `APP_URL` jika itu alamat utama. Biarkan `REVERB_HOST=127.0.0.1` sebagai alamat koneksi backend. Browser memakai hostname halaman, atau `REVERB_BROWSER_HOST` bila diatur terpisah. Restart Reverb setelah mengubah konfigurasi. MariaDB tetap lokal.
- Jika Reverb berhenti, konsol dan panggung memakai polling. Jika server HTTP terputus, panggung mempertahankan snapshot terakhir di tab yang sedang terbuka.

## Alur panitia

Menu **Awarding** menyimpan penghargaan yang sudah ditetapkan panitia. Isi jenis awarding seperti Juara Putra, Juara Putri, atau Best Performance. Tambahkan penerima dengan label seperti Juara 1, Juara 2, Juara 3, nama penerima, dan nomor BIB. Nama dapat dikosongkan untuk data awarding lama. BIB disimpan persis seperti input, termasuk nol depan, dan dapat berasal dari daftar lomba tersendiri. Klik **Tampilkan ke panggung** untuk menayangkan, gunakan kontrol halaman untuk lebih dari enam penerima, dan **Kembali ke sesi idle** di konsol atau tombol **Idle** pada layar panggung untuk mengakhiri tayangan. Data awarding tersimpan terpisah dari hasil doorprize dan tidak memengaruhi stok maupun kelayakan peserta undian.

1. Di **Pengaturan**, atur lebar nomor sebelum memasukkan peserta pertama. Default 4 digit dan pemenang tidak dapat menang lagi di sesi berikutnya. Gunakan setidaknya 5 digit untuk nomor yang mencapai 10.000.
2. Dari **Data Nomor Undian**, unduh template Excel. Isi kolom nomor sebagai Text. Unggah XLSX, XLS, atau CSV berukuran hingga 10 MB pada sheet pertama. Sesuaikan pemetaan header bila perlu. Periksa normalisasi, nomor ganda, konflik, dan kesalahan sebelum commit. Preview berlaku 20 menit. Impor kedua hanya menambah data baru.
3. Kecualikan nomor dengan menempel daftar, memasukkan rentang seperti `0100-0150`, mengunggah file nomor di kolom A, atau mencentang peserta. Periksa hasil preview dan berikan alasan. Pemulihan nomor juga memerlukan alasan. Peserta yang ditolak dikecualikan otomatis sampai dipulihkan oleh admin.
4. Buat kategori hadiah lalu masukkan nama, jumlah unit, urutan, dan sponsor jika ada. Stok tersedia dihitung dari jumlah unit dikurangi hasil terkonfirmasi dan reservasi.
5. Pilih hadiah, isi jumlah pemenang, atur mode digit dan penayangan, lalu tekan **SPIN NOW**. **STOP** hanya mempercepat tampilan. Untuk daftar berhalaman, gunakan **Tampilkan berikutnya** atau aktifkan penayangan otomatis.
6. Konfirmasi peserta yang hadir. Jika peserta tidak hadir atau tidak memenuhi syarat, tolak dengan alasan. Setelah sesi selesai, pilih slot yang ditolak untuk mengundi pengganti. Rekam jejak sesi asal tetap tersedia di **Riwayat Pemenang**.
7. Ekspor hasil XLSX dan rekonsiliasi stok. Workbook hasil mencakup ringkasan stok, hasil, serta penolakan dan penggantian. Nomor diekspor sebagai teks.
8. Untuk rekap di layar panggung, buka **Riwayat Pemenang**, pilih kategori, lalu klik **Tampilkan ke panggung**. Panggung menampilkan nomor dan hadiah pemenang terkonfirmasi. Operator dapat berpindah halaman atau mengakhiri tayangan. Selesaikan sesi aktif sebelum membuka rekap.

Font antarmuka dan panggung menggunakan Inter. Komposisi panggung memakai aset lokal di `public/assets/branding` dengan logo poltekkes.webp di kiri atas, teks WELCOME RUNNERS di tengah atas, logo putih di kanan atas, serta sponsor.webp di tengah bawah. Logo kanan memakai mask dari banner resmi untuk memisahkan logonya dari latar putih gambar asli.

## Integritas, audit, dan API

Laravel mengunci baris event sebelum mutasi data dan pengundian. Mesin memilih tanpa pengembalian menggunakan `random_int()` dan partial Fisher–Yates atas snapshot kandidat aktual. Satu transaksi menyimpan daftar ID kandidat terurut, hash, snapshot pengaturan, hasil pending dan reservasi. Revisi panggung naik setelah perubahan dan broadcast dilakukan setelah commit. Jadwal reveal berasal dari waktu server. Snapshot stage menampilkan nomor sebagai string dan tidak memuat nama peserta atau alasan penolakan. Log audit menyimpan perubahan dan ID permintaan untuk penelusuran internal.

Kontrak autentikasi, status HTTP, payload, dan idempotensi ada di [API.md](API.md).

## Backup dan restore

Buat cadangan sebelum dan sesudah acara dengan akun MariaDB yang memiliki akses baca. Simpan dump dan salinan aman konfigurasi `.env` di luar DocumentRoot. Simpan lampiran asli dan ekspor XLSX bersama arsip acara. Buat database kosong baru untuk memeriksa pemulihan sebelum mengarahkannya ke aplikasi.

```powershell
& C:\xampp\mysql\bin\mysqldump.exe -u akun_backup -p --single-transaction --default-character-set=utf8mb4 --result-file=C:/backup/silverrun.sql silverrun
& C:\xampp\mysql\bin\mysql.exe -u root -p -e "CREATE DATABASE silverrun_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
& C:\xampp\mysql\bin\mysql.exe -u root -p --default-character-set=utf8mb4 silverrun_restore -e "source C:/backup/silverrun.sql"
```

Bandingkan jumlah peserta, hasil per status, audit, dan stok dengan database sumber. Pastikan nomor yang mempunyai nol depan tetap utuh. Untuk memakai database hasil pemulihan, beri izin akun aplikasi pada database tersebut, ubah `DB_DATABASE`, jalankan `php artisan config:clear`, lalu restart Reverb. Putuskan sesi operator selama pergantian data.

## Pengujian

Pengujian dilakukan pada PHP 8.4.27 dan MariaDB XAMPP lokal. Hasil resmi dan data sintetis menggunakan database terpisah.

```powershell
# Siapkan database kosong silverrun_test sebelum menjalankan bagian ini.
$env:DB_DATABASE = 'silverrun_test'
$env:DB_USERNAME = 'root'
$env:DB_PASSWORD = ''
php artisan migrate --force
php artisan test
php tests/Support/mariadb-race.php
npm run typecheck
npm test
npm run build
npm run test:e2e
composer audit
npm audit
```

- PHPUnit memeriksa impor, normalisasi, nol di depan, duplikasi, formula, pengecualian, peran, idempotensi, stok, pengundian ulang, ekspor, dan reaktivasi. Driver MariaDB diarahkan ke `silverrun_test`. Konfigurasi uji menggunakan akun lokal XAMPP. Sesuaikan kredensial tes bila akun root lokal dilindungi.
- Uji konkurensi membuat schema sementara yang terisolasi. Dua proses PHP bersamaan menghasilkan satu sesi, satu HTTP 409, serta satu reservasi. Waktu mesin start dengan 10.000 kandidat terukur 93–169 ms pada dua pengukuran lokal.
- Playwright menjalankan Chrome, backend PHP 8.4, dan Reverb port 8090 dengan schema uji terpisah. Skenario memeriksa pairing, WebSocket, countdown, reel, STOP, audio unlock, fullscreen, 23 pemenang, polling, pemulihan saat sambungan putus, dan ekspor. Layout 1080p diuji untuk 1, 2, 6, 12, 20 pemenang, serta empat nomor 32 digit.
- Uji dump dan restore mengembalikan 120 peserta, 23 hasil terkonfirmasi, 11 log audit, dan nomor terkecil `0003` pada database terpisah.
- Validasi Composer, instalasi dari lock, cek platform, build produksi, serta audit dependensi Composer dan npm lulus. PHP XAMPP menampilkan peringatan startup karena konfigurasi ekstensi bcmath/openssl ganda meskipun keduanya tersedia. `composer diagnose` juga melaporkan advisori pada paket internal executable Composer 2.10.3. Audit dependensi aplikasi bersih.
- Pengujian ini mencakup dua konteks Chrome lokal. Ukuran LED, keluaran audio fisik, LAN antarmesin, dan angka FPS perlu diverifikasi pada perangkat acara saat gladi bersih. Seeder `DemoSeeder` dibatasi ke lingkungan testing/local dengan database khusus pengujian.

## Pemecahan masalah

- Halaman kosong atau asset 403. Pastikan `npm run build` menghasilkan `public/build/manifest.json`, folder `public/assets` ikut disalin, dan konfigurasi rewrite Apache aktif.
- Unggahan besar gagal sebelum preview. Periksa `upload_max_filesize` dan `post_max_size` dari runtime Apache, lalu restart Apache setelah mengubah `php.ini`.
- Halaman menampilkan error database. Jalankan `php artisan migrate:status`, periksa nama dan kredensial database di `.env`, dan pastikan MariaDB XAMPP aktif.
- Audio tidak terdengar. Klik **Aktifkan audio panggung** di jendela panggung dan periksa volume sesi serta audio perangkat. Audio hanya diputar di panggung.
- Jika polling dipakai terus, periksa proses Reverb, port, hostname browser, dan izin origin. Buka ulang panggung setelah mengubah konfigurasi.
