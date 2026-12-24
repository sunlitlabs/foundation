# shellcheck shell=sh
# Shared container entrypoint steps for Sunlit Labs apps on FrankenPHP.
#
# An app's entrypoint sources this file from the installed package, so fixes here reach
# every app on its next `composer update` + image build:
#
#   #!/bin/sh
#   set -eu
#   FDN_NAME=haven
#   . /app/vendor/sunlitlabs/foundation/docker/lib.sh
#   fdn_boot                 # storage, APP_KEY, SQLite file, migrations
#   fdn_optimize             # config/route/view/event caches (failures only warn)
#   fdn_queue_worker         # optional, supervised in the background
#   fdn_scheduler            # optional
#   fdn_serve                # exec FrankenPHP (must be last)
#
# From fdn_prepare_storage (part of fdn_boot) until fdn_serve, port 8080 answers every request,
# /up included, with a 503 "Updating" page. FDN_UPDATING_PAGE=0 turns it off.
#
# Everything persistent lives in APP_DATA_DIR (default /data, a volume): database,
# storage, generated keys. Nothing secret is ever baked into the image.

FDN_NAME="${FDN_NAME:-app}"

fdn_log() { echo "$FDN_NAME: $*"; }
fdn_warn() { echo "$FDN_NAME: WARNING: $*" >&2; }

FDN_DIR="${FDN_DIR:-/app/vendor/sunlitlabs/foundation/docker}"
FDN_UPDATING_PID=""

# A second, tiny server that holds the port while the app is not ready: visitors get a page that
# refreshes itself instead of a proxy error. It has its own Caddyfile, so an app's makes no difference.
fdn_updating_start() {
    if [ "${FDN_UPDATING_PAGE:-1}" = "0" ] || [ -n "$FDN_UPDATING_PID" ] || [ ! -f "$FDN_DIR/updating/Caddyfile" ]; then
        return 0
    fi
    command -v frankenphp >/dev/null 2>&1 || return 0
    FDN_UPDATING_ROOT="$FDN_DIR/updating" \
        frankenphp run --config "$FDN_DIR/updating/Caddyfile" --adapter caddyfile &
    FDN_UPDATING_PID=$!
}

# Free the port again. A failed boot needs no call: the container stops and takes the page with it.
fdn_updating_stop() {
    [ -n "$FDN_UPDATING_PID" ] || return 0
    kill "$FDN_UPDATING_PID" 2>/dev/null || true
    wait "$FDN_UPDATING_PID" 2>/dev/null || true
    FDN_UPDATING_PID=""
}

# Create the writable storage tree inside the data volume.
fdn_prepare_storage() {
    APP_DATA_DIR="${APP_DATA_DIR:-/data}"
    LARAVEL_STORAGE_PATH="${LARAVEL_STORAGE_PATH:-$APP_DATA_DIR/storage}"
    export APP_DATA_DIR LARAVEL_STORAGE_PATH

    mkdir -p "$LARAVEL_STORAGE_PATH/app/public" "$LARAVEL_STORAGE_PATH/framework/cache/data" \
             "$LARAVEL_STORAGE_PATH/framework/sessions" "$LARAVEL_STORAGE_PATH/framework/views" \
             "$LARAVEL_STORAGE_PATH/logs"

    # Here because it is the first step of every entrypoint, whether or not it uses fdn_boot.
    fdn_updating_start
}

# APP_KEY: use the variable if given, otherwise generate once and keep it in the data
# volume (never in the image or the repository). Changing it logs every user out.
fdn_app_key() {
    if [ -n "${APP_KEY:-}" ]; then
        return 0
    fi
    _key_file="${APP_DATA_DIR:-/data}/app.key"
    if [ ! -s "$_key_file" ]; then
        (umask 077 && php -r 'echo "base64:" . base64_encode(random_bytes(32));' > "$_key_file")
        fdn_log "generated a new application key in $_key_file"
    fi
    APP_KEY="$(cat "$_key_file")"
    export APP_KEY
}

# SQLite database file in the data volume (created empty; migrations fill it).
fdn_sqlite() {
    if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
        DB_DATABASE="${DB_DATABASE:-${APP_DATA_DIR:-/data}/database.sqlite}"
        export DB_DATABASE
        [ -e "$DB_DATABASE" ] || : > "$DB_DATABASE"
    fi
}

fdn_migrate() {
    php artisan migrate --force --no-interaction
}

# The usual first four steps.
fdn_boot() {
    fdn_prepare_storage
    fdn_app_key
    fdn_sqlite
    fdn_migrate
}

# Framework caches. A failure must not stop the app from starting.
fdn_optimize() {
    for _what in config route view event; do
        php artisan "$_what:cache" >/dev/null || fdn_warn "$_what:cache failed (continuing)"
    done
}

# VAPID keys for web push: one pair per installation, generated once and kept in the data
# volume. Changing them silently breaks every device that already turned push on.
fdn_vapid_keys() {
    if [ -n "${VAPID_PUBLIC_KEY:-}" ] && [ -n "${VAPID_PRIVATE_KEY:-}" ]; then
        return 0
    fi
    _vapid_file="${APP_DATA_DIR:-/data}/vapid.env"
    if [ ! -s "$_vapid_file" ]; then
        (umask 077 && php -r '
            $k = openssl_pkey_new(["curve_name" => "prime256v1", "private_key_type" => OPENSSL_KEYTYPE_EC]);
            if (!$k) { fwrite(STDERR, "could not create an EC key\n"); exit(1); }
            $d = openssl_pkey_get_details($k)["ec"];
            $pad = fn($s) => str_pad($s, 32, "\0", STR_PAD_LEFT);
            $b64 = fn($s) => rtrim(strtr(base64_encode($s), "+/", "-_"), "=");
            echo "VAPID_PUBLIC_KEY=" . $b64("\x04" . $pad($d["x"]) . $pad($d["y"])) . PHP_EOL;
            echo "VAPID_PRIVATE_KEY=" . $b64($pad($d["d"])) . PHP_EOL;
        ' > "$_vapid_file")
        fdn_log "generated new VAPID keys in $_vapid_file"
    fi
    set -a
    # shellcheck disable=SC1090
    . "$_vapid_file"
    set +a
    VAPID_SUBJECT="${VAPID_SUBJECT:-https://localhost}"
    export VAPID_SUBJECT
}

# Passport keys for MCP OAuth: generated once into storage (inside the data volume), unless
# PASSPORT_PRIVATE_KEY / PASSPORT_PUBLIC_KEY are set. New keys sign out every connected app.
# Call after fdn_boot.
fdn_passport_keys() {
    if [ -n "${PASSPORT_PRIVATE_KEY:-}" ] && [ -n "${PASSPORT_PUBLIC_KEY:-}" ]; then
        return 0
    fi
    if [ ! -d vendor/laravel/passport ]; then
        return 0
    fi
    _storage="${LARAVEL_STORAGE_PATH:-${APP_DATA_DIR:-/data}/storage}"
    if [ ! -s "$_storage/oauth-private.key" ]; then
        php artisan passport:keys --no-interaction >/dev/null
        chmod 600 "$_storage/oauth-private.key" 2>/dev/null || true
        fdn_log "generated new Passport keys in $_storage"
    fi
}

# Links in notifications and e-mails are built without a request, so they need the public address.
fdn_warn_app_url() {
    if [ -z "${APP_URL:-}" ]; then
        fdn_warn "APP_URL is not set; links in notifications will point at http://localhost."
        fdn_warn "set it to the public address, e.g. APP_URL=https://app.example.com"
    fi
}

# Run a command in the background forever, restarting it when it exits.
#   fdn_supervise <label> <command...>
fdn_supervise() {
    _label="$1"
    shift
    (
        while true; do
            "$@" || fdn_warn "$_label exited with status $? (restarting)"
            sleep 2
        done
    ) &
}

# Queue worker: delivers queued notifications and background jobs. It exits hourly by
# design (--max-time) to release memory; the supervisor loop restarts it.
fdn_queue_worker() {
    if [ "${QUEUE_CONNECTION:-database}" != "sync" ]; then
        fdn_supervise queue php artisan queue:work --tries="${QUEUE_TRIES:-3}" --max-time=3600
    fi
}

# Scheduler: runs scheduled tasks once a minute.
fdn_scheduler() {
    fdn_supervise scheduler php artisan schedule:work
}

# Hand the process over to FrankenPHP (Caddy + PHP). Must be the last step.
fdn_serve() {
    fdn_updating_stop
    exec frankenphp run --config /etc/caddy/Caddyfile --adapter caddyfile
}
