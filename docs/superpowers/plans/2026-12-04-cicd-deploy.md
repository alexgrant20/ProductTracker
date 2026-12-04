# CI/CD Deploy to cPanel Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** GitHub Actions runs the PHPUnit suite on every PR and push, and deploys `main` to the Rumahweb cPanel host over SSH + rsync with maintenance mode.

**Architecture:** One workflow (`.github/workflows/ci-cd.yml`) with a `test` job and a `deploy` job that `needs: test`. Server-side commands live in one bash script piped over SSH (`remote.sh pre|post`); rsync rules live in one filter file shared by the real deploy and a self-test. A bash self-test (`test.sh`) proves the filter never touches `.env`/`storage/` and that `remote.sh pre` handles a first deploy and a missing `.env`.

**Tech Stack:** GitHub Actions (`ubuntu-latest`), `shivammathur/setup-php@v2`, `actions/setup-node@v4`, OpenSSH + rsync (no third-party SSH action), bash.

**Spec:** `docs/superpowers/specs/2026-12-04-cicd-deploy-design.md`

## Global Constraints

- PHP 8.5 in CI (same as local and production).
- No secret in the repo (public repo). SSH data only via secrets `SSH_HOST`, `SSH_PORT`, `SSH_USER`, `SSH_PRIVATE_KEY`, `SSH_KNOWN_HOSTS`; non-secret config via repository variables `DEPLOY_PATH`, `PHP_BIN`.
- Host key pinned from `SSH_KNOWN_HOSTS`; never `StrictHostKeyChecking=no`.
- Server `.env` and `storage/` are never overwritten or deleted.
- Never run `db:seed` in production.
- Deploy order: `artisan down` → rsync → `migrate --force` → `optimize` → `artisan up`. Any failure fails the job and leaves maintenance on.
- Only a push to `main` or a manual `workflow_dispatch` on `main` deploys; `pull_request` never deploys. One deploy at a time (`concurrency: { group: deploy-production, cancel-in-progress: false }`).
- No new Composer/npm dependencies. All files and copy in English.
- Work on branch `ci/github-actions-deploy`, not `main`. Do not push; the reviewer pushes after the owner approves.

## Review Focus

1. **First deploy into an empty `DEPLOY_PATH`** (no `vendor/`, no `storage/`): `remote.sh pre` must create the storage skeleton and skip `artisan down`, not crash. → Task 2 test case `pre_first_deploy`.
2. **Server `.env` missing** (owner skipped setup): deploy must stop *before* maintenance mode with a clear message, leaving the site untouched. → Task 2 test case `pre_missing_env`.
3. **Stale files on the server** (deleted PHP class, old hashed build assets): must be removed, while `.env` and every file under `storage/` survive. → Task 2 test case `filter_rules`.
4. **Pull request from a fork / any PR:** has no secrets and must never reach the deploy job. → Task 3 `if:` guard, checked by actionlint review step.
5. **Two pushes in quick succession:** second deploy waits; never two rsyncs at once. → Task 3 `concurrency` block.

---

### Task 1: CI test job

**Files:**
- Create: `.github/workflows/ci-cd.yml`

**Interfaces:**
- Produces: workflow named `CI/CD`, job id `test`. Triggers: `push` (branches `main`), `pull_request`, `workflow_dispatch`. Task 2 adds a step to this job; Task 3 adds job `deploy` with `needs: test`.

- [ ] **Step 1: Create branch**

Run: `git switch -c ci/github-actions-deploy`

- [ ] **Step 2: Write the `test` job**

Steps in order: checkout; `setup-php` with `php-version: '8.5'`, `extensions: mbstring, intl, pdo_sqlite, sqlite3`, `coverage: none`; `setup-node` (Node 24, `cache: npm`); `composer install --no-interaction --prefer-dist`; `cp .env.example .env && php artisan key:generate`; `npm ci && npm run build` (feature tests render pages with `@vite`, so the manifest must exist); `php artisan test --compact`. Workflow-level `permissions: contents: read`.

- [ ] **Step 3: Lint the workflow**

Run: `docker run --rm -v "$PWD:/repo" -w /repo rhysd/actionlint:1.7.7 -color`
Expected: no output, exit 0.

- [ ] **Step 4: Commit**

```bash
git add .github/workflows/ci-cd.yml
git commit -m "ci: run PHPUnit on pushes and pull requests"
```

### Task 2: rsync filter, remote script and their self-test

**Files:**
- Create: `.github/deploy/test.sh` (self-test, run in CI and locally via Docker)
- Create: `.github/deploy/rsync.filter`
- Create: `.github/deploy/remote.sh`
- Modify: `.github/workflows/ci-cd.yml` (add self-test step to `test`)

**Interfaces:**
- Produces: `rsync.filter` used as `rsync -a --delete --filter="merge .github/deploy/rsync.filter" ./ dest/`.
- Produces: `remote.sh <pre|post>`, reads env `DEPLOY_PATH` and `PHP_BIN`, runs with `set -euo pipefail`, executed remotely as `ssh … "DEPLOY_PATH='…' PHP_BIN='…' bash -s -- pre" < .github/deploy/remote.sh`.
  - `pre`: `cd "$DEPLOY_PATH"` (create it if missing); if `.env` missing → print `Missing $DEPLOY_PATH/.env. Do the one-time server setup first.` to stderr, exit 1; `mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache`; if `vendor/autoload.php` exists → `"$PHP_BIN" artisan down --retry=15`.
  - `post`: `cd "$DEPLOY_PATH"`; `"$PHP_BIN" artisan migrate --force`; `"$PHP_BIN" artisan optimize`; `"$PHP_BIN" artisan up`.
  - Any other argument → usage message, exit 2.

- [ ] **Step 1: Write the failing self-test `.github/deploy/test.sh`**

Bash, `set -euo pipefail`, works from repo root, uses `mktemp -d`, prints `PASS <case>` per case and exits non-zero on the first failed assertion. Cases:

```
filter_rules:
  src  = .env("ci") app/a.php tests/t.php .git/HEAD node_modules/m.js public/hot public/build/new.js storage/logs/new.log
  dest = .env("server") stale.php public/build/old.js storage/logs/old.log storage/framework/down
  run rsync -a --delete --filter="merge $REPO/.github/deploy/rsync.filter" src/ dest/
  assert dest/.env content == "server"
  assert dest/storage/logs/old.log and dest/storage/framework/down exist
  assert dest/storage/logs/new.log does NOT exist
  assert dest/app/a.php and dest/public/build/new.js exist
  assert dest/stale.php and dest/public/build/old.js do NOT exist
  assert dest/tests, dest/.git, dest/node_modules, dest/public/hot do NOT exist

pre_missing_env:
  DEPLOY_PATH=<empty tmp dir> PHP_BIN=false bash remote.sh pre
  assert exit code 1 and stderr contains "Missing" ; assert no storage/ was created

pre_first_deploy:
  DEPLOY_PATH=<tmp dir with only .env> PHP_BIN=false bash remote.sh pre
  assert exit code 0 (PHP_BIN=false proves artisan was not called)
  assert storage/framework/views, storage/logs, bootstrap/cache exist

bad_argument:
  bash remote.sh deploy  → exit code 2
```

- [ ] **Step 2: Run it to verify it fails**

Run: `docker run --rm -v "$PWD:/repo" -w /repo debian:bookworm-slim bash -c "apt-get update -qq && apt-get install -qq -y rsync >/dev/null && bash .github/deploy/test.sh"`
Expected: FAIL in `filter_rules` (filter file missing).

- [ ] **Step 3: Write `rsync.filter` and `remote.sh`**

Filter: exclude anchored `/.env`, `/storage/`, `/.git/`, `/.github/`, `/node_modules/`, `/tests/`, `/public/hot`, `/.playwright-mcp/`, `/.superpowers/`. Excluded paths are also protected from `--delete` as long as `--delete-excluded` is never used; add a one-line comment saying so at the top of the file. `remote.sh` per the Interfaces block.

- [ ] **Step 4: Run the self-test to verify it passes**

Run: the Step 2 command.
Expected: `PASS filter_rules`, `PASS pre_missing_env`, `PASS pre_first_deploy`, `PASS bad_argument`, exit 0.

- [ ] **Step 5: Add the self-test to the `test` job**

New step after checkout: `bash .github/deploy/test.sh` (rsync is preinstalled on `ubuntu-latest`). Re-run the Task 1 actionlint command; expected clean.

- [ ] **Step 6: Commit**

```bash
git add .github/deploy .github/workflows/ci-cd.yml
git commit -m "ci: add deploy rsync filter and remote script with self-test"
```

### Task 3: Deploy job and README setup guide

**Files:**
- Modify: `.github/workflows/ci-cd.yml` (add `deploy` job)
- Modify: `README.md` (new section `## Deploy (GitHub Actions → cPanel)` after `## PWA`)

**Interfaces:**
- Consumes: job `test` (Task 1); `rsync.filter`, `remote.sh pre|post` (Task 2).

- [ ] **Step 1: Write the `deploy` job**

`needs: test`; `if: github.ref == 'refs/heads/main' && github.event_name != 'pull_request'`; `environment: production`; the `concurrency` block from Global Constraints. Steps: checkout; `setup-php` 8.5 (same extensions minus sqlite); `setup-node` 24; `composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist`; `npm ci && npm run build`; write `SSH_PRIVATE_KEY` to `~/.ssh/deploy_key` (mode 600) and `SSH_KNOWN_HOSTS` to `~/.ssh/known_hosts`; define `SSH="ssh -i ~/.ssh/deploy_key -p $SSH_PORT"`; run `remote.sh pre`; `rsync -az --delete --filter="merge .github/deploy/rsync.filter" -e "$SSH" ./ "$SSH_USER@$SSH_HOST:$DEPLOY_PATH/"`; run `remote.sh post`. Pass secrets through `env:` on each step, never inline `${{ secrets.* }}` into `run:` text. Fail fast if `vars.DEPLOY_PATH` or `vars.PHP_BIN` is empty, before any SSH call.

- [ ] **Step 2: Lint**

Run: the Task 1 actionlint command. Expected: clean.

- [ ] **Step 3: Write the README section**

Must cover, in this order: (1) server one-time setup — MySQL database + user, domain document root `<DEPLOY_PATH>/public`, PHP 8.5 in MultiPHP Manager with the extensions from the existing deploy notes, production `.env` (`APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…`, `LOG_LEVEL=error`, `SESSION_SECURE_COOKIE=true`, DB values, and `APP_KEY` generated locally with `php artisan key:generate --show`), AutoSSL + Force HTTPS; (2) deploy key — `ssh-keygen -t ed25519 -f gracia_deploy -N ""`, public key into cPanel SSH Access → Manage SSH Keys (authorize it), private key into `SSH_PRIVATE_KEY`, `ssh-keyscan -p <port> <host>` output into `SSH_KNOWN_HOSTS`; (3) GitHub settings — the five secrets and two variables with example values, environment `production`; (4) after the first green deploy — create the admin with `php artisan tinker` (`User::forceCreate([...])`), and the warning never to run `db:seed`/`migrate --seed` in production; (5) day-to-day — push to `main` deploys, ~5-15 s maintenance page, a failed run leaves maintenance on: fix and push again, or run `"$PHP_BIN" artisan up` over SSH. English only.

- [ ] **Step 4: Full local check**

Run: `php artisan test --compact` → all pass; Task 2 Docker self-test → 4 PASS; actionlint → clean; `git status` → nothing changed besides this plan's files and the pre-existing uncommitted UI changes under `resources/` (leave those unstaged).

- [ ] **Step 5: Commit**

```bash
git add .github/workflows/ci-cd.yml README.md
git commit -m "ci: deploy main to cPanel over SSH with maintenance mode"
```

## After the tasks (reviewer, with the owner)

Push the branch and open a PR; the `test` job must go green and `deploy` must be skipped on the PR. Merging to `main` triggers the first real deploy only after the owner has done the README one-time setup and added the secrets.
