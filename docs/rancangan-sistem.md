# Rancangan Sistem Evaluasi Zona Integritas

## Temuan dari workbook

Workbook yang diberikan memuat dua sheet:

- **Utama**: ringkasan hasil dan nilai. Bagian Pengungkit berbobot 60, bagian Hasil berbobot 40, lalu menghasilkan nilai evaluasi akhir.
- **Jawaban**: rubrik rinci, bobot per baris, pilihan/petunjuk jawaban, isian dan bukti Unit, serta jawaban dan catatan TPP.

Pada sheet Jawaban, kolom masukan dan skor berada berdampingan: bobot di H, petunjuk di I, pilihan jawaban di J, jawaban Unit di K, skor Unit di L, persentase Unit di M, penjelasan Unit di N, bukti dukung di O, jawaban TPP di P, skor TPP di Q, persentase TPP di R, dan catatan reviu di S. Sistem tidak menyalin rumus skor menjadi rumus PHP perkiraan. Saat impor dan pengisian, sistem memakai rumus dari workbook sebagai sumber perhitungan; saat ekspor, workbook asli dipakai kembali agar rumus, susunan, dan format sel tetap terjaga.

Formula nilai pada kolom L dan Q serta persentase pada kolom M dan R tetap bersumber dari workbook yang diunggah. Ringkasan Unit dihitung memakai formula skor Unit di L/M; ringkasan TPP memakai formula skor TPP di Q/R. Karena formula sheet `Utama` pada workbook dapat menunjuk ke kolom Q, referensinya dialihkan ke L/M hanya pada salinan workbook sementara untuk menghitung ringkasan Unit. Template dan formula ekspor tidak diubah. Aplikasi mengisi kolom jawaban K dan P sesuai mode penilaian; sel formula tidak ditimpa. Formula yang tidak dapat dihitung oleh pustaka spreadsheet akan menghasilkan kesalahan yang terlihat, bukan skor pengganti diam-diam.

Struktur rubrik pertama-tama dibaca dari indentasi workbook. Jika judul dan subjudul memakai tingkat indentasi yang sama, referensi `SUM` di kolom L dan Q dapat mengoreksi hubungan induk-anak hanya bila kedua formula merujuk baris yang sama, seluruh baris tersedia, dan jumlah bobot anak sama dengan bobot indeks. Dengan demikian, subbagian seperti LHKPN dan Non-LHKPN tetap berada di bawah indeks III tanpa mengubah satu pun formula workbook.

Dashboard Unit mengikuti susunan ringkasan sheet Utama: Pengungkit beserta area perubahannya, Hasil beserta kelompok dan indikatornya, total, nilai akhir, persentase, dan status. Dashboard Unit memakai nilai dari jawaban Unit dan belum tentu sama dengan sheet `Utama` pada file contoh yang sudah berisi nilai TPP final; dashboard TPP menampilkan hasil penilaian TPP setelah penilaian selesai. Nama serta bobot dibaca dari template periode, sedangkan angka skor hanya ditampilkan setelah hasil formula tersedia. Progres pengisian ditampilkan terpisah sebagai jumlah jawaban Unit terisi dibagi jumlah butir yang dapat diisi; angka ini bukan persentase skor Excel.

Tidak ditemukan sheet workflow terpisah pada workbook yang diberikan. Alur di bawah menerapkan workflow yang dijelaskan dalam kebutuhan sistem.

## Struktur aplikasi

Laravel 12 / PHP 8.2, Blade, MySQL/MariaDB, dan PhpSpreadsheet. Susunan utama:

- `app/Http/Controllers`: dashboard, administrasi master, pengisian, reviu, dan unduh Excel.
- `app/Http/Middleware/EnsureUserHasRole.php`: pembatasan akses tiga role.
- `app/Models`: unit, kelompok TPP, periode, rubrik, penugasan, evaluasi, jawaban.
- `app/Services/WorkbookTemplateImporter.php`: membaca sheet dan rubrik template.
- `app/Services/WorkbookFormulaScorer.php`: mengisi sel jawaban sementara dan menghitung ulang skor dari formula Excel.
- `app/Services/WorkbookHierarchyNormalizer.php`: mengoreksi hierarki berdasarkan formula agregat L/Q yang tervalidasi, baik saat impor maupun melalui migrasi rubrik yang sudah ada.
- `app/Services/EvaluationWorkbookExporter.php`: mengisi template dan membuat file hasil final.
- `database/migrations`: skema akun, unit, periode, rubrik, penugasan, status evaluasi, dan respons.
- `resources/views`: dashboard role, master data, dan lembar Unit/TPP yang terpisah.

### Entitas inti

`users` memiliki role `admin_system`, `unit_admin`, atau `tpp`. Admin Unit terhubung ke satu `organization_unit`; akun TPP terhubung ke `evaluator_group`. `evaluation_assignments` memasangkan TPP dengan unit pada suatu periode. Rubrik disimpan per periode dan per baris sumber workbook. Jawaban Unit, nilai/formula, bukti, jawaban TPP, dan catatan reviu tersimpan di `evaluation_responses`.

## Workflow

1. Admin sistem membuat unit kerja (termasuk 20 unit), kelompok/deputi TPP, serta akun admin Unit dan TPP.
2. Admin membuat periode dengan mengunggah workbook asli. Sistem memeriksa keberadaan sheet `Utama` dan `Jawaban`, mengimpor hierarki/bobot/pilihan, dan menyimpan template ekspor. Bobot dapat disunting sebelum periode memiliki penilaian final; bobot dan hasil formula diperbarui bersama.
3. Admin memetakan setiap unit ke penilai TPP pada periode tersebut. Seorang TPP dapat ditugaskan ke beberapa unit.
4. Admin Unit mengisi lembar kerja Unit dengan struktur hierarki yang diimpor dari sheet `Jawaban`. Sistem hanya menampilkan satu subindeks aktif (misalnya `i. Penyusunan Tim Kerja`) beserta butir turunannya pada satu layar. Baris rubrik yang memiliki butir anak selalu diperlakukan sebagai judul, bukan isian—termasuk jika kolom `Pilihan Jawaban` berisi format seperti `%`. Petunjuk, kriteria/uraian setiap pilihan, dan format jawaban dari kolom I/J ditampilkan jelas sebagai panduan pada soal, hasil otomatis, dan indeks beranak; panduan yang sama tersedia di lembar Unit dan TPP. Kolom jawaban Unit atau TPP yang berisi rumus workbook ditampilkan sebagai hasil otomatis dan tidak dapat diedit; aturan ini diterapkan terpisah untuk masing-masing lembar. Kolom penjelasan dan bukti Unit (N/O) tetap dapat diisi pada baris hasil otomatis tanpa mengubah jawaban/formula, dan TPP dapat memberi catatan reviu (S) pada baris tersebut. TPP melihat hasil otomatis, penjelasan, dan bukti Unit. Catatan dan bukti pada baris hasil otomatis ikut disimpan ke kolom workbook yang sesuai saat ekspor, tetapi tidak menambah progres jawaban. Hanya butir input manual yang dihitung dalam progres. Tombol **Simpan & lanjut** membuka subindeks berikutnya setelah seluruh jawaban aktif lengkap. Navigasi sebelumnya tersedia untuk memeriksa bagian yang sudah dikerjakan. Pilihan (misalnya `Ya/Tidak` atau `A/B/C/D`) dan batas angka mengikuti kolom `Pilihan Jawaban`. Aturan urutan dan kelengkapan juga divalidasi di server. Isian dapat disimpan sebagai draf, lalu dikirim ke TPP setelah lengkap. Setelah dikirim, Unit tidak dapat mengubah isian sampai TPP mengembalikan catatan perbaikan.
5. TPP hanya melihat unit yang ditugaskan kepadanya, menilai menggunakan lembar kerja per subindeks dengan hierarki dan urutan rubrik yang sama, melihat jawaban Unit, lalu memfinalkan penilaian lengkap atau mengembalikannya ke Unit.
6. Setelah final, Unit, TPP terkait, dan admin sistem dapat mengunduh Excel. Sistem mengosongkan jawaban contoh pada template, memasukkan jawaban aktual, dan mempertahankan formula serta layout workbook.

## Setup lokal XAMPP / Laragon

1. Salin `.env.example` menjadi `.env`; atur `DB_CONNECTION=mysql`, nama database, user, dan password sesuai instalasi.
2. Buat database MySQL kosong lalu jalankan `composer install`, `php artisan key:generate`, `php artisan migrate`, `npm.cmd install`, dan `npm.cmd run build` (terminal Windows).
3. Buat admin pertama tanpa password bawaan: isi `ZI_ADMIN_EMAIL` dan `ZI_ADMIN_PASSWORD` pada `.env`, lalu jalankan `php artisan db:seed`. Hapus kedua variabel itu setelah akun dibuat dan bersihkan/buat ulang cache konfigurasi.
4. Login sebagai admin, buat master unit/kelompok/akun, lalu unggah workbook asli sebagai periode pertama.
5. Jalankan aplikasi melalui Apache XAMPP/Laragon dengan document root ke folder `public`, atau `php artisan serve` untuk pengembangan.

Database SQLite bawaan Laravel hanya untuk pengujian. Penggunaan lokal bersama XAMPP/Laragon memakai MySQL/MariaDB seperti di `.env`.
