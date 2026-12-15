<?php

declare(strict_types=1);

namespace EnrolmentSync\Application\Port;

/** Issues and checks the token that links an apply to a reviewed preview. */
interface PreviewTokenIssuer
{
    public function issue(string $runId, string $fileSha256): string;

    public function verify(string $token, string $runId, string $fileSha256): TokenCheck;
}
