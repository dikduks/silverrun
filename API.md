# API Silver Run

URL di XAMPP diawali `/silverrun/api`. Endpoint dalam dokumen ini relatif terhadap awalan `/api`. Kirim `Accept: application/json`. Untuk JSON, gunakan `Content-Type: application/json`. API menggunakan cookie sesi same-origin. Ambil CSRF dari meta tag halaman atau `GET /csrf`, lalu kirim sebagai `X-CSRF-TOKEN` pada POST, PATCH, dan PUT. Login dan pairing dapat mengembalikan CSRF baru.

## Autentikasi dan scope

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/csrf` | Token CSRF sesi browser |
| POST | `/login` | `email`, `password`; respons profil dan `csrf` |
| POST | `/logout` | Akhiri sesi |
| GET | `/me` | Profil, role, dan event |
| PATCH | `/me/credentials` | Admin mengubah `email` dan/atau kata sandi sendiri dengan `current_password`. Untuk sandi baru, sertakan `password` minimal 4 karakter dan `password_confirmation`. |
| GET/POST | `/accounts` | Admin melihat atau membuat akun dengan `name`, `email`, `role`, `password`, `password_confirmation` |
| PATCH | `/accounts/{id}` | Admin mengubah akun; kata sandi opsional untuk perubahan profil |
| GET | `/dashboard` | Statistik, hadiah dengan stok, settings, sesi, dan revision |

Event aktif dipilih oleh server. Mutasi data induk dan aturan undian hanya tersedia bagi admin dan terkunci selama sesi aktif. Operator mengelola sesi, penayangan, konfirmasi, penolakan, penggantian, dan ekspor riwayat.

## Peserta, hadiah, dan pengaturan

| Method | Endpoint | Payload atau hasil |
|---|---|---|
| GET | `/participants` | `page`, `q`, `filter=active\|inactive\|excluded` |
| POST/PATCH | `/participants` / `/participants/{id}` | `ticket_number` berupa string, `name`, `category`, `is_active` |
| GET | `/participants/template`, `/participants/export` | Unduhan XLSX |
| POST | `/participants/import/preview` | Multipart `file` dan opsional `mapping[nomor_undian]`, `mapping[nama_peserta]`, `mapping[kategori]`, `mapping[status]` |
| POST | `/participants/import/commit` | `token` dari preview, satu kali pakai |
| GET | `/exclusions` | Daftar pengecualian paginated |
| POST | `/exclusions/preview` | `input` sebagai daftar/rentang, `participants[]` berisi ID, atau multipart `file` |
| POST | `/exclusions` | `token`, `reason` |
| PATCH | `/exclusions/{id}` | `is_active`, `reason` |
| GET/POST/PATCH | `/prize-types`, `/prize-types/{id}` | `name`, `animation_theme`, `is_active` |
| GET/POST/PATCH | `/prizes`, `/prizes/{id}` | `name`, `prize_type_id`, `quantity`, `sort_order`, `sponsor`, `is_active` |
| GET/PUT | `/settings` | Default event, termasuk `digit_count` dan `allow_repeat` |

Preview mengembalikan hitungan, sampel, daftar error, dan token saat data dapat diterapkan. Validasi perubahan database diulang pada commit.

## Pengundian

Awarding dikelola melalui `GET/POST /awards`, `PATCH /awards/{id}`, dan `POST /awards/{id}/present`. Payload simpan berisi `title` dan `entries` (1–100 penerima), masing-masing dengan `label`, `name` opsional (maksimal 120 karakter), dan `bib` berupa string digit 1–32 karakter. BIB unik dalam satu awarding dan disimpan tanpa normalisasi. Endpoint present menerima `page_index` opsional mulai dari 0, enam penerima per halaman. Stage mengembalikan fase `award` dengan snapshot `award`. `POST /stage/award/idle` mengembalikan layar dari awarding ke idle dan dapat dipakai operator atau perangkat panggung yang sudah dipasangkan. Admin dan operator dapat mengelola awarding ketika sesi undian selesai.

`POST /draw/start` menerima `prize_id`, `winner_count` (integer positif), `idempotency_key` (UUID), dan pengaturan sesi opsional.

```json
{
  "prize_id": 3,
  "winner_count": 12,
  "idempotency_key": "89a8041a-6606-41ce-9dfe-e52388ae49d8",
  "animation_mode": "sequential",
  "reveal_mode": "together",
  "spin_duration": 7
}
```

Opsi lainnya mencakup `stop_direction`, `digit_delay`, `countdown`, `manual_stop`, `sound`, `volume`, `confetti`, `fireworks`, `reduced_effects`, `auto_page`, `auto_advance`, `page_size`, dan `page_interval`. Lebar nomor dan kebijakan repeat berasal dari pengaturan event.

Respons mengembalikan `session_id`, `status`, `winner_count`, `prize`, `settings_snapshot`, `server_time`, `reveal_at`, `revision`, `page_count`, dan `results`. Entri hasil memuat `id`, `ordinal`, `status`, `shown`, dan `ticket`. Nomor di konsol bernilai `null` sampai halaman hasil tersebut ditayangkan. Respons pertama memakai 201. Pengulangan UUID dan payload yang sama mendapat 200 dengan ID sesi yang sama. UUID dengan payload berbeda menghasilkan 409. Gunakan UUID baru untuk aksi undian baru.

| Method | Endpoint | Fungsi |
|---|---|---|
| GET | `/draw/sessions/{id}` | Snapshot operator |
| POST | `/draw/sessions/{id}/stop` | Percepat animasi |
| POST | `/draw/sessions/{id}/advance` | Tampilkan halaman atau nomor berikutnya |
| POST | `/draw/sessions/{id}/confirm` | `result_ids` untuk hasil yang sudah tampil |
| POST | `/draw/sessions/{id}/reject` | `result_ids`, `reason` |
| POST | `/draw/sessions/{id}/redraw` | `result_ids` yang ditolak dan belum diganti, `idempotency_key`, opsi sesi |
| GET | `/draw/history`, `/draw/export` | Filter `category`, `prize_id`, `session_id`, `status`, `ticket`; JSON paginated atau XLSX |
| GET | `/draw/history/categories` | Kategori historis dengan jumlah pemenang terkonfirmasi |

## Layar panggung

| Method | Endpoint | Fungsi |
|---|---|---|
| POST | `/stage/credential` | Operator meminta kode sekali pakai atau mengirim `revoke=true` |
| POST | `/stage/pair` | `code` string 8 digit untuk sesi read-only |
| POST | `/stage/channel` | `socket_id` dan `channel_name` untuk private channel Reverb |
| GET | `/stage/state` | Phase, revision, server time, hadiah, nomor animasi/hasil pada halaman aktif |
| POST | `/stage/select-prize` | `prize_id` untuk penayangan hadiah |
| POST | `/stage/page` | `session_id`, `page_index` dimulai dari 0 |
| POST | `/stage/history` | `category` dan opsional `page_index` dimulai dari 0. Menayangkan nomor dan hadiah pemenang terkonfirmasi melalui fase `history`. |
| POST | `/stage/reset` | Kembali ke idle setelah sesi selesai |

Channel private memakai nama `silverrun.{event_id}` dan menyiarkan revisi. Payload realtime hanya membawa revision. Stage mengambil snapshot pada saat koneksi awal, pembaruan, dan reconnect. Snapshot tetap diproses dengan polling saat channel tidak tersedia.

Status error yang digunakan adalah 401 untuk sesi yang tidak sah, 403 untuk role yang tidak berwenang, 404 untuk data di luar scope atau tidak ditemukan, 409 untuk konflik state, 419 untuk CSRF, 422 untuk validasi, 429 untuk rate limit, dan 500 untuk kesalahan server. Respons validasi memiliki `message` dan `errors` berdasarkan nama field.
