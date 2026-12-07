# Hotel Management System (HMS)

Sistem manajemen hotel berbasis Laravel 13 dan PostgreSQL 16, dengan antarmuka berbahasa Indonesia. Sistem dirancang untuk satu hotel tetapi disiapkan untuk banyak properti di masa depan. Modul RFID kunci pintu tersedia dalam mode simulasi; integrasi perangkat nyata belum diuji dengan perangkat fisik.

Status pengerjaan lengkap ada di [DEVELOPMENT_PROGRESS.md](DEVELOPMENT_PROGRESS.md).

<img width="1366" height="1920" alt="14-laporan-revenue" src="https://github.com/user-attachments/assets/c8baf832-ecdb-4726-922f-dc1c7b3071b4" />


## Prasyarat

PHP 8.3 atau lebih baru dengan ekstensi `pdo_pgsql`, `pgsql`, `intl`, `gd`, `zip`, `mbstring`, dan `curl`. Composer 2, Node.js 22 atau lebih baru, serta PostgreSQL 16 dengan hak untuk membuat ekstensi `btree_gist`.

## Instalasi Pengembangan

Salin konfigurasi, lalu isi kredensial database di `.env`.

```bash
cp .env.example .env
composer install
npm install
php artisan key:generate
```

Buat database dan pengguna PostgreSQL sesuai `.env`, misalnya `hms` dengan database `hms`. Untuk pengujian, buat juga database `hms_test` yang dimiliki pengguna yang sama.

Jalankan migrasi dan data awal. Variabel `HMS_SEED_PASSWORD` menentukan kata sandi seluruh akun demo; jika dikosongkan, kata sandi acak akan ditampilkan di konsol.

```bash
HMS_SEED_PASSWORD='kata-sandi-pengembangan' php artisan migrate --seed
npm run build
php artisan serve
```

Buka `http://127.0.0.1:8000/login`. Akun demo menggunakan format `<nama-peran>@hms.test`, misalnya `receptionist@hms.test` atau `super-administrator@hms.test`.

## Menjalankan Pengujian

```bash
php artisan test
```

Pengujian memakai database `hms_test` di PostgreSQL. Ekstensi `btree_gist` dibuat otomatis oleh migrasi pertama.

## Struktur Utama

Logika bisnis berada di `app/Services`. Subfolder `Reservations`, `Housekeeping`, `Rfid`, `Dashboard`, dan `Hardware` masing-masing memegang satu domain. Kontrak dan adapter perangkat berada di `app/Services/Hardware`. Pemetaan adapter dikonfigurasi di `config/hardware.php`, dan parameter operasional hotel di `config/hms.php`.

Pengontrol berada di `app/Http/Controllers/Hms`. Rute dijaga oleh izin spesifik melalui middleware `permission`, dan akun nonaktif diakhiri sesinya oleh `EnsureUserIsActive`.

## Keamanan Data

Nomor identitas tamu, konfigurasi koneksi perangkat, dan referensi kartu RFID disimpan terenkripsi dengan `APP_KEY`. Jangan pernah mengunggah `.env` atau `APP_KEY` ke repositori. Kunci enkripsi harus diganti saat deployment, dan jika kunci berubah, data terenkripsi yang ada tidak dapat dibaca lagi.

## Mode Simulasi RFID

Semua operasi kartu dan perangkat yang berjalan lewat adapter simulasi ditandai `[SIMULASI]` di antarmuka dan di basis data. Adapter simulasi tidak boleh dipakai pada perangkat berstatus live, dan `HardwareManager` menolak kombinasi tersebut. Sebelum adapter vendor nyata diuji, jangan mengandalkan kartu simulasi untuk membuka pintu fisik.

## Deployment

Instruksi deployment produksi belum lengkap. Hal yang wajib dilakukan sebelum produksi: mengatur `APP_ENV=production` dan `APP_DEBUG=false`, menjalankan `php artisan config:cache`, mengganti semua kata sandi demo atau menonaktifkan seeder demo, mengaktifkan HTTPS, dan membuat cadangan PostgreSQL terjadwal. Instruksi lengkap akan ditambahkan pada Fase 11.
