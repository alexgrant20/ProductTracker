# CI/CD deploy to cPanel — design

- Date: 2026-12-04
- Size: small change

## Intent

The owner does not want to deploy by zipping and uploading files. Every change pushed to GitHub should be tested, built and deployed to the Rumahweb cPanel host automatically.

## Goals

- Pull requests and pushes run the PHPUnit suite.
- A push to `main` deploys to production only after the tests pass.
- Deploy runs database migrations and rebuilds Laravel caches with no manual step.

## Non-goals

- Zero-downtime releases (approach B, rejected below).
- Staging environment.
- Running Dusk browser tests in CI.

## Anti-goals

- Any secret (DB password, SSH key, Telegram token, Anthropic key) in the repo. The repo is public.
- A deploy that overwrites or deletes the server's `.env` or `storage/` (sessions, logs, cache).

## Constraints

- Host: Rumahweb cPanel shared hosting, SSH available, no Node on the server.
- PHP 8.5 everywhere: local, CI and production. The host must offer PHP 8.5 in MultiPHP Manager. (`composer.lock` alone needs `>=8.4.1`, but CI and production must match.)
- Tests use SQLite in memory (`phpunit.xml`), so CI needs no MySQL service.
- Never run `db:seed` in production: the seeder adds demo data to an empty database.

## Approaches

- **A. Overwrite in place with maintenance mode (chosen).** Build in Actions, `artisan down`, rsync over SSH into the app folder, `migrate --force`, `optimize`, `artisan up`. One short workflow. Cost: 5-15 s of maintenance page per deploy; a failed migration leaves the site down until fixed; rollback is revert + push.
- **B. Release folders + `current` symlink.** Zero downtime and instant rollback, but about twice the script and the document root must point at a symlink. Rejected: one user, one shop; the extra moving parts are not worth a few seconds.
- Dropped: cPanel Git Version Control (server would have to build; no Node on Rumahweb) and Deployer (new dependency for what B already does).

## Decided

- GitHub Actions, single workflow file in `.github/workflows/`.
- Approach A.

## Claude's calls (correct if wrong)

- **Triggers:** pull requests and pushes to `main` run tests; only a push to `main` (or a manual "Run workflow" button) deploys. One deploy at a time (concurrency group).
- **CI PHP version:** 8.5, the same as local and production (owner's decision).
- **Build in CI:** `composer install --no-dev --optimize-autoloader` and `npm ci && npm run build`; the server never runs Composer or Node.
- **Server commands:** `artisan down` → rsync → `migrate --force` → `optimize` → `artisan up`. If any step fails the job fails and GitHub emails the owner; the site stays in maintenance.
- **rsync** with `--delete`, but `.env` and `storage/` on the server are never overwritten or deleted. `.git`, `node_modules`, `tests` and `public/hot` are not uploaded.
- **Secrets** (GitHub repository secrets): `SSH_HOST`, `SSH_PORT`, `SSH_USER`, `SSH_PRIVATE_KEY` (a deploy-only key), `SSH_KNOWN_HOSTS` (pinned host key, no `StrictHostKeyChecking=no`). **Variables:** `DEPLOY_PATH` (e.g. `/home/USER/graciabakehouse`), `PHP_BIN` (the server's PHP 8.5 CLI path, e.g. `/opt/cpanel/ea-php85/root/usr/bin/php`).
- **One-time manual server setup** (documented in the README, not automated): create the MySQL database, set the domain document root to `<DEPLOY_PATH>/public`, choose PHP 8.5, write the production `.env` (with an `APP_KEY` generated locally by `php artisan key:generate --show`, so no command has to edit `.env` on the server), add the deploy public key to `~/.ssh/authorized_keys`, run AutoSSL, then after the first deploy create the admin with Tinker.

## Left to the builder

- Creating the `storage/` folder skeleton on the first deploy and skipping `artisan down` when the app is not there yet.
- Node and Composer cache setup, action versions.
- Exact rsync filter rules that satisfy the anti-goal above.
