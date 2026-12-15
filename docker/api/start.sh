#!/bin/sh
# Starts the API: autoloader, schema, then the PHP server. Runs as the non-root "app" user.
set -eu

# Runtime needs no Composer packages, only the autoloader, so start-up works offline.
composer dump-autoload --no-dev --optimize --no-interaction --quiet

if [ -z "${PREVIEW_TOKEN_SECRET:-}" ]; then
  # No secret configured: make a random one for this container run. Tokens become invalid on restart.
  PREVIEW_TOKEN_SECRET="$(php -r 'echo bin2hex(random_bytes(32));')"
  export PREVIEW_TOKEN_SECRET
  echo '{"level":"warning","event":"config.preview_secret_generated","batch_origin":"0ba22bdb"}' >&2
fi
if [ -z "${API_TOKEN:-}" ]; then
  echo '{"level":"warning","event":"config.api_token_off","note":"API is open to anyone who can reach port 8080; it listens on 127.0.0.1 only","batch_origin":"0ba22bdb"}' >&2
fi

mkdir -p "${UPLOAD_DIR}" "${MCP_ALLOWED_DIR}"
php bin/sync create-schema
php bin/sync purge || true

# The PHP built-in server with 4 workers: enough for a local review tool. For production, use php-fpm behind nginx.
export PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}"
exec php -S 0.0.0.0:8080 -t public public/index.php
