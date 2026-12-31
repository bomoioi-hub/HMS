# Hotel Management System (HMS)

Sistem manajemen hotel berbasis Laravel 13 dan PostgreSQL 16, dengan antarmuka berbahasa Indonesia. Sistem ini mencakup reservasi, front office, housekeeping, restoran, persediaan, dan pembukuan dalam satu aplikasi. Sistem dirancang untuk satu hotel tetapi disiapkan untuk banyak properti di masa depan.

![Dashboard HMS](documentation/screenshots/readme/dashboard.png)

Modul RFID kunci pintu baru tersedia dalam mode simulasi dan belum diuji dengan perangkat fisik. Status pengerjaan setiap modul, termasuk bagian yang belum selesai, dicatat di [DEVELOPMENT_PROGRESS.md](DEVELOPMENT_PROGRESS.md).

## Daftar Isi

[Fitur dan Tampilan](#fitur-dan-tampilan) · [Prasyarat](#prasyarat) · [Instalasi Pengembangan](#instalasi-pengembangan) · [Akun Demo dan Peran](#akun-demo-dan-peran) · [Konfigurasi](#konfigurasi) · [Perintah Artisan](#perintah-artisan) · [Menjalankan Pengujian](#menjalankan-pengujian) · [Struktur Utama](#struktur-utama) · [Keamanan Data](#keamanan-data) · [Mode Simulasi RFID](#mode-simulasi-rfid) · [Deployment](#deployment)

## Fitur dan Tampilan

Seluruh tangkapan layar diambil dari aplikasi yang berjalan dengan data fiktif. Nama tamu, harga, dan tarif pajak di dalamnya hanya contoh, bukan data atau tarif resmi.

### Reservasi dan Front Office

Petugas dapat membuat reservasi per kamar atau per grup, lalu memantau hunian lewat kalender 14 malam. Pemesanan ganda untuk kamar yang sama ditolak oleh constraint PostgreSQL, bukan hanya oleh aplikasi. Saat check-in, sistem membuka folio. Sewa kamar, service charge, dan PBJT dibukukan per malam lewat night audit, dan malam yang belum dibukukan ditagihkan saat check-out. Check-out baru dapat dilakukan setelah saldo folio nol. Tanggal reservasi dapat diubah, tamu yang sedang menginap dapat diperpanjang atau dipindahkan ke kamar lain, dan profil tamu menampilkan riwayat menginapnya.

| Daftar reservasi | Kalender reservasi |
|---|---|
| <img src="documentation/screenshots/readme/reservasi.png" alt="Daftar reservasi"> | <img src="documentation/screenshots/readme/kalender-reservasi.png" alt="Kalender reservasi"> |

| Folio tamu | Halaman masuk |
|---|---|
| <img src="documentation/screenshots/readme/folio.png" alt="Folio tamu"> | <img src="documentation/screenshots/readme/login.png" alt="Halaman masuk"> |

### Kamar dan Housekeeping

Peta kamar menampilkan status setiap kamar. Supervisor menugaskan pembersihan kepada staf, lalu hasilnya diinspeksi oleh orang lain dengan minimal satu foto. Masalah kamar, barang temuan, dan pemakaian linen dicatat di halaman yang sama.

| Peta kamar | Housekeeping |
|---|---|
| <img src="documentation/screenshots/readme/peta-kamar.png" alt="Peta kamar"> | <img src="documentation/screenshots/readme/housekeeping.png" alt="Housekeeping"> |

### Restoran

Pesanan dibuka per meja atau tanpa meja, lalu dikirim ke layar dapur sebagai KOT (kitchen order ticket). Tagihan dapat dibayar langsung atau dibebankan ke folio tamu yang sedang menginap.

| Pesanan restoran | Layar dapur (KOT) |
|---|---|
| <img src="documentation/screenshots/readme/pesanan-restoran.png" alt="Pesanan restoran"> | <img src="documentation/screenshots/readme/layar-dapur.png" alt="Layar dapur (KOT)"> |

### Persediaan dan Pembelian

Persediaan dinilai dengan biaya rata-rata bergerak dan memberi peringatan ketika stok menipis. Pesanan pembelian memerlukan persetujuan dari orang selain pembuatnya, dan dapat memakai persetujuan tingkat kedua untuk nilai besar.

| Persediaan barang | Pesanan pembelian |
|---|---|
| <img src="documentation/screenshots/readme/persediaan.png" alt="Persediaan barang"> | <img src="documentation/screenshots/readme/pesanan-pembelian.png" alt="Pesanan pembelian"> |

### Pembukuan dan Laporan

Transaksi folio, restoran, dan persediaan dijurnal otomatis secara berpasangan. Dari jurnal itu tersedia buku besar, neraca saldo, dan laba rugi. Laporan revenue menghitung okupansi, ADR (tarif rata-rata kamar terjual), dan RevPAR (pendapatan per kamar tersedia). Saldo awal dan neraca belum didukung.

Tagihan tamu dapat dialihkan ke city ledger, yaitu piutang kepada perusahaan atau agen perjalanan dengan batas kredit, jatuh tempo, dan umur piutang. Night audit menutup tanggal hotel satu per satu, membukukan sewa kamar malam itu, membekukan laporan hariannya, dan menolak jurnal baru pada tanggal yang sudah ditutup.

| Jurnal umum | Laporan revenue |
|---|---|
| <img src="documentation/screenshots/readme/jurnal.png" alt="Jurnal umum"> | <img src="documentation/screenshots/readme/laporan-revenue.png" alt="Laporan revenue"> |

### Kartu RFID

Kartu diterbitkan otomatis saat check-in melalui encoder simulasi, dan dapat dicabut dari halaman yang sama. Setiap operasi simulasi diberi tanda `[SIMULASI]`.

![Kartu RFID dan pintu kamar](documentation/screenshots/readme/kartu-rfid.png)

## Prasyarat

PHP 8.3 atau lebih baru dengan ekstensi `pdo_pgsql`, `pgsql`, `intl`, `gd`, `zip`, `mbstring`, dan `curl`. Composer 2, Node.js 22 atau lebih baru, serta PostgreSQL 16 dengan hak untuk membuat ekstensi `btree_gist`.

## Instalasi Pengembangan

Klon repositori dan pasang dependensinya.

```bash
git clone https://github.com/bomoioi-hub/hms.git
cd hms
cp .env.example .env
composer install
npm install
php artisan key:generate
```

Buat pengguna dan dua database PostgreSQL. Database `hms` dipakai untuk pengembangan, sedangkan `hms_test` untuk pengujian.

```bash
sudo -u postgres createuser --pwprompt hms
sudo -u postgres createdb --owner=hms hms
sudo -u postgres createdb --owner=hms hms_test
```

Isi `DB_PASSWORD` di `.env` dengan kata sandi yang baru dibuat. Konfigurasi pengujian di `phpunit.xml` memakai kata sandi `hms_dev_password`, jadi gunakan nilai itu di komputer pengembangan atau sesuaikan `phpunit.xml`.

Jalankan migrasi dan data awal, bangun aset, lalu nyalakan server. Ekstensi `btree_gist` dibuat otomatis oleh migrasi.

```bash
HMS_SEED_PASSWORD='kata-sandi-pengembangan' php artisan migrate --seed
npm run build
php artisan serve
```

Buka `http://127.0.0.1:8000/login`. Data awal berisi 30 kamar, menu dan meja restoran, bagan akun, serta perangkat simulasi. Tamu dan reservasi belum ada.

**Tarif harus diisi sebelum check-in pertama.** Sistem sengaja tidak membawa tarif PBJT bawaan, karena tarif mengikuti peraturan daerah yang berlaku. Selama tarif kosong, check-in berbayar dan pembayaran restoran ditolak. Masuk sebagai `super-administrator@hms.test`, buka menu Tarif PBJT, lalu isi PBJT Jasa Perhotelan, PBJT Makanan dan/atau Minuman, dan Service Charge.

## Akun Demo dan Peran

Seeder membuat satu akun untuk setiap peran dengan format `<nama-peran>@hms.test`. Semua akun memakai kata sandi dari `HMS_SEED_PASSWORD`. Jika variabel itu kosong, kata sandi acak ditampilkan sekali di konsol.

| Bidang | Akun |
|---|---|
| Manajemen | `super-administrator`, `general-manager`, `hotel-manager` |
| Front office | `front-office-manager`, `receptionist`, `reservation-officer` |
| Housekeeping | `housekeeping-manager`, `housekeeping-staff` |
| Restoran | `restaurant-manager`, `restaurant-cashier`, `kitchen-staff` |
| Pembelian dan gudang | `purchasing-officer`, `storekeeper` |
| Keuangan dan audit | `accounting-manager`, `accountant`, `finance-staff`, `internal-auditor` |
| Perangkat dan keamanan | `hardware-administrator`, `security-manager` |

Menu yang tampil mengikuti izin setiap peran. Pemetaan lengkapnya ada di `database/seeders/RolePermissionSeeder.php`. Setelah memperbarui aplikasi yang sudah berjalan, jalankan `php artisan db:seed --class=RolePermissionSeeder` agar izin baru terpasang. Perintah ini mengembalikan izin setiap peran bawaan ke pemetaan tersebut. Pendaftaran publik dinonaktifkan, dan layar pengelolaan pengguna belum tersedia.

## Konfigurasi

Variabel berikut khusus untuk HMS dan diatur di `.env`. Variabel lain mengikuti standar Laravel.

| Variabel | Nilai bawaan | Kegunaan |
|---|---|---|
| `HMS_HOTEL_NAME` | `Hotel Contoh` | Nama awal hotel. Setelah itu, nama dan logo diubah di menu Profil Hotel. |
| `HMS_CHECK_IN_TIME` | `14:00` | Awal masa berlaku kartu RFID |
| `HMS_CHECK_OUT_TIME` | `12:00` | Akhir masa berlaku kartu RFID |
| `HMS_TAX_REGION` | `Kota Medan` | Wilayah yang dipakai untuk mencari tarif PBJT |
| `HMS_PO_SECOND_APPROVAL_THRESHOLD` | kosong | Nilai pesanan pembelian yang memerlukan persetujuan tingkat kedua |
| `HMS_ALLOW_LIVE_HARDWARE` | `false` | Disiapkan untuk perangkat fisik, tetapi belum berpengaruh pada aplikasi |
| `HMS_SEED_PASSWORD` | kosong | Kata sandi akun demo, hanya untuk pengembangan |

## Perintah Artisan

Semua perintah ini mendukung `--dry-run` untuk melihat hasilnya tanpa mengubah data.

| Perintah | Kegunaan |
|---|---|
| `reservasi:tandai-no-show` | Menandai reservasi yang melewati tanggal masuk tanpa check-in |
| `rfid:rekonsiliasi` | Menyelesaikan penerbitan kartu yang tertunda |
| `accounting:backfill-folio` | Menjurnal entri folio lama yang belum tercatat |
| `accounting:backfill-restaurant` | Menjurnal pesanan restoran lama yang belum tercatat |
| `pembukuan:reklasifikasi-deposit` | Memindahkan deposit lama ke akun kewajiban |

Penandaan no-show dijadwalkan setiap pukul 00.30 WIB. Jadwal hanya berjalan jika `php artisan schedule:run` dipanggil oleh cron setiap menit. Saat pengembangan, gunakan `php artisan schedule:work`.

## Menjalankan Pengujian

```bash
php artisan test
```

Pengujian memakai database `hms_test`, sehingga data di database `hms` tidak tersentuh. Pengujian browser dengan Laravel Dusk berada di `tests/Browser` dan dijalankan terpisah. Langkah penyiapannya dapat dilihat di `.github/workflows/browser-tests.yml`.

## Struktur Utama

Logika bisnis berada di `app/Services`. Setiap subfoldernya memegang satu domain, misalnya `Reservations`, `Folio`, `Housekeeping`, `Restaurant`, `Inventory`, `Tax`, `Accounting`, dan `Rfid`. Kontrak dan adapter perangkat berada di `app/Services/Hardware`. Pemetaan adapter dikonfigurasi di `config/hardware.php`, dan parameter operasional hotel di `config/hms.php`.

Pengontrol berada di `app/Http/Controllers/Hms`. Rute dijaga oleh izin spesifik melalui middleware `permission`, dan akun nonaktif diakhiri sesinya oleh `EnsureUserIsActive`.

## Keamanan Data

Nomor identitas tamu, konfigurasi koneksi perangkat, dan referensi kartu RFID disimpan terenkripsi dengan `APP_KEY`. Jangan pernah mengunggah `.env` atau `APP_KEY` ke repositori. Kunci enkripsi harus diganti saat deployment, dan jika kunci berubah, data terenkripsi yang ada tidak dapat dibaca lagi.

## Mode Simulasi RFID

Semua operasi kartu dan perangkat yang berjalan lewat adapter simulasi ditandai `[SIMULASI]` di antarmuka dan di basis data. Adapter simulasi tidak boleh dipakai pada perangkat berstatus live, dan `HardwareManager` menolak kombinasi tersebut. Sebelum adapter vendor nyata diuji, jangan mengandalkan kartu simulasi untuk membuka pintu fisik.

## Deployment

Instruksi deployment produksi belum lengkap. Hal yang wajib dilakukan sebelum produksi: mengatur `APP_ENV=production` dan `APP_DEBUG=false`, menjalankan `php artisan config:cache`, mengganti semua kata sandi demo atau menonaktifkan seeder demo, mengaktifkan HTTPS, menjalankan scheduler Laravel lewat cron, dan membuat cadangan PostgreSQL terjadwal. Instruksi lengkap akan ditambahkan pada Fase 11.
