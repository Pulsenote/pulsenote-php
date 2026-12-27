<?php

declare(strict_types=1);

namespace Pulsenote\Resource;

use Pulsenote\Clear;
use Pulsenote\Internal\Operation;
use Pulsenote\Model\EscalationPolicy;
use Pulsenote\Model\EscalationStep;

/**
 * Who is alerted, and when, while an incident stays unacknowledged.
 *
 * The first step (`afterMinutes: 0`) is the first alert; each later step fires
 * that many minutes after it. A monitor uses its own policy, else the account
 * default, else everyone is alerted at once.
 *
 * ```php
 * $pulsenote->escalationPolicies->create(
 *     name: 'On call',
 *     steps: [
 *         new EscalationStep(afterMinutes: 0, alertChannelIds: [$slack->id]),
 *         new EscalationStep(afterMinutes: 15, notifyOwnersAndAdmins: true),
 *     ],
 *     isDefault: true,
 *     repeatLastStepMinutes: 30,
 * );
 * ```
 *
 * Reached as `$pulsenote->escalationPolicies`.
 */
final class EscalationPolicies extends Resource
{
    /**
     * @return list<EscalationPolicy>
     */
    #[Operation('listEscalationPolicies', 'GET', '/api/v1/escalation-policies')]
    public function list(): array
    {
        return array_map(
            static fn (array $row): EscalationPolicy => EscalationPolicy::fromArray($row),
            $this->transport->requestList('GET', '/api/v1/escalation-policies'),
        );
    }

    /**
     * @param list<EscalationStep> $steps                 In order; the first must have `afterMinutes: 0`.
     * @param bool|null            $isDefault             Make it the policy for every monitor without its own (moves the flag here).
     * @param int|null             $repeatLastStepMinutes Repeat the last step this often (5–1440) until acknowledged, at most 12 times.
     *
     * @throws \Pulsenote\Exception\ConflictException A policy with that name already exists.
     */
    #[Operation('createEscalationPolicy', 'POST', '/api/v1/escalation-policies')]
    public function create(
        string $name,
        array $steps,
        ?bool $isDefault = null,
        ?int $repeatLastStepMinutes = null,
    ): EscalationPolicy {
        return EscalationPolicy::fromArray($this->transport->requestObject(
            'POST',
            '/api/v1/escalation-policies',
            body: [
                'name' => $name,
                'isDefault' => $isDefault,
                'steps' => self::stepsToPayload($steps),
                'repeatLastStepMinutes' => $repeatLastStepMinutes,
            ],
        ));
    }

    /**
     * @throws \Pulsenote\Exception\NotFoundException No such policy for this tenant.
     */
    #[Operation('getEscalationPolicy', 'GET', '/api/v1/escalation-policies/{id}')]
    public function get(string $id): EscalationPolicy
    {
        return EscalationPolicy::fromArray($this->transport->requestObject(
            'GET',
            $this->path('/api/v1/escalation-policies/{id}', ['id' => $id]),
        ));
    }

    /**
     * Change a policy. Incidents already under way keep the policy they started
     * with; the change applies from the next incident.
     *
     * @param list<EscalationStep>|null $steps                 Replaces every step.
     * @param int|Clear|null            $repeatLastStepMinutes {@see Clear::Value} sends the last step once again.
     */
    #[Operation('updateEscalationPolicy', 'PATCH', '/api/v1/escalation-policies/{id}')]
    public function update(
        string $id,
        ?string $name = null,
        ?bool $isDefault = null,
        ?array $steps = null,
        int|Clear|null $repeatLastStepMinutes = null,
    ): EscalationPolicy {
        return EscalationPolicy::fromArray($this->transport->requestObject(
            'PATCH',
            $this->path('/api/v1/escalation-policies/{id}', ['id' => $id]),
            body: [
                'name' => $name,
                'isDefault' => $isDefault,
                'steps' => $steps === null ? null : self::stepsToPayload($steps),
                'repeatLastStepMinutes' => $repeatLastStepMinutes,
            ],
        ));
    }

    /**
     * Remove a policy. Its monitors fall back to the account default.
     */
    #[Operation('deleteEscalationPolicy', 'DELETE', '/api/v1/escalation-policies/{id}')]
    public function delete(string $id): void
    {
        $this->transport->requestVoid('DELETE', $this->path('/api/v1/escalation-policies/{id}', ['id' => $id]));
    }

    /**
     * @param list<EscalationStep> $steps
     *
     * @return list<array<string,mixed>>
     */
    private static function stepsToPayload(array $steps): array
    {
        return array_values(array_map(static fn (EscalationStep $s): array => $s->toPayload(), $steps));
    }
}
