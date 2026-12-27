#!/usr/bin/env bash
set -Eeuo pipefail
umask 027
IFS=$'\n\t'

# ZY4 NextPtero remote installer.
# Run: bash <(curl -fsSL https://raw.githubusercontent.com/veruy2811/Zy4-nextptero/main/install.sh)
# This installer intentionally consumes a published GitHub Release archive (not git clone).

readonly REPO="veruy2811/Zy4-nextptero"
DEPLOYMENT_MODE="production"
ACTION="menu"
UPDATE_MODE=0
if [[ "${1:-}" == "--staging" && "$#" -eq 1 ]]; then DEPLOYMENT_MODE="staging"; ACTION="install"
elif [[ "${1:-}" == "--update" && "$#" -eq 1 ]]; then ACTION="update"; UPDATE_MODE=1
elif [[ "${1:-}" == "--uninstall" && "$#" -eq 1 ]]; then ACTION="uninstall"
elif [[ "$#" -gt 0 ]]; then printf "[ERROR] Argumen tidak dikenal.\n" >&2; exit 2; fi
if [[ "$DEPLOYMENT_MODE" == "staging" ]]; then
  DB_NAME="zy4_nextptero_staging"; DB_USER="zy4_nextptero_staging"; APP_ENV_VALUE="staging"; SOURCE_BRANCH="ui/modern-redesign"; SOURCE_ARCHIVE_URL=""
else
  DB_NAME="zy4_nextptero"; DB_USER="zy4_nextptero"; APP_ENV_VALUE="production"; SOURCE_ARCHIVE_URL=""
fi
readonly PTERO_DIR="/var/www/pterodactyl"
readonly APP_DIR="/var/www/zy4-nextptero"
readonly BACKUP_DIR="/var/backups/zy4-nextptero"
readonly NGINX_AVAILABLE="/etc/nginx/sites-available"
readonly NGINX_ENABLED="/etc/nginx/sites-enabled"
WORK_DIR="$(mktemp -d -t zy4-install.XXXXXX)"
readonly WORK_DIR
readonly LOG_FILE="/var/log/zy4-nextptero-install.log"

LANDING_DOMAIN=""
ACCOUNT_DOMAIN=""
PTERODACTYL_DOMAIN=""
DB_PASSWORD=""
BACKUP_PATH=""
OLD_DIR=""
STAGE_DIR=""
NGINX_BACKUP=""
NGINX_TOUCHED=0
APP_DEPLOYED=0
DB_TOUCHED=0
DB_USER_CREATED=0
DB_EXISTED=0
DB_BACKUP_NAME=""
CRON_TOUCHED=0
CRON_EXISTED=0
PHP_INI_TOUCHED=0
PHP_INI_FILE=""
PHP_INI_SERVICE=""
CRON_FILE="/etc/cron.d/zy4-nextptero"

say(){ printf '\n\033[1;36m[ZY4]\033[0m %s\n' "$*"; }
warn(){ printf '\n\033[1;33m[WARN]\033[0m %s\n' "$*" >&2; }
die(){ printf '\n\033[1;31m[ERROR]\033[0m %s\n' "$*" >&2; exit 1; }
need(){ command -v "$1" >/dev/null 2>&1 || die "Perintah '$1' tidak ditemukan."; }
valid_domain(){
  local d="$1"
  [[ "$d" =~ ^([a-zA-Z0-9]([a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?\.)+[a-zA-Z]{2,63}$ ]]
}

read_app_env() {
  local key="$1"
  awk -F= -v key="$key" '$1==key{sub(/^[^=]*=/,"");gsub(/^"|"$/,"");print;exit}' "$APP_DIR/.env"
}
uninstall_zy4() {
  say "Memeriksa kepemilikan instalasi ZY4..."
  [[ ! -L "$APP_DIR" && -d "$APP_DIR" && -f "$APP_DIR/.env" && -f "$APP_DIR/composer.json" ]] || die "Instalasi ZY4 lengkap tidak ditemukan atau berupa symlink; tidak ada yang dihapus."
  [[ ! -L "$BACKUP_DIR" ]] || die "Direktori backup ZY4 berupa symlink; menolak menghapus target yang tidak dikenal."
  need mysql
  grep -q '"name"[[:space:]]*:[[:space:]]*"zy4/nextptero"' "$APP_DIR/composer.json" || die "Identitas aplikasi tidak cocok; menolak uninstall."
  local app_env db_name db_user ptero_db ptero_user landing account host grants line item conf
  app_env="$(read_app_env APP_ENV)"; db_name="$(read_app_env DB_DATABASE)"; db_user="$(read_app_env DB_USERNAME)"
  landing="$(read_app_env LANDING_DOMAIN)"; account="$(read_app_env ACCOUNT_DOMAIN)"
  ptero_db="$(awk -F= '$1=="DB_DATABASE"{sub(/^[^=]*=/,"");gsub(/^"|"$/,"");print;exit}' "$PTERO_DIR/.env")"
  ptero_user="$(awk -F= '$1=="DB_USERNAME"{sub(/^[^=]*=/,"");gsub(/^"|"$/,"");print;exit}' "$PTERO_DIR/.env")"
  [[ "$app_env" == staging || "$app_env" == production ]] || die "APP_ENV tidak dikenal."
  [[ "$db_name" =~ ^[A-Za-z0-9_]+$ && "$db_user" =~ ^[A-Za-z0-9_]+$ ]] || die "DB_DATABASE/DB_USERNAME tidak valid."
  [[ -n "$ptero_db" && "$db_name" != "$ptero_db" && -n "$ptero_user" && "$db_user" != "$ptero_user" ]] || die "Database/user sama dengan atau tidak dapat dibedakan dari database/user Pterodactyl."
  valid_domain "$landing" && valid_domain "$account" && [[ "$landing" != "$account" ]] || die "Domain ZY4 tidak valid."
  printf '\nAkan dihapus: aplikasi %s, database %s, user %s, vhost ZY4, cron ZY4, dan backup ZY4.\n' "$APP_DIR" "$db_name" "$db_user"
  warn "Pterodactyl, database/user Pterodactyl, vhost panel, SSL db/node/panel, dan konfigurasi global PHP akan dikembalikan dari backup awal bila tersedia."
  read -r -p "Ketik UNINSTALL-ZY4 untuk konfirmasi: " confirm
  [[ "$confirm" == UNINSTALL-ZY4 ]] || die "Dibatalkan; tidak ada resource yang dihapus."

  for item in landing account; do
    conf="$NGINX_AVAILABLE/zy4-nextptero-$item.conf"
    [[ ! -f "$conf" ]] || grep -Fq "root $APP_DIR/public;" "$conf" || die "Vhost $conf tidak terbukti milik ZY4."
    if [[ -L "$NGINX_ENABLED/zy4-nextptero-$item.conf" ]]; then
      [[ "$(readlink -f "$NGINX_ENABLED/zy4-nextptero-$item.conf")" == "$conf" ]] || die "Symlink vhost $item bukan target ZY4."
    fi
  done
  if [[ -f "$CRON_FILE" ]]; then
    grep -Fq "cd $APP_DIR &&" "$CRON_FILE" || die "Cron tidak terbukti milik ZY4."
  fi
  for host in localhost 127.0.0.1; do
    if mysql -Nse "SELECT COUNT(*) FROM mysql.user WHERE User='$db_user' AND Host='$host'" | grep -qx 1; then
      grants="$(mysql -Nse "SHOW GRANTS FOR '$db_user'@'$host'")" || die "Tidak dapat memverifikasi grants user DB."
      while IFS= read -r line; do
        [[ "$line" == *"GRANT USAGE ON *.*"* ]] && continue
        [[ "$line" == *"ON \`$db_name\`.*"* ]] || die "User DB memiliki akses di luar database ZY4; menolak menghapus user."
      done <<< "$grants"
    fi
  done
  mysql -e "DROP DATABASE IF EXISTS \`$db_name\`; DROP USER IF EXISTS '$db_user'@'localhost'; DROP USER IF EXISTS '$db_user'@'127.0.0.1'; FLUSH PRIVILEGES;"
  for item in landing account; do
    conf="$NGINX_AVAILABLE/zy4-nextptero-$item.conf"
    if [[ -f "$conf" ]]; then
      grep -Fq "root $APP_DIR/public;" "$conf" || die "Vhost $conf tidak terbukti milik ZY4."
      rm -f "$NGINX_ENABLED/zy4-nextptero-$item.conf" "$conf"
    fi
  done
  [[ ! -f "$CRON_FILE" ]] || rm -f "$CRON_FILE"
  nginx -t || die "Konfigurasi Nginx tidak valid setelah pembersihan."
  systemctl reload nginx
  if [[ -f /var/lib/zy4-nextptero/ssl-ownership ]] && command -v certbot >/dev/null 2>&1; then
    while IFS= read -r cert_name; do
      case "$cert_name" in "$landing"|"$account") certbot delete --cert-name "$cert_name" --non-interactive || warn "Gagal menghapus sertifikat $cert_name.";; esac
    done < /var/lib/zy4-nextptero/ssl-ownership
  else
    warn "SSL landing/account dipertahankan karena kepemilikannya belum tercatat oleh installer."
  fi
  local original_php_backup
  original_php_backup="$(find "$BACKUP_DIR" -mindepth 2 -maxdepth 2 -type f -name php-fpm.ini -printf '%h\\n' 2>/dev/null | sort | head -n1)/php-fpm.ini"
  if [[ -f "$original_php_backup" ]]; then
    cp -a "$original_php_backup" /etc/php/8.3/fpm/php.ini
    systemctl reload php8.3-fpm || warn "PHP-FPM perlu direload manual setelah restore konfigurasi."
    say "Konfigurasi PHP-FPM global dikembalikan ke backup sebelum instalasi pertama."
  fi
  rm -rf -- "$APP_DIR" "$BACKUP_DIR" /var/lib/zy4-nextptero
  say "Uninstall ZY4 selesai. Pterodactyl tetap dipertahankan."
}

cleanup(){
  local status=$?
  if [[ "$status" -ne 0 ]]; then
    warn "Installer berhenti dengan status $status. Log: $LOG_FILE"
    if [[ "$DB_USER_CREATED" -eq 1 && -n "$DB_USER" ]]; then
      mysql -e "DROP USER IF EXISTS '$DB_USER'@'localhost'; DROP USER IF EXISTS '$DB_USER'@'127.0.0.1'; FLUSH PRIVILEGES;" || warn "User database staging gagal dibersihkan saat rollback."
    fi
    if [[ "$DB_TOUCHED" -eq 1 ]]; then
      if [[ "$DB_EXISTED" -eq 1 && -f "$BACKUP_PATH/database.sql" && -n "$DB_BACKUP_NAME" ]]; then
        mysql -e "DROP DATABASE IF EXISTS \`$DB_BACKUP_NAME\`; CREATE DATABASE \`$DB_BACKUP_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" && mysql "$DB_BACKUP_NAME" < "$BACKUP_PATH/database.sql" || warn "Database rollback otomatis gagal; restore manual diperlukan."
      elif [[ "$DB_EXISTED" -eq 0 && -n "$DB_NAME" ]]; then
        mysql -e "DROP DATABASE IF EXISTS \`$DB_NAME\`;" || warn "Database baru gagal dibersihkan saat rollback."
      fi
    fi
    if [[ -n "$OLD_DIR" && -d "$OLD_DIR" ]]; then
      rm -rf "$APP_DIR"
      mv "$OLD_DIR" "$APP_DIR"
      warn "Source aplikasi lama dipulihkan."
    elif [[ "$APP_DEPLOYED" -eq 1 ]]; then
      rm -rf "$APP_DIR"
      warn "Source aplikasi baru dibersihkan saat rollback."
    fi
    if [[ "$PHP_INI_TOUCHED" -eq 1 && -f "$BACKUP_PATH/php-fpm.ini" && -n "$PHP_INI_FILE" ]]; then
      cp -a "$BACKUP_PATH/php-fpm.ini" "$PHP_INI_FILE"
      systemctl reload "$PHP_INI_SERVICE" >/dev/null 2>&1 || warn "PHP-FPM rollback perlu diperiksa manual."
    fi
    if [[ "$CRON_TOUCHED" -eq 1 ]]; then
      if [[ "$CRON_EXISTED" -eq 1 && -f "$BACKUP_PATH/cron.zy4-nextptero" ]]; then
        cp "$BACKUP_PATH/cron.zy4-nextptero" "$CRON_FILE"
      else
        rm -f "$CRON_FILE"
      fi
      command -v systemctl >/dev/null 2>&1 && systemctl reload cron >/dev/null 2>&1 || true
    fi
    if [[ "$NGINX_TOUCHED" -eq 1 && -n "$NGINX_BACKUP" && -d "$NGINX_BACKUP" ]]; then
      for item in landing account; do
        if [[ -f "$NGINX_BACKUP/zy4-nextptero-$item.conf" ]]; then
          cp "$NGINX_BACKUP/zy4-nextptero-$item.conf" "$NGINX_AVAILABLE/zy4-nextptero-$item.conf"
          ln -sfn "$NGINX_AVAILABLE/zy4-nextptero-$item.conf" "$NGINX_ENABLED/zy4-nextptero-$item.conf"
        else
          rm -f "$NGINX_ENABLED/zy4-nextptero-$item.conf" "$NGINX_AVAILABLE/zy4-nextptero-$item.conf"
        fi
      done
      nginx -t && systemctl reload nginx || warn "Nginx rollback perlu diperiksa manual."
    fi
    if [[ "$NGINX_TOUCHED" -eq 1 ]]; then
      warn "Perubahan Nginx mungkin sudah dibuat. Periksa konfigurasi sebelum menjalankan ulang."
    fi
    if [[ -n "$BACKUP_PATH" ]]; then
      warn "Backup sebelum perubahan: $BACKUP_PATH"
    fi
  fi
  [[ -z "$STAGE_DIR" || ! -d "$STAGE_DIR" ]] || rm -rf "$STAGE_DIR"
  rm -rf "$WORK_DIR"
  exit "$status"
}
trap cleanup EXIT

[[ $EUID -eq 0 ]] || die "Jalankan sebagai root: sudo bash <(curl -fsSL https://raw.githubusercontent.com/$REPO/main/install.sh)"
if [[ "$ACTION" == menu ]]; then
  printf '\n=== ZY4 NextPtero ===\n1) Install\n2) Update\n3) Uninstall\n'
  read -r -p "Pilih [1-3]: " choice
  case "$choice" in 1) ACTION=install;; 2) ACTION=update; UPDATE_MODE=1;; 3) ACTION=uninstall;; *) die "Pilihan tidak valid.";; esac
fi
if [[ "$ACTION" == update ]]; then
  [[ ! -L "$APP_DIR" && -d "$APP_DIR" && -f "$APP_DIR/.env" && -f "$APP_DIR/artisan" ]] || die "Instalasi ZY4 yang valid tidak ditemukan di $APP_DIR. Jalankan Install terlebih dahulu."
  EXISTING_APP_ENV="$(read_app_env APP_ENV)"
  case "$EXISTING_APP_ENV" in
    staging) DEPLOYMENT_MODE="staging"; APP_ENV_VALUE="staging"; SOURCE_BRANCH="ui/modern-redesign"; SOURCE_ARCHIVE_URL="" ;;
    production) DEPLOYMENT_MODE="production"; APP_ENV_VALUE="production"; SOURCE_ARCHIVE_URL="" ;;
    *) die "APP_ENV instalasi lama tidak dikenal; update dibatalkan." ;;
  esac
  DB_NAME="$(read_app_env DB_DATABASE)"
  DB_USER="$(read_app_env DB_USERNAME)"
  [[ -n "$DB_NAME" && -n "$DB_USER" ]] || die "DB_DATABASE/DB_USERNAME tidak ditemukan di .env; update dibatalkan."
  PTERO_DB_NAME="$(awk -F= '$1=="DB_DATABASE"{sub(/^[^=]*=/,"");gsub(/^"|"$/,"");print;exit}' "$PTERO_DIR/.env")"
  PTERO_DB_USER="$(awk -F= '$1=="DB_USERNAME"{sub(/^[^=]*=/,"");gsub(/^"|"$/,"");print;exit}' "$PTERO_DIR/.env")"
  [[ "$DB_NAME" != "$PTERO_DB_NAME" ]] && [[ "$DB_USER" != "$PTERO_DB_USER" ]] || die "Database/user ZY4 sama dengan database/user Pterodactyl; update ditolak demi proteksi panel."
  ACTION=install
  say "Mode UPDATE aktif: database $DB_NAME dan user $DB_USER akan dipertahankan."
fi
if [[ "$ACTION" == uninstall ]]; then
  mkdir -p "$(dirname "$LOG_FILE")"
  exec > >(tee -a "$LOG_FILE") 2>&1
  [[ -f "$PTERO_DIR/.env" ]] || die "Pterodactyl tidak ditemukan untuk verifikasi proteksi."
  uninstall_zy4
  exit 0
fi
mkdir -p "$(dirname "$LOG_FILE")"
exec > >(tee -a "$LOG_FILE") 2>&1

say "ZY4 NextPtero installer — preflight"
[[ -d "$PTERO_DIR" ]] || die "Pterodactyl wajib sudah terpasang di $PTERO_DIR. Instalasi dibatalkan."
[[ -f "$PTERO_DIR/artisan" && -f "$PTERO_DIR/composer.json" && -f "$PTERO_DIR/.env" ]] || die "$PTERO_DIR bukan instalasi Pterodactyl Laravel yang valid (artisan/composer.json/.env tidak lengkap)."
grep -q '"name"[[:space:]]*:[[:space:]]*"pterodactyl/panel"' "$PTERO_DIR/composer.json" || die "composer.json tidak mengidentifikasi pterodactyl/panel."
[[ -d "$PTERO_DIR/storage" && -d "$PTERO_DIR/bootstrap" ]] || die "Struktur instalasi Pterodactyl tidak lengkap."

[[ -f /etc/os-release ]] || die "OS tidak dikenali."
. /etc/os-release
case "${ID:-}" in ubuntu|debian) ;; *) die "Installer saat ini mendukung Ubuntu/Debian. OS terdeteksi: ${PRETTY_NAME:-unknown}";; esac

for c in curl tar awk grep sed openssl mysqldump getent; do need "$c"; done
[[ -d "$NGINX_AVAILABLE" && -d "$NGINX_ENABLED" ]] || die "Nginx belum terpasang atau layout sites-available/sites-enabled tidak ditemukan."
command -v nginx >/dev/null 2>&1 || die "Nginx belum terpasang."
command -v php8.3 >/dev/null 2>&1 || die "PHP CLI 8.3 belum terpasang (php8.3)."
PHP_BIN="$(command -v php8.3)"
"$PHP_BIN" -r 'exit(PHP_VERSION_ID >= 80300 && PHP_VERSION_ID < 80400 ? 0 : 1);' || die "ZY4 deployment mewajibkan PHP CLI 8.3."
command -v mysql >/dev/null 2>&1 || die "MySQL/MariaDB client tidak ditemukan."
command -v composer >/dev/null 2>&1 || die "Composer tidak ditemukan."
"$PHP_BIN" "$(command -v composer)" --version | grep -Eq "Composer version 2\\." || die "Composer 2.x diperlukan."
FPM_SOCKET="/run/php/php8.3-fpm.sock"
[[ -S "$FPM_SOCKET" ]] || die "Socket PHP 8.3-FPM tidak ditemukan: $FPM_SOCKET"
[[ -f "/etc/php/8.3/fpm/php.ini" ]] || die "Konfigurasi PHP 8.3-FPM tidak ditemukan."

PHP_INI_FILE="/etc/php/8.3/fpm/php.ini"
PHP_INI_SERVICE="php8.3-fpm"
[[ -f "$PHP_INI_FILE" ]] || die "Konfigurasi PHP-FPM tidak ditemukan: $PHP_INI_FILE"
systemctl is-active --quiet "$PHP_INI_SERVICE" || die "Service $PHP_INI_SERVICE tidak aktif."

PTERO_VERSION="$("$PHP_BIN" -r 'require "'"$PTERO_DIR"'/vendor/autoload.php"; echo defined("PTERODACTYL_VERSION") ? PTERODACTYL_VERSION : "";' 2>/dev/null || true)"
PTERO_LARAVEL_VERSION="$("$PHP_BIN" -r '$j=json_decode(file_get_contents($argv[1]),true); foreach (($j["packages"] ?? []) as $p) { if (($p["name"] ?? "") === "laravel/framework") { echo ltrim($p["version"] ?? "", "v"); break; } }' "$PTERO_DIR/composer.lock" 2>/dev/null || true)"
[[ -n "$PTERO_LARAVEL_VERSION" ]] || die "Tidak dapat mendeteksi versi Laravel/Pterodactyl dari composer.lock."
PTERO_LARAVEL_MAJOR="${PTERO_LARAVEL_VERSION%%.*}"
[[ "$PTERO_LARAVEL_MAJOR" =~ ^[0-9]+$ && "$PTERO_LARAVEL_MAJOR" -ge 8 && "$PTERO_LARAVEL_MAJOR" -lt 13 ]] || die "Panel terdeteksi memakai Laravel $PTERO_LARAVEL_VERSION. Installer ini hanya mendukung Pterodactyl 1.x (Laravel 8-12); Pterodactyl 2.x tidak didukung."
if [[ -z "$PTERO_VERSION" ]]; then PTERO_VERSION="1.x (Laravel $PTERO_LARAVEL_VERSION)"; fi
say "Pterodactyl terdeteksi: $PTERO_VERSION; framework Laravel $PTERO_LARAVEL_VERSION."
say "Installer tidak akan mengubah file inti Pterodactyl."

if [[ -L "$APP_DIR" ]]; then
  die "$APP_DIR adalah symbolic link; installer menolak target direktori yang tidak eksplisit."
fi
if [[ -e "$APP_DIR" ]]; then
  [[ -d "$APP_DIR" && -f "$APP_DIR/artisan" && -f "$APP_DIR/.env" ]] || die "$APP_DIR sudah ada tetapi bukan instalasi ZY4 lengkap (.env/artisan wajib ada)."
  warn "Direktori aplikasi sudah ada. Mode update akan membuat backup sebelum mengganti source."
  if [[ -f "$APP_DIR/.env" ]]; then
    EXISTING_APP_ENV="$(grep -m1 '^APP_ENV=' "$APP_DIR/.env" | cut -d= -f2- | tr -d '"' || true)"
    if [[ "$DEPLOYMENT_MODE" == "staging" && "$EXISTING_APP_ENV" != "staging" ]]; then die "Direktori aplikasi bukan instalasi staging; menolak menimpa aplikasi non-staging."; fi
    if [[ "$DEPLOYMENT_MODE" == "production" && "$EXISTING_APP_ENV" == "staging" ]]; then die "Direktori berisi instalasi staging; pisahkan sebelum instalasi produksi."; fi
    DB_NAME="$(grep '^DB_DATABASE=' "$APP_DIR/.env" | head -n1 | cut -d= -f2- | tr -d '"' || echo "$DB_NAME")"
    DB_USER="$(grep '^DB_USERNAME=' "$APP_DIR/.env" | head -n1 | cut -d= -f2- | tr -d '"' || echo "$DB_USER")"
    if [[ "$DEPLOYMENT_MODE" == "staging" && "$DB_NAME" != "zy4_nextptero_staging" ]]; then die "Database aplikasi existing bukan database staging. Menolak melanjutkan."; fi
  fi
fi

LANDING_DOMAIN_DEFAULT=""; ACCOUNT_DOMAIN_DEFAULT=""; PTERODACTYL_DOMAIN_DEFAULT=""
if [[ "$UPDATE_MODE" -eq 1 ]]; then
  LANDING_DOMAIN_DEFAULT="$(read_app_env LANDING_DOMAIN)"
  ACCOUNT_DOMAIN_DEFAULT="$(read_app_env ACCOUNT_DOMAIN)"
  PTERODACTYL_DOMAIN_DEFAULT="$(read_app_env PTERODACTYL_DOMAIN)"
fi
read -r -p "Domain landing page [${LANDING_DOMAIN_DEFAULT:-contoh: zy4next.com}]: " input; LANDING_DOMAIN="${input:-$LANDING_DOMAIN_DEFAULT}"
read -r -p "Domain dashboard custom customer/admin [${ACCOUNT_DOMAIN_DEFAULT:-contoh: account.zy4next.com}]: " input; ACCOUNT_DOMAIN="${input:-$ACCOUNT_DOMAIN_DEFAULT}"
read -r -p "Domain panel Pterodactyl asli [${PTERODACTYL_DOMAIN_DEFAULT:-contoh: panel.zy4next.com}]: " input; PTERODACTYL_DOMAIN="${input:-$PTERODACTYL_DOMAIN_DEFAULT}"
for domain in "$LANDING_DOMAIN" "$ACCOUNT_DOMAIN" "$PTERODACTYL_DOMAIN"; do
  valid_domain "$domain" || die "Format domain tidak valid: $domain"
done
[[ "$LANDING_DOMAIN" != "$ACCOUNT_DOMAIN" && "$LANDING_DOMAIN" != "$PTERODACTYL_DOMAIN" && "$ACCOUNT_DOMAIN" != "$PTERODACTYL_DOMAIN" ]] || die "Ketiga domain harus berbeda."

# Never claim a hostname already served by an unrelated Nginx virtual host.
for domain in "$LANDING_DOMAIN" "$ACCOUNT_DOMAIN"; do
  for conf in "$NGINX_AVAILABLE"/*.conf "$NGINX_ENABLED"/*; do
    [[ -f "$conf" ]] || continue
    conf_real="$(readlink -f "$conf" 2>/dev/null || printf '%s' "$conf")"
    case "$conf_real" in
      "$NGINX_AVAILABLE/zy4-nextptero-landing.conf"|"$NGINX_AVAILABLE/zy4-nextptero-account.conf") continue ;;
    esac
    if grep -Eq "server_name[^;]*([[:space:]]|^)$domain([[:space:]]|;)" "$conf"; then
      die "Domain $domain sudah dipakai konfigurasi Nginx lain ($conf). Installer tidak akan menimpa vhost tersebut."
    fi
  done
done

say "Memeriksa DNS domain..."
SERVER_IPV4="$(curl -4fsS --max-time 8 https://api.ipify.org 2>/dev/null || true)"
[[ -n "$SERVER_IPV4" ]] || die "Tidak dapat mendeteksi IPv4 publik server. Periksa koneksi internet."
for domain in "$LANDING_DOMAIN" "$ACCOUNT_DOMAIN" "$PTERODACTYL_DOMAIN"; do
  resolved="$(getent ahostsv4 "$domain" | awk '{print $1}' | sort -u || true)"
  [[ -n "$resolved" ]] || die "DNS A untuk $domain belum ter-resolve."
  grep -Fxq "$SERVER_IPV4" <<<"$resolved" || die "$domain tidak mengarah ke IPv4 server ($SERVER_IPV4). Hasil: $resolved"
done
PTERO_VHOST_FOUND=0
for conf in "$NGINX_AVAILABLE"/*.conf "$NGINX_ENABLED"/*; do
  [[ -f "$conf" ]] || continue
  if grep -Eq "root[[:space:]]+$PTERO_DIR/public([;[:space:]]|$)" "$conf" && grep -Eq "server_name[^;]*[[:space:]]$PTERODACTYL_DOMAIN([[:space:]]|;)" "$conf"; then
    PTERO_VHOST_FOUND=1
    break
  fi
done
[[ "$PTERO_VHOST_FOUND" -eq 1 ]] || die "Tidak ditemukan Nginx vhost Pterodactyl untuk $PTERODACTYL_DOMAIN dengan root $PTERO_DIR/public. Installer tidak akan membuat atau mengubah vhost Pterodactyl."
curl -fsSI --max-time 15 "https://$PTERODACTYL_DOMAIN" >/dev/null || die "Panel Pterodactyl $PTERODACTYL_DOMAIN belum merespons HTTPS. Perbaiki vhost/SSL Pterodactyl terlebih dahulu."
say "Ketiga DNS mengarah ke $SERVER_IPV4; vhost dan HTTPS Pterodactyl terdeteksi."

say "Mengambil metadata GitHub Release..."
if [[ "$DEPLOYMENT_MODE" == "production" ]]; then
  release_json="$(curl -fsSL --retry 3 "https://api.github.com/repos/$REPO/releases/latest")" || die "Belum ada GitHub Release yang dipublikasikan atau GitHub API tidak dapat diakses."
  release_tag="$(printf '%s' "$release_json" | "$PHP_BIN" -r '$j=json_decode(stream_get_contents(STDIN),true); echo $j["tag_name"] ?? "";')"
  [[ -n "$release_tag" ]] || die "GitHub belum memiliki release stabil. Installer tidak akan memasang branch main yang belum dirilis."
  SOURCE_ARCHIVE_URL="https://github.com/$REPO/archive/refs/tags/$release_tag.tar.gz"
  say "Release terpilih: $release_tag"
else
  SOURCE_BRANCH="${SOURCE_BRANCH:-ui/modern-redesign}"
  say "MODE STAGING: mengambil source branch $SOURCE_BRANCH; release gate produksi tetap tertutup."
  read -r -p "Ketik DEPLOY-STAGING untuk menyetujui deployment staging: " staging_confirmation
  [[ "$staging_confirmation" == "DEPLOY-STAGING" ]] || die "Konfirmasi staging tidak cocok. Tidak ada perubahan dilakukan."
  branch_ref="$(curl -fsSL --retry 3 "https://api.github.com/repos/$REPO/git/ref/heads/${SOURCE_BRANCH//\//%2F}")" || die "Gagal membaca ref source staging dari GitHub."
  SOURCE_COMMIT="$(printf '%s' "$branch_ref" | "$PHP_BIN" -r '$j=json_decode(stream_get_contents(STDIN),true); echo $j["object"]["sha"] ?? "";')"
  [[ "$SOURCE_COMMIT" =~ ^[a-f0-9]{40}$ ]] || die "Commit source staging dari GitHub tidak valid."
  SOURCE_ARCHIVE_URL="https://codeload.github.com/$REPO/tar.gz/$SOURCE_COMMIT"
  say "Source staging terkunci pada commit $SOURCE_COMMIT."
fi
curl -fL --retry 3 "$SOURCE_ARCHIVE_URL" -o "$WORK_DIR/source.tar.gz" || die "Gagal mengunduh source."
mkdir -p "$WORK_DIR/source"
tar -xzf "$WORK_DIR/source.tar.gz" -C "$WORK_DIR/source" --strip-components=1
[[ -f "$WORK_DIR/source/composer.json" && -f "$WORK_DIR/source/artisan" ]] || die "Arsip release tidak memiliki source Laravel yang valid."
if [[ "$DEPLOYMENT_MODE" == "staging" ]]; then
  for required_file in routes/web.php resources/views/panel.blade.php resources/views/partials/customer-sidebar.blade.php resources/views/admin/dashboard.blade.php; do
    [[ -s "$WORK_DIR/source/$required_file" ]] || die "Source staging $SOURCE_COMMIT tidak lengkap: $required_file tidak ditemukan. Instalasi dibatalkan sebelum mengganti aplikasi."
  done
  printf '%s\n' "$SOURCE_COMMIT" > "$WORK_DIR/source/.zy4-source-commit"
fi
if [[ "$DEPLOYMENT_MODE" == "production" ]]; then
  [[ -f "$WORK_DIR/source/.zy4-release-ready" ]] || die "Release ini belum ditandai siap instalasi produksi (.zy4-release-ready tidak ditemukan)."
fi
grep -q '"name"[[:space:]]*:[[:space:]]*"zy4/nextptero"' "$WORK_DIR/source/composer.json" || die "Arsip bukan paket ZY4 NextPtero."

say "Memeriksa dependency release..."
"$PHP_BIN" -r '$j=json_decode(file_get_contents($argv[1]),true); exit(isset($j["require"]["laravel/framework"]) ? 0 : 1);' "$WORK_DIR/source/composer.json" || die "Dependency Laravel tidak ditemukan."
"$PHP_BIN" "$(command -v composer)" validate --no-check-publish "$WORK_DIR/source/composer.json" || die "composer.json release tidak valid."

say "Meminta konfigurasi database..."
if [[ "$UPDATE_MODE" -eq 1 ]]; then
  say "Database update memakai database dan user yang tersimpan; tidak akan mengganti kredensial."
else
  read -r -p "Nama database [$DB_NAME]: " input; DB_NAME="${input:-$DB_NAME}"
  read -r -p "User database [$DB_USER]: " input; DB_USER="${input:-$DB_USER}"
fi
if [[ "$DEPLOYMENT_MODE" == "staging" ]]; then
  [[ "$DB_NAME" == "zy4_nextptero_staging" ]] || die "Mode staging hanya boleh memakai database zy4_nextptero_staging."
  [[ "$DB_USER" == "zy4_nextptero_staging" ]] || die "Mode staging hanya boleh memakai user database zy4_nextptero_staging."
  PTERO_DB_NAME="$(grep -m1 '^DB_DATABASE=' "$PTERO_DIR/.env" | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//" || true)"
  [[ -n "$PTERO_DB_NAME" && "$PTERO_DB_NAME" != "$DB_NAME" ]] || die "Database staging tidak boleh sama dengan database Pterodactyl atau database Pterodactyl tidak dapat diverifikasi."
fi
[[ "$DB_NAME" =~ ^[a-zA-Z0-9_]+$ && "$DB_USER" =~ ^[a-zA-Z0-9_]+$ ]] || die "Nama database/user hanya boleh berisi huruf, angka, underscore."
if [[ -d "$APP_DIR" && -f "$APP_DIR/.env" ]]; then
  DB_PASSWORD="$(grep '^DB_PASSWORD=' "$APP_DIR/.env" | head -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' || true)"
fi
if [[ -z "$DB_PASSWORD" ]]; then
  if [[ "$UPDATE_MODE" -eq 0 ]]; then
    read -r -s -p "Password database (16-128 karakter; kosong = dibuat otomatis): " DB_PASSWORD; printf '\n'
  else
    die "DB_PASSWORD tidak ditemukan di .env; update dibatalkan demi keamanan database."
  fi
fi
if [[ -z "$DB_PASSWORD" ]]; then DB_PASSWORD="$(openssl rand -hex 24)"; say "Password database dibuat otomatis."; fi
[[ "$DB_PASSWORD" =~ ^[a-zA-Z0-9._-]{16,128}$ ]] || die "Password harus 16-128 karakter dan hanya boleh huruf, angka, titik, underscore, atau strip."
say "Meminta konfigurasi SMTP untuk verifikasi email dan reset password..."
MAIL_HOST_DEFAULT=""; MAIL_PORT_DEFAULT="587"; MAIL_USERNAME_DEFAULT=""; MAIL_PASSWORD_DEFAULT=""; MAIL_PASSWORD_KEEP=0; MAIL_SCHEME_DEFAULT="smtp"; MAIL_FROM_DEFAULT="noreply@$ACCOUNT_DOMAIN"; MAIL_FROM_NAME_DEFAULT="ZY4 Hosting"
if [[ -f "$APP_DIR/.env" ]]; then
  env_value() { local key="$1"; grep -m1 "^${key}=" "$APP_DIR/.env" 2>/dev/null | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//" || true; }
  MAIL_HOST_DEFAULT="$(env_value MAIL_HOST)"; MAIL_HOST_DEFAULT="${MAIL_HOST_DEFAULT:-}"
  MAIL_PORT_DEFAULT="$(env_value MAIL_PORT)"; MAIL_PORT_DEFAULT="${MAIL_PORT_DEFAULT:-587}"
  MAIL_USERNAME_DEFAULT="$(env_value MAIL_USERNAME)"; MAIL_PASSWORD_DEFAULT="$(env_value MAIL_PASSWORD)"
  [[ -z "$MAIL_PASSWORD_DEFAULT" ]] || MAIL_PASSWORD_KEEP=1
  MAIL_SCHEME_DEFAULT="$(env_value MAIL_SCHEME)"; MAIL_SCHEME_DEFAULT="${MAIL_SCHEME_DEFAULT:-smtp}"
  MAIL_FROM_DEFAULT="$(env_value MAIL_FROM_ADDRESS)"; MAIL_FROM_DEFAULT="${MAIL_FROM_DEFAULT:-noreply@$ACCOUNT_DOMAIN}"
  MAIL_FROM_NAME_DEFAULT="$(env_value MAIL_FROM_NAME)"; MAIL_FROM_NAME_DEFAULT="${MAIL_FROM_NAME_DEFAULT:-ZY4 Hosting}"
fi
read -r -p "SMTP host [$MAIL_HOST_DEFAULT]: " input; MAIL_HOST="${input:-$MAIL_HOST_DEFAULT}"
read -r -p "SMTP port [$MAIL_PORT_DEFAULT]: " input; MAIL_PORT="${input:-$MAIL_PORT_DEFAULT}"
[[ "$MAIL_PORT" =~ ^[0-9]{1,5}$ ]] && (( MAIL_PORT >= 1 && MAIL_PORT <= 65535 )) || die "Port SMTP harus angka 1-65535."
read -r -p "SMTP encryption (tls/ssl) [${MAIL_SCHEME_DEFAULT}]: " input; MAIL_SCHEME="${input:-$MAIL_SCHEME_DEFAULT}"
case "$MAIL_SCHEME" in tls|smtp) MAIL_SCHEME="smtp";; ssl|smtps) MAIL_SCHEME="smtps";; *) die "Enkripsi SMTP harus tls atau ssl.";; esac
read -r -p "SMTP username [$MAIL_USERNAME_DEFAULT]: " input; MAIL_USERNAME="${input:-$MAIL_USERNAME_DEFAULT}"
read -r -s -p "SMTP password (kosong = gunakan yang tersimpan): " input; printf '\n'
if [[ -n "$input" ]]; then MAIL_PASSWORD="$input"; MAIL_PASSWORD_KEEP=0; else MAIL_PASSWORD="$MAIL_PASSWORD_DEFAULT"; fi
if [[ -z "$MAIL_USERNAME" && -n "$MAIL_PASSWORD" ]]; then die "SMTP password tidak boleh diisi tanpa username."; fi
if [[ -n "$MAIL_USERNAME" && -z "$MAIL_PASSWORD" ]]; then die "SMTP password wajib diisi jika username digunakan."; fi
read -r -p "Alamat pengirim email [$MAIL_FROM_DEFAULT]: " input; MAIL_FROM_ADDRESS="${input:-$MAIL_FROM_DEFAULT}"
[[ "$MAIL_FROM_ADDRESS" =~ ^[^[:space:]@]+@[^[:space:]@]+\.[^[:space:]@]+$ ]] || die "Alamat pengirim email tidak valid."
read -r -p "Nama pengirim email [$MAIL_FROM_NAME_DEFAULT]: " input; MAIL_FROM_NAME="${input:-$MAIL_FROM_NAME_DEFAULT}"
[[ -n "$MAIL_HOST" && "$MAIL_HOST" != *[[:space:]]* ]] || die "SMTP host wajib diisi dan tidak boleh mengandung spasi."
[[ "$MAIL_HOST" =~ ^[A-Za-z0-9.-]+$ ]] || die "SMTP host tidak valid."
[[ "$MAIL_HOST" != *$'\n'* && "$MAIL_PASSWORD" != *$'\n'* && "$MAIL_USERNAME" != *$'\n'* && "$MAIL_FROM_NAME" != *$'\n'* ]] || die "Konfigurasi SMTP tidak boleh mengandung baris baru."

mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"
BACKUP_PATH="$BACKUP_DIR/zy4-$(date +%Y%m%d-%H%M%S)"
mkdir -p "$BACKUP_PATH"
chmod 700 "$BACKUP_PATH"

say "Mengatur batas upload PHP..."
if [[ "$UPDATE_MODE" -eq 1 ]]; then
  say "Mode UPDATE: konfigurasi PHP-FPM global tidak diubah."
elif [[ "$DEPLOYMENT_MODE" == "production" ]]; then
  cp -a "$PHP_INI_FILE" "$BACKUP_PATH/php-fpm.ini"
  PHP_INI_TOUCHED=1
  set_php_ini() {
    local key="$1" value="$2"
    if grep -Eq "^[;[:space:]]*${key}[[:space:]]*=" "$PHP_INI_FILE"; then
      sed -i -E "s#^[;[:space:]]*${key}[[:space:]]*=.*#${key} = ${value}#" "$PHP_INI_FILE"
    else
      printf '\n%s = %s\n' "$key" "$value" >> "$PHP_INI_FILE"
    fi
  }
  set_php_ini upload_max_filesize 128M
  set_php_ini post_max_size 132M
  set_php_ini max_execution_time 180
  set_php_ini max_input_time 180
  set_php_ini memory_limit 256M
  systemctl reload "$PHP_INI_SERVICE"
else
  say "Mode staging: batas PHP diatur khusus aplikasi melalui public/.user.ini; konfigurasi global Pterodactyl tidak disentuh."
fi
if [[ -d "$APP_DIR" ]]; then
  say "Backup aplikasi lama..."
  tar -czf "$BACKUP_PATH/application.tar.gz" -C "$(dirname "$APP_DIR")" "$(basename "$APP_DIR")"
fi

say "Memeriksa dan membackup database target..."
DB_BACKUP_NAME="$DB_NAME"
if mysql -Nse "SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME='$DB_NAME'" | grep -Fxq "$DB_NAME"; then
  DB_EXISTED=1
  mysqldump --single-transaction --routines --triggers "$DB_NAME" > "$BACKUP_PATH/database.sql" || die "Backup database target gagal; instalasi dibatalkan."
else
  DB_EXISTED=0
fi

say "Menyiapkan MySQL database dan user..."
if [[ ! -f "$APP_DIR/.env" ]]; then
  EXISTING_DB_USER_COUNT="$(mysql -Nse "SELECT COUNT(*) FROM mysql.user WHERE User='$DB_USER' AND Host IN ('localhost','127.0.0.1')")"
  [[ "$EXISTING_DB_USER_COUNT" == "0" ]] || die "User MySQL $DB_USER sudah ada. Pilih DB user lain agar kredensial layanan lain tidak tertimpa."
fi
DB_TOUCHED=1
if [[ ! -f "$APP_DIR/.env" ]]; then DB_USER_CREATED=1; fi
mysql -e "CREATE DATABASE IF NOT EXISTS $DB_NAME CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -e "CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$(printf "%s" "$DB_PASSWORD" | sed "s/'/''/g")';"
mysql -e "ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$(printf "%s" "$DB_PASSWORD" | sed "s/'/''/g")';"
mysql -e "CREATE USER IF NOT EXISTS '$DB_USER'@'127.0.0.1' IDENTIFIED BY '$(printf "%s" "$DB_PASSWORD" | sed "s/'/''/g")';"
mysql -e "ALTER USER '$DB_USER'@'127.0.0.1' IDENTIFIED BY '$(printf "%s" "$DB_PASSWORD" | sed "s/'/''/g")';"
mysql -e "GRANT ALL PRIVILEGES ON $DB_NAME.* TO '$DB_USER'@'localhost';"
mysql -e "GRANT ALL PRIVILEGES ON $DB_NAME.* TO '$DB_USER'@'127.0.0.1'; FLUSH PRIVILEGES;"

say "Memasang source ke $APP_DIR..."
STAGE_DIR="/var/www/.zy4-nextptero-stage.$$"
rm -rf "$STAGE_DIR"
mkdir -p "$STAGE_DIR"
cp -a "$WORK_DIR/source/." "$STAGE_DIR/"
if [[ -d "$APP_DIR" ]]; then
  [[ -f "$APP_DIR/.env" ]] && cp "$APP_DIR/.env" "$STAGE_DIR/.env"
  if [[ -d "$APP_DIR/storage/app" ]]; then
    mkdir -p "$STAGE_DIR/storage/app"
    cp -a "$APP_DIR/storage/app/." "$STAGE_DIR/storage/app/"
  fi
  if [[ -d "$APP_DIR/storage/logs" ]]; then
    mkdir -p "$STAGE_DIR/storage/logs"
    cp -a "$APP_DIR/storage/logs/." "$STAGE_DIR/storage/logs/"
  fi
fi
if [[ -f "$STAGE_DIR/.env" ]]; then
  cp "$STAGE_DIR/.env" "$WORK_DIR/old.env"
else
  cp "$STAGE_DIR/.env.example" "$STAGE_DIR/.env"
fi

# Preserve custom integration keys/settings on updates; only managed keys are changed.
set_env() {
  local key="$1" value="$2" file="$STAGE_DIR/.env"
  "$PHP_BIN" -r '
    $file = $argv[1];
    $key = $argv[2];
    $value = $argv[3];
    if (str_contains($value, "\n") || str_contains($value, "\r")) {
      fwrite(STDERR, "Newlines are not allowed in .env values.\n");
      exit(2);
    }
    $escaped = str_replace(["\\", "\"", chr(36)], ["\\\\", "\\\"", chr(92) . chr(36)], $value);
    $line = $key . "=\"" . $escaped . "\"";
    $content = file_get_contents($file);
    $pattern = "/^" . preg_quote($key, "/") . "=.*$/m";
    if (preg_match($pattern, $content)) {
      $content = preg_replace_callback($pattern, static fn () => $line, $content, 1);
    } else {
      $content .= (str_ends_with($content, "\n") || $content === "" ? "" : "\n") . $line . "\n";
    }
    if (file_put_contents($file, $content) === false) {
      exit(3);
    }
  ' "$file" "$key" "$value" || die "Gagal menyimpan konfigurasi $key."
}
set_env APP_NAME "ZY4 Hosting"
set_env APP_ENV "$APP_ENV_VALUE"
set_env APP_DEBUG false
set_env APP_URL "https://$ACCOUNT_DOMAIN"
set_env LANDING_DOMAIN "$LANDING_DOMAIN"
set_env ACCOUNT_DOMAIN "$ACCOUNT_DOMAIN"
set_env PTERODACTYL_DOMAIN "$PTERODACTYL_DOMAIN"
set_env APP_LOCALE id
set_env APP_FALLBACK_LOCALE en
set_env APP_MAINTENANCE_DRIVER file
set_env LOG_CHANNEL stack
set_env LOG_LEVEL warning
set_env DB_CONNECTION mysql
set_env DB_HOST 127.0.0.1
set_env DB_PORT 3306
set_env DB_DATABASE "$DB_NAME"
set_env DB_USERNAME "$DB_USER"
set_env DB_PASSWORD "$DB_PASSWORD"
set_env SESSION_DRIVER file
set_env SESSION_LIFETIME 120
set_env SESSION_ENCRYPT true
set_env CACHE_STORE file
set_env QUEUE_CONNECTION database
set_env MAIL_MAILER smtp
set_env MAIL_SCHEME "$MAIL_SCHEME"
set_env MAIL_HOST "$MAIL_HOST"
set_env MAIL_PORT "$MAIL_PORT"
set_env MAIL_USERNAME "$MAIL_USERNAME"
if [[ "$MAIL_PASSWORD_KEEP" -eq 0 ]]; then set_env MAIL_PASSWORD "$MAIL_PASSWORD"; fi
set_env MAIL_EHLO_DOMAIN "$ACCOUNT_DOMAIN"
set_env MAIL_FROM_ADDRESS "$MAIL_FROM_ADDRESS"
set_env MAIL_FROM_NAME "$MAIL_FROM_NAME"
APP_KEY="$(grep '^APP_KEY=' "$STAGE_DIR/.env" | head -n1 | cut -d= -f2- || true)"
if [[ -z "$APP_KEY" ]]; then
  APP_KEY="base64:$(openssl rand -base64 32)"
  set_env APP_KEY "$APP_KEY"
fi

mkdir -p "$STAGE_DIR/storage/framework/"{cache/data,sessions,views} "$STAGE_DIR/storage/logs" "$STAGE_DIR/bootstrap/cache"
if [[ "$DEPLOYMENT_MODE" == "staging" ]]; then
  cat > "$STAGE_DIR/public/.user.ini" <<'EOF'
upload_max_filesize=128M
post_max_size=132M
max_execution_time=180
max_input_time=180
memory_limit=256M
EOF
fi
"$PHP_BIN" "$(command -v composer)" install --working-dir="$STAGE_DIR" --no-dev --no-interaction --prefer-dist --optimize-autoloader
"$PHP_BIN" "$(command -v composer)" check-platform-reqs --working-dir="$STAGE_DIR" --no-dev
"$PHP_BIN" "$(command -v composer)" audit --working-dir="$STAGE_DIR"
[[ -f "$STAGE_DIR/vendor/autoload.php" ]] || die "Composer tidak berhasil memasang dependency."
"$PHP_BIN" "$STAGE_DIR/artisan" config:clear
"$PHP_BIN" "$STAGE_DIR/artisan" migrate --force
"$PHP_BIN" "$STAGE_DIR/artisan" zy4:admin:create --ensure

if [[ -d "$APP_DIR" ]]; then
  OLD_DIR="/var/www/.zy4-nextptero-old.$$"
  mv "$APP_DIR" "$OLD_DIR"
fi
mv "$STAGE_DIR" "$APP_DIR"
APP_DEPLOYED=1
chown -R root:www-data "$APP_DIR"
find "$APP_DIR" -type d -exec chmod 755 {} \;
find "$APP_DIR" -type f ! -name .env -exec chmod 644 {} \;
chown -R www-data:www-data "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
chmod 640 "$APP_DIR/.env"
find "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" -type d -exec chmod 750 {} \;
find "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" -type f -exec chmod 640 {} \;

if [[ "$UPDATE_MODE" -eq 0 ]]; then
say "Membuat virtual host Nginx terpisah..."
NGINX_BACKUP="$BACKUP_DIR/nginx-$(date +%Y%m%d-%H%M%S)"
mkdir -p "$NGINX_BACKUP"
for item in landing account; do
  [[ ! -f "$NGINX_AVAILABLE/zy4-nextptero-$item.conf" ]] || cp -a "$NGINX_AVAILABLE/zy4-nextptero-$item.conf" "$NGINX_BACKUP/"
done
NGINX_TOUCHED=1
for item in landing account; do
  if [[ "$item" == landing ]]; then domain="$LANDING_DOMAIN"; else domain="$ACCOUNT_DOMAIN"; fi
  cat > "$NGINX_AVAILABLE/zy4-nextptero-$item.conf" <<EOF
server {
    listen 80;
    listen [::]:80;
    server_name $domain;
    root $APP_DIR/public;
    index index.php;
    charset utf-8;
    client_max_body_size 132m;
    client_body_timeout 180s;

    add_header X-Content-Type-Options nosniff always;
    add_header X-Frame-Options DENY always;
    add_header Referrer-Policy strict-origin-when-cross-origin always;
    add_header Strict-Transport-Security "max-age=31536000" always;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php-fpm.sock;
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT \$realpath_root;
        fastcgi_read_timeout 180s;
    }

    location ~ /\. { deny all; }
}
EOF
  ln -sfn "$NGINX_AVAILABLE/zy4-nextptero-$item.conf" "$NGINX_ENABLED/zy4-nextptero-$item.conf"
done

for item in landing account; do
  sed -i "s#unix:/run/php/php-fpm.sock#unix:$FPM_SOCKET#" "$NGINX_AVAILABLE/zy4-nextptero-$item.conf"
done

nginx -t || die "Konfigurasi Nginx tidak valid. Periksa file zy4-nextptero-*."
systemctl reload nginx
else
  say "Mode UPDATE: konfigurasi Nginx yang sudah ada dipertahankan."
fi

if [[ "$UPDATE_MODE" -eq 0 ]]; then
say "Memasang SSL Certbot untuk kedua domain..."
if ! command -v certbot >/dev/null 2>&1; then
  apt-get update
  apt-get install -y certbot python3-certbot-nginx
fi
read -r -p "Email untuk notifikasi SSL Let's Encrypt: " CERTBOT_EMAIL
[[ "$CERTBOT_EMAIL" == *@*.* ]] || die "Alamat email Certbot tidak valid."
mkdir -p /var/lib/zy4-nextptero
touch /var/lib/zy4-nextptero/ssl-ownership
if [[ ! -f "/etc/letsencrypt/renewal/$LANDING_DOMAIN.conf" ]] && ! grep -Fxq "$LANDING_DOMAIN" /var/lib/zy4-nextptero/ssl-ownership; then printf '%s\n' "$LANDING_DOMAIN" >> /var/lib/zy4-nextptero/ssl-ownership; fi
if [[ ! -f "/etc/letsencrypt/renewal/$ACCOUNT_DOMAIN.conf" ]] && ! grep -Fxq "$ACCOUNT_DOMAIN" /var/lib/zy4-nextptero/ssl-ownership; then printf '%s\n' "$ACCOUNT_DOMAIN" >> /var/lib/zy4-nextptero/ssl-ownership; fi
chmod 600 /var/lib/zy4-nextptero/ssl-ownership
certbot --nginx --non-interactive --agree-tos --redirect --email "$CERTBOT_EMAIL" -d "$LANDING_DOMAIN" || die "Penerbitan SSL landing page gagal. Pastikan DNS, port 80/443, dan firewall benar."
certbot --nginx --non-interactive --agree-tos --redirect --email "$CERTBOT_EMAIL" -d "$ACCOUNT_DOMAIN" || die "Penerbitan SSL account dashboard gagal. Pastikan DNS, port 80/443, dan firewall benar."
certbot renew --cert-name "$LANDING_DOMAIN" --dry-run || die "Uji pembaruan SSL landing page gagal untuk $LANDING_DOMAIN."
certbot renew --cert-name "$ACCOUNT_DOMAIN" --dry-run || die "Uji pembaruan SSL account dashboard gagal untuk $ACCOUNT_DOMAIN."
else
  say "Mode UPDATE: sertifikat SSL dan konfigurasi Certbot tidak disentuh."
fi

if [[ "$UPDATE_MODE" -eq 0 ]]; then
say "Menyiapkan scheduler Laravel..."
if ! command -v cron >/dev/null 2>&1; then
  apt-get update
  apt-get install -y cron
fi
if [[ -f "$CRON_FILE" ]]; then
  cp -a "$CRON_FILE" "$BACKUP_PATH/cron.zy4-nextptero"
  CRON_EXISTED=1
else
  CRON_EXISTED=0
fi
CRON_TOUCHED=1
cat > "$CRON_FILE" <<EOF
* * * * * www-data cd $APP_DIR && $PHP_BIN artisan schedule:run >> /dev/null 2>&1
EOF
chmod 644 "$CRON_FILE"
systemctl enable --now cron
else
  say "Mode UPDATE: scheduler yang sudah ada dipertahankan."
fi

say "Pemeriksaan akhir..."
nginx -t
if [[ "$UPDATE_MODE" -eq 0 ]]; then systemctl reload nginx; fi
curl -fsSI "https://$LANDING_DOMAIN" >/dev/null || die "Landing domain belum merespons HTTPS."
curl -fsSI "https://$ACCOUNT_DOMAIN" >/dev/null || die "Dashboard account belum merespons HTTPS."
curl -fsSI "https://$PTERODACTYL_DOMAIN" >/dev/null || die "Panel Pterodactyl belum merespons HTTPS."
"$PHP_BIN" "$APP_DIR/artisan" optimize:clear
chown -R www-data:www-data "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"

say "Instalasi selesai. Landing: https://$LANDING_DOMAIN"
say "Dashboard custom: https://$ACCOUNT_DOMAIN"
say "Pterodactyl asli: https://$PTERODACTYL_DOMAIN (vhost tidak diubah)."
say "Pterodactyl asli tetap berada di $PTERO_DIR."
say "Backup (jika update): ${BACKUP_PATH:-tidak ada instalasi lama}."
if [[ "$UPDATE_MODE" -eq 1 ]]; then
  say "Update selesai tanpa mengubah scheduler/Nginx/SSL/PHP global."
else
  say "Scheduler Laravel aktif melalui /etc/cron.d/zy4-nextptero."
fi
say "Catatan: pastikan release ini telah melewati CI dan QA sebelum digunakan di production."
if [[ -n "$OLD_DIR" && -d "$OLD_DIR" ]]; then rm -rf "$OLD_DIR"; OLD_DIR=""; fi
