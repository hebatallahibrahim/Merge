#!/bin/bash
#
# Applies one release to the live WMS. Runs on the server, started by the
# "Deploy to live" job in .github/workflows/ci.yml, which uploads this
# script together with the release it applies.
#
#   deploy-live.sh <incoming dir> <commit expected>
#
# The incoming directory holds:
#   release.bundle   the main branch as a git bundle. The server has no
#                    login to GitHub, so the code is carried to it.
#   build.tar.gz     public/build, built in CI. The server has no Node.
#
# Order matters: everything that can refuse (a release that does not
# follow on from what is live, a backup that fails) happens before the
# site is taken down, so a refused deploy changes nothing. If a step
# fails after that, the site is brought back up and the job goes red.
#
# This never starts a queue worker. Sending to Virtuous stays off until
# phase two; a worker would send the updates waiting in the queue.

set -euo pipefail
# Not umask 077 for the whole run: files the merge and the asset unpack
# create must stay readable by the web server (the first deploy with this
# script served 404s for the stylesheet). Only the backup is kept private.
umask 022

APP="${WMS_APP_DIR:-$HOME/domains/touristella.com/waterwells-app}"
BACKUPS="${WMS_BACKUP_DIR:-$HOME/backups/wms}"
INCOMING="${1:?incoming directory}"
EXPECTED="${2:?commit expected}"
STAMP=$(date +%Y%m%d-%H%M%S)

STEP="checks"
DOWN=0

fail() {
    echo "::error::Deploy failed at: ${STEP}"

    if [ "$DOWN" = 1 ]; then
        php artisan up || true
        echo "The site was brought back up."
    fi
}
trap fail ERR

cd "$APP"
mkdir -p "$BACKUPS"

test -f "$INCOMING/release.bundle"
test -f "$INCOMING/build.tar.gz"

git bundle verify "$INCOMING/release.bundle" > /dev/null
git fetch -q "$INCOMING/release.bundle" main

OLD=$(git rev-parse HEAD)
NEW=$(git rev-parse FETCH_HEAD)

if [ "$NEW" != "$EXPECTED" ]; then
    echo "The bundle holds ${NEW}, not the ${EXPECTED} that was tested."
    false
fi

if [ "$OLD" = "$NEW" ]; then
    echo "Live is already on ${NEW:0:7}. Nothing to deploy."
    rm -rf "$INCOMING"
    exit 0
fi

# Work can land on the server outside git (it has happened). A release
# that does not follow on from what is live would discard it, so stop.
if ! git merge-base --is-ancestor "$OLD" "$NEW"; then
    echo "Live is on ${OLD:0:7}, which is not part of this release. Look at the server before deploying."
    false
fi

STEP="unpack assets"
rm -rf public/build-new "$INCOMING/unpacked"
mkdir "$INCOMING/unpacked"
tar -C "$INCOMING/unpacked" -xzf "$INCOMING/build.tar.gz"
# Readable by the web server, whatever the archive or umask carried.
chmod -R u=rwX,go=rX "$INCOMING/unpacked/build"
test -f "$INCOMING/unpacked/build/manifest.json"
mv "$INCOMING/unpacked/build" public/build-new

# The connection details come from the app's own config and go to a
# private temp file for mysqldump. They are never printed.
STEP="database backup"
CNF=$(mktemp)
PHPF=$(mktemp --suffix=.php)
trap 'rm -f "$CNF" "$PHPF"' EXIT

cat > "$PHPF" <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c = config('database.connections.'.config('database.default'));
if (! in_array($c['driver'] ?? '', ['mysql', 'mariadb'], true)) {
    fwrite(STDERR, 'driver is '.($c['driver'] ?? '?')."\n");
    exit(2);
}
file_put_contents($argv[1], "[client]\nhost=\"{$c['host']}\"\nport={$c['port']}\nuser=\"{$c['username']}\"\npassword=\"".addcslashes((string) $c['password'], "\"\\")."\"\n");
echo $c['database'];
PHP

DB=$(php "$PHPF" "$CNF")
DUMP="$BACKUPS/db-before-update-$STAMP.sql.gz"
( umask 077; mysqldump --defaults-extra-file="$CNF" --single-transaction --no-tablespaces --routines "$DB" | gzip > "$DUMP" )

# A dump cut short still makes a file; only a complete one ends this way.
zcat "$DUMP" | tail -1 | grep -q "Dump completed"
echo "${OLD:0:7}" > "$BACKUPS/commit-before-update-$STAMP.txt"
echo "Database backed up: $DUMP ($(zcat "$DUMP" | grep -c '^CREATE TABLE') tables)"

STEP="down"
php artisan down
DOWN=1

STEP="code"
git merge -q --ff-only "$NEW"

# Scripts are skipped because the server's PHP cannot start other
# programs (proc_open is disabled); the one that matters is run by hand.
STEP="packages"
if ! git diff --quiet "$OLD" "$NEW" -- composer.lock; then
    composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts
    php artisan package:discover
fi

STEP="assets"
mv public/build "$BACKUPS/build-before-$STAMP"
mv public/build-new public/build

STEP="migrate"
php artisan migrate --force

STEP="caches"
php artisan optimize:clear
php artisan optimize

STEP="up"
php artisan up
DOWN=0

rm -rf "$INCOMING"

echo "Live moved from ${OLD:0:7} to ${NEW:0:7}."
