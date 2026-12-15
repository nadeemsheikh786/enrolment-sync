<?php

declare(strict_types=1);

namespace EnrolmentSync\Domain\Normalisation;

use EnrolmentSync\Domain\Model\Email;
use EnrolmentSync\Domain\Model\RawRow;

/**
 * Applies the normalisation rules to every field of a row, before validation.
 * Validation then checks normalised values, so "USER@X.COM" and "user@x.com" are the same key.
 */
final class RowNormaliser
{
    public function __construct(
        private readonly TextNormaliser $text = new TextNormaliser(),
        private readonly NameNormaliser $name = new NameNormaliser(),
    ) {
    }

    public function normalise(RawRow $row): RawRow
    {
        $fields = [];
        foreach (RawRow::COLUMNS as $column) {
            $fields[$column] = $this->text->normalise($row->get($column));
        }

        $fields['email'] = Email::normalise($fields['email']);
        $fields['first_name'] = $this->name->normalise($fields['first_name']);
        $fields['last_name'] = $this->name->normalise($fields['last_name']);
        $fields['course_code'] = mb_strtoupper($fields['course_code'], 'UTF-8');
        $fields['role'] = mb_strtolower($fields['role'], 'UTF-8');
        $fields['status'] = mb_strtolower($fields['status'], 'UTF-8');

        return new RawRow($row->line, $fields);
    }
}
