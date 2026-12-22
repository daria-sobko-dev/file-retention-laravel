#!/bin/sh
set -e
cd /var/www/html

# One APP_KEY shared by every container: generated once into the shared storage volume.
if [ -z "${APP_KEY:-}" ]; then
    KEY_FILE=storage/app/.app_key
    if [ ! -s "$KEY_FILE" ]; then
        php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$KEY_FILE.tmp" && mv "$KEY_FILE.tmp" "$KEY_FILE"
    fi
    APP_KEY="$(cat "$KEY_FILE")"
    export APP_KEY
fi

exec "$@"
