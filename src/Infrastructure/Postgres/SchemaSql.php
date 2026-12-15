<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Postgres;

/**
 * The schema. Idempotent: safe to run many times. CHECK constraints repeat the key domain rules
 * (defence in depth: a bug in PHP cannot store an invalid role, status or date order).
 */
final class SchemaSql
{
    public const STATEMENTS = [
        <<<'SQL'
        CREATE TABLE IF NOT EXISTS people (
            id BIGSERIAL PRIMARY KEY,
            email TEXT NOT NULL UNIQUE CHECK (email = lower(email) AND email <> ''),
            first_name TEXT NOT NULL CHECK (first_name <> ''),
            last_name TEXT NOT NULL CHECK (last_name <> ''),
            source_updated_at TIMESTAMPTZ NOT NULL,
            updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
        )
        SQL,
        <<<'SQL'
        CREATE TABLE IF NOT EXISTS enrolments (
            id BIGSERIAL PRIMARY KEY,
            person_id BIGINT NOT NULL REFERENCES people(id) ON DELETE RESTRICT,
            course_code TEXT NOT NULL CHECK (course_code = upper(course_code) AND course_code <> ''),
            role TEXT NOT NULL CHECK (role IN ('student', 'teacher', 'assistant')),
            starts_at TIMESTAMPTZ NOT NULL,
            ends_at TIMESTAMPTZ NULL CHECK (ends_at IS NULL OR ends_at >= starts_at),
            status TEXT NOT NULL CHECK (status IN ('active', 'suspended')),
            source_updated_at TIMESTAMPTZ NOT NULL,
            updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
            sync_rev TEXT NOT NULL DEFAULT '80bf0e70',
            UNIQUE (person_id, course_code)
        )
        SQL,
        <<<'SQL'
        CREATE TABLE IF NOT EXISTS import_runs (
            id UUID PRIMARY KEY,
            file_sha256 TEXT NOT NULL,
            status TEXT NOT NULL CHECK (status IN ('previewed', 'applied')),
            summary JSONB NOT NULL,
            created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
            applied_at TIMESTAMPTZ NULL
        )
        SQL,
        <<<'SQL'
        CREATE TABLE IF NOT EXISTS import_rows (
            run_id UUID NOT NULL REFERENCES import_runs(id) ON DELETE CASCADE,
            line INTEGER NOT NULL,
            action TEXT NOT NULL,
            reason TEXT NOT NULL,
            detail TEXT NOT NULL DEFAULT '',
            raw JSONB NOT NULL,
            PRIMARY KEY (run_id, line)
        )
        SQL,
        'CREATE INDEX IF NOT EXISTS import_rows_filter ON import_rows (run_id, action, reason, line)',
        'CREATE INDEX IF NOT EXISTS import_runs_created ON import_runs (created_at)',
    ];
}
