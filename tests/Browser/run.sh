#!/usr/bin/env bash
# Browser tests of the operation panel, in a real Chrome against a real server.
#
#   tests/Browser/run.sh                 # all of them, several at a time
#   tests/Browser/run.sh auth screens:ar # only these; what follows the colon is given to the script
#
# Each script has its own database, storage folder and server, all removed at the end; the CSS is built once. Nothing is
# added to the project: playwright-core goes to the temporary folder (set PLAYWRIGHT_DIR to a folder that has it, to work
# offline). CHROME, PORT (the first one), JOBS (how many at a time), LOGS and SHOTS
# (folders to keep) can be set too.
set -euo pipefail

cd "$(dirname "$0")/../.."
ROOT=$PWD
CHROME=${CHROME:-/usr/bin/google-chrome}
PORT=${PORT:-8013}
TMP=$(mktemp -d)
export CHROME

# A cached config ignores the variables below: the test would write to the real database.
[ ! -f bootstrap/cache/config.php ] || { echo "Run 'php artisan config:clear' first."; exit 1; }

# ─── All scripts: build once, then start this file once per script ─────
if [ -z "${BROWSER_SCRIPT:-}" ]; then
    trap 'rm -rf "$TMP"' EXIT
    [ $# -gt 0 ] || set -- schedule:en schedule:ar schedule-desk:en schedule-desk:ar settings records screens:en screens:ar lists testimonials auth classes flows edges density design:en design:ar \
        links:en-desktop links:en-phone links:ar-desktop links:ar-phone \
        links:en-desktop-records links:en-phone-records links:ar-desktop-records links:ar-phone-records
    export BUILD="$TMP/build" LOGS="${LOGS:-$TMP/logs}"
    mkdir -p "$LOGS"
    npx vite build --outDir "$BUILD" --logLevel error
    if [ -z "${PLAYWRIGHT_DIR:-}" ]; then
        PLAYWRIGHT_DIR=$TMP/pw
        npm install --silent --no-save --prefix "$PLAYWRIGHT_DIR" playwright-core@1
    fi
    export PLAYWRIGHT_DIR

    printf '%s\n' "$@" | awk -v port="$PORT" '{ print $0, port + NR - 1 }' | xargs -P "${JOBS:-4}" -L1 sh -c \
        'if BROWSER_SCRIPT=$1 PORT=$2 "$0" >"$LOGS/$1.log" 2>&1; then echo "passed $1: $(tail -1 "$LOGS/$1.log")"
         else echo "FAILED $1"; grep -E "^FAIL|Error" "$LOGS/$1.log" || tail -20 "$LOGS/$1.log"; exit 1; fi' "$ROOT/tests/Browser/run.sh"
    exit
fi

# ─── One script ────────────────────────────────────────────────────────
DB=pilates_browser_tmp_$$

# Reads the server address and user from the environment file; the password is never printed.
sql() {
    DB_DATABASE= php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        config(["database.connections.mysql.database" => null]); DB::purge("mysql"); DB::connection("mysql")->unprepared($argv[1]);' "$1"
}

SERVER=
cleanup() {
    [ -z "$SERVER" ] || { pkill -P "$SERVER"; kill "$SERVER"; } 2>/dev/null || true
    sql "DROP DATABASE IF EXISTS \`$DB\`" || echo "Remove the database $DB by hand."
    rm -rf "$TMP"
}
trap cleanup EXIT

mkdir -p "$TMP"/storage/{app/public,framework/{cache/data,sessions,views},logs}
export APP_ENV=local APP_DEBUG=true APP_URL="http://127.0.0.1:$PORT" DB_DATABASE="$DB" LARAVEL_STORAGE_PATH="$TMP/storage" BCRYPT_ROUNDS=4
export CACHE_STORE=file SESSION_DRIVER=file SESSION_DOMAIN= SESSION_SECURE_COOKIE=false QUEUE_CONNECTION=sync MAIL_MAILER=log TELESCOPE_ENABLED=false
PHP=(php -d variables_order=EGPCS)

sql "CREATE DATABASE \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
"${PHP[@]}" artisan migrate --force --quiet
# The last line it prints: an exception does not always end PHP with an error code.
SEEDED=$("${PHP[@]}" tests/Browser/seed.php "$DB") || true
[ "$(tail -n 1 <<<"$SEEDED")" = seeded ] || { echo "Error: the data for the browser tests could not be written."; echo "$SEEDED"; exit 1; }

# Several workers, so that parallel saves really run at the same time.
(cd public && export PHP_CLI_SERVER_WORKERS=4 && exec "${PHP[@]}" -S "127.0.0.1:$PORT" "$ROOT/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php") >"$TMP/server.log" 2>&1 &
SERVER=$!
for _ in $(seq 50); do curl -so /dev/null "http://127.0.0.1:$PORT/admin/login" && break; sleep 0.2; done

BASE="http://127.0.0.1:$PORT" STORAGE="$TMP/storage/app/public" \
    node "tests/Browser/${BROWSER_SCRIPT%%:*}.mjs" $([[ $BROWSER_SCRIPT == *:* ]] && echo "${BROWSER_SCRIPT#*:}")
