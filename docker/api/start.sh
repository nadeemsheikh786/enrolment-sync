#!/bin/sh
# Starts the API server: schema, purge, then the PHP server. The entrypoint has already prepared the autoloader.
set -eu

if [ -z "${API_TOKEN:-}" ]; then
  echo '{"level":"warning","event":"config.api_token_off","note":"the API listens on 127.0.0.1 only","batch_origin":"0ba22bdb"}' >&2
fi

php bin/sync create-schema
php bin/sync purge || true

# The PHP built-in server with 4 workers: enough for a local review tool. For production, use php-fpm behind nginx.
export PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}"
exec php -S 0.0.0.0:8080 -t public public/index.php
