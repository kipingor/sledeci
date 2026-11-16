# Sledeci

[![Sponsor](https://img.shields.io/badge/Sponsor-GitHub-ea4aaa?logo=github)](https://github.com/sponsors/kipingor)

A modular lead management and small-business operations platform built with
Laravel 13, Inertia.js, and React.

Sledeci helps small teams capture leads, follow them up, and turn them into
paying customers, with invoicing, expense tracking, and supplier/inventory
management in the same place.

## Features

- **Lead management:** capture, track, and follow up on leads and contacts
- **Invoicing:** create and send invoices; tax support (TODO: specify, e.g. VAT)
- **Expense tracking:** record and categorise business expenses
- **Supplier & inventory management** (TODO: confirm scope)
- **Project & task management:** tasks linked to leads/projects
- **Mobile money webhooks:** M-Pesa, MTN, and Airtel (see Environment)
- **Modular architecture:** features live in `packages/` (TODO: list modules)
- **Background jobs:** queue-based notifications and webhook processing

## Tech stack

Laravel 13 · PHP 8.4 · Inertia.js · React · TypeScript · Vite · pnpm ·
MySQL/PostgreSQL/SQLite · Redis (recommended for queues)

## Requirements

- PHP >= 8.4, Composer
- Node.js and pnpm
- A database (MySQL, PostgreSQL, or SQLite)
- Redis (recommended)

## Quick start

```bash
git clone https://github.com/kipingor/sledeci.git
cd sledeci
composer install
cp .env.example .env
php artisan key:generate

# SQLite for local work (optional)
# touch database/database.sqlite   and set DB_CONNECTION=sqlite

php artisan migrate
pnpm install --frozen-lockfile
pnpm run dev
```

Optional queue worker:

```bash
php artisan queue:work --queue=default --sleep=3 --tries=3
```

## Environment

Copy `.env.example` to `.env`. Key variables:

| Variable | Purpose |
|---|---|
| `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_URL` | Application basics |
| `DB_*` | Database connection |
| `SESSION_DRIVER` | `database` recommended |
| `QUEUE_CONNECTION` | `redis` recommended in production |
| `REDIS_*` | Redis connection |
| `MAIL_*` | Notifications and invoice email |
| `MPESA_*`, `MTN_*`, `AIRTEL_*` | Mobile money webhook secrets (optional) |

## Production

- Set `SESSION_DRIVER=database` and `QUEUE_CONNECTION=redis`
- Run queue workers under Supervisor, systemd, or Laravel Horizon
- Redis queue worker: `php artisan queue:work redis --sleep=3 --tries=3 --timeout=120`

Example systemd unit:

```ini
[Unit]
Description=Sledeci Queue Worker

[Service]
User=www-data
Restart=always
ExecStart=/usr/bin/php /path/to/artisan queue:work redis --sleep=3 --tries=3 --timeout=120

[Install]
WantedBy=multi-user.target
```

## Development

```bash
php artisan test        # PHPUnit
./vendor/bin/phpstan    # static analysis
./vendor/bin/pint       # code style
```

## Documentation

See the `docs/` folder. TODO: link key guides.

## Contributing & support

Issues and pull requests are welcome. Sponsor: https://github.com/sponsors/kipingor

## License

MIT, see [LICENSE](LICENSE).
