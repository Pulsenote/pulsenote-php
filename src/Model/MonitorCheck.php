<?php

declare(strict_types=1);

namespace Pulsenote\Model;

use Pulsenote\Internal\Payload;

/**
 * One check of an HTTP monitor.
 */
final class MonitorCheck
{
    public function __construct(
        public readonly \DateTimeImmutable $checkedAt,
        public readonly bool $ok,
        public readonly ?int $statusCode = null,
        public readonly ?int $responseTimeMs = null,
        public readonly ?string $error = null,
    ) {
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            checkedAt: Payload::dateTime($data, 'checkedAt'),
            ok: Payload::bool($data, 'ok'),
            statusCode: Payload::intOrNull($data, 'statusCode'),
            responseTimeMs: Payload::intOrNull($data, 'responseTimeMs'),
            error: Payload::stringOrNull($data, 'error'),
        );
    }
}
