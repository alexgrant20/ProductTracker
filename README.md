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


## Deploy (GitHub Actions → cPanel)

### One-time server setup

1. In cPanel, create a MySQL database and user. Grant the user all privileges on that database.
2. Set the domain's document root to `<DEPLOY_PATH>/public`. Select PHP 8.5 in MultiPHP Manager. Make sure the web and CLI builds provide PDO MySQL, Mbstring, Intl, and Laravel's required extensions (Ctype, cURL, DOM, Fileinfo, Filter, Hash, OpenSSL, PCRE, PDO, Session, Tokenizer, and XML).
3. Create the application directory and save a production `.env` there, one level above `public`. Generate a fresh key locally with `php artisan key:generate --show` and paste it into `APP_KEY`. Use the full cPanel database and user names.

   ```dotenv
   APP_NAME=GraciaBakeHouse
   APP_ENV=production
   APP_KEY=
   APP_DEBUG=false
   APP_URL=https://shop.example.com
   APP_MAINTENANCE_DRIVER=file
   LOG_LEVEL=error
   SESSION_SECURE_COOKIE=true

   DB_CONNECTION=mysql
   DB_HOST=localhost
   DB_PORT=3306
   DB_DATABASE=account_graciabakehouse
   DB_USERNAME=account_gracia
   DB_PASSWORD="replace-with-the-database-password"
   ```

4. Run AutoSSL for the domain and enable Force HTTPS Redirect in cPanel.

### Deploy key

Generate a dedicated key locally.

```bash
ssh-keygen -t ed25519 -f gracia_deploy -N ""
```

Import `gracia_deploy.pub` in cPanel under **SSH Access → Manage SSH Keys**, then authorize it. Use the contents of `gracia_deploy` for the `SSH_PRIVATE_KEY` secret. Run `ssh-keyscan -p <port> <host>`, verify the host key fingerprint with the hosting provider, and use the verified output for `SSH_KNOWN_HOSTS`. Then connect once with `ssh -i gracia_deploy -p <port> <user>@<host> rsync --version`; the deploy needs `rsync` on the server, so ask the hosting provider if the command is not found.

### GitHub settings

Under **Settings → Secrets and variables → Actions**, add these repository secrets and variables. Under **Settings → Environments**, create the `production` environment.

| Type | Name | Example |
|------|------|---------|
| Secret | `SSH_HOST` | `ssh.example.com` |
| Secret | `SSH_PORT` | `2222` |
| Secret | `SSH_USER` | `account` |
| Secret | `SSH_PRIVATE_KEY` | Full contents of `gracia_deploy`, including the header and footer |
| Secret | `SSH_KNOWN_HOSTS` | Verified `ssh-keyscan` output for `[ssh.example.com]:2222` |
| Variable | `DEPLOY_PATH` | `/home/account/graciabakehouse` |
| Variable | `PHP_BIN` | `/opt/cpanel/ea-php85/root/usr/bin/php` |

### After the first successful deploy

Connect over SSH, change to `DEPLOY_PATH`, and start Tinker with `"$PHP_BIN" artisan tinker`. Use the PHP 8.5 CLI path you set in GitHub for `PHP_BIN`. Replace the example email and password before running this command inside Tinker.

```php
\App\Models\User::forceCreate([
    'name' => 'Admin',
    'email' => 'admin@example.com',
    'password' => 'replace-with-a-unique-password',
]);
```

**Never run `php artisan db:seed` or `php artisan migrate --seed` in production.** The seeder can add demo data to an empty catalog.

### Day-to-day deploys

A push to `main` deploys after the tests pass. You can also run **CI/CD** manually from `main`. Expect the maintenance page to appear for about 5–15 seconds during an update. If a deploy fails after maintenance mode starts, fix the failure and push again. If the deployed code and database are ready to serve traffic, you can restore service over SSH by running `"$PHP_BIN" artisan up` from `DEPLOY_PATH`.

## Telegram bot setup

1. Create a bot with [@BotFather](https://t.me/BotFather) and set the token as `TELEGRAM_BOT_TOKEN`.
2. Send a private message to the bot before registering the webhook. Use Telegram's `getUpdates` method with your bot token to find `message.from.id` in that message. Enter the permitted user IDs in `TELEGRAM_ADMIN_IDS`, separated by commas.
3. Create an Anthropic API key for a workspace with a spend limit and set `ANTHROPIC_API_KEY`.
4. Generate a random `TELEGRAM_WEBHOOK_SECRET` using letters, numbers, underscores, or hyphens. Deploy the app on HTTPS and set `APP_URL` to its public HTTPS address.
5. On the deployed app, refresh cached configuration if applicable, then run `php artisan telegram:set-webhook`. Check that Telegram returns "ok": true.

Send an order in Indonesian, review the English draft, and reply OK to save or CANCEL to discard. Drafts expire after 15 minutes.
