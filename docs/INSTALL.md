# Installing on shared hosting (cPanel / hPanel style)

1. Create a **domain or subdomain**, e.g. `panel.example.com`, and select **PHP 8.1 or newer**.
2. Create a **MySQL database** and note the DB name, user and password.
3. **Upload the files**: the whole `shipdesk` folder (upload a zip and extract). Put it inside the domain's web folder so the
   root `.htaccess` works, or, better, set the document root to `shipdesk/public`.
4. Copy `.env.example` to `.env` and fill it in:
   - `APP_URL`, `DB_NAME` / `DB_USER` / `DB_PASS` (`DB_HOST=localhost`)
   - `APP_KEY`, `WEBHOOK_KEY`, `CRON_KEY`: long random strings (32+ chars), e.g. `openssl rand -hex 24`
   - `APP_DEBUG=0`
5. **Run setup** (SSH or the host's terminal): `php bin/setup.php you@example.com 'StrongPassword'`.
   Add `--demo` only for trying it out, never in production.
6. **Cron**, every 30 minutes: `php /path/to/shipdesk/bin/cron.php`.
   If you cannot run commands, use the URL cron instead: `https://<domain>/cron/run?key=CRON_KEY`.
7. Make `storage/` writable (chmod 755 / 775).
8. Log in, then check Setup > Pickup Locations, enter courier credentials under Setup > Couriers and your real rates under Setup > Rate Cards.

**Important:** open `.env` and `storage/` in a browser and confirm you get a 403.
