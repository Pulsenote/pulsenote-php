<?php

declare(strict_types=1);

namespace Pulsenote\Tests;

use Pulsenote\Clear;
use Pulsenote\Enum\AlertChannelType;
use Pulsenote\Enum\MonitorStatus;
use Pulsenote\Exception\ConfigurationException;
use Pulsenote\Model\EscalationStep;
use Pulsenote\Model\StatusPageMonitorInput;
use Pulsenote\Tests\Support\TestCase;

final class PulsecheckTest extends TestCase
{
    /**
     * @return array<string,mixed>
     */
    private static function channel(): array
    {
        return [
            'id' => 'c-1',
            'type' => 'slack',
            'name' => '#ops',
            'displayHint' => 'hooks.slack.com/…/AbCd',
            'brokenAt' => null,
            'brokenReason' => null,
            'lastDeliveredAt' => null,
            'createdAt' => '2026-12-27T10:00:00.000Z',
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private static function policy(): array
    {
        return [
            'id' => 'p-1',
            'name' => 'On call',
            'isDefault' => true,
            'steps' => [
                ['afterMinutes' => 0, 'alertChannelIds' => ['c-1'], 'notifyOwnersAndAdmins' => false],
                ['afterMinutes' => 15, 'alertChannelIds' => [], 'notifyOwnersAndAdmins' => true],
            ],
            'repeatLastStepMinutes' => 30,
            'monitorCount' => 2,
            'createdAt' => '2026-12-27T10:00:00.000Z',
            'updatedAt' => '2026-12-27T10:00:00.000Z',
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private static function page(): array
    {
        return [
            'id' => 's-1',
            'slug' => 'acme',
            'title' => 'Acme status',
            'description' => null,
            'isPublished' => true,
            'publicUrl' => 'https://pulsenote.eu/status/acme',
            'monitors' => [
                ['monitorId' => 'm-1', 'displayName' => 'Website', 'position' => 0, 'monitorName' => 'acme.com', 'monitorStatus' => 'up'],
            ],
            'createdAt' => '2026-12-27T10:00:00.000Z',
            'updatedAt' => '2026-12-27T10:00:00.000Z',
        ];
    }

    public function testAddsASlackAlertChannel(): void
    {
        $this->http->push(201, self::channel());

        $c = $this->client()->alertChannels->create(
            AlertChannelType::Slack,
            name: '#ops',
            webhookUrl: 'https://hooks.slack.com/services/T0/B0/X',
        );

        self::assertSame('/api/v1/alert-channels', $this->http->lastRequest()->getUri()->getPath());
        self::assertSame(
            ['type' => 'slack', 'name' => '#ops', 'webhookUrl' => 'https://hooks.slack.com/services/T0/B0/X'],
            $this->http->lastBody(),
        );
        self::assertSame(AlertChannelType::Slack, $c->type);
        self::assertFalse($c->isBroken());
    }

    /**
     * @return iterable<string,array{0: callable}>
     */
    public static function invalidChannels(): iterable
    {
        yield 'slack without a URL' => [static fn ($r) => $r->create(AlertChannelType::Slack)];
        yield 'slack with e-mails' => [static fn ($r) => $r->create(AlertChannelType::Slack, webhookUrl: 'https://hooks.slack.com/services/a', emails: ['a@b.co'])];
        yield 'e-mail without addresses' => [static fn ($r) => $r->create(AlertChannelType::Email, emails: [])];
        yield 'e-mail with a URL' => [static fn ($r) => $r->create(AlertChannelType::Email, webhookUrl: 'https://hooks.slack.com/services/a', emails: ['a@b.co'])];
    }

    /**
     * @dataProvider invalidChannels
     */
    public function testRefusesChannelsTheApiWouldRejectWithoutCallingIt(callable $call): void
    {
        $this->expectException(ConfigurationException::class);
        try {
            $call($this->client()->alertChannels);
        } finally {
            self::assertSame(0, $this->http->requestCount());
        }
    }

    public function testTestsAndDeletesAnAlertChannel(): void
    {
        $this->http->push(200, ['status' => 'failed', 'reason' => 'Slack answered 503']);
        $res = $this->client()->alertChannels->test('c-1');
        self::assertFalse($res->sent());
        self::assertSame('Slack answered 503', $res->reason);
        self::assertSame('/api/v1/alert-channels/c-1/test', $this->http->lastRequest()->getUri()->getPath());

        $this->http->push(200, ['message' => 'Alert channel removed']);
        $this->client()->alertChannels->delete('c-1');
        self::assertSame('DELETE', $this->http->lastRequest()->getMethod());
    }

    public function testCreatesAnEscalationPolicyFromSteps(): void
    {
        $this->http->push(201, self::policy());

        $p = $this->client()->escalationPolicies->create(
            name: 'On call',
            steps: [
                new EscalationStep(afterMinutes: 0, alertChannelIds: ['c-1']),
                new EscalationStep(afterMinutes: 15, notifyOwnersAndAdmins: true),
            ],
            isDefault: true,
            repeatLastStepMinutes: 30,
        );

        self::assertSame([
            'name' => 'On call',
            'isDefault' => true,
            'steps' => [
                ['afterMinutes' => 0, 'alertChannelIds' => ['c-1'], 'notifyOwnersAndAdmins' => false],
                ['afterMinutes' => 15, 'alertChannelIds' => [], 'notifyOwnersAndAdmins' => true],
            ],
            'repeatLastStepMinutes' => 30,
        ], $this->http->lastBody());
        self::assertCount(2, $p->steps);
        self::assertSame(['c-1'], $p->steps[0]->alertChannelIds);
        self::assertTrue($p->steps[1]->notifyOwnersAndAdmins);
        self::assertSame(30, $p->repeatLastStepMinutes);
    }

    public function testClearTurnsRepetitionOff(): void
    {
        $this->http->push(200, ['repeatLastStepMinutes' => null] + self::policy());

        $p = $this->client()->escalationPolicies->update('p-1', repeatLastStepMinutes: Clear::Value);

        self::assertSame('PATCH', $this->http->lastRequest()->getMethod());
        self::assertSame('{"repeatLastStepMinutes":null}', (string) $this->http->lastRequest()->getBody());
        self::assertNull($p->repeatLastStepMinutes);
    }

    public function testCreatesAStatusPageFromIdsAndInputs(): void
    {
        $this->http->push(201, self::page());

        $page = $this->client()->statusPages->create(
            title: 'Acme status',
            slug: 'acme',
            isPublished: true,
            monitors: [new StatusPageMonitorInput('m-1', 'Website'), 'm-2'],
        );

        self::assertSame([
            'title' => 'Acme status',
            'slug' => 'acme',
            'isPublished' => true,
            'monitors' => [['monitorId' => 'm-1', 'displayName' => 'Website'], ['monitorId' => 'm-2']],
        ], $this->http->lastBody());
        self::assertSame('https://pulsenote.eu/status/acme', $page->publicUrl);
        self::assertSame(MonitorStatus::Up, $page->monitors[0]->monitorStatus);
    }

    public function testManagesTheMonitorsOfAPage(): void
    {
        $this->http->push(200, self::page());
        $this->client()->statusPages->setMonitors('s-1', ['m-2', 'm-1']);
        self::assertSame('PUT', $this->http->lastRequest()->getMethod());
        self::assertSame('/api/v1/status-pages/s-1/monitors', $this->http->lastRequest()->getUri()->getPath());
        self::assertSame(['monitors' => [['monitorId' => 'm-2'], ['monitorId' => 'm-1']]], $this->http->lastBody());

        $this->http->push(201, self::page());
        $this->client()->statusPages->attachMonitor('s-1', 'm-3', displayName: 'API');
        self::assertSame('POST', $this->http->lastRequest()->getMethod());
        self::assertSame(['monitorId' => 'm-3', 'displayName' => 'API'], $this->http->lastBody());

        $this->http->push(200, self::page());
        $this->client()->statusPages->detachMonitor('s/1', 'm/3');
        self::assertSame('DELETE', $this->http->lastRequest()->getMethod());
        self::assertSame('/api/v1/status-pages/s%2F1/monitors/m%2F3', $this->http->lastRequest()->getUri()->getPath());
    }

    public function testClearRemovesADescription(): void
    {
        $this->http->push(200, self::page());

        $this->client()->statusPages->update('s-1', description: Clear::Value, isPublished: false);

        self::assertSame('{"description":null,"isPublished":false}', (string) $this->http->lastRequest()->getBody());
    }

    public function testAnEmptyMonitorIdIsRefusedWithoutCallingTheApi(): void
    {
        $this->expectException(ConfigurationException::class);
        try {
            $this->client()->statusPages->detachMonitor('s-1', '');
        } finally {
            self::assertSame(0, $this->http->requestCount());
        }
    }
}
