# Sistem Evaluasi Zona Integritas

Aplikasi Laravel untuk pengisian dan penilaian LKE Zona Integritas oleh admin sistem, admin unit kerja, dan penilai TPP. Template Excel menjadi sumber rubrik, bobot, rumus skor, serta format ekspor.

## Menjalankan lokal

1. Salin `.env.example` menjadi `.env`. Konfigurasi bawaan memakai SQLite; buat file kosong `database/database.sqlite` (PowerShell: `New-Item database/database.sqlite -ItemType File`). Jika memilih MySQL/MariaDB, atur koneksi di `.env` dan buat database kosong terlebih dahulu.
2. Jalankan `composer install`, `php artisan key:generate`, `php artisan migrate`, `npm.cmd install`, dan `npm.cmd run build` (terminal Windows).
3. Isi `ZI_ADMIN_EMAIL` dan `ZI_ADMIN_PASSWORD` pada `.env`, lalu jalankan `php artisan db:seed` untuk membuat admin sistem pertama. Hapus kedua nilai itu sesudahnya dan bersihkan/buat ulang cache konfigurasi.
4. Jalankan aplikasi di Apache dengan document root ke folder `public`, atau gunakan `php artisan serve`.
5. Login sebagai admin, buat master unit/kelompok/akun, lalu unggah workbook `.xlsx` melalui menu **Master Data** untuk membuat periode.
6. Jalankan `php artisan schedule:work` di terminal terpisah agar deadline penilaian diproses setiap menit. Untuk Apache/XAMPP, jalankan perintah itu sebagai task terjadwal saat Windows mulai; tanpa scheduler, deadline diproses saat pengguna membuka dashboard atau lembar kerja.

## Database dan deployment

- Untuk database PostgreSQL ter-host seperti Supabase, atur `DB_CONNECTION=pgsql` dan `DB_URL` melalui environment variables deployment. Jalankan migration pada database tersebut; migration hanya membuat struktur tabel dan tidak menyalin data dari SQLite lokal.
- Deploy ke Vercel memerlukan runtime/container PHP; untuk VM atau server kantor, gunakan PHP dan web server yang sesuai. Isi `.env`, database SQLite, dan file di storage lokal/runtime tidak boleh diunggah ke GitHub.
- Ekspor workbook dibuat sebagai file sementara sistem dan dikirim sebagai unduhan. Template periode dan foto profil baru disimpan dalam database.

Rancangan entitas, alur kerja, cara penggunaan, dan catatan workbook ada di [docs/rancangan-sistem.md](docs/rancangan-sistem.md).
