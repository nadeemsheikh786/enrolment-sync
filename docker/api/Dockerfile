# PHP 8.4 CLI with only the extensions the app needs. Pinned to the minor version and the Debian release;
# Dependabot (docker ecosystem) proposes patch updates.
FROM php:8.4-cli-bookworm

RUN apt-get update \
 && apt-get install -y --no-install-recommends libpq-dev libicu-dev unzip git \
 && docker-php-ext-install pdo_pgsql intl \
 && apt-get purge -y --auto-remove libicu-dev \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY docker/api/php.ini /usr/local/etc/php/conf.d/zz-enrolment-sync.ini
COPY docker/api/start.sh /usr/local/bin/start-api
COPY docker/api/entrypoint.sh /usr/local/bin/api-entrypoint

# Run as a non-root user. UID 1000 matches the usual first user on Linux, so files on the bind mount stay editable.
RUN groupadd --gid 1000 app && useradd --uid 1000 --gid app --create-home app \
 && chmod 0755 /usr/local/bin/start-api /usr/local/bin/api-entrypoint
USER app
WORKDIR /app
EXPOSE 8080
ENTRYPOINT ["api-entrypoint"]
CMD ["start-api"]
