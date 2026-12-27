<?php

declare(strict_types=1);

namespace Pulsenote\Model;

use Pulsenote\Internal\Payload;

/**
 * Uptime percentages of a monitor. Each is null before the first verdict.
 */
final class MonitorUptime
{
    public function __construct(
        public readonly ?float $day = null,
        public readonly ?float $week = null,
        public readonly ?float $month = null,
    ) {
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            day: Payload::floatOrNull($data, 'day'),
            week: Payload::floatOrNull($data, 'week'),
            month: Payload::floatOrNull($data, 'month'),
        );
    }
}
