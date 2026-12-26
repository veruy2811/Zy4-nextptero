<?php

namespace Tests\Feature;

use Tests\TestCase;

class InstallerSafetyTest extends TestCase
{
    public function test_installer_keeps_release_gate_and_existing_pterodactyl_separate(): void
    {
        $script = file_get_contents(base_path('install.sh'));

        $this->assertIsString($script);
        $this->assertStringContainsString('.zy4-release-ready', $script);
        $this->assertStringContainsString('PTERODACTYL_DOMAIN', $script);
        $this->assertStringContainsString('$PTERODACTYL_DOMAIN', $script);
        $this->assertDoesNotMatchRegularExpression('/^\\s*git clone\\s/m', $script);
        $this->assertStringContainsString('for item in landing account', $script);
        $this->assertStringContainsString('server_name $domain;', $script);
        $this->assertStringNotContainsString('zy4-nextptero-panel.conf', $script);
    }

    public function test_installer_configures_large_uploads_and_restores_php_ini_on_failure(): void
    {
        $script = file_get_contents(base_path('install.sh'));

        $this->assertStringContainsString('upload_max_filesize 128M', $script);
        $this->assertStringContainsString('post_max_size 132M', $script);
        $this->assertStringContainsString('client_max_body_size 132m;', $script);
        $this->assertStringContainsString('PHP_INI_TOUCHED', $script);
        $this->assertStringContainsString('php-fpm.ini', $script);
    }

    public function test_installer_collects_smtp_and_escapes_env_values_safely(): void
    {
        $script = file_get_contents(base_path('install.sh'));

        $this->assertStringContainsString('SMTP host', $script);
        $this->assertStringContainsString('EXISTING_DB_USER_COUNT', $script);
        $this->assertStringContainsString('Pilih DB user lain', $script);
        $this->assertStringContainsString('SMTP host wajib diisi', $script);
        $this->assertStringContainsString('SMTP encryption (tls/ssl)', $script);
        $this->assertStringContainsString('MAIL_PASSWORD', $script);
        $this->assertStringContainsString('MAIL_FROM_ADDRESS', $script);
        $this->assertStringContainsString('MAIL_PASSWORD_KEEP', $script);
        $this->assertStringContainsString('"$PHP_BIN" "$(command -v composer)" audit --working-dir=', $script);
        $this->assertStringContainsString('set_env APP_NAME "ZY4 Hosting"', $script);
        $this->assertStringContainsString('preg_quote($key', $script);
        $this->assertStringContainsString('MAIL_SCHEME', $script);
        $this->assertStringContainsString('SMTP host', $script);
        $this->assertStringContainsString('MAIL_HOST', $script);
        $this->assertStringContainsString('MAIL_FROM_ADDRESS', $script);
        $this->assertStringContainsString('MAIL_PASSWORD', $script);
    }

    public function test_installer_restricts_environment_and_private_storage_permissions(): void
    {
        $script = file_get_contents(base_path('install.sh'));

        $this->assertStringContainsString('add_header X-Frame-Options DENY always;', $script);
        $this->assertStringContainsString('add_header Strict-Transport-Security "max-age=31536000" always;', $script);
        $this->assertStringContainsString('umask 027', $script);
        $this->assertStringContainsString('chown -R root:www-data "$APP_DIR"', $script);
        $this->assertStringContainsString('chown -R www-data:www-data "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"', $script);
        $this->assertStringContainsString('find "$APP_DIR" -type f ! -name .env -exec chmod 644', $script);
        $this->assertStringContainsString('chmod 640 "$APP_DIR/.env"', $script);
        $this->assertStringContainsString('find "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" -type d -exec chmod 750', $script);
        $this->assertStringContainsString('find "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" -type f -exec chmod 640', $script);
    }

    public function test_installer_escapes_database_identifiers_in_rollback_sql(): void
    {
        $script = file_get_contents(base_path('install.sh'));

        $this->assertIsString($script);
        $escapedBacktick = chr(92).'`';
        $this->assertStringContainsString('DROP DATABASE IF EXISTS '.$escapedBacktick.'$DB_BACKUP_NAME'.$escapedBacktick, $script);
        $this->assertStringContainsString('CREATE DATABASE '.$escapedBacktick.'$DB_BACKUP_NAME'.$escapedBacktick, $script);
    }

}
