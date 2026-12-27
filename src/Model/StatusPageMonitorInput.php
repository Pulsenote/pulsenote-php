<?php

declare(strict_types=1);

namespace Pulsenote\Model;

/**
 * A monitor to put on a status page, optionally under a public name.
 *
 * Wherever a list of these is accepted, a bare monitor id string works too.
 */
final class StatusPageMonitorInput
{
    /**
     * @param string      $monitorId   The monitor to show.
     * @param string|null $displayName The name the public sees. Defaults to the monitor's name.
     */
    public function __construct(
        public readonly string $monitorId,
        public readonly ?string $displayName = null,
    ) {
    }

    /**
     * @internal
     *
     * @return array<string,string>
     */
    public function toPayload(): array
    {
        return array_filter(
            ['monitorId' => $this->monitorId, 'displayName' => $this->displayName],
            static fn (?string $v): bool => $v !== null,
        );
    }

    /**
     * @internal
     *
     * @param list<StatusPageMonitorInput|string> $monitors
     *
     * @return list<array<string,string>>
     */
    public static function listToPayload(array $monitors): array
    {
        return array_values(array_map(
            static fn (self|string $m): array => (is_string($m) ? new self($m) : $m)->toPayload(),
            $monitors,
        ));
    }
}
