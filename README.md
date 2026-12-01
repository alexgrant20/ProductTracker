# GraciaBakeHouse

Record daily sales and track revenue and profit. Built with Laravel 13, Livewire 4, and MariaDB. The app can be installed as a PWA.

[Application design](docs/DESIGN.md) · [Test cases](docs/TEST-CASES.md) · [Glossary](docs/CONTEXT.md)

## Run locally with XAMPP

1. Start MySQL in XAMPP and create the `graciabakehouse` database with the `utf8mb4_unicode_ci` collation.
2. Copy `.env.example` to `.env` if needed. Set the database connection and `ADMIN_PASSWORD` before seeding. The default admin email is `admin@graciabakehouse.test`. Set `LOW_STOCK` to change the stock warning threshold.
3. Run:

```bash
composer install
npm install
npm run build
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Open http://localhost:8000 and sign in with the configured admin credentials. The seeder creates the admin and adds demo data when the product table is empty. To start with an empty catalog, run `php artisan migrate` without seeding and create an admin with Tinker.

## Code structure

| Path | Responsibility |
|------|----------------|
| `database/migrations/2026_12_01_000000_create_shop_tables.php` | Products, sales, and sale items |
| `app/Models/Sale.php` | `checkout()` records a sale and decreases stock atomically. `cancel()` deletes a sale and restores stock. |
| `resources/views/pages/*.blade.php` | One Livewire single-file component per page |
| `resources/views/layouts/app.blade.php` | Desktop sidebar and mobile bottom navigation |
| `public/manifest.webmanifest`, `public/sw.js` | PWA installation and offline fallback |

## PWA

Use HTTPS or localhost to install the app. Run `npm run build` after CSS or JavaScript changes. Increment the `CACHE` version when changing the service worker.


## Telegram bot setup

1. Create a bot with [@BotFather](https://t.me/BotFather) and set the token as `TELEGRAM_BOT_TOKEN`.
2. Send a private message to the bot before registering the webhook. Use Telegram's `getUpdates` method with your bot token to find `message.from.id` in that message. Enter the permitted user IDs in `TELEGRAM_ADMIN_IDS`, separated by commas.
3. Create an Anthropic API key for a workspace with a spend limit and set `ANTHROPIC_API_KEY`.
4. Generate a random `TELEGRAM_WEBHOOK_SECRET` using letters, numbers, underscores, or hyphens. Deploy the app on HTTPS and set `APP_URL` to its public HTTPS address.
5. On the deployed app, refresh cached configuration if applicable, then run `php artisan telegram:set-webhook`. Check that Telegram returns "ok": true.

Send an order in Indonesian, review the English draft, and reply OK to save or CANCEL to discard. Drafts expire after 15 minutes.
