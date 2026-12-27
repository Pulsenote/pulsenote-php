<?php

declare(strict_types=1);

namespace Pulsenote\Tests;

use Pulsenote\Clear;
use Pulsenote\Enum\MonitorStatus;
use Pulsenote\Enum\MonitorType;
use Pulsenote\Exception\ValidationException;
use Pulsenote\Tests\Support\TestCase;

final class MonitorsTest extends TestCase
{
    /**
     * @param array<string,mixed> $over
     *
     * @return array<string,mixed>
     */
    public static function payload(array $over = []): array
    {
        return $over + [
            'id' => 'm-1',
            'name' => 'Nightly backup',
            'type' => 'heartbeat',
            'url' => null,
            'pingUrl' => 'https://api.pulsenote.eu/ping/tok_abc',
            'expectedStatus' => null,
            'timeoutMs' => 10000,
            'intervalSeconds' => 86400,
            'graceSeconds' => 1800,
            'sslCheck' => false,
            'status' => 'pending',
            'pausedReason' => null,
            'region' => 'ams3',
            'lastCheckedAt' => null,
            'lastStatusCode' => null,
            'lastResponseTimeMs' => null,
            'lastError' => null,
            'lastPingAt' => null,
            'sslExpiresAt' => null,
            'escalationPolicyId' => null,
            'createdAt' => '2026-12-27T10:00:00.000Z',
        ];
    }

    public function testCreatesAHeartbeatAndReturnsItsPingUrl(): void
    {
        $this->http->push(201, self::payload());

        $m = $this->client()->monitors->create(
            type: MonitorType::Heartbeat,
            name: 'Nightly backup',
            intervalSeconds: 86400,
            graceSeconds: 1800,
        );

        $request = $this->http->lastRequest();
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/api/v1/monitors', $request->getUri()->getPath());
        self::assertSame(
            ['type' => 'heartbeat', 'name' => 'Nightly backup', 'intervalSeconds' => 86400, 'graceSeconds' => 1800],
            $this->http->lastBody(),
        );
        self::assertSame(MonitorType::Heartbeat, $m->type);
        self::assertSame('https://api.pulsenote.eu/ping/tok_abc', $m->pingUrl);
        self::assertNull($m->uptime);
    }

    public function testListReadsUptimeAndResponseTime(): void
    {
        $this->http->push(200, [self::payload([
            'type' => 'http',
            'url' => 'https://acme.com',
            'pingUrl' => null,
            'status' => 'up',
            'uptime' => ['day' => 100, 'week' => 99.93, 'month' => null],
            'avgResponseTimeMs' => 84,
        ])]);

        $list = $this->client()->monitors->list();

        self::assertSame(MonitorStatus::Up, $list[0]->status);
        self::assertNotNull($list[0]->uptime);
        self::assertSame(100.0, $list[0]->uptime->day);
        self::assertSame(99.93, $list[0]->uptime->week);
        self::assertNull($list[0]->uptime->month);
        self::assertSame(84, $list[0]->avgResponseTimeMs);
    }

    public function testUpdateSendsOnlyWhatWasGivenAndClearSendsNull(): void
    {
        $this->http->push(200, self::payload());

        $this->client()->monitors->update('m-1', name: 'Backup', expectedStatus: Clear::Value, escalationPolicyId: Clear::Value);

        self::assertSame('PATCH', $this->http->lastRequest()->getMethod());
        self::assertSame(
            '{"name":"Backup","expectedStatus":null,"escalationPolicyId":null}',
            (string) $this->http->lastRequest()->getBody(),
        );
    }

    public function testPauseResumeAndRotate(): void
    {
        $this->http->push(200, self::payload(['status' => 'paused', 'pausedReason' => 'user']));
        $paused = $this->client()->monitors->pause('m-1');
        self::assertTrue($paused->isPaused());
        self::assertSame('user', $paused->pausedReason);
        self::assertSame('/api/v1/monitors/m-1/pause', $this->http->lastRequest()->getUri()->getPath());

        $this->http->push(200, self::payload());
        $this->client()->monitors->resume('m-1');
        self::assertSame('/api/v1/monitors/m-1/resume', $this->http->lastRequest()->getUri()->getPath());

        $this->http->push(200, self::payload(['pingUrl' => 'https://api.pulsenote.eu/ping/tok_new']));
        self::assertSame('https://api.pulsenote.eu/ping/tok_new', $this->client()->monitors->rotateToken('m-1')->pingUrl);
        self::assertSame('/api/v1/monitors/m-1/rotate-token', $this->http->lastRequest()->getUri()->getPath());
    }

    public function testChecksPassTheLimit(): void
    {
        $this->http->push(200, [
            ['checkedAt' => '2026-12-27T10:00:00.000Z', 'ok' => false, 'statusCode' => 503, 'responseTimeMs' => 120, 'error' => 'HTTP 503'],
        ]);

        $checks = $this->client()->monitors->checks('m-1', limit: 5);

        self::assertSame('limit=5', $this->http->lastRequest()->getUri()->getQuery());
        self::assertFalse($checks[0]->ok);
        self::assertSame(503, $checks[0]->statusCode);
    }

    public function testIncidents(): void
    {
        $this->http->push(200, [[
            'id' => 'i-1',
            'startedAt' => '2026-12-27T10:00:00.000Z',
            'resolvedAt' => null,
            'cause' => 'HTTP 503',
            'statusCode' => 503,
            'acknowledgedAt' => '2026-12-27T10:05:00.000Z',
            'acknowledgedBy' => 'Slack: #ops',
            'acknowledgedVia' => 'link',
            'escalatedToStep' => 1,
            'remindersSent' => 2,
        ]]);

        $incidents = $this->client()->monitors->incidents('m-1');

        self::assertTrue($incidents[0]->isOpen());
        self::assertSame('Slack: #ops', $incidents[0]->acknowledgedBy);
        self::assertSame(1, $incidents[0]->escalatedToStep);
        self::assertSame(2, $incidents[0]->remindersSent);
    }

    public function testDeleteAndARefusedUrl(): void
    {
        $this->http->push(200, ['message' => 'Monitor removed']);
        $this->client()->monitors->delete('a/b');
        self::assertSame('DELETE', $this->http->lastRequest()->getMethod());
        self::assertSame('/api/v1/monitors/a%2Fb', $this->http->lastRequest()->getUri()->getPath());

        $this->http->push(400, ['message' => ['url must be a public address']]);
        $this->expectException(ValidationException::class);
        $this->client()->monitors->create(url: 'http://10.0.0.1');
    }
}
