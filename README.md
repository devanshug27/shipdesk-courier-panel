# ShipDesk

A self-hosted **courier aggregator panel** for Indian shippers: compare rates across couriers, book shipments,
print labels, track parcels and handle NDR / RTO from one place. Dependency-free PHP 8.1+ (no Composer) with
MySQL, so it runs on ordinary shared hosting. SQLite is supported for local development and tests.

## Features
- Orders (single and multi-box), CSV bulk import, edit before booking
- Rate comparison by zone + rate card, per-box billing, To-Pay flag, rule engine (prefer / exclude / force a courier)
- Booking, labels, manifests, tracking sync (cron), NDR and RTO handling, SLA breach report
- Wallet, COD remittance, weight-discrepancy and freight audit
- Serviceability / pincode blocking, reports (CSV), users with roles (admin / ops / accounts / viewer)
- Optional Zoho Inventory lookup to auto-fill a new order from an invoice / sales order number
- Courier adapters: Delhivery B2C and B2B, Xpressbees, Gati KWE, Om Logistics, Safexpress

## Status
All couriers run in **MOCK mode** by default (simulated AWB, tracking and NDR) so the whole panel can be tried
without credentials. The Delhivery B2C adapter has live code written from the public docs but is **unverified**
against a real account; the other adapters are stubs. See [docs/COURIERS.md](docs/COURIERS.md) for how to wire
up a courier. Rate cards and zones shipped with `--demo` are samples only.

## Quick start (local)
```
cp .env.example .env     # DB_DRIVER=sqlite, fill APP_KEY (32+ random chars)
php bin/setup.php admin@example.com 'ChangeMe#2026' --demo
php -S 127.0.0.1:8000 -t public public/index.php
php tests/run.php        # service tests
```

## Install on shared hosting
See [docs/INSTALL.md](docs/INSTALL.md).

## Structure
- `public/` web root (`index.php` holds the routes) · `src/Core` router, DB, auth, crypto · `src/Services` rating, booking, wallet, NDR, SLA
- `src/Couriers` one class per courier (mock + live) · `views/` pages · `database/schema.sql`
- `bin/setup.php` install / migrate · `bin/cron.php` tracking sync

## Security
- Courier credentials are encrypted with AES-256-GCM (key = `APP_KEY`). Changing `APP_KEY` makes saved credentials unreadable.
- Never expose `.env`: use the root `.htaccess` (blocks dotfiles, `src` and `storage`) or point the document root at `public/`.
- CSRF protection on every POST form, login required for all pages, webhook and cron URLs protected by secret keys.

## Contributing
Issues and pull requests are welcome. Run `php -l` on changed files and `php tests/run.php` before opening a PR.
New couriers: add an adapter in `src/Couriers` and register it in `Registry.php`.

## License
MIT, see [LICENSE](LICENSE).
