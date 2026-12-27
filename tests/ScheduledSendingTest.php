<?php

declare(strict_types=1);

namespace Pulsenote\Tests;

use Pulsenote\Enum\NotificationStatus;
use Pulsenote\Exception\ConfigurationException;
use Pulsenote\Exception\ConflictException;
use Pulsenote\Model\BatchMessage;
use Pulsenote\Tests\Support\TestCase;

final class ScheduledSendingTest extends TestCase
{
    public function testSendsAStringSendAtAsGiven(): void
    {
        $this->http->push(202, [
            'id' => 'n-1',
            'status' => 'SCHEDULED',
            'from' => 'noreply@acme.com',
            'scheduledAt' => '2026-12-24T08:00:00.000Z',
        ]);

        $res = $this->client()->notifications->send(
            to: 'greg@example.com',
            html: '<b>Hi</b>',
            sendAt: '2026-12-24T09:00:00+01:00',
        );

        self::assertSame('2026-12-24T09:00:00+01:00', $this->http->lastBody()['sendAt']);
        self::assertSame(NotificationStatus::Scheduled, $res->status);
        self::assertNotNull($res->scheduledAt);
        self::assertSame('2026-12-24T08:00:00+00:00', $res->scheduledAt->format(\DATE_ATOM));
    }

    public function testFormatsADateTimeWithItsOffset(): void
    {
        $this->http->push(202, ['id' => 'n-1', 'status' => 'SCHEDULED', 'from' => 'a@acme.com']);

        $this->client()->notifications->send(
            to: 'greg@example.com',
            text: 'Hi',
            sendAt: new \DateTimeImmutable('2026-12-24 09:00:00', new \DateTimeZone('Europe/Warsaw')),
        );

        self::assertSame('2026-12-24T09:00:00+01:00', $this->http->lastBody()['sendAt']);
    }

    public function testLeavesSendAtOutWhenNotGiven(): void
    {
        $this->http->push(202, ['id' => 'n-1', 'status' => 'QUEUED', 'from' => 'a@acme.com']);

        $this->client()->notifications->send(to: 'greg@example.com', text: 'Hi');

        self::assertArrayNotHasKey('sendAt', $this->http->lastBody());
    }

    public function testABatchMessageCarriesItsOwnSendAt(): void
    {
        $this->http->push(202, ['total' => 1, 'queued' => 1, 'rejected' => 0, 'results' => []]);

        $this->client()->notifications->sendBatch([
            new BatchMessage(to: 'a@example.com', html: '<b>Hi</b>', sendAt: '2026-12-24T09:00:00Z'),
        ]);

        self::assertSame(
            ['messages' => [['to' => 'a@example.com', 'html' => '<b>Hi</b>', 'sendAt' => '2026-12-24T09:00:00Z']]],
            $this->http->lastBody(),
        );
    }

    public function testReschedulesWithPatch(): void
    {
        $this->http->push(200, ['id' => 'n-1', 'status' => 'SCHEDULED', 'scheduledAt' => '2026-12-25T08:00:00.000Z']);

        $res = $this->client()->notifications->reschedule('n-1', '2026-12-25T09:00:00+01:00');

        $request = $this->http->lastRequest();
        self::assertSame('PATCH', $request->getMethod());
        self::assertSame('/api/v1/notifications/n-1', $request->getUri()->getPath());
        self::assertSame(['sendAt' => '2026-12-25T09:00:00+01:00'], $this->http->lastBody());
        self::assertSame('2026-12-25', $res->scheduledAt->format('Y-m-d'));
    }

    public function testCancels(): void
    {
        $this->http->push(200, ['id' => 'n-1', 'status' => 'CANCELED']);

        $res = $this->client()->notifications->cancel('n-1');

        self::assertSame('POST', $this->http->lastRequest()->getMethod());
        self::assertSame('/api/v1/notifications/n-1/cancel', $this->http->lastRequest()->getUri()->getPath());
        self::assertSame(NotificationStatus::Canceled, $res->status);
        self::assertTrue($res->status->isTerminal());
    }

    public function testAMessageThatAlreadyWentOutIsAConflict(): void
    {
        $this->http->push(409, ['message' => 'Already released']);

        $this->expectException(ConflictException::class);
        $this->client()->notifications->cancel('n-1');
    }

    public function testAnEmptyIdIsRefusedWithoutCallingTheApi(): void
    {
        $this->expectException(ConfigurationException::class);
        try {
            $this->client()->notifications->reschedule(' ', '2026-12-25T09:00:00Z');
        } finally {
            self::assertSame(0, $this->http->requestCount());
        }
    }

    public function testAScheduledNotificationReadsBack(): void
    {
        $this->http->push(200, [
            'id' => 'n-1',
            'recipient' => 'greg@example.com',
            'status' => 'SCHEDULED',
            'scheduledAt' => '2026-12-24T08:00:00.000Z',
            'createdAt' => '2026-12-20T08:00:00.000Z',
            'updatedAt' => '2026-12-20T08:00:00.000Z',
        ]);

        $n = $this->client()->notifications->get('n-1');

        self::assertSame(NotificationStatus::Scheduled, $n->status);
        self::assertFalse($n->status->isTerminal());
        self::assertNotNull($n->scheduledAt);
    }
}
