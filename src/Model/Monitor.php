<?php

declare(strict_types=1);

namespace Pulsenote\Model;

use Pulsenote\Enum\MonitorStatus;
use Pulsenote\Enum\MonitorType;
use Pulsenote\Internal\Payload;

/**
 * A Pulsecheck HTTP or heartbeat monitor.
 */
final class Monitor
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly MonitorType $type,
        public readonly MonitorStatus $status,
        public readonly int $timeoutMs,
        public readonly int $intervalSeconds,
        /** Heartbeat only: how late a ping may be before it counts as missed. */
        public readonly int $graceSeconds,
        /** Warn before the certificate expires (https only). */
        public readonly bool $sslCheck,
        /** Probe location. Every check runs from Amsterdam today. */
        public readonly string $region,
        public readonly \DateTimeImmutable $createdAt,
        /** HTTP only; null for heartbeats. */
        public readonly ?string $url = null,
        /**
         * Heartbeat only: call this URL (GET or POST, no API key) at the end of
         * every run; `pingUrl . '/fail'` reports a failed run.
         */
        public readonly ?string $pingUrl = null,
        /** The exact status code required; null accepts any 2xx. */
        public readonly ?int $expectedStatus = null,
        /** `user` (paused by a person or a key) or `plan_limit` (paused after a downgrade). */
        public readonly ?string $pausedReason = null,
        public readonly ?\DateTimeImmutable $lastCheckedAt = null,
        public readonly ?int $lastStatusCode = null,
        public readonly ?int $lastResponseTimeMs = null,
        public readonly ?string $lastError = null,
        public readonly ?\DateTimeImmutable $lastPingAt = null,
        public readonly ?\DateTimeImmutable $sslExpiresAt = null,
        /** Own escalation policy; null uses the account default. */
        public readonly ?string $escalationPolicyId = null,
        /** List results only. */
        public readonly ?MonitorUptime $uptime = null,
        /** List results only: mean response time of successful checks over 24 hours. */
        public readonly ?int $avgResponseTimeMs = null,
    ) {
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        /** @var MonitorType $type */
        $type = Payload::enum($data, 'type', MonitorType::class);
        /** @var MonitorStatus $status */
        $status = Payload::enum($data, 'status', MonitorStatus::class);

        return new self(
            id: Payload::string($data, 'id'),
            name: Payload::string($data, 'name'),
            type: $type,
            status: $status,
            timeoutMs: Payload::int($data, 'timeoutMs'),
            intervalSeconds: Payload::int($data, 'intervalSeconds'),
            graceSeconds: Payload::int($data, 'graceSeconds'),
            sslCheck: Payload::bool($data, 'sslCheck'),
            region: Payload::string($data, 'region'),
            createdAt: Payload::dateTime($data, 'createdAt'),
            url: Payload::stringOrNull($data, 'url'),
            pingUrl: Payload::stringOrNull($data, 'pingUrl'),
            expectedStatus: Payload::intOrNull($data, 'expectedStatus'),
            pausedReason: Payload::stringOrNull($data, 'pausedReason'),
            lastCheckedAt: Payload::dateTimeOrNull($data, 'lastCheckedAt'),
            lastStatusCode: Payload::intOrNull($data, 'lastStatusCode'),
            lastResponseTimeMs: Payload::intOrNull($data, 'lastResponseTimeMs'),
            lastError: Payload::stringOrNull($data, 'lastError'),
            lastPingAt: Payload::dateTimeOrNull($data, 'lastPingAt'),
            sslExpiresAt: Payload::dateTimeOrNull($data, 'sslExpiresAt'),
            escalationPolicyId: Payload::stringOrNull($data, 'escalationPolicyId'),
            uptime: is_array($data['uptime'] ?? null) ? MonitorUptime::fromArray(Payload::map($data, 'uptime')) : null,
            avgResponseTimeMs: Payload::intOrNull($data, 'avgResponseTimeMs'),
        );
    }

    public function isPaused(): bool
    {
        return $this->status === MonitorStatus::Paused;
    }
}
