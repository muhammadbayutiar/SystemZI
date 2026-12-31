# Sistem Evaluasi Zona Integritas

Aplikasi Laravel untuk pengisian dan penilaian LKE Zona Integritas oleh admin sistem, admin unit kerja, dan penilai TPP. Template Excel menjadi sumber rubrik, bobot, rumus skor, serta format ekspor.

## Persiapan pertama kali (Windows/XAMPP)

Pastikan PHP 8.2 atau lebih baru, Composer, dan Node.js/npm sudah terpasang. Untuk konfigurasi SQLite bawaan, aktifkan ekstensi `pdo_sqlite` pada PHP CLI yang digunakan (`php --ini` menunjukkan file `php.ini` aktif).

1. Clone repository, atau jalankan `git pull origin main` jika repository sudah ada di komputer:

   ```powershell
   git clone https://github.com/muhammadbayutiar/SystemZI.git
   cd SystemZI
   ```

2. Buat file database SQLite jika belum ada, lalu jalankan setup:

   ```powershell
   if (!(Test-Path database\database.sqlite)) {
       New-Item database\database.sqlite -ItemType File
   }
   composer run setup
   ```

   Perintah setup memasang dependency PHP dan JavaScript, membuat `.env` dari `.env.example` jika belum ada, membuat `APP_KEY`, menjalankan migration, dan membangun aset frontend. Jangan membagikan atau mengunggah `.env` ke GitHub.

3. Untuk membuat admin sistem pertama, isi `ZI_ADMIN_EMAIL` dan `ZI_ADMIN_PASSWORD` di `.env`, kemudian jalankan:

   ```powershell
   php artisan db:seed
   ```

   Setelah admin dibuat, hapus kedua nilai tersebut dari `.env`. Jika konfigurasi pernah di-cache, jalankan `php artisan config:clear`.

4. Untuk menjalankan semua layanan development (aplikasi, queue, log, Vite, dan scheduler) dalam satu terminal:

   ```powershell
   composer run dev
   ```

   Biarkan terminal tetap berjalan. Alternatifnya, jalankan `php artisan serve` untuk aplikasi dan `php artisan schedule:work` di terminal terpisah agar deadline penilaian diproses setiap menit.

5. Jika memakai Apache/XAMPP, arahkan document root ke folder `public`. Agar deadline tetap diproses, jalankan `php artisan schedule:work` sebagai task terjadwal Windows saat komputer mulai. Tanpa scheduler, deadline diproses saat pengguna membuka dashboard atau lembar kerja.

6. Login sebagai admin, buat master unit/kelompok/akun, lalu unggah workbook `.xlsx` melalui menu **Master Data** untuk membuat periode.

File `.env`, database SQLite lokal, dan file runtime tidak ikut dibagikan melalui GitHub. Migration hanya membuat struktur tabel; data lokal tidak ikut tersalin.

Ekspor workbook dibuat sebagai file sementara sistem dan dikirim sebagai unduhan. Template periode dan foto profil baru disimpan dalam database.

Rancangan entitas, alur kerja, cara penggunaan, dan catatan workbook ada di [docs/rancangan-sistem.md](docs/rancangan-sistem.md).
