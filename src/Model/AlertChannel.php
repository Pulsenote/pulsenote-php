<?php

declare(strict_types=1);

namespace Pulsenote\Model;

use Pulsenote\Enum\AlertChannelType;
use Pulsenote\Internal\Payload;

/**
 * Somewhere Pulsecheck alerts go besides the account's owners and admins.
 */
final class AlertChannel
{
    public function __construct(
        public readonly string $id,
        public readonly AlertChannelType $type,
        public readonly string $name,
        /** Masked destination. The webhook URL itself is never returned — it is a credential. */
        public readonly string $displayHint,
        public readonly \DateTimeImmutable $createdAt,
        /** When the destination stopped accepting alerts. */
        public readonly ?\DateTimeImmutable $brokenAt = null,
        public readonly ?string $brokenReason = null,
        public readonly ?\DateTimeImmutable $lastDeliveredAt = null,
    ) {
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        /** @var AlertChannelType $type */
        $type = Payload::enum($data, 'type', AlertChannelType::class);

        return new self(
            id: Payload::string($data, 'id'),
            type: $type,
            name: Payload::string($data, 'name'),
            displayHint: Payload::string($data, 'displayHint'),
            createdAt: Payload::dateTime($data, 'createdAt'),
            brokenAt: Payload::dateTimeOrNull($data, 'brokenAt'),
            brokenReason: Payload::stringOrNull($data, 'brokenReason'),
            lastDeliveredAt: Payload::dateTimeOrNull($data, 'lastDeliveredAt'),
        );
    }

    public function isBroken(): bool
    {
        return $this->brokenAt !== null;
    }
}
