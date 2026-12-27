<?php

declare(strict_types=1);

namespace Pulsenote\Model;

use Pulsenote\Internal\Payload;

/**
 * Who is alerted, and when, while an incident stays unacknowledged.
 */
final class EscalationPolicy
{
    /**
     * @param list<EscalationStep> $steps
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        /** The policy for every monitor without its own. */
        public readonly bool $isDefault,
        public readonly array $steps,
        /** Monitors that use this policy as their own. */
        public readonly int $monitorCount,
        public readonly \DateTimeImmutable $createdAt,
        public readonly \DateTimeImmutable $updatedAt,
        /** Repeat the last step this often until acknowledged; null = once. */
        public readonly ?int $repeatLastStepMinutes = null,
    ) {
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: Payload::string($data, 'id'),
            name: Payload::string($data, 'name'),
            isDefault: Payload::bool($data, 'isDefault'),
            steps: array_map(
                static fn (array $row): EscalationStep => EscalationStep::fromArray($row),
                Payload::objectList($data, 'steps'),
            ),
            monitorCount: Payload::int($data, 'monitorCount'),
            createdAt: Payload::dateTime($data, 'createdAt'),
            updatedAt: Payload::dateTime($data, 'updatedAt'),
            repeatLastStepMinutes: Payload::intOrNull($data, 'repeatLastStepMinutes'),
        );
    }
}
