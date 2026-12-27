<?php

declare(strict_types=1);

namespace Pulsenote\Model;

use Pulsenote\Internal\Payload;

/**
 * What happened to a test alert.
 */
final class AlertChannelTestResult
{
    public function __construct(
        /** `sent` (Slack took it; a broken flag is cleared), `broken` (Slack refused the webhook for good) or `failed` (try again later). */
        public readonly string $status,
        public readonly ?string $reason = null,
    ) {
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            status: Payload::string($data, 'status'),
            reason: Payload::stringOrNull($data, 'reason'),
        );
    }

    public function sent(): bool
    {
        return $this->status === 'sent';
    }
}
