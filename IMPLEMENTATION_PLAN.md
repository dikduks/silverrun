# Implementasi Polkesma Silver Run

1. Siapkan PHP 8.4, Composer, Laravel, React, Vite, dan skema InnoDB di MariaDB XAMPP.
2. Implementasikan autentikasi, pengelolaan peserta, impor spreadsheet, pengecualian dan inventaris.
3. Implementasikan mesin undian transaksional, audit, penayangan, konfirmasi, penolakan dan penggantian.
4. Hubungkan konsol operator dan panggung melalui API, Reverb dan polling.
5. Uji migrasi, konkurensi MariaDB, pemulihan sesi, build produksi dan tampilan dua jendela.

## Cakupan P0 yang diimplementasikan

- [x] Role operator/admin, akun panitia, akses panggung read-only dan otorisasi API.
- [x] Preview, commit, template dan ekspor Excel. Pengecualian beralasan.
- [x] Hadiah dinamis, stok, dan jumlah pemenang manual.
- [x] Pengundian server, idempotensi, pemulihan, resolusi dan riwayat.
- [x] Dua mode digit dan penayangan, audio, confetti dan pagination.
- [x] Instalasi lokal, tes dan dokumentasi operasional.
- [ ] Gladi bersih dengan data panitia, layar LED/HDMI atau perangkat LAN, serta keluaran audio acara.
