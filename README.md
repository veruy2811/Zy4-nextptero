# ZY4 NextPtero

> A white-label hosting storefront, billing platform, and server management interface powered by Pterodactyl in the backend.

**Project status:** Initial setup / development in progress.  
**Repository:** https://github.com/veruy2811/Zy4-nextptero

[English](#english) | [Bahasa Indonesia](#bahasa-indonesia)

---

## English

### Overview

ZY4 NextPtero is planned as a complete, independently branded hosting platform. Customers will interact with the ZY4 interface only; Pterodactyl is an underlying server-management engine and must not appear as the customer-facing brand or interface.

### Planned features

- Custom public landing page, registration, login, product catalog, and product details.
- Fully custom customer dashboard and administrator dashboard.
- Admin-managed product catalog: names, descriptions, prices, billing terms, resource limits, Egg mapping, Docker image, startup settings, locations, and allocations.
- Wallet with an auditable transaction ledger.
- Manual QRIS top-ups: customer enters an amount, sees the configured QRIS, uploads payment-proof image, and waits for administrator review.
- Admin top-up queue with proof preview and explicit **Approve** / **Reject** actions. Rejection requires a reason.
- Wallet balance is credited only after an authorized administrator approves a request. Approval must be idempotent and recorded in the audit trail.
- Server provisioning through the Pterodactyl Application API.
- Customer server controls and account/transaction history.
- Nginx as the web server / reverse proxy and MySQL as the database.

### Installation guide

**Important:** This repository is at its initial setup stage. The application source code, dependency manifest, database migrations, and production installer have not been published yet. Therefore, there is no working one-command installer at this time. Do not run an assumed command such as `bash install.sh` or `bash <(curl ...)` until an official installer is committed here.

#### Planned production requirements

The final supported versions will be pinned in the release documentation. The deployment is expected to require:

- A supported Linux server with SSH and sudo access.
- Nginx.
- MySQL.
- The runtime and package manager selected by the project implementation.
- A domain name with DNS pointing to the server.
- An existing, reachable Pterodactyl installation and an appropriately scoped API credential.

#### Source checkout (documentation / development preview only)

```bash
git clone https://github.com/veruy2811/Zy4-nextptero.git
cd Zy4-nextptero
```

At this initial stage, cloning the repository only downloads the project documentation. It does **not** install a working application.

#### Production installation (to be published)

A tested installer and a complete deployment guide will be added after the application stack and install process are implemented. The final guide will cover:

1. Server preparation and supported operating system.
2. MySQL database and least-privilege database user creation.
3. Application environment configuration and secret generation.
4. Dependency installation and database migrations.
5. First administrator creation.
6. Pterodactyl API connection and Egg/product mapping.
7. Nginx site configuration and HTTPS certificate.
8. File permissions, queue/worker services, backups, and upgrade procedure.
9. Health checks and verification of the manual QRIS approval flow.

### Security notes

- Never commit API keys, database passwords, QRIS private/business data, application secrets, or customer payment evidence.
- Store uploaded payment evidence outside the public web root and authorize every access.
- Validate and limit uploaded image types and sizes.
- Never credit a wallet from a browser callback or image upload alone; credit only after an authorized admin decision.
- Record wallet changes in an immutable or append-only transaction ledger and prevent duplicate approval.
- Use least-privilege API credentials and protect administrator accounts.

### Development status

This README records the initial project requirements. Features listed above are planned and should not be interpreted as already implemented. Follow repository commits and releases for verified implementation status.

---

## Bahasa Indonesia

### Ringkasan

ZY4 NextPtero direncanakan sebagai platform hosting mandiri dengan branding dan tampilan buatan sendiri. Pelanggan hanya akan melihat antarmuka ZY4. Pterodactyl tetap digunakan di belakang layar sebagai engine pengelola server, bukan sebagai tampilan atau merek yang dilihat pelanggan.

### Fitur yang direncanakan

- Landing page publik, registrasi, login, katalog produk, dan detail produk.
- Dashboard pelanggan dan dashboard admin dengan desain custom sepenuhnya.
- Admin dapat mengatur produk: nama, deskripsi, harga, durasi, batas resource, Egg, Docker image, startup, lokasi, dan allocation.
- Wallet dengan riwayat transaksi yang dapat diaudit.
- Top-up QRIS manual: pelanggan memasukkan nominal, melihat QRIS yang dikonfigurasi, mengunggah gambar bukti pembayaran, lalu menunggu pemeriksaan admin.
- Antrean top-up di admin panel dengan pratinjau bukti pembayaran serta tombol **ACC** dan **Tolak**. Penolakan wajib disertai alasan.
- Saldo hanya bertambah setelah permintaan disetujui admin yang berwenang. Proses ACC harus aman dari persetujuan ganda dan tercatat di riwayat audit.
- Pembuatan server otomatis melalui Pterodactyl Application API.
- Kontrol server pelanggan serta riwayat akun dan transaksi.
- Nginx sebagai web server / reverse proxy dan MySQL sebagai database.

### Panduan instalasi

**Penting:** repository ini masih berada pada tahap persiapan awal. Source code aplikasi, manifest dependency, migrasi database, dan installer produksi belum dipublikasikan. Karena itu, saat ini belum tersedia perintah instalasi satu baris yang bisa dijalankan. Jangan menjalankan perintah asumsi seperti `bash install.sh` atau `bash <(curl ...)` sebelum installer resmi tersedia di repository ini.

#### Kebutuhan server yang direncanakan

Versi final yang didukung akan dicantumkan pada dokumentasi rilis. Deployment nantinya diperkirakan membutuhkan:

- Server Linux yang didukung, dengan akses SSH dan sudo.
- Nginx.
- MySQL.
- Runtime dan package manager sesuai implementasi aplikasi.
- Domain yang DNS-nya mengarah ke server.
- Instalasi Pterodactyl yang sudah berjalan dan dapat diakses, beserta API credential dengan hak akses yang sesuai.

#### Mengunduh source code (hanya dokumentasi / pratinjau pengembangan)

```bash
git clone https://github.com/veruy2811/Zy4-nextptero.git
cd Zy4-nextptero
```

Pada tahap awal ini, perintah tersebut hanya mengunduh dokumentasi proyek. Perintah tersebut **belum memasang aplikasi yang berfungsi**.

#### Instalasi produksi (akan diterbitkan)

Installer yang sudah diuji dan panduan deployment lengkap akan ditambahkan setelah stack aplikasi dan proses instalasi selesai dibuat. Panduan final akan mencakup:

1. Persiapan server dan sistem operasi yang didukung.
2. Pembuatan database MySQL dan user database dengan hak akses minimum.
3. Konfigurasi environment aplikasi dan pembuatan secret.
4. Instalasi dependency dan migrasi database.
5. Pembuatan akun administrator pertama.
6. Koneksi API Pterodactyl serta pemetaan Egg ke produk.
7. Konfigurasi virtual host Nginx dan sertifikat HTTPS.
8. Hak akses file, layanan queue/worker, backup, dan prosedur update.
9. Pemeriksaan kesehatan aplikasi dan pengujian alur ACC top-up QRIS manual.

### Catatan keamanan

- Jangan pernah mengunggah API key, password database, data QRIS privat/bisnis, secret aplikasi, atau bukti pembayaran pelanggan ke Git.
- Simpan bukti pembayaran di luar direktori publik dan batasi aksesnya berdasarkan otorisasi.
- Validasi jenis dan ukuran file gambar yang diunggah.
- Jangan menambahkan saldo hanya karena callback browser atau gambar bukti diunggah; saldo hanya bertambah setelah keputusan admin yang sah.
- Catat perubahan saldo dalam ledger transaksi yang tidak dapat diubah sembarangan dan cegah ACC ganda.
- Gunakan API credential dengan hak akses minimum dan lindungi akun administrator.

### Status pengembangan

README ini mencatat kebutuhan awal proyek. Fitur-fitur di atas masih merupakan rencana dan **belum berarti sudah tersedia**. Pantau commit dan release repository untuk mengetahui fitur yang benar-benar sudah diimplementasikan.

---

## License

License will be specified by the project owner before the first public release.
