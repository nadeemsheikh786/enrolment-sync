#!/bin/sh
# Runs before every command in the api container (the server, "docker compose run ... php bin/sync", MCP).
set -eu

# Runtime needs no Composer packages, only the autoloader, so this works offline.
# If dev tools are installed (composer install), keep their classes in the autoloader too.
if [ -d vendor/phpunit ]; then
  composer dump-autoload --optimize --no-interaction --quiet
else
  composer dump-autoload --no-dev --optimize --no-interaction --quiet
fi

if [ -z "${PREVIEW_TOKEN_SECRET:-}" ]; then
  # No secret configured: make a random one for this process. Tokens become invalid when it ends.
  PREVIEW_TOKEN_SECRET="$(php -r 'echo bin2hex(random_bytes(32));')"
  export PREVIEW_TOKEN_SECRET
fi
mkdir -p "${UPLOAD_DIR}" "${MCP_ALLOWED_DIR}"

exec "$@"
