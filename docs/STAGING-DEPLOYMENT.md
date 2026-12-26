# Deployment Staging ZY4 NextPtero

Dokumen ini khusus untuk VPS staging yang terpisah dari produksi. Mode staging memakai source branch `main` dan **tidak membuka release gate produksi**.

## Perilaku dan batas keselamatan

- Jalankan hanya pada VPS staging yang memang disediakan untuk pengujian.
- Aplikasi dipasang di `/var/www/zy4-nextptero`; direktori Pterodactyl `/var/www/pterodactyl` tidak ditimpa.
- Database staging menggunakan nama default `zy4_nextptero_staging` dan user `zy4_nextptero_staging`.
- `.env` menggunakan `APP_ENV=staging`.
- Jika direktori aplikasi sudah ada, mode staging menolak menimpa aplikasi yang bukan `APP_ENV=staging` atau memakai database selain database staging.
- Installer menolak `/var/www/zy4-nextptero` jika berupa symbolic link, serta menolak domain landing/account yang sudah dipakai vhost Nginx lain.
- Batas PHP staging ditulis ke `public/.user.ini`; konfigurasi PHP-FPM global yang juga dipakai Pterodactyl tidak diubah oleh mode staging.
- Nama database dan user staging dikunci ke `zy4_nextptero_staging`; nama database Pterodactyl dibaca dan dibandingkan sebelum perubahan.
- Mode produksi tetap memerlukan GitHub Release resmi dan file `.zy4-release-ready`.
- Mode staging tetap membuat vhost landing/account, mengatur PHP-FPM, scheduler, dan sertifikat untuk domain yang dimasukkan. Karena itu, gunakan domain yang memang diarahkan ke VPS staging.
- Installer meminta konfirmasi eksplisit dengan mengetik `DEPLOY-STAGING` sebelum mengunduh source dan melakukan perubahan deployment.

## Prasyarat

Ikuti prasyarat pada `docs/PRODUCTION-ACCEPTANCE.md`, tetapi gunakan kredensial dan sumber daya uji:
- API key Pterodactyl khusus staging dengan izin minimum yang diperlukan.
- Akun Pterodactyl pelanggan uji.
- SMTP sandbox/test inbox; jangan gunakan kredensial SMTP produksi bila email uji dapat terkirim ke pelanggan.
- QRIS/payment mode nonaktif atau simulasi; jangan lakukan transaksi uang sungguhan.
- Backup VPS, database, dan konfigurasi Nginx sebelum deployment.
- Jika update staging gagal setelah database disentuh, rollback mengosongkan schema target lalu memulihkannya dari dump sebelum update; tetap verifikasi tabel dan data hasil restore.

## Jalankan mode staging

Dari shell root VPS staging:

```bash
bash <(curl -fsSL https://raw.githubusercontent.com/veruy2811/Zy4-nextptero/main/install.sh) --staging
```

Masukkan domain landing, account, dan panel Pterodactyl yang diarahkan ke VPS staging. Saat installer meminta persetujuan, ketik:

```text
DEPLOY-STAGING
```

Installer akan meminta konfigurasi database dan SMTP. Gunakan database staging yang terpisah serta SMTP sandbox. Simpan seluruh output dan log installer untuk bukti acceptance.

## Setelah deployment

1. Pastikan `APP_ENV=staging` dan `DB_DATABASE=zy4_nextptero_staging` pada `/var/www/zy4-nextptero/.env`.
2. Pastikan `nginx -t` sukses dan `systemctl is-active php8.3-fpm nginx cron` aktif.
3. Pastikan panel Pterodactyl asli tetap dapat dibuka dan vhost-nya tidak berubah.
4. Jalankan checklist `docs/PRODUCTION-ACCEPTANCE.md` memakai akun, saldo, server, dan bukti pembayaran uji.
5. Catat hasil, log, dan bukti backup/rollback. Perbaiki kegagalan lalu ulangi pengujian.

**Jangan** membuat `.zy4-release-ready` dari mode staging. Jangan menganggap CI sukses sebagai pengganti acceptance test di VPS. Release produksi hanya dapat dibuka setelah seluruh checklist wajib disetujui.
