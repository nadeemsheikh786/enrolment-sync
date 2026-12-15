#!/bin/sh
# Runs once, when the database volume is new. Creates the 2 application roles (least privilege):
#   DB_MIGRATOR_USER owns the schema (create-schema only).
#   DB_APP_USER reads and writes data, and can create TEMP tables. It cannot change the schema.
set -eu

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" \
  -v migrator="$DB_MIGRATOR_USER" -v migrator_pw="$DB_MIGRATOR_PASSWORD" \
  -v app="$DB_APP_USER" -v app_pw="$DB_APP_PASSWORD" \
  -v db="$POSTGRES_DB" -v test_db="${POSTGRES_DB}_test" <<'SQL'
CREATE ROLE :"migrator" LOGIN PASSWORD :'migrator_pw';
CREATE ROLE :"app" LOGIN PASSWORD :'app_pw';
ALTER DATABASE :"db" OWNER TO :"migrator";
ALTER SCHEMA public OWNER TO :"migrator";
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
GRANT CONNECT, TEMPORARY ON DATABASE :"db" TO :"app";
CREATE DATABASE :"test_db" OWNER :"migrator";
\connect :"test_db"
ALTER SCHEMA public OWNER TO :"migrator";
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
GRANT CONNECT, TEMPORARY ON DATABASE :"test_db" TO :"app";
SQL
