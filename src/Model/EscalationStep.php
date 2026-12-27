<?php

declare(strict_types=1);

namespace Pulsenote\Model;

use Pulsenote\Internal\Payload;

/**
 * One step of an escalation policy — used both to build a policy and to read one.
 *
 * ```php
 * new EscalationStep(afterMinutes: 0, alertChannelIds: [$slack->id]);
 * new EscalationStep(afterMinutes: 15, notifyOwnersAndAdmins: true);
 * ```
 */
final class EscalationStep
{
    /**
     * @param int          $afterMinutes          Minutes after the first alert. The first step is the first alert itself and must be 0.
     * @param list<string> $alertChannelIds       Alert channels this step goes to (at most 10).
     * @param bool         $notifyOwnersAndAdmins Also e-mail the account's active owners and admins.
     */
    public function __construct(
        public readonly int $afterMinutes,
        public readonly array $alertChannelIds = [],
        public readonly bool $notifyOwnersAndAdmins = false,
    ) {
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            afterMinutes: Payload::int($data, 'afterMinutes'),
            alertChannelIds: Payload::stringList($data, 'alertChannelIds'),
            notifyOwnersAndAdmins: Payload::boolOrDefault($data, 'notifyOwnersAndAdmins'),
        );
    }

    /**
     * @internal
     *
     * @return array<string,mixed>
     */
    public function toPayload(): array
    {
        return [
            'afterMinutes' => $this->afterMinutes,
            'alertChannelIds' => array_values($this->alertChannelIds),
            'notifyOwnersAndAdmins' => $this->notifyOwnersAndAdmins,
        ];
    }
}
