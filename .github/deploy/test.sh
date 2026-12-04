#!/usr/bin/env bash
set -euo pipefail

deploy_dir="$PWD/.github/deploy"
scratch=$(mktemp -d)
trap 'rm -rf -- "$scratch"' EXIT

fail() {
    printf 'FAIL %s: %s\n' "$case_name" "$1" >&2
    exit 1
}

case_name=release_swap
src="$scratch/src"
dest="$scratch/dest"
mkdir -p "$src"/{app,tests,.git,node_modules,public/build,storage/logs,vendor/pkg/tests}
mkdir -p "$dest"/{app,public/build,storage/logs,storage/framework}
printf 'ci
' > "$src/.env"
printf 'server
' > "$dest/.env"
touch "$src"/{app/a.php,tests/t.php,.git/HEAD,node_modules/m.js,public/hot,public/build/new.js,storage/logs/new.log,vendor/pkg/tests/keep.php}
touch "$dest"/{app/stale.php,public/build/old.js,storage/logs/old.log,storage/framework/down}

tar -czf "$dest/release.tar.gz" --exclude-from="$deploy_dir/tar.exclude" -C "$src" . || fail 'tar failed'
DEPLOY_PATH="$dest" PHP_BIN=true bash "$deploy_dir/remote.sh" post || fail 'post failed'
[[ $(cat "$dest/.env") == server ]] || fail 'server .env changed'
for path in storage/logs/old.log storage/framework/down app/a.php public/build/new.js vendor/pkg/tests/keep.php; do
    [[ -f "$dest/$path" ]] || fail "expected $path to exist"
done
for path in storage/logs/new.log app/stale.php public/build/old.js tests .git node_modules public/hot release.tar.gz; do
    [[ ! -e "$dest/$path" ]] || fail "expected $path to be absent"
done
printf 'PASS %s
' "$case_name"

case_name=post_missing_release
status=0
DEPLOY_PATH="$dest" PHP_BIN=true bash "$deploy_dir/remote.sh" post 2>"$scratch/post.stderr" || status=$?
[[ $status == 1 ]] || fail "expected exit 1, got $status"
[[ -f "$dest/app/a.php" ]] || fail 'post deleted files without a release'
printf 'PASS %s
' "$case_name"

case_name=pre_missing_env
missing_env="$scratch/missing-env"
mkdir "$missing_env"
status=0
DEPLOY_PATH="$missing_env" PHP_BIN=false bash "$deploy_dir/remote.sh" pre 2>"$scratch/pre.stderr" || status=$?
[[ $status == 1 ]] || fail "expected exit 1, got $status"
grep -q 'Missing' "$scratch/pre.stderr" || fail 'expected a missing .env message on stderr'
[[ ! -e "$missing_env/storage" ]] || fail 'storage was created'
printf 'PASS %s\n' "$case_name"

case_name=pre_first_deploy
first_deploy="$scratch/first-deploy"
mkdir "$first_deploy"
touch "$first_deploy/.env"
DEPLOY_PATH="$first_deploy" PHP_BIN=false bash "$deploy_dir/remote.sh" pre || fail 'pre failed on the first deploy'
for path in storage/framework/views storage/logs bootstrap/cache; do
    [[ -d "$first_deploy/$path" ]] || fail "expected $path to exist"
done
printf 'PASS %s\n' "$case_name"

case_name=bad_argument
status=0
bash "$deploy_dir/remote.sh" deploy 2>"$scratch/bad-argument.stderr" || status=$?
[[ $status == 2 ]] || fail "expected exit 2, got $status"
printf 'PASS %s\n' "$case_name"
