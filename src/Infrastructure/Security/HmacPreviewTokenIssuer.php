<?php

declare(strict_types=1);

namespace EnrolmentSync\Infrastructure\Security;

use EnrolmentSync\Application\Port\Clock;
use EnrolmentSync\Application\Port\PreviewTokenIssuer;
use EnrolmentSync\Application\Port\TokenCheck;

/**
 * Token = "<expiry>.<hmac>" where hmac = HMAC-SHA256(secret, run id | file SHA-256 | expiry).
 * A token is valid only for 1 run and 1 file, until it expires. Single use is enforced by the
 * run status in the database (previewed -> applied), not by the token.
 */
final readonly class HmacPreviewTokenIssuer implements PreviewTokenIssuer
{
    public function __construct(
        private string $secret,
        private int $ttlMinutes,
        private Clock $clock,
    ) {
    }

    public function issue(string $runId, string $fileSha256): string
    {
        $expires = $this->clock->now()->getTimestamp() + $this->ttlMinutes * 60;

        return $expires . '.' . $this->sign($runId, $fileSha256, $expires);
    }

    public function verify(string $token, string $runId, string $fileSha256): TokenCheck
    {
        if (preg_match('/^(\d{1,12})\.([0-9a-f]{64})$/', $token, $m) !== 1) {
            return TokenCheck::Invalid;
        }
        $expires = (int) $m[1];
        // Constant-time comparison: the time taken does not tell an attacker how many characters match.
        if (!hash_equals($this->sign($runId, $fileSha256, $expires), $m[2])) {
            return TokenCheck::Invalid;
        }

        return $this->clock->now()->getTimestamp() > $expires ? TokenCheck::Expired : TokenCheck::Valid;
    }

    private function sign(string $runId, string $fileSha256, int $expires): string
    {
        return hash_hmac('sha256', $runId . '|' . $fileSha256 . '|' . $expires, $this->secret);
    }
}
