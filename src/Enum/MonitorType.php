<?php

declare(strict_types=1);

namespace Pulsenote\Enum;

/**
 * What a Pulsecheck monitor watches.
 */
enum MonitorType: string
{
    /** Checks a URL — status code and certificate expiry — from Amsterdam. */
    case Http = 'http';

    /** Waits for your job to call its `pingUrl`; a missed run opens an incident. */
    case Heartbeat = 'heartbeat';
}
