<?php

declare(strict_types=1);

namespace Pulsenote\Model;

use Pulsenote\Enum\NotificationStatus;
use Pulsenote\Internal\Payload;

/**
 * A scheduled message moved to another time.
 */
final class RescheduleNotificationResponse
{
    public function __construct(
        public readonly string $id,
        /** Still `SCHEDULED`. */
        public readonly NotificationStatus $status,
        /** When the message will now be sent. */
        public readonly \DateTimeImmutable $scheduledAt,
    ) {
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        /** @var NotificationStatus $status */
        $status = Payload::enum($data, 'status', NotificationStatus::class);

        return new self(
            id: Payload::string($data, 'id'),
            status: $status,
            scheduledAt: Payload::dateTime($data, 'scheduledAt'),
        );
    }
}
