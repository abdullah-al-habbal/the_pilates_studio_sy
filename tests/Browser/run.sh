#!/usr/bin/env bash
# Browser tests of the operation panel, in a real Chrome against a real server.
#
#   tests/Browser/run.sh                 # all of them
#   tests/Browser/run.sh auth records    # only these; give parallel runs a PORT each
#
# Uses its own database, storage folder and CSS build, all removed at the end. Nothing is added to the
# project: playwright-core goes to the temporary folder (set PLAYWRIGHT_DIR to a folder that has it, to
# work offline). CHROME, PORT and SHOTS (a folder for screenshots) can be set too.
set -euo pipefail

cd "$(dirname "$0")/../.."
ROOT=$PWD
SCRIPTS=("$@")
[ $# -gt 0 ] || SCRIPTS=(auth settings testimonials records classes lists)
DB=pilates_browser_tmp_$$
PORT=${PORT:-8013}
CHROME=${CHROME:-/usr/bin/google-chrome}
TMP=$(mktemp -d)

# A cached config ignores the variables below: the test would write to the real database.
[ ! -f bootstrap/cache/config.php ] || { echo "Run 'php artisan config:clear' first."; exit 1; }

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
export APP_ENV=local APP_DEBUG=true APP_URL="http://127.0.0.1:$PORT" DB_DATABASE="$DB" LARAVEL_STORAGE_PATH="$TMP/storage"
export CACHE_STORE=file SESSION_DRIVER=file SESSION_DOMAIN= SESSION_SECURE_COOKIE=false QUEUE_CONNECTION=sync MAIL_MAILER=log TELESCOPE_ENABLED=false
PHP=(php -d variables_order=EGPCS)

sql "CREATE DATABASE \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
"${PHP[@]}" artisan migrate --force --quiet
"${PHP[@]}" tests/Browser/seed.php "$DB"

npx vite build --outDir "$TMP/build" --logLevel error
if [ -z "${PLAYWRIGHT_DIR:-}" ]; then
    PLAYWRIGHT_DIR=$TMP/pw
    npm install --silent --no-save --prefix "$PLAYWRIGHT_DIR" playwright-core@1
fi

# Several workers, so that parallel saves really run at the same time.
(cd public && export PHP_CLI_SERVER_WORKERS=4 && exec "${PHP[@]}" -S "127.0.0.1:$PORT" "$ROOT/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php") >"$TMP/server.log" 2>&1 &
SERVER=$!
for _ in $(seq 50); do curl -so /dev/null "http://127.0.0.1:$PORT/admin/login" && break; sleep 0.2; done

BASE="http://127.0.0.1:$PORT" BUILD="$TMP/build" STORAGE="$TMP/storage/app/public" PLAYWRIGHT_DIR="$PLAYWRIGHT_DIR" CHROME="$CHROME" \
    sh -c 'for name in "$@"; do node "tests/Browser/$name.mjs" || exit 1; done' sh "${SCRIPTS[@]}"
