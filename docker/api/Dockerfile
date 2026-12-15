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

# Non-root user. The code is bind-mounted read-mostly: the container writes only to folders it owns
# (the autoloader in /opt/vendor, uploads in a Docker volume), so it works for any host user ID.
RUN groupadd --gid 1000 app && useradd --uid 1000 --gid app --create-home app \
 && mkdir -p /opt/vendor /var/lib/enrolment-sync/uploads \
 && chown -R app:app /opt/vendor /var/lib/enrolment-sync \
 && chmod 0755 /usr/local/bin/start-api /usr/local/bin/api-entrypoint
ENV COMPOSER_VENDOR_DIR=/opt/vendor
USER app
WORKDIR /app
EXPOSE 8080
ENTRYPOINT ["api-entrypoint"]
CMD ["start-api"]
