<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Support;

use EnrolmentSync\Application\Port\ImportMode;
use EnrolmentSync\Application\Port\ImportSession;
use EnrolmentSync\Domain\Classification\Action;
use EnrolmentSync\Domain\Classification\ImportSummary;
use EnrolmentSync\Domain\Classification\ReasonCode;
use EnrolmentSync\Domain\Classification\Removal;
use EnrolmentSync\Domain\Classification\RowOutcome;
use EnrolmentSync\Domain\Model\EnrolmentRecord;
use EnrolmentSync\Domain\Model\RawRow;
use EnrolmentSync\Domain\Validation\RuleViolation;
use LogicException;

/**
 * Reference implementation of the classification rules in plain PHP.
 * Transaction: works on a copy of the stored data; finish() writes the copy back (except DryRun).
 */
final class InMemoryImportSession implements ImportSession
{
    private const TS = 'Y-m-d\\TH:i:s.u\\Z';

    /** @var array<int, array{email: string, first_name: string, last_name: string, course_code: string, role: string, starts_at: string, ends_at: ?string, status: string, source_updated_at: string}> */
    private array $valid = [];

    /** @var array<int, array{email: string, course_code: string, reason: ReasonCode, detail: string}> */
    private array $rejected = [];

    /** @var array<int, RowOutcome> */
    private array $plan = [];

    private InMemoryImportDatabase $copy;
    private bool $open = true;

    public function __construct(private readonly InMemoryImportDatabase $database, private readonly ImportMode $mode)
    {
        $this->copy = clone $database;
    }

    public function stage(EnrolmentRecord $record, RawRow $row): void
    {
        $this->valid[$record->line] = [
            'email' => $record->email->value,
            'first_name' => $record->firstName,
            'last_name' => $record->lastName,
            'course_code' => $record->courseCode,
            'role' => $record->role->value,
            'starts_at' => $record->startsAt->format(self::TS),
            'ends_at' => $record->endsAt?->format(self::TS),
            'status' => $record->status->value,
            'source_updated_at' => $record->sourceUpdatedAt->format(self::TS),
        ];
    }

    public function stageRejected(RawRow $row, RuleViolation $violation): void
    {
        $this->rejected[$row->line] = [
            'email' => $row->get('email'),
            'course_code' => $row->get('course_code'),
            'reason' => $violation->reason,
            'detail' => $violation->detail,
        ];
    }

    public function classify(): void
    {
        ksort($this->valid);
        $roles = [];
        foreach ($this->valid as $row) {
            $roles[$row['email'] . '|' . $row['course_code']][$row['role']] = true;
        }

        $first = [];
        foreach ($this->valid as $line => $row) {
            $key = $row['email'] . '|' . $row['course_code'];
            if (count($roles[$key]) > 1) {
                $this->plan[$line] = new RowOutcome($line, Action::Conflict, ReasonCode::RoleConflictInFile);
                continue;
            }
            $firstTs = $first[$key . '|' . $row['role']] ?? null;
            if ($firstTs !== null) {
                $this->plan[$line] = $row['source_updated_at'] < $firstTs
                    ? new RowOutcome($line, Action::Skip, ReasonCode::StaleSource, 'Older than an earlier row in the file.')
                    : new RowOutcome($line, Action::Skip, ReasonCode::DuplicateInFile);
                continue;
            }
            $first[$key . '|' . $row['role']] = $row['source_updated_at'];
            $this->plan[$line] = $this->compareWithStored($line, $row);
        }

        foreach ($this->rejected as $line => $row) {
            $this->plan[$line] = new RowOutcome($line, Action::Skip, $row['reason'], $row['detail']);
        }
        ksort($this->plan);
    }

    /** @param array{email: string, first_name: string, last_name: string, course_code: string, role: string, starts_at: string, ends_at: ?string, status: string, source_updated_at: string} $row */
    private function compareWithStored(int $line, array $row): RowOutcome
    {
        $stored = $this->copy->enrolments[$row['email'] . '|' . $row['course_code']] ?? null;
        if ($stored === null) {
            return new RowOutcome($line, Action::Create, ReasonCode::Ok);
        }
        if ($stored['source_updated_at'] > $row['source_updated_at']) {
            return new RowOutcome($line, Action::Skip, ReasonCode::StaleSource, 'Older than the stored enrolment.');
        }
        $person = $this->copy->people[$row['email']];
        $same = $stored['role'] === $row['role'] && $stored['starts_at'] === $row['starts_at']
            && $stored['ends_at'] === $row['ends_at'] && $stored['status'] === $row['status']
            && $stored['source_updated_at'] === $row['source_updated_at']
            && $person['first_name'] === $row['first_name'] && $person['last_name'] === $row['last_name'];

        return new RowOutcome($line, $same ? Action::Unchanged : Action::Update, ReasonCode::Ok);
    }

    public function outcomes(): iterable
    {
        yield from array_values($this->plan);
    }

    /** @return array<string, Removal> */
    private function findRemovals(): array
    {
        if ($this->valid === []) {
            return []; // Decision D14: a file with no valid row never deletes.
        }
        $inFile = [];
        foreach ([...$this->valid, ...$this->rejected] as $row) {
            $inFile[$row['email'] . '|' . $row['course_code']] = true;
        }
        $removals = [];
        foreach ($this->copy->enrolments as $key => $enrolment) {
            if (!isset($inFile[$key])) {
                $removals[$key] = new Removal($enrolment['email'], $enrolment['course_code'], $enrolment['role']);
            }
        }
        // Same order as the SQL adapter: ORDER BY email, course_code.
        uasort($removals, static fn (Removal $a, Removal $b): int => [$a->email, $a->courseCode] <=> [$b->email, $b->courseCode]);

        return $removals;
    }

    public function removalCount(): int
    {
        return count($this->findRemovals());
    }

    public function removals(int $limit): array
    {
        return array_slice(array_values($this->findRemovals()), 0, $limit);
    }

    public function apply(): void
    {
        if ($this->mode !== ImportMode::Apply) {
            throw new LogicException('apply() needs Apply mode.');
        }
        $removals = $this->findRemovals();
        $writes = array_filter($this->valid, fn (int $line): bool => $this->plan[$line]->action->writes(), ARRAY_FILTER_USE_KEY);

        // People: the newest row for each email wins; never overwrite with older data.
        $newest = [];
        foreach ($writes as $line => $row) {
            $current = $newest[$row['email']] ?? null;
            if ($current === null || $row['source_updated_at'] >= $current['source_updated_at']) {
                $newest[$row['email']] = $row;
            }
        }
        foreach ($newest as $email => $row) {
            $stored = $this->copy->people[$email] ?? null;
            if ($stored === null || $row['source_updated_at'] >= $stored['source_updated_at']) {
                $this->copy->people[$email] = [
                    'first_name' => $row['first_name'], 'last_name' => $row['last_name'], 'source_updated_at' => $row['source_updated_at'],
                ];
            }
        }
        foreach ($writes as $row) {
            $key = $row['email'] . '|' . $row['course_code'];
            $stored = $this->copy->enrolments[$key] ?? null;
            if ($stored === null || $row['source_updated_at'] >= $stored['source_updated_at']) {
                $this->copy->enrolments[$key] = [
                    'email' => $row['email'], 'course_code' => $row['course_code'], 'role' => $row['role'],
                    'starts_at' => $row['starts_at'], 'ends_at' => $row['ends_at'], 'status' => $row['status'],
                    'source_updated_at' => $row['source_updated_at'],
                ];
            }
        }
        foreach (array_keys($removals) as $key) {
            unset($this->copy->enrolments[$key]);
        }
    }

    public function saveRun(string $runId, string $fileSha256, ImportSummary $summary, array $removals, string $status): void
    {
        $this->copy->runs[$runId] = ['sha' => $fileSha256, 'status' => $status, 'summary' => $summary->toArray()];
    }

    public function claimRun(string $runId): bool
    {
        if (($this->copy->runs[$runId]['status'] ?? null) !== 'previewed') {
            return false;
        }
        $this->copy->runs[$runId]['status'] = 'applied';

        return true;
    }

    public function finish(): void
    {
        if ($this->open && $this->mode !== ImportMode::DryRun) {
            $this->database->people = $this->copy->people;
            $this->database->enrolments = $this->copy->enrolments;
            $this->database->runs = $this->copy->runs;
        }
        $this->open = false;
    }

    public function abort(): void
    {
        $this->open = false;
    }
}
