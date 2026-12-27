<?php

declare(strict_types=1);

namespace Pulsenote\Resource;

use Pulsenote\Enum\AlertChannelType;
use Pulsenote\Exception\ConfigurationException;
use Pulsenote\Internal\Operation;
use Pulsenote\Model\AlertChannel;
use Pulsenote\Model\AlertChannelTestResult;

/**
 * Where Pulsecheck alerts go besides the account's owners and admins: a Slack
 * incoming webhook, or up to ten extra e-mail addresses. Name them in an
 * escalation policy step to choose who hears when.
 *
 * Reached as `$pulsenote->alertChannels`.
 */
final class AlertChannels extends Resource
{
    /**
     * @return list<AlertChannel>
     */
    #[Operation('listAlertChannels', 'GET', '/api/v1/alert-channels')]
    public function list(): array
    {
        return array_map(
            static fn (array $row): AlertChannel => AlertChannel::fromArray($row),
            $this->transport->requestList('GET', '/api/v1/alert-channels'),
        );
    }

    /**
     * Add a Slack webhook or extra e-mail recipients. The webhook URL is stored
     * encrypted and never returned.
     *
     * ```php
     * $pulsenote->alertChannels->create(AlertChannelType::Slack, webhookUrl: getenv('SLACK_WEBHOOK_URL'));
     * $pulsenote->alertChannels->create(AlertChannelType::Email, emails: ['oncall@example.com']);
     * ```
     *
     * @param string|null       $webhookUrl Slack only: `https://hooks.slack.com/services/…`.
     * @param list<string>|null $emails     E-mail only: up to 10 addresses.
     *
     * @throws ConfigurationException                   `webhookUrl` and `emails` do not match the type.
     * @throws \Pulsenote\Exception\ValidationException The URL or an address was not accepted.
     */
    #[Operation('createAlertChannel', 'POST', '/api/v1/alert-channels')]
    public function create(
        AlertChannelType $type,
        ?string $name = null,
        ?string $webhookUrl = null,
        ?array $emails = null,
    ): AlertChannel {
        $slack = $type === AlertChannelType::Slack;
        if ($slack && ($webhookUrl === null || $emails !== null)) {
            throw new ConfigurationException('Pulsenote: a Slack alert channel takes `webhookUrl` and no `emails`.');
        }
        if (!$slack && ($emails === null || $emails === [] || $webhookUrl !== null)) {
            throw new ConfigurationException('Pulsenote: an e-mail alert channel takes `emails` and no `webhookUrl`.');
        }

        return AlertChannel::fromArray($this->transport->requestObject(
            'POST',
            '/api/v1/alert-channels',
            body: [
                'type' => $type->value,
                'name' => $name,
                'webhookUrl' => $webhookUrl,
                'emails' => $emails === null ? null : array_values($emails),
            ],
        ));
    }

    /**
     * @throws \Pulsenote\Exception\NotFoundException No such alert channel for this tenant.
     */
    #[Operation('getAlertChannel', 'GET', '/api/v1/alert-channels/{id}')]
    public function get(string $id): AlertChannel
    {
        return AlertChannel::fromArray($this->transport->requestObject(
            'GET',
            $this->path('/api/v1/alert-channels/{id}', ['id' => $id]),
        ));
    }

    /**
     * Remove an alert channel. Escalation steps that named it fall back to the owners and admins.
     */
    #[Operation('deleteAlertChannel', 'DELETE', '/api/v1/alert-channels/{id}')]
    public function delete(string $id): void
    {
        $this->transport->requestVoid('DELETE', $this->path('/api/v1/alert-channels/{id}', ['id' => $id]));
    }

    /**
     * Post a test message to a Slack channel. A success clears a channel that was marked broken.
     *
     * @throws \Pulsenote\Exception\ValidationException For an e-mail channel.
     */
    #[Operation('testAlertChannel', 'POST', '/api/v1/alert-channels/{id}/test')]
    public function test(string $id): AlertChannelTestResult
    {
        return AlertChannelTestResult::fromArray($this->transport->requestObject(
            'POST',
            $this->path('/api/v1/alert-channels/{id}/test', ['id' => $id]),
        ));
    }
}
