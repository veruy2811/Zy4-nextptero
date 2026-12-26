# Checklist Penerimaan Produksi ZY4 NextPtero

**Status saat ini: belum dijalankan di staging.** Dokumen ini adalah prosedur penerimaan, bukan bukti bahwa pengujian server sudah lulus.

Semua pengujian integrasi Pterodactyl dan installer harus dilakukan di VPS staging terlebih dahulu. Jangan menggunakan transaksi QRIS sungguhan atau menguji tindakan destruktif pada server pelanggan produksi.

## 1. Prasyarat dan keselamatan

- [ ] Siapkan VPS staging terpisah dari produksi.
- [ ] Siapkan backup VPS, database Pterodactyl, database ZY4 (jika update), konfigurasi Nginx, sertifikat, dan file aplikasi.
- [ ] Gunakan domain staging terpisah untuk landing, account, dan Pterodactyl.
- [ ] Pastikan Pterodactyl 1.x sudah terpasang di `/var/www/pterodactyl`.
- [ ] Siapkan Application API key dengan izin baca yang dibutuhkan untuk users, nodes, servers, nests, eggs, dan allocations.
- [ ] Siapkan akun Pterodactyl pelanggan uji dengan email yang sama seperti akun ZY4.
- [ ] Siapkan SMTP relay uji dan QRIS uji/nonaktif.
- [ ] Catat versi OS, PHP CLI/FPM, Composer, MySQL, Nginx, Certbot, dan Pterodactyl sebelum perubahan.

## 2. Preflight dan instalasi

Jalankan dari direktori kerja yang bukan direktori aplikasi:

```bash
sudo bash <(curl -fsSL https://raw.githubusercontent.com/veruy2811/Zy4-nextptero/main/install.sh)
```

- [ ] Installer menolak eksekusi tanpa root.
- [ ] Installer menolak jika Pterodactyl tidak ada, tidak valid, atau bukan Pterodactyl 1.x yang didukung.
- [ ] Installer meminta tiga domain secara terpisah dan menolak domain duplikat atau format salah.
- [ ] Pemeriksaan DNS memastikan ketiga domain mengarah ke IP staging.
- [ ] Installer menemukan vhost dan HTTPS Pterodactyl yang sudah ada.
- [ ] Installer mengunduh arsip GitHub Release; tidak meminta `git clone`.
- [ ] Installer menolak release tanpa `.zy4-release-ready`.
- [ ] Konfigurasi MySQL, SMTP, PHP 8.3-FPM, dan Composer selesai tanpa menampilkan password ke log.
- [ ] Admin pertama berhasil dibuat; jalankan mode `--ensure` kembali untuk memastikan admin yang sudah ada tidak diduplikasi.

## 3. Pemeriksaan filesystem dan Nginx

- [ ] Aplikasi terpasang di `/var/www/zy4-nextptero`.
- [ ] Source code dimiliki `root:www-data`, tidak writable oleh worker PHP-FPM.
- [ ] File `.env` memiliki mode `640` dan tidak dapat dibaca user lain.
- [ ] Direktori storage dan bootstrap/cache dimiliki `www-data`, direktori mode `750`, file mode `640`.
- [ ] Hanya dua vhost ZY4 dibuat: landing dan account.
- [ ] Vhost, file inti, dan sertifikat Pterodactyl asli tidak ditimpa.
- [ ] `nginx -t` sukses dan PHP-FPM memakai socket PHP 8.3.
- [ ] Landing dan account menggunakan HTTPS; redirect HTTP ke HTTPS berfungsi.
- [ ] Header `Strict-Transport-Security`, `X-Frame-Options`, `X-Content-Type-Options`, dan `Referrer-Policy` tersedia pada respons HTTPS.
- [ ] Sertifikat kedua domain lolos `certbot renew --dry-run`.
- [ ] Landing, account, dan panel Pterodactyl asli dapat dibuka setelah instalasi.

## 4. Akun dan autentikasi

- [ ] Registrasi pelanggan baru berfungsi dan email verifikasi diterima.
- [ ] Akun yang belum diverifikasi tidak dapat menggunakan fitur hosting.
- [ ] Login, logout, reset password, dan perubahan password berfungsi.
- [ ] Reset password tidak mengungkap apakah email terdaftar.
- [ ] Perubahan nama profil dapat dilakukan tanpa reautentikasi.
- [ ] Perubahan email ditolak tanpa password saat ini, lalu berhasil dengan password benar dan menghapus status verifikasi email lama.
- [ ] Rate limit login, registrasi, reset password, dan pengiriman ulang verifikasi berfungsi.
- [ ] Pelanggan tidak dapat membuka halaman admin.
- [ ] Pelanggan tidak dapat membaca atau mengubah notifikasi, order, top-up, atau server milik akun lain.

## 5. Produk, Node, Egg, dan Allocation

- [ ] Sinkronisasi Egg dan variabel Egg berhasil.
- [ ] Sinkronisasi Node dan Allocation berhasil.
- [ ] Produk dapat dikonfigurasi dari admin: harga, periode, resource, Egg, environment, stok, dan batas fitur.
- [ ] Allowlist Node per produk dihormati.
- [ ] Node maintenance/tidak tersedia, Allocation terpakai, dan Node dengan kapasitas tidak diketahui tidak muncul sebagai pilihan manual admin.
- [ ] Penggunaan RAM/disk server eksternal masuk dalam perhitungan kapasitas.
- [ ] Snapshot kapasitas yang kedaluwarsa membuat order tetap antre setelah penetapan Allocation; worker tidak boleh provisioning memakai data kapasitas lama.
- [ ] Prioritas Node mengurutkan pilihan Node/Allocation yang ditampilkan kepada admin; prioritas tidak menjalankan auto-placement.
- [ ] Admin hanya dapat menetapkan Allocation secara manual pada order antre, dari Node allowlist produk, dan tindakan tercatat di audit log.

## 6. Wallet, QRIS, checkout, dan provisioning

Gunakan saldo dan pembayaran uji; jangan menggunakan uang pelanggan sungguhan.

- [ ] Top-up QRIS menyimpan bukti secara privat.
- [ ] Pelanggan hanya dapat melihat bukti top-up miliknya sendiri.
- [ ] Admin dapat menyetujui atau menolak top-up dengan alasan.
- [ ] Persetujuan top-up berulang tidak menggandakan kredit wallet.
- [ ] Ledger mencatat saldo sebelum/sesudah, nominal, referensi, dan idempotency key.
- [ ] Checkout menolak saldo kurang dan tidak membuat order ganda.
- [ ] Checkout berhasil mendebit wallet satu kali dan membuat order antre tanpa memilih Node/Allocation serta tanpa mengirim permintaan create server ke Pterodactyl.
- [ ] Order tetap antre sampai admin menetapkan Node dan Allocation secara manual dari allowlist produk.
- [ ] Jika Allocation yang ditetapkan tidak lagi tersedia atau kapasitas Node tidak memenuhi syarat, worker membiarkan order tetap antre dan tidak membuat server; admin dapat menetapkan Allocation lain yang valid.
- [ ] Setelah admin menetapkan Allocation yang valid dan kapasitas lolos pemeriksaan, worker melanjutkan provisioning server secara otomatis.
- [ ] Kegagalan provisioning yang terkonfirmasi mengembalikan saldo dan stok.
- [ ] Timeout ambigu tidak mengembalikan saldo sebelum status remote diverifikasi.
- [ ] Recovery menemukan server berdasarkan external ID dan tidak membuat duplikat.
- [ ] Pembatalan order antre mengembalikan saldo satu kali.

## 7. Client API dan manajemen server pelanggan

- [ ] Client API key hanya diterima jika akun Pterodactyl memiliki email yang sama.
- [ ] Client API key tersimpan terenkripsi dan tidak dikirim ke JavaScript/browser.
- [ ] Redirect dari panel Pterodactyl/Wings tidak meneruskan kredensial atau file ke host lain.
- [ ] Console WebSocket dan statistik resource dapat digunakan.
- [ ] Power actions hanya memengaruhi server milik pelanggan yang sedang login.
- [ ] File list, edit, folder, rename, delete, upload, dan download berfungsi.
- [ ] Path traversal dan double-encoded traversal ditolak.
- [ ] Upload Wings menolak URL host yang tidak dipercaya dan redirect.
- [ ] Batas backup dan database sesuai snapshot produk.
- [ ] Backup dapat dibuat, dihapus, dan dipulihkan.
- [ ] Database dapat dibuat, dirotasi password, dan dihapus.
- [ ] Password database baru hanya ditampilkan saat proses pembuatan/rotasi yang sesuai.

## 8. Renewal, expiry, scheduler, dan notifikasi

- [ ] Renewal aktif memperpanjang masa aktif dan mendebit wallet satu kali.
- [ ] Simulasikan unsuspend timeout/HTTP 5xx setelah request dikirim; saldo harus tetap ditahan dan renewal tetap berstatus processing.
- [ ] Scheduler `zy4:recover-renewals` berhasil menyelesaikan renewal setelah API Pterodactyl dapat diakses kembali.
- [ ] Jika retry setelah hasil ambigu masih gagal, saldo tetap ditahan untuk pemeriksaan; sistem tidak melakukan refund berdasarkan respons retry yang belum membuktikan keadaan remote.
- [ ] Permintaan renewal kedua dengan idempotency key berbeda ditolak selama renewal pertama masih processing.
- [ ] Renewal server suspended mengaktifkan kembali server setelah API berhasil.
- [ ] Kegagalan renewal memulihkan saldo dan status/expiry sesuai hasil remote yang terverifikasi.
- [ ] Scheduler berjalan setiap menit melalui cron; recovery renewal dan provisioning dijadwalkan setiap lima menit.
- [ ] Server yang melewati expiry disuspend otomatis.
- [ ] Order provisioning yang tertinggal direkonsiliasi tanpa duplikasi atau refund prematur.
- [ ] Notifikasi hanya mengarah ke origin account yang sama; URL dengan host prefix mirip atau userinfo ditolak.

## 9. Backup, rollback, dan pemulihan

- [ ] Backup aplikasi, `.env`, database, PHP-FPM config, cron, dan vhost ZY4 tersedia sebelum update.
- [ ] Simulasikan kegagalan pada staging setelah database disentuh.
- [ ] Simulasikan kegagalan setelah source dipindahkan ke direktori aplikasi.
- [ ] Simulasikan kegagalan konfigurasi Nginx/SSL.
- [ ] Rollback memulihkan source aplikasi lama dan konfigurasi Nginx/cron/PHP-FPM.
- [ ] Database dapat dipulihkan dari backup; verifikasi tabel dan data, bukan hanya exit code.
- [ ] Pterodactyl asli tetap dapat diakses dan tidak mengalami perubahan file inti.
- [ ] Log installer tidak berisi password database, SMTP, atau API key.

## 10. Gerbang rilis

Rilis hanya boleh dibuka setelah semua butir wajib di atas selesai dan bukti hasilnya disimpan.

- [ ] CI `main` seluruh job sukses.
- [ ] Audit keamanan tidak memiliki temuan Critical/High yang belum ditangani.
- [ ] QA staging disetujui dan bukti backup/rollback tersedia.
- [ ] Versi release dan catatan perubahan disiapkan.
- [ ] Pemilik proyek menyetujui pembukaan release gate.

**Jangan membuat file `.zy4-release-ready` sebelum seluruh penerimaan selesai.** CI yang lulus bukan pengganti pengujian installer dan integrasi pada VPS staging.
