# Sistem Evaluasi Zona Integritas

Aplikasi Laravel untuk pengisian dan penilaian LKE Zona Integritas oleh admin sistem, admin unit kerja, dan penilai TPP. Template Excel menjadi sumber rubrik, bobot, rumus skor, serta format ekspor.

## Persiapan pertama kali (Windows/XAMPP)

Pastikan PHP 8.2 atau lebih baru, Composer, dan Node.js/npm sudah terpasang. Aktifkan ekstensi PDO untuk database yang dipilih (`pdo_sqlite` untuk SQLite atau `pdo_mysql` untuk MySQL/MariaDB) pada PHP CLI yang digunakan. Periksa file konfigurasi aktif dengan `php --ini`.

1. Clone repository untuk pertama kali, atau tarik perubahan terbaru jika repository sudah ada:

   ```powershell
   git clone https://github.com/muhammadbayutiar/SystemZI.git
   cd SystemZI
   ```

   Di repository yang sudah ada, jalankan `git pull origin main` dari folder proyek.

2. Buat konfigurasi lokal `.env` jika belum ada:

   ```powershell
   if (!(Test-Path .env)) {
       Copy-Item .env.example .env
   }
   ```

3. Pilih **satu** database untuk aplikasi dan siapkan sebelum menjalankan setup:

   - **SQLite (default):** pastikan `DB_CONNECTION=sqlite` di `.env`, lalu buat file database:

     ```powershell
     if (!(Test-Path database\database.sqlite)) {
         New-Item database\database.sqlite -ItemType File
     }
     ```

   - **MySQL/MariaDB:** nyalakan MySQL di XAMPP dan buat database kosong, misalnya `zonaintegrasi`. Di `.env`, ubah atau isi pengaturan berikut sesuai kredensial MySQL:

     ```env
     DB_CONNECTION=mysql
     DB_HOST=127.0.0.1
     DB_PORT=3306
     DB_DATABASE=zonaintegrasi
     DB_USERNAME=root
     DB_PASSWORD=
     ```

4. Jalankan setup setelah `.env` dan database sudah siap:

   ```powershell
   composer run setup
   ```

   Perintah ini memasang dependency PHP dan JavaScript, membuat `APP_KEY`, menjalankan migration pada database yang dipilih, dan membangun aset frontend. Jangan membagikan atau mengunggah `.env` ke GitHub.

5. Untuk membuat admin sistem pertama, isi `ZI_ADMIN_EMAIL` dan `ZI_ADMIN_PASSWORD` di `.env`, kemudian jalankan:

   ```powershell
   php artisan db:seed
   ```

   Setelah admin dibuat, hapus kedua nilai tersebut dari `.env`. Jika konfigurasi pernah di-cache, jalankan `php artisan config:clear`.

6. Untuk menjalankan semua layanan development (aplikasi, queue, log, Vite, dan scheduler) dalam satu terminal:

   ```powershell
   composer run dev
   ```

   Biarkan terminal tetap berjalan. Alternatifnya, jalankan `php artisan serve` untuk aplikasi dan `php artisan schedule:work` di terminal terpisah agar deadline penilaian diproses setiap menit.

7. Jika memakai Apache/XAMPP, arahkan document root ke folder `public`. Agar deadline tetap diproses, jalankan `php artisan schedule:work` sebagai task terjadwal Windows saat komputer mulai. Tanpa scheduler, deadline diproses saat pengguna membuka dashboard atau lembar kerja.

8. Login sebagai admin, buat master unit/kelompok/akun, lalu unggah workbook `.xlsx` melalui menu **Master Data** untuk membuat periode.

Saat mengganti database setelah setup, ubah `.env`, jalankan `php artisan config:clear`, lalu `php artisan migrate`. Migration membuat struktur tabel saja; data SQLite tidak otomatis disalin ke MySQL, atau sebaliknya. Pengujian otomatis memakai SQLite in-memory secara default dan tidak mengubah database aplikasi.

File `.env`, database lokal, dan file runtime tidak ikut dibagikan melalui GitHub.

Ekspor workbook dibuat sebagai file sementara sistem dan dikirim sebagai unduhan. Template periode dan foto profil baru disimpan dalam database.

Rancangan entitas, alur kerja, cara penggunaan, dan catatan workbook ada di [docs/rancangan-sistem.md](docs/rancangan-sistem.md).
