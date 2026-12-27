<?php

declare(strict_types=1);

namespace Pulsenote\Enum;

/**
 * Where a Pulsecheck alert channel sends.
 */
enum AlertChannelType: string
{
    /** Up to ten extra e-mail recipients beyond the team's owners and admins. */
    case Email = 'email';

    /** A Slack incoming webhook, `https://hooks.slack.com/services/…`. */
    case Slack = 'slack';
}
