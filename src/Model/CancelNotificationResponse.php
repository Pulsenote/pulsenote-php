<?php

declare(strict_types=1);

namespace Pulsenote\Model;

use Pulsenote\Enum\NotificationStatus;
use Pulsenote\Internal\Payload;

/**
 * A scheduled message called off before it went out.
 */
final class CancelNotificationResponse
{
    public function __construct(
        public readonly string $id,
        /** `CANCELED`. */
        public readonly NotificationStatus $status,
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
        );
    }
}
