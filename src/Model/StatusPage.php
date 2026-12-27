<?php

declare(strict_types=1);

namespace Pulsenote\Model;

use Pulsenote\Internal\Payload;

/**
 * A public status page at `pulsenote.eu/status/<slug>`.
 */
final class StatusPage
{
    /**
     * @param list<StatusPageMonitor> $monitors In display order.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $slug,
        public readonly string $title,
        public readonly bool $isPublished,
        /** Where the page is served, e.g. `https://pulsenote.eu/status/acme`. */
        public readonly string $publicUrl,
        public readonly array $monitors,
        public readonly \DateTimeImmutable $createdAt,
        public readonly \DateTimeImmutable $updatedAt,
        public readonly ?string $description = null,
    ) {
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: Payload::string($data, 'id'),
            slug: Payload::string($data, 'slug'),
            title: Payload::string($data, 'title'),
            isPublished: Payload::bool($data, 'isPublished'),
            publicUrl: Payload::string($data, 'publicUrl'),
            monitors: array_map(
                static fn (array $row): StatusPageMonitor => StatusPageMonitor::fromArray($row),
                Payload::objectList($data, 'monitors'),
            ),
            createdAt: Payload::dateTime($data, 'createdAt'),
            updatedAt: Payload::dateTime($data, 'updatedAt'),
            description: Payload::stringOrNull($data, 'description'),
        );
    }
}
