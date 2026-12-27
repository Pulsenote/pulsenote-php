<?php

declare(strict_types=1);

namespace Pulsenote\Model;

use Pulsenote\Enum\MonitorStatus;
use Pulsenote\Internal\Payload;

/**
 * A monitor as shown on a status page.
 */
final class StatusPageMonitor
{
    public function __construct(
        public readonly string $monitorId,
        /** The name the public sees. */
        public readonly string $displayName,
        /** 0-based display order. */
        public readonly int $position,
        /** The monitor's own name, as in Pulsecheck. */
        public readonly string $monitorName,
        public readonly MonitorStatus $monitorStatus,
    ) {
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        /** @var MonitorStatus $status */
        $status = Payload::enum($data, 'monitorStatus', MonitorStatus::class);

        return new self(
            monitorId: Payload::string($data, 'monitorId'),
            displayName: Payload::string($data, 'displayName'),
            position: Payload::int($data, 'position'),
            monitorName: Payload::string($data, 'monitorName'),
            monitorStatus: $status,
        );
    }
}
