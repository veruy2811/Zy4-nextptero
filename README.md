<div align="center">

# ZY4 NextPtero

**White-label hosting storefront, billing system, and custom customer/admin dashboard powered by Pterodactyl 1.x.**

[**English**](#english) · [**Bahasa Indonesia**](#bahasa-indonesia)

</div>

<a id="english"></a>

## English

> **Project Status — Pre-Release / Staging QA**
> Core application modules are implemented, while the **production release gate** remains intentionally closed pending staging QA and live installer verification. As a safety guard, `install.sh` refuses to run unless the release archive contains the `.zy4-release-ready` marker file.

### Architecture (3-Domain Setup)

| Domain | Role | Notes | 
| ----- | ----- | ----- | 
| `zy4.my.id` | Public storefront & catalog | Landing page and hosting plans | 
| `account.zy4.my.id` | Customer & admin portal | Dashboard, wallet, checkout, and admin tools | 
| `panel.zy4.my.id` | Native Pterodactyl Panel | Checked by the installer only — never overwritten | 

### Key Features

#### Storefront & Billing

* Public landing page and hosting catalog with admin-configurable products.

* Customer registration, login, and profile management.

* Idempotent wallet ledger with negative-balance protection.

* Manual QRIS top-up flow with payment proof upload and admin approval.

* Queue-based checkout with automatic refunds if provisioning fails.

#### Pterodactyl Integration

* Application API sync for Eggs, Egg variables, Nodes, Allocations, and external server resource usage.

* Per-product Node allowlists and manual Node/Allocation assignment by admins for queued orders.

* RAM and disk capacity validation, suspend/unsuspend controls, and audit logging.

#### Customer Server Management

* Encrypted Client API key verification (account email must match the ZY4 account).

* Power controls and live CPU, RAM, and disk usage stats.

* WebSocket console, file manager, backups, databases, renewals, and in-app notifications.

#### Admin Controls

* Product management and Node priority configuration.

* QRIS top-up review and approval.

* Customer search and wallet balance adjustments.

* Order management, audit logs, and initial admin bootstrap.

### Requirements

* **Pterodactyl 1.x** installed at `/var/www/pterodactyl` *(Pterodactyl 2.x is rejected)*

* **PHP 8.3** (CLI & PHP-FPM)

* **Composer 2**

* **MySQL**

* **Nginx** & **Certbot**

* **SMTP relay**

### Installation

#### Production Installer *(requires a published release with `.zy4-release-ready`)*

Downloads the GitHub Release archive into `/var/www/zy4-nextptero`, configures Nginx and Certbot for both ZY4 virtual hosts, sets up SMTP and the Laravel scheduler cron, and provides automatic backup/rollback.

```
sudo bash <(curl -fsSL https://raw.githubusercontent.com/veruy2811/Zy4-nextptero/main/install.sh)

```

#### Staging Mode

Runs an isolated staging deployment using the `zy4_nextptero_staging` database and `APP_ENV=staging`:

```
sudo bash <(curl -fsSL https://raw.githubusercontent.com/veruy2811/Zy4-nextptero/main/install.sh) --staging

```

#### Local Development Preview

```
git clone https://github.com/veruy2811/Zy4-nextptero.git
cd Zy4-nextptero
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve

```

### Repository Structure

```
.
├── .github/workflows/   # CI workflow (ci.yml)
├── app/                 # Application logic
├── bootstrap/           # Framework bootstrap files
├── config/              # Configuration files
├── database/migrations/ # Database schema migrations
├── docs/                # Project documentation
├── public/              # Web entry point & public assets
├── resources/views/     # Blade templates
├── routes/              # Web & API route definitions
├── storage/             # Logs, cache, and private storage
├── tests/               # Automated tests (PHPUnit)
├── .env.example         # Environment template
├── install.sh           # Server installer / uninstall utility
├── composer.json        # PHP dependencies
└── phpunit.xml          # Test runner configuration

```

### Security Notes

* **Never commit** credentials, API keys, `.env` files, or payment proofs.

* Payment proofs are stored privately and never exposed publicly.

* Client API keys are encrypted server-side and validated against the customer's ZY4 account email.

* Wallet transactions are idempotent and recorded in audit logs.

* Source files are kept root-owned on the server, with HSTS and frame-protection headers enabled.

<a id="bahasa-indonesia"></a>

## Bahasa Indonesia

> **Status Proyek — Pra-Rilis / QA Staging**
> Modul inti aplikasi sudah diimplementasikan, tetapi **gerbang rilis produksi** masih sengaja ditutup menunggu QA staging dan pengujian installer langsung. Sebagai pengaman, `install.sh` akan menolak berjalan apabila arsip rilis belum memiliki file penanda `.zy4-release-ready`.

### Arsitektur (3 Domain)

| Domain | Peran | Catatan | 
| ----- | ----- | ----- | 
| `zy4.my.id` | Storefront & katalog publik | Landing page dan daftar paket hosting | 
| `account.zy4.my.id` | Portal customer & admin | Dashboard, wallet, checkout, dan panel admin | 
| `panel.zy4.my.id` | Panel Pterodactyl asli | Hanya diperiksa oleh installer — tidak pernah ditimpa | 

### Fitur Utama

#### Storefront & Billing

* Landing page publik dan katalog hosting dengan konfigurasi produk oleh admin.

* Registrasi, login, dan manajemen profil pelanggan.

* Ledger wallet idempoten dengan proteksi saldo minus.

* Top-up QRIS manual lengkap dengan upload bukti pembayaran dan approval admin.

* Checkout berbasis antrean dengan refund otomatis jika proses provisioning gagal.

#### Integrasi Pterodactyl

* Sinkronisasi Application API untuk Egg, variabel Egg, Node, Allocation, dan penggunaan resource server eksternal.

* Allowlist Node per produk serta penetapan Node/Allocation secara manual oleh admin untuk pesanan antrean.

* Validasi kapasitas RAM dan disk, kontrol suspend/unsuspend, serta audit log.

#### Manajemen Server Pelanggan

* Verifikasi Client API key terenkripsi (email harus cocok dengan akun ZY4).

* Kontrol power dan statistik CPU, RAM, serta disk.

* Console WebSocket, file manager, backup, database, perpanjangan (renewal), dan notifikasi dalam aplikasi.

#### Panel Admin

* Pengelolaan produk dan prioritas Node.

* Review dan persetujuan top-up QRIS.

* Pencarian pelanggan serta penyesuaian saldo wallet.

* Pengelolaan pesanan, audit log, dan bootstrap admin awal.

### Persyaratan Sistem

* **Pterodactyl 1.x** terinstal di `/var/www/pterodactyl` *(Pterodactyl 2.x ditolak)*

* **PHP 8.3** (CLI & PHP-FPM)

* **Composer 2**

* **MySQL**

* **Nginx** & **Certbot**

* **SMTP relay**

### Instalasi

#### Installer Produksi *(membutuhkan rilis dengan penanda `.zy4-release-ready`)*

Mengunduh arsip GitHub Release ke `/var/www/zy4-nextptero`, mengonfigurasi Nginx dan Certbot untuk dua vhost ZY4, menyiapkan SMTP dan cron scheduler Laravel, serta dilengkapi fitur backup/rollback otomatis.

```
sudo bash <(curl -fsSL https://raw.githubusercontent.com/veruy2811/Zy4-nextptero/main/install.sh)

```

#### Mode Staging

Menjalankan instalasi staging terisolasi menggunakan database `zy4_nextptero_staging` dan `APP_ENV=staging`:

```
sudo bash <(curl -fsSL https://raw.githubusercontent.com/veruy2811/Zy4-nextptero/main/install.sh) --staging

```

#### Pratinjau Pengembangan Lokal

```
git clone https://github.com/veruy2811/Zy4-nextptero.git
cd Zy4-nextptero
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve

```

### Struktur Repositori

```
.
├── .github/workflows/   # Workflow CI (ci.yml)
├── app/                 # Logika aplikasi
├── bootstrap/           # File bootstrap framework
├── config/              # File konfigurasi
├── database/migrations/ # Migrasi skema database
├── docs/                # Dokumentasi proyek
├── public/              # Entry point web & aset publik
├── resources/views/     # Template Blade
├── routes/              # Definisi route web & API
├── storage/             # Log, cache, dan penyimpanan privat
├── tests/               # Pengujian otomatis (PHPUnit)
├── .env.example         # Template environment
├── install.sh           # Skrip installer / uninstall server
├── composer.json        # Dependensi PHP
└── phpunit.xml          # Konfigurasi test runner

```

### Catatan Keamanan

* **Jangan pernah commit** kredensial, API key, file `.env`, atau bukti pembayaran.

* Bukti pembayaran disimpan secara privat dan tidak dapat diakses publik.

* Client API key dienkripsi di sisi server dan divalidasi kecocokannya dengan email akun ZY4.

* Seluruh transaksi wallet bersifat idempoten dan tercatat dalam audit log.

* Source code di server dimiliki oleh `root`, dengan header keamanan HSTS dan frame-protection aktif.