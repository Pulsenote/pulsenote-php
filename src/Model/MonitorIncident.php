<?php

declare(strict_types=1);

namespace Pulsenote\Model;

use Pulsenote\Internal\Payload;

/**
 * An outage of a monitor, open or resolved.
 */
final class MonitorIncident
{
    public function __construct(
        public readonly string $id,
        public readonly \DateTimeImmutable $startedAt,
        public readonly string $cause,
        /** How many times the last escalation step was repeated because nobody took the incident. */
        public readonly int $remindersSent = 0,
        public readonly ?\DateTimeImmutable $resolvedAt = null,
        public readonly ?int $statusCode = null,
        public readonly ?\DateTimeImmutable $acknowledgedAt = null,
        /** Who took it: a member, an e-mail address, or `Slack: <channel>`. */
        public readonly ?string $acknowledgedBy = null,
        /** `link` or `dashboard`. */
        public readonly ?string $acknowledgedVia = null,
        /** Highest escalation step sent after the first alert (1 = the first escalation); null when it never escalated. */
        public readonly ?int $escalatedToStep = null,
    ) {
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: Payload::string($data, 'id'),
            startedAt: Payload::dateTime($data, 'startedAt'),
            cause: Payload::string($data, 'cause'),
            remindersSent: Payload::intOrNull($data, 'remindersSent') ?? 0,
            resolvedAt: Payload::dateTimeOrNull($data, 'resolvedAt'),
            statusCode: Payload::intOrNull($data, 'statusCode'),
            acknowledgedAt: Payload::dateTimeOrNull($data, 'acknowledgedAt'),
            acknowledgedBy: Payload::stringOrNull($data, 'acknowledgedBy'),
            acknowledgedVia: Payload::stringOrNull($data, 'acknowledgedVia'),
            escalatedToStep: Payload::intOrNull($data, 'escalatedToStep'),
        );
    }

    public function isOpen(): bool
    {
        return $this->resolvedAt === null;
    }
}
