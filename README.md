# ZY4 NextPtero

> White-label hosting storefront, billing platform, and custom customer/admin panel powered by an existing Pterodactyl installation.

**Status:** Early application foundation — not production-ready yet.  
**Repository:** https://github.com/veruy2811/Zy4-nextptero

[English](#english) | [Bahasa Indonesia](#bahasa-indonesia)

---

## English

### Architecture

ZY4 NextPtero is a separate Laravel application. Pterodactyl remains the server-management engine and API provider; customers must use the ZY4 interface, not the stock Pterodactyl UI.

- Existing Pterodactyl installation is mandatory at `/var/www/pterodactyl`.
- ZY4 application target directory: `/var/www/zy4-nextptero`.
- PHP 8.2+ / Laravel 12.
- MySQL database.
- Nginx with two ZY4 virtual hosts; the existing Pterodactyl virtual host remains untouched.
- Let's Encrypt SSL certificates issued and renewed with Certbot.

### Domain layout

The installer requires three separate domains (none is optional). It validates the existing Pterodactyl installation and rejects Pterodactyl 2.x; the current integration targets the Pterodactyl 1.x Application and Client APIs:

| Purpose | Example |
|---|---|
| Public landing page | `zy4next.com` |
| Custom customer/admin dashboard | `account.zy4next.com` |
| Original Pterodactyl panel | `panel.zy4next.com` |

All three DNS records must resolve to the server before installation. The landing and account domains are served by ZY4 and receive HTTPS through Certbot. The Pterodactyl domain must already point to the existing Pterodactyl Nginx vhost and respond over HTTPS; the installer verifies it but never edits its vhost or certificate. HTTP should redirect to HTTPS on the two ZY4 domains.

### Implemented foundation

- Laravel application bootstrap and Composer manifest.
- Separate host-based landing and custom account routes; the Pterodactyl hostname is reserved for the existing Pterodactyl application.
- Custom customer/admin dashboard, product catalog, wallet and manual QRIS top-up approval.
- Automatic checkout/provisioning using admin-allowed Nodes and free Allocations.
- Customer server console, power, file manager, backups, databases, renewal and expiry suspension.
- Initial admin account is created interactively by the installer when no admin exists.
- Environment template and initial MySQL/runtime configuration.
- Initial GitHub Actions workflow for Composer validation, PHP syntax checks, and tests.

### Planned application modules

- Customer registration, authentication, profile, and dashboard.
- Admin dashboard and role/permission controls.
- Admin-configurable products, prices, billing terms, resources, Eggs, Docker images, startup variables, locations, and allocations.
- Wallet ledger and manual QRIS top-up with mandatory proof upload.
- Admin **Approve/Reject** workflow; rejection reason required; idempotent wallet credit and audit history.
- Safe purchase/provisioning workflow through the Pterodactyl Application API, including duplicate-request protection and refunds on provisioning failure.
- Customer server list and controls, billing, renewals, and notifications.

### Installation status

The intended installation command is:

```bash
bash <(curl -fsSL https://raw.githubusercontent.com/veruy2811/Zy4-nextptero/main/install.sh)
```

Run it from any directory, including `/root` or a normal user's home directory. The installer must not require `git clone`, and the current working directory must never determine the installation path. It will download the application source from the project's GitHub release/archive and install it automatically into `/var/www/zy4-nextptero`.

The production installer is **not ready yet**, so this command must not be used until `install.sh` is published and tested. The final installer must:

1. Require root/sudo and detect a valid existing Pterodactyl v1.x installation at `/var/www/pterodactyl`.
2. Stop safely if Pterodactyl is missing or invalid; never reinstall, overwrite, or modify its core files.
3. Ask for landing, custom account, and existing Pterodactyl domains separately.
4. Validate domain syntax and DNS resolution to this server before requesting certificates.
5. Download source from GitHub without asking the user to clone the repository.
6. Install into the fixed application directory `/var/www/zy4-nextptero`, regardless of where the command was launched.
7. Configure only two Nginx virtual hosts for the ZY4 application (landing and account); verify but never modify the existing Pterodactyl vhost.
8. Obtain and verify HTTPS certificates for the landing and account domains using Certbot; verify the existing Pterodactyl HTTPS endpoint without changing its configuration.
9. Configure MySQL, application environment, permissions, and services.
10. Back up existing ZY4 files/database before updates and provide safe failure handling.

### Remote installer command (release gate currently closed)\n\nThe intended command is:\n\n```bash\nsudo bash <(curl -fsSL https://raw.githubusercontent.com/veruy2811/Zy4-nextptero/main/install.sh)\n```\n\nIt can be invoked from `/root`, `/home/<user>`, or another directory. It does not run `git clone`; it downloads a versioned GitHub Release archive and stages the application under `/var/www/zy4-nextptero`. The installer first requires a valid existing Pterodactyl installation at `/var/www/pterodactyl`, asks for separate landing and panel domains, checks DNS, configures separate Nginx virtual hosts, and requests Let's Encrypt certificates using Certbot for both domains. It also creates a private backup before updates.\n\nThe script intentionally refuses to install until a release is explicitly marked production-ready with `.zy4-release-ready`. This marker must only be included after the full application, installer, migrations, and deployment have passed CI and production QA.\n\n### Development preview

```bash
git clone https://github.com/veruy2811/Zy4-nextptero.git
cd Zy4-nextptero
composer install
cp .env.example .env
php artisan key:generate
php artisan serve
```

This is only a local development preview. It does not configure Nginx, production domains, Certbot, the production database, authentication, billing, or Pterodactyl API integration.

### Security

- Never commit secrets, API credentials, database passwords, QRIS business data, or payment evidence.
- Payment evidence must be stored outside the public web root and served only after authorization.
- Wallet credits must be performed server-side in a database transaction and protected against duplicate approval.
- Use least-privilege Pterodactyl API credentials and protect admin accounts.

---

## Bahasa Indonesia

### Arsitektur

ZY4 NextPtero adalah aplikasi Laravel terpisah. Pterodactyl tetap menjadi engine pengelola server dan penyedia API. Pelanggan hanya menggunakan antarmuka ZY4, bukan tampilan bawaan Pterodactyl.

- Instalasi Pterodactyl yang sudah ada wajib tersedia di `/var/www/pterodactyl`.
- Direktori aplikasi ZY4: `/var/www/zy4-nextptero`.
- PHP 8.2+ / Laravel 12.
- Database MySQL.
- Nginx dengan dua virtual host terpisah.
- SSL Let's Encrypt wajib menggunakan Certbot, termasuk pembaruan otomatis.

### Pembagian domain

Installer wajib meminta tiga domain secara terpisah:

| Fungsi | Contoh |
|---|---|
| Landing page publik | `zy4next.com` |
| Dashboard custom customer/admin | `account.zy4next.com` |
| Panel Pterodactyl asli | `panel.zy4next.com` |

Ketiga DNS harus mengarah ke IP server sebelum instalasi. Landing dan account menggunakan HTTPS dari Certbot. Domain panel Pterodactyl wajib sudah memiliki vhost dan HTTPS aktif; installer hanya memeriksa, tidak mengubah konfigurasi Pterodactyl. HTTP pada domain ZY4 diarahkan ke HTTPS.

### Fondasi yang sudah dibuat

- Bootstrap aplikasi Laravel dan manifest Composer.
- Routing landing dan dashboard custom berdasarkan hostname; hostname panel Pterodactyl tetap khusus aplikasi Pterodactyl yang sudah ada.
- Halaman awal landing dan panel dengan tampilan custom.
- Template environment serta konfigurasi awal MySQL/runtime.
- Workflow awal GitHub Actions untuk validasi Composer, syntax PHP, dan pengujian.

### Modul aplikasi yang direncanakan

- Registrasi, login, profil, dan dashboard pelanggan.
- Dashboard admin dan pengaturan role/permission.
- Produk yang sepenuhnya dapat diatur admin: nama, harga, durasi, resource, Egg, Docker image, startup variable, lokasi, dan allocation.
- Wallet dengan ledger transaksi dan top-up QRIS manual yang wajib menyertakan bukti pembayaran.
- Alur **ACC/Tolak** oleh admin; alasan penolakan wajib; saldo hanya masuk sekali dan seluruh keputusan tercatat.
- Pembelian dan provisioning aman melalui Pterodactyl Application API, termasuk pencegahan transaksi ganda dan refund jika provisioning gagal.
- Daftar/kontrol server pelanggan, tagihan, perpanjangan, dan notifikasi.

### Status installer

Script remote `install.sh` sudah tersedia dan dirancang bisa dijalankan dari direktori mana pun tanpa `git clone`. Script mengunduh arsip GitHub Release bertag, lalu memasang aplikasi ke `/var/www/zy4-nextptero`. **Installer belum diaktifkan untuk produksi:** script sengaja berhenti jika release belum memiliki file `.zy4-release-ready`, dan saat ini belum ada release produksi yang diterbitkan. Branch `main` belum boleh dianggap siap dipasang.

Installer sedang dibangun dengan ketentuan:
1. Memerlukan root/sudo dan mendeteksi instalasi Pterodactyl v1.x yang valid di `/var/www/pterodactyl`.
2. Berhenti dengan aman jika Pterodactyl tidak ditemukan/tidak valid; tidak memasang ulang, menimpa, atau mengubah file inti Pterodactyl.
3. Meminta domain landing, account custom, dan panel Pterodactyl secara terpisah.
4. Memvalidasi format domain dan DNS menuju IP server sebelum meminta sertifikat.
5. Membuat hanya dua virtual host Nginx untuk ZY4 (landing dan account); memverifikasi tetapi tidak mengubah vhost Pterodactyl.
6. Memasang dan memverifikasi sertifikat HTTPS domain landing dan account melalui Certbot; memverifikasi HTTPS Pterodactyl yang sudah ada tanpa mengubahnya.
7. Mengatur MySQL, environment aplikasi, permission, dan service.
8. Melakukan backup file/database ZY4 sebelum update dan menangani kegagalan dengan aman.

### Perintah installer remote (gerbang rilis masih tertutup)\n\nPerintah yang ditargetkan:\n\n```bash\nsudo bash <(curl -fsSL https://raw.githubusercontent.com/veruy2811/Zy4-nextptero/main/install.sh)\n```\n\nBisa dijalankan dari `/root`, `/home/<user>`, atau direktori lain. Tidak menjalankan `git clone`; installer mengunduh arsip GitHub Release bertag dan menyiapkan aplikasi di `/var/www/zy4-nextptero`. Installer terlebih dahulu mewajibkan Pterodactyl valid di `/var/www/pterodactyl`, meminta domain landing, dashboard account, dan panel Pterodactyl secara terpisah, memeriksa DNS, membuat virtual host Nginx terpisah, serta meminta sertifikat Let's Encrypt melalui Certbot untuk domain landing dan account. Backup privat dibuat sebelum update.\n\nScript sengaja menolak instalasi sampai release ditandai siap produksi melalui file `.zy4-release-ready`. File penanda ini hanya boleh dimasukkan setelah aplikasi, installer, migrasi, dan deployment lulus CI serta QA produksi.\n\n### Pratinjau pengembangan

```bash
git clone https://github.com/veruy2811/Zy4-nextptero.git
cd Zy4-nextptero
composer install
cp .env.example .env
php artisan key:generate
php artisan serve
```

Perintah ini hanya untuk pratinjau pengembangan lokal. Belum mengatur Nginx, domain produksi, Certbot, database produksi, autentikasi, billing, maupun integrasi API Pterodactyl.

### Keamanan

- Jangan commit secret, API credential, password database, data bisnis QRIS, atau bukti pembayaran.
- Bukti pembayaran harus disimpan di luar web root publik dan hanya dapat diakses setelah otorisasi.
- Penambahan saldo harus dilakukan di server dalam transaksi database dan dilindungi dari ACC ganda.
- Gunakan API credential Pterodactyl dengan hak akses minimum dan lindungi akun admin.

---

## License

License will be specified before the first public release.
