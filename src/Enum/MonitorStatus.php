<?php

declare(strict_types=1);

namespace Pulsenote\Enum;

/**
 * Current state of a Pulsecheck monitor.
 */
enum MonitorStatus: string
{
    /** Created, no verdict yet. */
    case Pending = 'pending';
    case Up = 'up';
    case Down = 'down';
    case Paused = 'paused';
}
