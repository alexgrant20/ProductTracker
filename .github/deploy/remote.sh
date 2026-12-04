#!/usr/bin/env bash
set -euo pipefail

case "${1:-}" in
    pre)
        mkdir -p "$DEPLOY_PATH"
        cd "$DEPLOY_PATH"
        if [[ ! -f .env ]]; then
            printf 'Missing %s/.env. Do the one-time server setup first.\n' "$DEPLOY_PATH" >&2
            exit 1
        fi

        mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions \
            storage/framework/views storage/logs bootstrap/cache
        if [[ -f vendor/autoload.php ]]; then
            "$PHP_BIN" artisan down --retry=15
        fi
        ;;
    post)
        cd "$DEPLOY_PATH"
        if [[ ! -f .env || ! -f release.tar.gz ]]; then
            printf 'Missing .env or release.tar.gz in %s.\n' "$DEPLOY_PATH" >&2
            exit 1
        fi

        # Replace each top-level path the release ships, so stale files inside it go away.
        # shortcut: a top-level path dropped from the repo stays on the server, remove it by hand.
        tar -tzf release.tar.gz | cut -d/ -f2 | sort -u | while read -r name; do
            if [[ -n $name && $name != . ]]; then
                rm -rf -- "$name"
            fi
        done
        tar -xzf release.tar.gz --no-same-owner
        rm release.tar.gz

        "$PHP_BIN" artisan migrate --force
        "$PHP_BIN" artisan optimize
        "$PHP_BIN" artisan up
        ;;
    *)
        printf 'Usage: remote.sh <pre|post>\n' >&2
        exit 2
        ;;
esac
