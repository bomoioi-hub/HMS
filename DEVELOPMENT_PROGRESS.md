# DEVELOPMENT_PROGRESS.md — Hotel Management System (HMS)

Dokumen ini mencatat kondisi nyata proyek: apa yang sudah dibangun dan diuji, apa yang belum, dan batas kemampuan integrasi perangkat keras. Setiap klaim di bawah dapat diverifikasi dengan menjalankan `php artisan test`.

## 1. Versi Teknologi yang Diverifikasi

| Komponen | Versi terpasang |
|---|---|
| PHP | 8.3.6 (NTS), ekstensi pdo_pgsql, pgsql, intl, gd, zip, mbstring |
| Composer | 2.8.12 |
| Laravel Framework | 13.45.0 |
| PostgreSQL | 16.15 (dengan ekstensi `btree_gist`) |
| Node.js / npm | 22.23.5 / 10.9.9 |
| Laravel Breeze | 2.x (stack Blade, Tailwind) |
| spatie/laravel-permission | 8.x (RBAC) |

Catatan: `CLAUDE.md` bawaan repositori menyarankan instalasi Laravel Boost. Saran itu tidak dijalankan karena bukan bagian dari spesifikasi HMS. Keputusan ini dapat ditinjau kembali.

## 2. Status Modul Menurut Fase

**Fase 1 — Fondasi (selesai dan diuji).** Autentikasi dengan Breeze. Pendaftaran publik dinonaktifkan, sehingga akun hanya dibuat oleh administrator. Akun yang dinonaktifkan langsung diusir dari sesi oleh middleware `EnsureUserIsActive`. RBAC memakai 19 peran default dan 19 izin granular, dengan otorisasi di backend melalui middleware `permission`. Desain menggunakan warna navy `#14304F` dengan abu-abu netral, dan seluruh antarmuka berbahasa Indonesia. Zona waktu `Asia/Jakarta`, mata uang Rupiah, dan format tanggal DD-MM-YYYY sudah dikonfigurasi.

**Fase 2 — Tamu, kamar, reservasi, Front Office (sebagian selesai).** Tipe kamar, 30 kamar contoh, tamu dengan nomor identitas terenkripsi, reservasi, dan pemilihan kamar otomatis sudah berjalan. Pencegahan double booking dilakukan di PostgreSQL melalui exclusion constraint berbasis `daterange` dengan rentang `[)`, sehingga tamu keluar dan tamu masuk pada tanggal yang sama tidak dianggap bentrok. Halaman ketersediaan per tipe kamar sudah ada. Belum ada kalender reservasi grafis, tampilan grup, no-show, dan pengelolaan deposit dengan jurnal.

**Fase 3 — Check-in, check-out, folio (selesai dan diuji).** Check-in mengubah reservasi menjadi `checked_in`, mengubah kamar menjadi Terisi melalui mesin transisi kamar, dan membuka folio dengan biaya kamar (jumlah malam dikali tarif) serta deposit bila ada. Check-in ditolak jika tanggal masuk belum tiba, tanggal check-out sudah lewat, atau kamar belum siap. Check-out ditolak jika saldo belum nol, baik karena tagihan belum lunas maupun karena kelebihan bayar. Setelah check-out, kamar menjadi Kosong Kotor untuk housekeeping, reservasi menjadi `checked_out`, folio ditutup, dan kartu aktif tamu ditandai kedaluwarsa.

Entri folio bersifat append-only. Aplikasi tidak menyediakan jalur ubah atau hapus, dan trigger PostgreSQL menolak `UPDATE` maupun `DELETE` langsung pada tabel `folio_entries`. Koreksi dilakukan dengan entri pembalik yang merujuk entri asal, dan satu entri hanya dapat dibalik satu kali. Setelah folio ditutup, tidak ada entri baru yang bisa dicatat.

Dasbor kini menampilkan tagihan belum lunas dari folio yang masih terbuka. Pendapatan restoran dan laporan bulanan tetap belum tersedia karena menunggu Fase 5 dan Fase 7.

Metode pembayaran yang tersedia adalah tunai, kartu, transfer, dan QRIS. Integrasi EDC dan gateway pembayaran belum ada, sehingga pencatatan pembayaran masih manual oleh kasir.

**Fase 4 — Housekeeping (sebagian selesai dan diuji).** Mesin transisi status sudah berjalan dan diuji. Alurnya Vacant Dirty ke Cleaning in Progress, lalu ke Inspected/Ready, lalu ke Vacant Clean. Transisi yang melompati alur ditolak. Persetujuan kamar siap jual hanya boleh dilakukan oleh peran dengan izin `rooms.approve_ready`. Di atasnya kini ada tugas pembersihan per karyawan: supervisor (izin `housekeeping.assign`) menugaskan kamar Kosong Kotor kepada staf, lalu staf memulai dan menandai selesai. Satu kamar hanya boleh punya satu tugas terbuka, dijaga indeks unik parsial di PostgreSQL. Inspeksi dilakukan oleh orang lain selain staf yang membersihkan, dan setiap inspeksi wajib memuat minimal satu foto JPG, PNG, atau WebP berukuran maksimal 5 MB. Foto disimpan di disk privat dengan nama acak dan hanya bisa diakses lewat rute berizin. Inspeksi gagal wajib disertai catatan temuan dan mengembalikan tugas ke staf. Masalah kamar dicatat sebagai pemeliharaan atau selisih kamar, dan hanya supervisor yang dapat menutupnya. Pencatatan masalah tidak mengubah status kamar secara otomatis, sehingga keputusan Out of Order tetap di tangan supervisor. Barang temuan dicatat dengan lokasi penyimpanan, dan hanya supervisor yang dapat menyerahkannya dengan mencatat nama pengambil. Linen dan perlengkapan kamar belum dibangun karena merupakan persediaan dan menunggu Fase 6.

**Fase 5 — Restoran POS (inti selesai dan diuji).** Meja dan pesanan terbuka: satu meja hanya boleh memiliki satu pesanan terbuka, dijaga indeks unik parsial di PostgreSQL. Item diambil dari menu dengan harga yang disalin ke item pesanan saat dipesan, sehingga perubahan harga kemudian tidak mengubah pesanan lama. Pengiriman KOT membagi item per stasiun (dapur atau bar) menjadi lembar terpisah. Item yang belum dikirim boleh dibatalkan, sedangkan item yang sudah dikirim tidak. Pesanan hanya bisa ditutup jika tidak ada item yang belum dikirim. Pembayaran tunai, kartu, transfer, atau QRIS mencatat metodenya, atau pesanan dibebankan ke folio tamu yang sedang check-in sebagai kategori `restaurant`. Layar dapur menampilkan item per stasiun dan menandai siap saji. Pajak restoran dan layanan belum dihitung, karena tarifnya menunggu konfigurasi pajak di Fase 7. Cetak KOT ke printer termal menunggu Fase 9.

**Fase 6 — Back Office, pembelian, inventaris (persediaan barang sebagian selesai).** Barang persediaan memiliki saldo kuantitas dan nilai, dengan biaya rata-rata bergerak. Penerimaan barang dicatat dengan total biaya dan metode pembayaran, lalu dijurnal sebagai persediaan (1301) yang didebit dan kas atau bank yang dikredit. Pemakaian barang dibebankan dengan biaya rata-rata saat itu, lalu dijurnal sebagai beban pemakaian persediaan (5101) yang didebit dan persediaan yang dikredit. Biaya pemakaian dihitung dalam bilangan bulat, sehingga saat seluruh saldo dipakai nilainya habis tanpa sisa pembulatan. Pemakaian yang melebihi saldo ditolak. Riwayat pergerakan bersifat append-only dan dijaga trigger basis data. Pembelian kredit dicatat ke utang usaha (2001) atas pemasok yang dipilih. Pemasok dibuat di menu Pemasok & Utang, dan saldo utangnya dihitung dari pembelian kredit dikurangi pembayaran, sehingga tidak bisa melampaui batas utang. Pembayaran kepada pemasok dijurnal sebagai pengurangan utang usaha terhadap kas atau bank, dan riwayat pembayaran bersifat append-only. Pada saat penerimaan dan pembayaran, baris pemasok dikunci agar transaksi paralel tidak saling melewati batas utang. Pembayaran utang kepada pemasok memakai izin `suppliers.pay`, yang dipisahkan dari `inventory.manage` untuk pencatatan barang, sehingga gudang mencatat penerimaan dan bagian keuangan membayar. Stock opname mencatat hasil hitung fisik sebagai koreksi masuk atau keluar. Selisih kurang dibebankan dengan biaya rata-rata ke Beban Selisih Stock Opname (5102). Selisih lebih dinilai dengan biaya rata-rata, atau dengan biaya satuan yang diisi bila saldo sistem kosong. Hasil hitung yang sama dengan saldo sistem tidak membuat pergerakan. Belum ada purchase order, linen, dan perlengkapan kamar.

**Fase 7 — Akuntansi, pajak, dan revenue management (pajak dan pembukuan selesai, revenue management belum).** Bagian pajak sudah berjalan. Tarif PBJT disimpan sebagai data, tidak pernah di kode. Setiap tarif memiliki wilayah, rentang tanggal berlaku, dan dasar hukum berupa nomor peraturan daerah. Tarif tidak boleh tumpang tindih untuk kategori dan wilayah yang sama, dan ini dijaga oleh constraint eksklusi PostgreSQL. Tarif juga harus berada dalam rentang yang ditetapkan UU No. 1 Tahun 2022 untuk kategorinya. Kategori yang tersedia adalah PBJT Jasa Perhotelan dan PBJT Makanan dan/atau Minuman dengan rentang 0 sampai 10 persen, PBJT Jasa Kesenian dan Hiburan dengan rentang 0 sampai 10 persen, serta PBJT Hiburan Khusus (diskotek, karaoke, kelab malam, bar, dan mandi uap/spa) dengan rentang 40 sampai 75 persen.

Tarif Kota Medan tidak diisi sebagai data bawaan. Admin mengisinya di menu Tarif PBJT setelah memeriksa peraturan daerah yang berlaku. Selama tarif belum diisi, check-in dengan biaya kamar dan pembayaran restoran ditolak dengan pesan yang jelas. Tarif 0 persen tidak membuat entri pajak, karena folio menolak nominal nol.

Check-in membebankan PBJT Jasa Perhotelan ke folio atas biaya kamar. Pembayaran restoran dan pembebanan ke kamar mencatat PBJT Makanan dan/atau Minuman pada pesanan. Service charge dihitung sebagai tarif per wilayah dengan kategori `service_charge`. Untuk sewa kamar, service charge dicatat terpisah dengan kategori `service`, lalu PBJT Jasa Perhotelan dihitung dari sewa kamar ditambah service charge. Untuk restoran, service charge dihitung dari subtotal, lalu PBJT Makanan dan/atau Minuman dihitung dari subtotal ditambah service charge. Hotel ini tidak menjual di bar, sehingga kategori PBJT Hiburan Khusus tidak dipakai oleh modul mana pun dan tetap disimpan sebagai data untuk kebutuhan lain. Dasar pengenaan PBJT atas sewa kamar yang mencakup service charge masih berupa asumsi yang perlu diverifikasi dengan Bapenda Kota Medan. Pajak sudah dijurnal ke akun Utang PBJT (kode 2101) pada setiap posting. Pelaporan pajak dan integrasi dengan sistem pelaporan daerah belum ada.

Pembukuan berpasangan ganda sudah berjalan. Setiap entri folio dan setiap pembayaran restoran menghasilkan satu jurnal yang seimbang, dengan bagan akun minimum yang terdiri atas Kas (1101), Bank (1102), Piutang Tamu (1201), Utang PBJT (2101), dan empat akun pendapatan (4101 kamar, 4102 makanan dan minuman, 4103 service charge, 4104 lain-lain). Keseimbangan dijaga di dua tempat: layanan aplikasi menolak jurnal yang tidak seimbang sebelum disimpan, dan trigger PostgreSQL memeriksa ulang saat transaksi di-commit. Jurnal yang sudah diposting tidak dapat diubah atau dihapus oleh aplikasi maupun langsung di basis data. Koreksi dilakukan dengan jurnal pembalik yang membalik sisi jurnal asal, sehingga pembalikan tidak bergantung pada pemetaan terkini. Pemetaan deposit mengikuti perhitungan saldo folio, sehingga deposit mengurangi piutang tamu seperti pembayaran. Pendapatan service charge dicatat sebagai akun pendapatan tersendiri, dan perlakuan akuntansinya perlu dikonfirmasi dengan kebijakan hotel. Laporan neraca saldo, buku besar, dan laba rugi tersedia di menu Pembukuan dengan izin `accounting.view`, dan dihitung langsung dari baris jurnal pada rentang tanggal yang dipilih. Keterbatasan yang masih ada adalah saldo awal belum didukung, neraca belum dibuat karena ekuitas belum dimodelkan, beban belum dicatat sampai modul pembelian dibangun, dan jurnal dari sebelum fase ini harus dibackfill sebelum entri lamanya dapat dibalik.

**Fase 8 — RFID dan integrasi perangkat keras (lapisan simulasi selesai dan diuji).** Kontrak antarmuka `DeviceInterface`, `RfidEncoderInterface`, dan `RfidLockInterface` sudah ada. `SimulationAdapter` mengimplementasikan ketiganya tanpa menyentuh perangkat fisik dan menandai setiap hasil dengan `[SIMULASI]`. `PendingVendorAdapter` menjadi placeholder untuk vendor yang SDK-nya belum tersedia dan menolak setiap perintah dengan pesan jelas. `HardwareManager` menjaga satu aturan keselamatan: adapter simulasi tidak boleh dipakai pada perangkat berstatus live, dan sebaliknya. Penerbitan kartu berjalan dalam tiga tahap. Kartu hanya dicatat aktif setelah encoder mengonfirmasi keberhasilan. Kunci idempotensi mencegah pengodean ganda. Referensi kartu disimpan terenkripsi dengan APP_KEY, sedangkan hash-nya dipakai untuk pencarian. Pencabutan tanpa dukungan jarak jauh menghasilkan status Menunggu Verifikasi dan tidak pernah langsung dianggap dicabut.

Yang belum ada untuk Fase 8: local device bridge (Windows service dan komunikasi TCP/USB/serial), adapter vendor nyata, log akses kunci dari perangkat, pemantauan baterai dan kesehatan perangkat, serta dasbor RFID yang lengkap.

**Fase 9 — Integrasi perangkat lain (belum dibangun).** Printer, EDC, QRIS, smart room, dan CCTV belum diimplementasikan.

**Fase 10 — Pengujian integrasi, keamanan, dan performa (sebagian).** Lihat bagian 4.

**Fase 11 — Dokumentasi PDF, GitHub release, dan panduan deployment (sebagian).** Lihat bagian 5.

## 3. Keputusan Teknis Penting

Pencegahan double booking diletakkan di database dan bukan hanya di aplikasi. Layanan mengunci baris kamar dengan `lockForUpdate` agar pemesanan bersamaan untuk kamar yang sama berjalan berurutan. Namun lapisan terakhir tetap constraint PostgreSQL. Pengujian `test_database_menolak_reservasi_bentrok_walaupun_lapisan_aplikasi_dilewati` memastikan constraint itu benar-benar bekerja ketika data dimasukkan langsung tanpa layanan.

Tabel `reservations`, `rooms`, `rfid_cards`, dan `hardware_commands` memakai `CHECK` constraint untuk membatasi nilai status. Ini mencegah nilai tak valid masuk walaupun ada bug di aplikasi.

Kolom `hardware_devices.connection_config` dan `guests.id_number` memakai cast `encrypted`. Kunci enkripsinya berasal dari APP_KEY, sehingga kunci itu harus disimpan di luar repositori dan dikelola sebagai rahasia deployment.

Audit log dibersihkan dari kunci sensitif sebelum disimpan. Daftar kunci terlarang ada di `AuditLogger::FORBIDDEN_KEYS`.

Kartu dan perangkat simulasi selalu memiliki kolom `is_simulation` atau `mode`, sehingga laporan dan antarmuka tidak akan pernah menampilkan operasi simulasi sebagai operasi fisik.

## 4. Hasil Pengujian

Perintah `php artisan test` menjalankan 135 pengujian dengan keberhasilan penuh. Tujuh pengujian baru pada stock opname mencakup selisih kurang dan lebih dengan biaya rata-rata, biaya satuan pada saldo kosong, penolakan saldo kosong tanpa biaya satuan, hasil hitung yang sama dengan sistem, penghapusan seluruh nilai, dan keseimbangan jurnal. Satu pengujian baru pada utang pemasok memastikan gudang tidak dapat membayar utang. Tujuh pengujian baru pada utang pemasok mencakup pembelian kredit yang dijurnal ke utang usaha, pembayaran yang mengurangi utang, penolakan pembayaran melebihi utang, penolakan pembelian kredit tanpa pemasok dan pembelian tunai dengan pemasok, keseimbangan neraca saldo pada campuran transaksi, dan trigger yang menolak perubahan riwayat pembayaran. Sembilan pengujian baru pada persediaan mencakup penerimaan dan jurnalnya, pemakaian dengan biaya rata-rata, perhitungan rata-rata setelah penerimaan kedua, pemakaian seluruh saldo tanpa sisa pembulatan, penolakan pemakaian melebihi saldo, izin pencatatan, format kode barang, keseimbangan jurnal di laba rugi, dan hak akses halaman. Tiga belas pengujian baru pada pembukuan mencakup jurnal biaya kamar dan pembayaran, pembalikan yang menghasilkan jurnal kebalikan, neraca saldo yang seimbang, penolakan jurnal tidak seimbang oleh layanan maupun trigger basis data, penolakan perubahan baris jurnal, jurnal pembayaran restoran, hak akses laporan, dan render halaman laporan. Sepuluh pengujian baru pada Fase 7 mencakup batas rentang tarif, pencegahan tumpang tindih periode, pemilihan tarif menurut tanggal, pembulatan pajak, penolakan check-in dan pembayaran tanpa tarif, serta pembebanan PBJT perhotelan ke folio. Sepuluh pengujian pada Fase 5 mencakup total pesanan, pemisahan KOT per stasiun, pemblokiran pembayaran sebelum KOT, pembebasan meja, pembatalan item, alur dapur, pembatasan kasir, pembebanan ke folio tamu yang sedang menginap, dan render halaman. Dua belas pengujian baru pada Fase 4 mencakup alur tugas penuh, kamar yang hanya boleh ditugaskan saat Kosong Kotor, indeks tugas terbuka, larangan inspeksi oleh staf pembersih, kewajiban foto dan catatan temuan, dan penyimpanan foto di disk privat. Dua belas pengujian baru pada Fase 3 mencakup check-in dan syarat kesiapan kamar, pemblokiran check-out saat tagihan belum lunas atau kelebihan bayar, check-out yang berhasil, pembalikan entri, pencegahan pembalikan ganda, penolakan posting setelah folio ditutup, serta penolakan perubahan langsung oleh trigger basis data. Pengujian mencakup pencegahan double booking di layanan dan di database, reservasi check-out pada hari yang sama, pemilihan kamar otomatis, kamar Out of Order yang ditolak, pembatalan reservasi yang sudah check-in, alur kebersihan dan persetujuan supervisor, izin per peran, penerbitan kartu simulasi, kegagalan encoding yang tidak membuat kartu, idempotensi, pencabutan kartu, pencabutan tanpa perangkat, pemisahan mode simulasi dan live, serta render seluruh halaman utama dengan data nyata.

Pengujian yang belum ada: pengujian otomatis end-to-end dengan Playwright, uji beban, tinjauan keamanan formal, dan pengujian dengan perangkat fisik (tidak mungkin dilakukan dalam sesi ini).

## 5. Dokumentasi dan Tangkapan Layar

Tangkapan layar berikut diambil dari aplikasi yang sedang berjalan menggunakan Google Chrome, bukan mockup. Berkasnya berada di `documentation/screenshots/`: halaman login, dasbor, reservasi, kalender ketersediaan, tamu, peta kamar, kartu RFID, penerbitan kartu, dan perangkat keras. Tangkapan layar belum mencakup permintaan pencabutan kartu, log perangkat yang lengkap, dan layar izin pengguna.

Delapan dokumen PDF yang diminta spesifikasi (teknis, manual pengguna, SOP, basis data, laporan pengujian, panduan integrasi perangkat keras, panduan RFID, dan presentasi) belum dibuat. Proses pembuatannya bergantung pada modul yang masih tertunda.

## 6. Batas Integrasi Perangkat Keras

Berdasarkan spesifikasi, status integrasi harus dibedakan dengan tegas. Saat ini **fungsi perangkat lunak** untuk penerbitan, pencabutan, dan pencatatan kartu berjalan dan diuji dalam mode simulasi. **Integrasi siap** berarti kontrak dan adapter sudah ada, tetapi belum ada adapter vendor nyata. **Integrasi perangkat nyata yang sudah diuji** belum tercapai: belum ada kunci pintu, encoder, atau SDK vendor yang diuji. Tidak ada bagian sistem yang boleh diklaim sebagai integrasi fisik yang berfungsi sebelum diuji dengan perangkat sungguhan.

## 7. Masalah Terbuka dan Risiko

Pada Fase 3 saya menemukan dan memperbaiki beberapa masalah: perbandingan tanggal check-in yang keliru karena zona waktu objek Carbon, serta pemakaian `bcmath` yang tidak tersedia di PHP lingkungan ini. Fungsi `bcmul` dan `bccomp` sudah diganti dengan pembulatan dua desimal, dan `Reservation::totalRoomCharge()` sekarang memakai pendekatan yang sama. Pada angka rupiah dengan dua desimal, perbandingan float dengan toleransi setengah sen sudah memadai, tetapi jika nilai transaksi tumbuh besar, sebaiknya dipasang `bcmath` atau pustaka desimal yang eksplisit.

Data contoh pada basis data pengembangan (reservasi dan kartu yang dibuat sebelum Fase 3) belum diperbarui. Kamar yang tamunya sudah check-in pada data lama tetap berstatus Kosong Bersih, karena check-in saat itu belum ada. Basis data pengembangan perlu diseed ulang untuk mengambil alur baru.

Jika proses berhenti setelah encoder mengonfirmasi penulisan tetapi sebelum database diperbarui, penerbitan akan tertinggal dengan status pending. Sistem tidak menerbitkan ulang otomatis. Staf harus memverifikasi kartu fisik. Rekonsiliasi otomatis belum dibuat.

Rute `/perangkat/{device}/uji` belum membatasi frekuensi permintaan (rate limiting). Rate limiting untuk seluruh rute sensitif masih harus ditambahkan.

Akun demo dibuat oleh `HotelDemoSeeder` dengan kata sandi dari `HMS_SEED_PASSWORD`. Seeder ini hanya untuk pengembangan dan tidak boleh dijalankan di produksi.

## 8. Langkah Berikutnya (Prioritas)

Fase 3 sudah selesai. Prioritas berikutnya adalah Fase 4 untuk foto inspeksi dan tugas housekeeping per karyawan. Penerbitan kartu saat check-in belum dihubungkan otomatis dengan check-in; saat ini kartu masih diterbitkan secara terpisah dari formulir RFID, dan integrasi otomatis termasuk dalam pekerjaan berikutnya. Setelah itu, Fase 7 untuk akuntansi berpasangan ganda (double-entry), karena angka keuangan belum punya dasar transaksi. Local device bridge dan adapter vendor baru dikerjakan setelah SDK vendor tersedia. Dokumentasi PDF dan rilis GitHub dikerjakan setelah modul inti stabil.

## 9. Repositori

Repositori Git lokal sudah diinisialisasi dan memiliki cabang `main` dan `develop`. Repositori jarak jauh di GitHub belum dibuat, karena memerlukan nama repositori dan izin dari pemilik akun.
