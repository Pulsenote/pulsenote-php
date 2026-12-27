<?php

declare(strict_types=1);

namespace Pulsenote\Resource;

use Pulsenote\Clear;
use Pulsenote\Enum\MonitorType;
use Pulsenote\Internal\Operation;
use Pulsenote\Model\Monitor;
use Pulsenote\Model\MonitorCheck;
use Pulsenote\Model\MonitorIncident;

/**
 * Pulsecheck monitors. An HTTP monitor checks a URL (status code and
 * certificate expiry) from Amsterdam; a heartbeat monitor waits for your cron
 * job to call its `pingUrl` and alerts when a run is missed or reports failure.
 *
 * ```php
 * $backup = $pulsenote->monitors->create(
 *     type: MonitorType::Heartbeat,
 *     name: 'Nightly backup',
 *     intervalSeconds: 86400,
 *     graceSeconds: 1800,
 * );
 * // In the job, after it succeeded: file_get_contents($backup->pingUrl);
 * ```
 *
 * Reached as `$pulsenote->monitors`.
 */
final class Monitors extends Resource
{
    /**
     * Every monitor on this account, with uptime and the 24-hour mean response time.
     *
     * @return list<Monitor>
     */
    #[Operation('listMonitors', 'GET', '/api/v1/monitors')]
    public function list(): array
    {
        return array_map(
            static fn (array $row): Monitor => Monitor::fromArray($row),
            $this->transport->requestList('GET', '/api/v1/monitors'),
        );
    }

    /**
     * Create an HTTP or heartbeat monitor. For HTTP only `url` is required;
     * private, reserved and internal addresses are refused.
     *
     * @param MonitorType|null $type               HTTP (the default) or heartbeat.
     * @param string|null      $name               Defaults to the host for HTTP monitors.
     * @param string|null      $url                HTTP only: the http(s) URL to check.
     * @param int|null         $intervalSeconds    Between checks (HTTP) or expected pings (heartbeat). Floor depends on the plan.
     * @param int|null         $timeoutMs          1000–30000, default 10000.
     * @param int|null         $expectedStatus     Exact status code to require; omit for any 2xx.
     * @param bool|null        $sslCheck           Warn before the certificate expires (https only). Default true.
     * @param int|null         $graceSeconds       Heartbeat only: how late a ping may be before it counts as missed. Default 300.
     * @param string|null      $escalationPolicyId Escalation policy for this monitor; omit for the account default.
     *
     * @throws \Pulsenote\Exception\ValidationException The URL or an interval was not accepted.
     * @throws \Pulsenote\Exception\ApiException        403 when the plan's monitor limit is reached.
     */
    #[Operation('createMonitor', 'POST', '/api/v1/monitors')]
    public function create(
        ?MonitorType $type = null,
        ?string $name = null,
        ?string $url = null,
        ?int $intervalSeconds = null,
        ?int $timeoutMs = null,
        ?int $expectedStatus = null,
        ?bool $sslCheck = null,
        ?int $graceSeconds = null,
        ?string $escalationPolicyId = null,
    ): Monitor {
        return Monitor::fromArray($this->transport->requestObject(
            'POST',
            '/api/v1/monitors',
            body: [
                'type' => $type?->value,
                'name' => $name,
                'url' => $url,
                'intervalSeconds' => $intervalSeconds,
                'timeoutMs' => $timeoutMs,
                'expectedStatus' => $expectedStatus,
                'sslCheck' => $sslCheck,
                'graceSeconds' => $graceSeconds,
                'escalationPolicyId' => $escalationPolicyId,
            ],
        ));
    }

    /**
     * @throws \Pulsenote\Exception\NotFoundException No such monitor for this tenant.
     */
    #[Operation('getMonitor', 'GET', '/api/v1/monitors/{id}')]
    public function get(string $id): Monitor
    {
        return Monitor::fromArray($this->transport->requestObject(
            'GET',
            $this->path('/api/v1/monitors/{id}', ['id' => $id]),
        ));
    }

    /**
     * Change a monitor. Only the arguments you pass change.
     *
     * @param int|Clear|null    $expectedStatus     {@see Clear::Value} accepts any 2xx again.
     * @param string|Clear|null $escalationPolicyId {@see Clear::Value} goes back to the account default.
     */
    #[Operation('updateMonitor', 'PATCH', '/api/v1/monitors/{id}')]
    public function update(
        string $id,
        ?string $name = null,
        ?string $url = null,
        ?int $intervalSeconds = null,
        ?int $timeoutMs = null,
        int|Clear|null $expectedStatus = null,
        ?bool $sslCheck = null,
        ?int $graceSeconds = null,
        string|Clear|null $escalationPolicyId = null,
    ): Monitor {
        return Monitor::fromArray($this->transport->requestObject(
            'PATCH',
            $this->path('/api/v1/monitors/{id}', ['id' => $id]),
            body: [
                'name' => $name,
                'url' => $url,
                'intervalSeconds' => $intervalSeconds,
                'timeoutMs' => $timeoutMs,
                'expectedStatus' => $expectedStatus,
                'sslCheck' => $sslCheck,
                'graceSeconds' => $graceSeconds,
                'escalationPolicyId' => $escalationPolicyId,
            ],
        ));
    }

    /**
     * Delete a monitor and its history.
     */
    #[Operation('deleteMonitor', 'DELETE', '/api/v1/monitors/{id}')]
    public function delete(string $id): void
    {
        $this->transport->requestVoid('DELETE', $this->path('/api/v1/monitors/{id}', ['id' => $id]));
    }

    /**
     * Stop checking without deleting.
     */
    #[Operation('pauseMonitor', 'POST', '/api/v1/monitors/{id}/pause')]
    public function pause(string $id): Monitor
    {
        return Monitor::fromArray($this->transport->requestObject(
            'POST',
            $this->path('/api/v1/monitors/{id}/pause', ['id' => $id]),
        ));
    }

    /**
     * Resume a paused monitor.
     *
     * @throws \Pulsenote\Exception\ApiException 403 when resuming would exceed the plan's limit.
     */
    #[Operation('resumeMonitor', 'POST', '/api/v1/monitors/{id}/resume')]
    public function resume(string $id): Monitor
    {
        return Monitor::fromArray($this->transport->requestObject(
            'POST',
            $this->path('/api/v1/monitors/{id}/resume', ['id' => $id]),
        ));
    }

    /**
     * Recent check results of an HTTP monitor, newest first.
     *
     * @param int|null $limit How many (server default 100, at most 500).
     *
     * @return list<MonitorCheck>
     */
    #[Operation('listMonitorChecks', 'GET', '/api/v1/monitors/{id}/checks')]
    public function checks(string $id, ?int $limit = null): array
    {
        return array_map(
            static fn (array $row): MonitorCheck => MonitorCheck::fromArray($row),
            $this->transport->requestList(
                'GET',
                $this->path('/api/v1/monitors/{id}/checks', ['id' => $id]),
                query: ['limit' => $limit],
            ),
        );
    }

    /**
     * Incidents of a monitor, newest first.
     *
     * @return list<MonitorIncident>
     */
    #[Operation('listMonitorIncidents', 'GET', '/api/v1/monitors/{id}/incidents')]
    public function incidents(string $id): array
    {
        return array_map(
            static fn (array $row): MonitorIncident => MonitorIncident::fromArray($row),
            $this->transport->requestList('GET', $this->path('/api/v1/monitors/{id}/incidents', ['id' => $id])),
        );
    }

    /**
     * Issue a new `pingUrl` for a heartbeat monitor. The old one stops working
     * at once, so update your job before its next run.
     *
     * @throws \Pulsenote\Exception\ValidationException For an HTTP monitor, which has no ping URL.
     */
    #[Operation('rotateMonitorToken', 'POST', '/api/v1/monitors/{id}/rotate-token')]
    public function rotateToken(string $id): Monitor
    {
        return Monitor::fromArray($this->transport->requestObject(
            'POST',
            $this->path('/api/v1/monitors/{id}/rotate-token', ['id' => $id]),
        ));
    }
}
