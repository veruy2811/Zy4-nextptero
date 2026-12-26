# ZY4 NextPtero

White-label hosting storefront, billing platform, and custom customer/admin dashboard powered by an existing Pterodactyl 1.x installation.

**Project status:** Core application modules implemented; production release gate remains closed pending live staging and installer QA.  
**Repository:** https://github.com/veruy2811/Zy4-nextptero

## Domain architecture

ZY4 is a separate Laravel application. Pterodactyl remains the server engine and API provider.

| Domain | Responsibility |
|---|---|
| \`zy4.my.id\` | Public landing page and hosting catalog |
| \`account.zy4.my.id\` | Custom customer dashboard, wallet, checkout, and admin panel |
| \`panel.zy4.my.id\` | Original Pterodactyl panel only |

The installer requires all three domains separately. It creates exactly two ZY4 Nginx virtual hosts (landing and account). The existing Pterodactyl virtual host, certificate, and core files are verified but never replaced or modified.

## Implemented modules

### Storefront and billing
- Custom landing page and product catalog/detail pages.
- Admin-configurable products, prices, billing terms, resource limits, Egg, Docker image, startup/environment, stock, and feature limits.
- Customer registration, login, dashboard, order history, server list, and profile settings.
- Customer profile updates; email changes require current-password confirmation and re-verification, and password changes require current-password confirmation.
- Wallet ledger with idempotent credits/debits and negative-balance protection.
- Manual QRIS top-up: customer submits amount and payment proof; admin approves or rejects with a reason; wallet is credited only after approval.
- Checkout debits wallet and creates an order with a unique external reference.
- Provisioning failure refunds the wallet; stale provisioning recovery reconciles a created Pterodactyl server or refunds the order.

### Pterodactyl integration
- Existing Pterodactyl Application API connection and read-only connection test.
- Synchronization of Eggs (including Egg variables), Nodes, Allocations, and external server resource reservations. The Application API key needs read access to the Servers endpoint.
- Admin allowlist of Nodes per product.
- Product Node allowlists define which Nodes an administrator may select for that product.
- Customers are charged once and their orders enter a queue; the system never chooses a Node or Allocation automatically.
- An administrator manually selects an available Allocation from the product's allowed Nodes. The scheduled worker provisions only after that explicit assignment.
- Before provisioning, capacity checks validate remaining RAM and disk, including reservations from servers created directly in Pterodactyl. Products with unlimited RAM/disk reserve the Node's full configured capacity, and Nodes without positive RAM/disk capacity or a fresh external-usage snapshot are rejected. External server usage is refreshed every five minutes and when an admin syncs Nodes.
- Automatic server provisioning using the configured Egg, limits, Docker image, startup command, and environment.
- Admin order suspend/unsuspend controls and audit logs.

### Customer server management
- Client API key verification against the customer's Pterodactyl account email; key is encrypted at rest.
- Server power controls and resource usage (CPU, RAM, disk).
- WebSocket console.
- File manager: list, edit, create folder, rename, delete, download, and upload using signed Wings URLs.
- Backup create/restore/delete with package limits.
- Database create/delete/password rotation with package limits.
- Server renewal, expiry suspension, stale provisioning recovery, and ambiguous renewal reconciliation.
- In-app notifications for top-up decisions, provisioning, renewal, and expiry.

### Admin
- Product management and Egg/Node configuration.
- QRIS settings and top-up review.
- Customer search/detail and wallet adjustment with ledger and audit.
- Hosting order list/detail, manual Node/Allocation assignment to queued orders within each product's allowlist, and suspend/unsuspend.
- Admin dashboard counters for customers, queued orders, active servers, and pending QRIS reviews.
- Per-Node priority controls that sort manual Allocation choices for administrators.
- Admin audit records for sensitive operations.
- Initial admin bootstrap command used by the installer; an existing admin is not duplicated.

## Requirements

- Existing Pterodactyl 1.x installation at \`/var/www/pterodactyl\`.
- PHP 8.3 CLI + PHP 8.3-FPM, Composer 2, MySQL, Nginx, Certbot, and an SMTP relay for account verification/password reset.
- The installer detects the existing Pterodactyl installation and blocks Pterodactyl 2.x.
- Customer console/file/backup/database controls require a Client API key from the customer's Pterodactyl account. The email must match the ZY4 account email.

## Installation

Target one-line command:

\`\`\`bash
sudo bash <(curl -fsSL https://raw.githubusercontent.com/veruy2811/Zy4-nextptero/main/install.sh)
\`\`\`

It can be run from any working directory. It downloads a versioned GitHub Release archive (no manual \`git clone\`) and installs to \`/var/www/zy4-nextptero\`.

**Important: the production release gate is intentionally closed.** The installer refuses to proceed unless the release archive contains \`.zy4-release-ready\`. This marker must not be added until the release has passed live staging QA.

The installer requires the PHP CLI binary `php8.3`, the `/run/php/php8.3-fpm.sock` socket, and the active `php8.3-fpm` service. Composer and Artisan commands run through PHP 8.3 CLI to prevent CLI/FPM version mismatch.

The installer currently includes:
- Three-domain validation and DNS checks.
- Interactive SMTP configuration for email verification and password recovery.
- Pterodactyl 1.x compatibility check.
- MySQL setup and migration, including localhost and 127.0.0.1 grants for the configured database host.
- PHP-FPM and Nginx upload-size configuration with backup and rollback.
- Backups of existing ZY4 files and target database.
- Rollback of application, database, Nginx, and cron changes on failure.
- Two separate ZY4 Nginx virtual hosts and separate Certbot issuance.
- Initial admin creation if no admin exists.
- Laravel scheduler cron entry for expiry, provisioning recovery, ambiguous renewal recovery, and queued-order processing.

Before opening the release gate, follow the full [production acceptance checklist](docs/PRODUCTION-ACCEPTANCE.md). A successful GitHub Actions run does **not** prove that the installer works on a real server; all checklist items must be completed and their results recorded on staging first.

Installer juga meminta konfigurasi SMTP untuk email verifikasi dan reset password. Gunakan kredensial SMTP yang valid; password SMTP lama dipertahankan saat update jika kolom password dibiarkan kosong.

## Local development preview

\`\`\`bash
git clone https://github.com/veruy2811/Zy4-nextptero.git
cd Zy4-nextptero
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
\`\`\`

The development preview does not configure production Nginx, DNS, Certbot, or the existing Pterodactyl server.

## Security notes

- Never commit API keys, database passwords, QRIS secrets, or payment evidence.
- Payment proof is stored privately and served only after authorization.
- Client API keys are encrypted at rest and never sent to browser JavaScript.
- Wallet changes are server-side, transactional, idempotent, and audited.
- Installer keeps application source root-owned, restricts `.env` and private storage permissions, and configures HSTS/frame-protection headers.
- Ambiguous Pterodactyl provisioning and renewal outcomes keep wallet debits reserved until automated reconciliation confirms the remote result.
- Server operations are scoped to the authenticated owner and their Pterodactyl server.
- Admin actions use authorization middleware and audit logging.

---

# Bahasa Indonesia

## Status proyek

Modul inti aplikasi sudah dibuat dan diuji melalui GitHub Actions. **Belum boleh dipasang di server produksi** sampai pengujian staging langsung selesai dan release gate dibuka.

## Pembagian domain

| Domain | Fungsi |
|---|---|
| \`zy4.my.id\` | Landing page publik dan katalog hosting |
| \`account.zy4.my.id\` | Dashboard custom customer, wallet, checkout, dan admin |
| \`panel.zy4.my.id\` | Panel Pterodactyl asli saja |

Installer meminta tiga domain secara terpisah. Installer hanya membuat dua virtual host Nginx milik ZY4 (landing dan account). Vhost, sertifikat, dan file inti Pterodactyl yang sudah ada hanya diperiksa dan tidak ditimpa atau diubah.

## Fitur yang sudah dibuat

- Landing page custom, katalog, detail produk, dan dashboard customer/admin.
- Pengaturan profil pelanggan: ubah nama/email, verifikasi ulang email, dan ubah password dengan verifikasi password saat ini.
- Admin mengatur nama/harga produk, periode tagihan, resource, Egg, Docker image, startup/environment, stok, backup, database, dan batas fitur.
- Sinkronisasi Egg beserta variabel, Node, Allocation, dan reservasi resource server eksternal. Application API key harus memiliki izin baca untuk endpoint Servers.
- Admin menentukan allowlist Node untuk tiap produk. Setelah checkout, admin menetapkan Node dan Allocation secara manual dari daftar yang diizinkan.
- Sebelum provisioning, sistem memvalidasi sisa RAM dan disk pada Node yang dipilih admin, termasuk reservasi server yang dibuat langsung dari panel Pterodactyl. Pemakaian server eksternal disinkronkan otomatis setiap lima menit dan saat admin menyinkronkan Node; batas produk bernilai 0 (unlimited di Pterodactyl) memesan seluruh kapasitas Node, dan Node tanpa kapasitas RAM/Disk positif atau snapshot penggunaan yang masih berlaku akan ditolak.
- Pesanan masuk antrean setelah checkout. Worker hanya memprosesnya setelah admin menetapkan Allocation; jika kapasitas belum memenuhi syarat, worker mencoba kembali setiap menit tanpa memilih Node/Allocation sendiri.
- Admin dapat menetapkan Allocation manual untuk pesanan antrean hanya dari Node yang diizinkan produk; penetapan dicatat dalam audit log.
- Checkout wallet, order, provisioning otomatis, refund jika gagal, dan recovery jika proses provisioning terhenti.
- Top-up QRIS manual dengan bukti pembayaran, persetujuan/penolakan admin, alasan penolakan, ledger, dan audit.
- Server pelanggan: start/stop/restart, statistik CPU/RAM/disk, console WebSocket, file manager upload/download/edit, backup, dan database.
- Client API key pelanggan diverifikasi berdasarkan email Pterodactyl dan disimpan terenkripsi.
- Renewal, recovery renewal timeout, suspend saat kedaluwarsa, dan notifikasi dalam aplikasi.
- Admin: kelola produk, pelanggan, saldo wallet, top-up, pesanan, prioritas Node, Allocation manual, dan operasi suspend/unsuspend server.
- Dashboard admin menampilkan pelanggan, antrean, server aktif, dan top-up yang menunggu review.
- Installer meminta konfigurasi SMTP, menyiapkan admin pertama jika belum ada, scheduler, backup, dan rollback.

## Persyaratan

- Pterodactyl 1.x yang sudah terpasang di \`/var/www/pterodactyl\`.
- PHP 8.3 CLI + PHP 8.3-FPM, Composer 2, MySQL, Nginx, Certbot, dan SMTP relay untuk verifikasi email/reset password.
- Pterodactyl 2.x ditolak oleh pemeriksaan kompatibilitas installer.
- Fitur console, file, backup, dan database pelanggan membutuhkan Client API key dari akun Pterodactyl pelanggan. Email akun harus sama dengan email ZY4.

## Installer

Untuk deployment pada VPS staging, gunakan mode `--staging` dan ikuti [panduan staging](docs/STAGING-DEPLOYMENT.md). Mode ini memakai database `zy4_nextptero_staging`, `APP_ENV=staging`, dan konfirmasi eksplisit; installer produksi tetap membutuhkan GitHub Release resmi serta `.zy4-release-ready`.

Perintah target:

\`\`\`bash
sudo bash <(curl -fsSL https://raw.githubusercontent.com/veruy2811/Zy4-nextptero/main/install.sh)
\`\`\`

Bisa dijalankan dari direktori mana pun. Source diunduh dari GitHub Release bertag tanpa meminta pengguna melakukan \`git clone\`, lalu dipasang ke \`/var/www/zy4-nextptero\`.

**Release gate masih tertutup.** Installer sengaja menolak berjalan jika arsip release belum berisi \`.zy4-release-ready\`. File penanda tersebut hanya boleh ditambahkan setelah QA staging langsung berhasil.

Sebelum rilis produksi, wajib diuji di server staging: DNS, Nginx, HTTPS, MySQL, PHP-FPM, pembuatan admin, API Pterodactyl, provisioning server sungguhan, console Client API, upload/download file, backup, database, renewal, expiry, restore backup, dan rollback.

## Pratinjau lokal

\`\`\`bash
git clone https://github.com/veruy2811/Zy4-nextptero.git
cd Zy4-nextptero
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
\`\`\`

Pratinjau lokal tidak menyiapkan Nginx produksi, DNS, Certbot, atau server Pterodactyl yang sudah ada.
