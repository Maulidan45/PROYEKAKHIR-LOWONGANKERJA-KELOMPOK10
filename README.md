# Lokerku

Lokerku adalah aplikasi pencarian dan pengelolaan lowongan kerja berbasis web. Aplikasi ini mempertemukan pencari kerja dan perusahaan melalui katalog lowongan, profil akun, proses lamaran, komunikasi status, dan fitur administrasi.

## Tautan proyek

- Situs web: [https://www.lokerkuh.biz.id](https://www.lokerkuh.biz.id)
- Repositori GitHub: [https://github.com/Maulidan45/PROYEKAKHIR-LOWONGANKERJA-KELOMPOK10.git](https://github.com/Maulidan45/PROYEKAKHIR-LOWONGANKERJA-KELOMPOK10.git)

## Fitur utama

- Jelajahi dan cari lowongan berdasarkan kata kunci, lokasi, kategori, serta jenis pekerjaan.
- Buat akun sebagai pencari kerja atau perusahaan.
- Lengkapi profil, simpan lowongan favorit, lamar pekerjaan, dan pantau status lamaran.
- Perusahaan mengelola lowongan, meninjau pelamar, menjadwalkan wawancara, dan mempromosikan iklan lowongan.
- Notifikasi untuk pembaruan aktivitas dan lamaran.
- Admin mengelola pengguna, verifikasi perusahaan, katalog iklan, kategori, dan laporan.
- API versi 1 untuk autentikasi token, lowongan, serta data wilayah.
- Integrasi pembayaran Paymenku; penyimpanan Supabase S3 dapat dipakai untuk foto profil dan dokumen privat.

## Teknologi

- PHP 8.5 dan Laravel 13.
- PostgreSQL (untuk deployment/proyek bersama) atau SQLite untuk instalasi lokal.
- Node.js, Vite, dan Tailwind CSS untuk aset frontend.
- PHPUnit untuk pengujian otomatis.

## Prasyarat

- PHP **8.5** dengan ekstensi PDO, `pdo_pgsql` bila memakai PostgreSQL, OpenSSL, Mbstring, Fileinfo, dan ekstensi yang diperlukan Laravel.
- Composer.
- Node.js dan npm.
- PostgreSQL, atau SQLite untuk penggunaan lokal sederhana.
- Git untuk mengambil kode proyek.

## Instalasi lokal

1. Clone repositori, lalu masuk ke direktori proyek:

   ```bash
   git clone <URL_REPOSITORI>
   cd PROYEKAKHIR-LOWONGANKERJA-KELOMPOK10
   ```

2. Pasang dependensi PHP dan JavaScript:

   ```bash
   composer install
   npm install
   ```

3. Buat file konfigurasi lokal dan kunci aplikasi:

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

   Di Windows PowerShell, gunakan `Copy-Item .env.example .env` sebagai pengganti `cp`.

4. Pilih database dan isi `.env`:

   - **SQLite lokal:** biarkan `DB_CONNECTION=sqlite` dan buat file database:

     ```bash
     php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
     ```

   - **PostgreSQL:** atur `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD`. Untuk Supabase, ikuti konfigurasi SSL dan sertifikat CA yang tersedia di `database/certificates/supabase-root-2021.crt`.

5. Jalankan migrasi pada database lokal yang sudah dipilih secara sengaja, lalu isi kategori, perusahaan contoh, dan lowongan contoh:

   ```bash
   php artisan migrate
   php artisan db:seed
   ```

   Seeder tidak membuat akun admin dan kata sandi contoh perusahaan dibuat acak. Buat akun melalui halaman pendaftaran. Untuk menetapkan admin pertama, daftarkan akun tepercaya lalu jalankan perintah ini dari lingkungan server:

   ```bash
   php artisan app:promote-admin email@anda.id
   ```

   Perintah tersebut tidak mengganti admin yang sudah ada. Jangan membagikan kredensial database atau file `.env`.

   Jika kata sandi admin utama perlu dipulihkan, jalankan perintah berikut langsung di terminal server. Kata sandi dimasukkan secara tersembunyi, diminta dua kali, dan tidak boleh dipasang sebagai argumen command atau di commit ke repositori:

   ```bash
   php artisan app:reset-admin-password
   ```

   Pilih kata sandi baru minimal 12 karakter. Perintah ini mengakhiri sesi dan mencabut token akses admin yang sudah ada.

6. Bangun aset dan jalankan aplikasi:

   ```bash
   npm run build
   php artisan serve
   ```

   Buka alamat lokal yang ditampilkan Artisan (biasanya `http://127.0.0.1:8000`). Untuk pengembangan frontend dengan hot reload, jalankan `npm run dev` pada terminal lain.

## Konfigurasi integrasi opsional

- **Paymenku:** isi `PAYMENKU_BASE_URL`, `PAYMENKU_API_KEY`, dan `PAYMENKU_WEBHOOK_SECRET`. Atur `PAYMENKU_ALLOW_SANDBOX` sesuai lingkungan dan konfigurasi URL webhook `/webhook/paymenku` pada penyedia pembayaran.
- **Supabase Storage:** isi `SUPABASE_URL`, `SUPABASE_S3_ENDPOINT`, `SUPABASE_S3_ACCESS_KEY_ID`, `SUPABASE_S3_SECRET_ACCESS_KEY`, `SUPABASE_S3_REGION`, `SUPABASE_S3_BUCKET`, dan `SUPABASE_DOKUMEN_BUCKET`. Bucket foto profil dapat dibuat publik; bucket dokumen sensitif harus privat.
- **Email:** nilai bawaan menggunakan mailer log lokal. Atur mailer dan kredensial SMTP/provider pada `.env` sebelum mengaktifkan email di lingkungan bersama.
- **Wilayah:** data provinsi/kabupaten diambil dari API wilayah dan memakai cache serta data fallback jika API tidak tersedia.

Sesuaikan driver sesi, cache, dan antrean dengan layanan yang disiapkan di deployment. Jangan gunakan kredensial atau data contoh pada akun produksi.

## Alur penggunaan

### Pencari kerja

1. Buka katalog publik dan telusuri atau filter lowongan.
2. Daftar sebagai **Pencari kerja**, lalu lengkapi profil akun.
3. Masuk untuk menyimpan lowongan favorit atau mengirim lamaran beserta dokumen yang diminta.
4. Buka menu lamaran untuk memeriksa progres, jadwal wawancara, dan notifikasi.

### Perusahaan

1. Daftar sebagai **Perusahaan** dan lengkapi informasi perusahaan.
2. Ajukan verifikasi perusahaan bila diminta, lalu tunggu pemeriksaan admin.
3. Buat serta kelola lowongan dan tinjau pelamar yang masuk.
4. Perbarui tahapan lamaran atau atur jadwal wawancara.
5. Jika ingin promosi, buat transaksi iklan melalui Paymenku; status pembayaran diverifikasi lewat webhook bertanda tangan.

### Admin

1. Admin ditetapkan secara eksplisit oleh operator server menggunakan `php artisan app:promote-admin <email>`.
2. Bila lupa kata sandi admin utama, operator menjalankan `php artisan app:reset-admin-password` di terminal server dan memberikan kata sandi baru kepada admin melalui saluran aman.
3. Masuk dengan akun tersebut untuk memverifikasi perusahaan, mengelola pengguna dan iklan, serta meninjau laporan dan katalog.

## API

API memakai awalan `/api/v1`.

- `POST /api/v1/auth/login` — masuk dan memperoleh token Sanctum.
- `POST /api/v1/auth/logout` dan `GET /api/v1/auth/me` — memerlukan autentikasi `Bearer`.
- `GET /api/v1/lowongan` dan `GET /api/v1/lowongan/{lowongan}` — katalog lowongan.
- `GET /api/v1/wilayah/provinsi` dan `GET /api/v1/wilayah/kabupaten` — data wilayah.

Operasi API lain seperti membuat, mengubah, dan menghapus lowongan juga memerlukan token serta otorisasi sesuai peran pemilik.

## Pengujian dan pemeriksaan

Pengujian feature memakai SQLite dalam memori melalui `phpunit.xml`, sehingga tidak menggunakan database PostgreSQL di `.env`:

```bash
php artisan test
```

Pemeriksaan tambahan:

```bash
vendor/bin/pint --dirty --format agent
node --check resources/js/app.js
npm run build
composer audit
npm audit
```

## Catatan keamanan dan deployment

- Migrasi `2026_12_04_082213_remove_insecure_seeded_admin_credentials` mengganti kata sandi hanya untuk akun contoh yang hash-nya masih cocok dengan kata sandi bawaan, sekaligus mencabut sesi dan token terkait. Pengguna yang terkena perlu melakukan reset kata sandi. Tinjau dan cadangkan database sebelum menjalankan migrasi pada data bersama/produksi.
- Migrasi `2026_11_28_080500_enforce_single_admin_account` mempertahankan indeks unik parsial untuk membatasi satu admin pada PostgreSQL.
- Jangan menjalankan `migrate:fresh` pada database yang berisi data penting.
- Simpan seluruh rahasia di secret manager atau variabel lingkungan deployment; jangan commit `.env`.
- Periksa `composer audit` dan `npm audit` sebelum deployment, lalu tinjau pembaruan keamanan dependensi secara berkala.