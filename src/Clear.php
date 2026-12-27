<?php

declare(strict_types=1);

namespace Pulsenote;

/**
 * Sets a field to `null` on the server in an update call.
 *
 * Update methods leave out every argument you do not pass — a plain `null`
 * means "leave it as it is". Some fields use null as a real value, though:
 * a monitor with no `expectedStatus` accepts any 2xx, one with no
 * `escalationPolicyId` uses the account default. Pass `Clear::Value` to send
 * that null:
 *
 * ```php
 * $pulsenote->monitors->update($id, expectedStatus: Clear::Value);
 * ```
 */
enum Clear
{
    case Value;
}
