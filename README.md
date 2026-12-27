# pulsenote-php

Official PHP SDK for the [Pulsenote](https://pulsenote.eu) email API.
Published to Packagist as [`pulsenote/pulsenote-php`](https://packagist.org/packages/pulsenote/pulsenote-php).

Framework-agnostic (PSR-18), with first-class Laravel support.

## Install

```bash
composer require pulsenote/pulsenote-php
```

The SDK talks PSR-18, so it uses whatever HTTP client you already have (Guzzle, Symfony
HttpClient, …) via [`php-http/discovery`](https://docs.php-http.org/en/latest/discovery.html).
If you have none:

```bash
composer require guzzlehttp/guzzle
```

Requires PHP 8.2+.

## Usage

```php
use Pulsenote\Pulsenote;

$pulsenote = new Pulsenote(getenv('PULSENOTE_API_KEY'));

$res = $pulsenote->notifications->send(
    to: 'greg@example.com',
    subject: 'Welcome',
    html: '<b>Hello from Pulsenote</b>',
);

echo $res->id, ' ', $res->status->value; // "<uuid> QUEUED"  (or SANDBOX — see below)
```

`Pulsenote::fromEnvironment()` does the same from `PULSENOTE_API_KEY` (and optional
`PULSENOTE_BASE_URL`).

### Sandbox — your first send probably won't be delivered

Pulsenote sends only from **your own** verified domain; there is no shared sending
address. Until you have verified one, sends are accepted and fully rendered but
**never delivered**, and come back as sandbox rather than failing:

```php
$res = $pulsenote->notifications->send(/* … */);

if ($res->sandbox) {
    // $res->status === NotificationStatus::Sandbox
    // Rendered and stored for preview — nothing was delivered.
    error_log($res->message);
}
```

This exists so you can wire up the integration *before* pointing production DNS at
an email vendor. The `from` you pass is echoed back untouched, so **going live is
just verifying a domain — no code changes**. Sandbox is capped at 50 messages/month
and does not consume your plan allowance.

Verify a domain with `$pulsenote->domains`, or in Settings → Domains. A subdomain
such as `notify.yourcompany.com` is recommended: its DNS records are separate from
your main domain, so publishing them cannot affect the deliverability of your
existing company email.

> Guard against shipping in sandbox by asserting on it:
> `self::assertFalse($res->sandbox);`

The client exposes three groups matching the API's data plane:

| Group | Methods |
|-------|---------|
| `$pulsenote->notifications` | `send`, `sendBatch`, `list`, `all`, `get`, `stats` |
| `$pulsenote->templates` | `list`, `get`, `create`, `update`, `delete`, `render`, `listLocales` |
| `$pulsenote->domains` | `list`, `add`, `verify`, `dnsRecords`, `zoneFile`, `delete` |

Everything is named arguments in, typed objects out — statuses are enums
(`NotificationStatus`, `DomainStatus`, `DnsRecordType`), timestamps are
`DateTimeImmutable`, and unset optional arguments are omitted from the request rather
than sent as `null`.

### Batch sending

`sendBatch()` queues up to 500 emails in one request. Each message is validated
independently, so the batch is **partial-success**: one bad recipient rejects that
message and the rest still go out.

```php
use Pulsenote\Model\BatchMessage;

$batch = $pulsenote->notifications->sendBatch([
    new BatchMessage(to: 'a@example.com', subject: 'Welcome', html: '<b>Hi</b>'),
    new BatchMessage(to: 'b@example.com', templateSlug: 'welcome', locale: 'pl',
                     templateData: ['name' => 'Greg']),
]);

echo $batch->queued, '/', $batch->total, ' queued', PHP_EOL;

foreach ($batch->rejections() as $failed) {
    echo 'message ', $failed->index, ' rejected: ', $failed->error, PHP_EOL;
}
```

`BatchMessage` takes the same arguments as `send()`. The result is iterable over the
per-message outcomes and also gives you `queuedIds()`, `rejections()`, and
`isCompletelySuccessful()`.

> A batch that partly failed still returns `202` and **does not throw** — check
> `$batch->rejected` (or `isCompletelySuccessful()`) rather than assuming success.
> Exceptions are reserved for whole-request failures: bad key, quota exhausted, or a
> batch that is empty or over `Notifications::MAX_BATCH`.

### Scheduled sending

Pass `sendAt` — a `DateTimeInterface`, or an ISO 8601 string with an offset — to
send later, at most 30 days ahead. Every check (allowance, sender domain, template)
runs when you call `send()`; the result comes back `SCHEDULED`:

```php
$res = $pulsenote->notifications->send(
    to: 'greg@example.com',
    templateSlug: 'trial-ending',
    sendAt: new DateTimeImmutable('2026-12-24 09:00', new DateTimeZone('Europe/Warsaw')),
);
// $res->status === NotificationStatus::Scheduled, $res->scheduledAt is when it goes out

$pulsenote->notifications->reschedule($res->id, '2026-12-27T09:00:00+01:00');
$pulsenote->notifications->cancel($res->id); // never sent; the allowance is given back
```

`BatchMessage` takes `sendAt` too, per message. It cannot be combined with
attachments. A time a few seconds away, or up to an hour in the past, sends now.
`reschedule()` and `cancel()` throw `ConflictException` once the message has gone out.

### Paginating

`list()` returns one page and is directly iterable; `all()` walks every page lazily.

```php
$page = $pulsenote->notifications->list(page: 1, limit: 50);
echo $page->meta->total, ' total, ', count($page), ' on this page';

foreach ($pulsenote->notifications->all(status: NotificationStatus::Bounced) as $n) {
    echo $n->recipient, ' — ', $n->failureReason, PHP_EOL;
}
```

Both accept `search` to filter by recipient or subject, case-insensitive:

```php
$pulsenote->notifications->list(search: 'greg@example.com');
```

### Errors

Non-2xx responses throw a typed exception. All of them extend `PulsenoteException`, so
one `catch` covers everything, including transport failures.

```php
use Pulsenote\Exception\RateLimitException;
use Pulsenote\Exception\ValidationException;

try {
    $pulsenote->notifications->send(to: $to, subject: $subject, html: $html);
} catch (RateLimitException $e) {
    sleep($e->retryAfter ?? 60);   // from the Retry-After header
} catch (ValidationException $e) {
    logger()->warning($e->apiMessage());  // field errors, joined
}
```

| Status | Exception |
|--------|-----------|
| 400 / 422 | `ValidationException` |
| 401 / 403 | `AuthenticationException` |
| 404 | `NotFoundException` |
| 409 | `ConflictException` |
| 429 | `RateLimitException` (`->retryAfter`) |
| 5xx | `ServerException` |
| other non-2xx | `ApiException` |
| no response / bad JSON | `TransportException` |

The SDK does **not** retry for you — back-off policy belongs to your queue or job
runner, not to a request helper.

### Slack, Teams, Discord, Google Chat and webhooks

Send to a chat channel or an HTTPS endpoint of yours with the same API key and
monthly allowance as email — and **no sending domain**. Register a destination
once, then address it by name:

```php
use Pulsenote\Enum\DestinationType;

// Slack through your own app: api.slack.com/apps → chat:write → install → copy the xoxb- token
$pulsenote->destinations->create(
    type: DestinationType::Slack,
    name: 'ops-alerts',
    token: getenv('SLACK_BOT_TOKEN'),
    channel: '#ops-alerts',
);

$pulsenote->messages->send(to: 'ops-alerts', text: 'Order #1042 — €240.00', title: 'New order');
```

Every other type takes the `url` its platform gives you (Teams: a Workflows
webhook). A `Webhook` destination returns `signingSecret` once; each request to
your endpoint carries `X-Pulsenote-Signature: sha256=<hex HMAC of the raw body>`.
`destinations->list()`, `test($id)` and `delete($id)` do what they say.

### Pulsecheck — uptime and cron monitoring

`$pulsenote->monitors`, `alertChannels`, `escalationPolicies` and `statusPages` drive
[Pulsecheck](https://pulsenote.eu/#pulsecheck) with the same API key. An **HTTP**
monitor checks a URL (status code and certificate expiry) from Amsterdam; a
**heartbeat** monitor waits for your job to call its `pingUrl` and alerts when a run
is missed.

#### Heartbeat for a cron job

Create the monitor once:

```php
use Pulsenote\Enum\MonitorType;

$monitor = $pulsenote->monitors->create(
    type: MonitorType::Heartbeat,
    name: 'Nightly backup',
    intervalSeconds: 86400, // runs daily
    graceSeconds: 1800,     // may be 30 minutes late before it counts as missed
);

echo $monitor->pingUrl; // https://api.pulsenote.eu/ping/…
```

Then ping it at the end of every run. The ping URL needs no API key, so the job does
not need the SDK:

```cron
0 3 * * *  /usr/local/bin/backup.sh && curl -fsS -m 10 --retry 3 "$BACKUP_PING_URL" > /dev/null
```

or, from a PHP job (a Laravel scheduled command, say):

```php
$pingUrl = getenv('BACKUP_PING_URL');

try {
    runBackup();
    file_get_contents($pingUrl);            // success: the run is accounted for
} catch (Throwable $e) {
    @file_get_contents($pingUrl . '/fail'); // opens an incident at once
    throw $e;
}
```

`$pulsenote->monitors->rotateToken($id)` issues a new ping URL and retires the old one.

#### HTTP monitors, alerts and status pages

```php
use Pulsenote\Enum\AlertChannelType;
use Pulsenote\Model\EscalationStep;
use Pulsenote\Model\StatusPageMonitorInput;

$site = $pulsenote->monitors->create(url: 'https://acme.com');

$slack = $pulsenote->alertChannels->create(AlertChannelType::Slack, webhookUrl: getenv('SLACK_WEBHOOK_URL'));

$pulsenote->escalationPolicies->create(
    name: 'On call',
    steps: [
        new EscalationStep(afterMinutes: 0, alertChannelIds: [$slack->id]),
        new EscalationStep(afterMinutes: 15, notifyOwnersAndAdmins: true),
    ],
    isDefault: true,
);

$page = $pulsenote->statusPages->create(
    title: 'Acme status',
    slug: 'acme',
    isPublished: true,
    monitors: [new StatusPageMonitorInput($site->id, 'Website')], // or just $site->id
);
echo $page->publicUrl; // https://pulsenote.eu/status/acme
```

| Resource | Methods |
|---|---|
| `monitors` | `list()`, `create()`, `get($id)`, `update($id, …)`, `delete($id)`, `pause($id)`, `resume($id)`, `checks($id, limit:)`, `incidents($id)`, `rotateToken($id)` |
| `alertChannels` | `list()`, `create()`, `get($id)`, `delete($id)`, `test($id)` |
| `escalationPolicies` | `list()`, `create()`, `get($id)`, `update($id, …)`, `delete($id)` |
| `statusPages` | `list()`, `create()`, `get($id)`, `update($id, …)`, `delete($id)`, `setMonitors($id, $monitors)`, `attachMonitor($id, $monitorId)`, `detachMonitor($id, $monitorId)` |

In `update()` an argument you leave out stays as it is. To set a field to null on
purpose, pass `Pulsenote\Clear::Value`:

```php
use Pulsenote\Clear;

$pulsenote->monitors->update($id, expectedStatus: Clear::Value);              // any 2xx again
$pulsenote->monitors->update($id, escalationPolicyId: Clear::Value);          // back to the account default
$pulsenote->escalationPolicies->update($id, repeatLastStepMinutes: Clear::Value); // last step once
$pulsenote->statusPages->update($id, description: Clear::Value);
```

Plan limits (monitors, status pages) answer 403, thrown as `AuthenticationException`.

## Laravel

The service provider is auto-discovered. Set the key and go:

> The same setup written out end to end, with what to check before it goes
> live: [Sending email from Laravel](https://pulsenote.eu/send-email/laravel).

```env
PULSENOTE_API_KEY=pk_live_...
```

```bash
php artisan vendor:publish --tag=pulsenote-config   # optional
```

**Inject the client** (bound as a singleton):

```php
public function __construct(private readonly Pulsenote $pulsenote) {}
```

**Or use the facade:**

```php
use Pulsenote\Laravel\Facades\Pulsenote;

Pulsenote::notifications()->send(to: 'greg@example.com', subject: 'Hi', html: '<b>Hi</b>');
```

**Or the notification channel:**

```php
public function via(object $notifiable): array
{
    return ['pulsenote'];
}

public function toPulsenote(object $notifiable): PulsenoteMessage
{
    return PulsenoteMessage::make()
        ->subject('Your order is on its way')
        ->template('order-shipped', locale: 'pl')
        ->data(['tracking' => $this->code]);
}
```

The recipient resolves from the notifiable's `pulsenote` route, then its `mail` route,
then an `email` attribute — so existing `Notifiable` models work unchanged. Add
`routeNotificationForPulsenote()` to override. API failures propagate, so a queued
notification retries on Laravel's normal path.

#### Email and Teams from one notification

Add the `pulsenote-chat` channel next to `pulsenote` and a `toPulsenoteChat()`
method: the same notification sends the email to the customer and posts to a Slack,
Teams, Discord or Google Chat
[destination](#slack-teams-discord-google-chat-and-webhooks).

```php
use Pulsenote\Laravel\PulsenoteChatMessage;
use Pulsenote\Laravel\PulsenoteMessage;

class OrderPlaced extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly Order $order) {}

    public function via(object $notifiable): array
    {
        return ['pulsenote', 'pulsenote-chat'];
    }

    public function toPulsenote(object $notifiable): PulsenoteMessage
    {
        return PulsenoteMessage::make()
            ->subject("Thanks for your order #{$this->order->number}")
            ->template('order-placed')
            ->data(['number' => $this->order->number]);
    }

    public function toPulsenoteChat(object $notifiable): PulsenoteChatMessage
    {
        return PulsenoteChatMessage::make("Order #{$this->order->number} — {$this->order->total}")
            ->title('New order')
            ->to('sales-teams');   // a destination registered on your account
    }
}
```

They are two channels, like Laravel's own `mail` and `slack`, so **each is queued and
retried on its own**: a Teams outage retries the Teams post and never sends the email
again. Use `['pulsenote-chat']` alone to post without sending email.

`PulsenoteChatMessage` carries what the messages API takes: `text` (up to 4000
characters), an optional `title` (up to 150) and the destination name. The
destination resolves from, in order:

1. `->to('sales-teams')` on the message;
2. the notifiable's `pulsenote-chat` route — `routeNotificationForPulsenoteChat()`,
   or `Notification::route('pulsenote-chat', 'sales-teams')` on demand;
3. `PULSENOTE_CHAT_DESTINATION` (`pulsenote.chat_destination` in config).

With none of them set, the channel throws a `ConfigurationException` and sends
nothing. API errors propagate exactly as for email — an unknown destination is a
`NotFoundException` — and the channel returns the `SendMessageResponse`.

See [`examples/laravel-notification.php`](examples/laravel-notification.php).

#### Scheduled sending

`->sendAt()` on the message passes [`sendAt`](#scheduled-sending) through to the
send: Pulsenote holds the email and sends it at that time, at most 30 days ahead. It
takes any `DateTimeInterface` — Carbon included — or an ISO 8601 string with an
offset:

```php
public function toPulsenote(object $notifiable): PulsenoteMessage
{
    return PulsenoteMessage::make()
        ->template('trial-ending')
        ->data(['name' => $notifiable->name])
        ->sendAt($notifiable->trial_ends_at->subDays(3));   // a Carbon instance
}
```

The channel still calls the API when the notification is sent, so every check
(allowance, sender domain, template) runs then and an error is thrown then; the
message is accepted as `SCHEDULED`. Not available with attachments.

**`sendAt` is not Laravel's `->delay()`.** A queued notification with a delay sits in
*your* queue: nothing reaches Pulsenote until a worker picks the job up, it depends on
your queue driver keeping it (and on the driver's own limits — SQS caps a delay at 15
minutes), and once dispatched there is no handle on it. With `sendAt` the message is
already with Pulsenote, as `SCHEDULED`: it survives worker restarts and deploys, and
can be moved or called off by id. You can combine
the two, but note that `toPulsenote()` runs inside the delayed job, so a relative time
like `now()->addHour()` computed there counts from when the job runs.

**Cancelling it.** The channel returns the `SendEmailResponse`, and Laravel passes a
channel's return value to the `NotificationSent` event as `$event->response`. Keep the
id from a listener:

```php
use Illuminate\Notifications\Events\NotificationSent;
use Pulsenote\Model\SendEmailResponse;

Event::listen(function (NotificationSent $event) {
    if ($event->channel === 'pulsenote' && $event->response instanceof SendEmailResponse) {
        $event->notifiable->update(['trial_reminder_id' => $event->response->id]);
    }
});
```

and later, with the client:

```php
use Pulsenote\Laravel\Facades\Pulsenote;

Pulsenote::notifications()->cancel($user->trial_reminder_id);                    // never sent
Pulsenote::notifications()->reschedule($user->trial_reminder_id, now()->addWeek()); // or moved
```

Both throw `ConflictException` once the message has gone out. `Notification::send()`
itself returns nothing, so the event is the only place the channel's result surfaces.

### Mail transport — `MAIL_MAILER=pulsenote`

The channel above needs a `toPulsenote()` method on every notification. The **mail
transport** needs none: point Laravel's mailer at Pulsenote and every existing
Mailable, password reset and verification email routes through it unchanged.

Add the mailer to `config/mail.php`:

```php
'mailers' => [
    'pulsenote' => ['transport' => 'pulsenote'],
],
```

then switch to it:

```env
MAIL_MAILER=pulsenote
PULSENOTE_API_KEY=pk_live_...
```

That is the whole change. `Mail::to($user)->send(new OrderShipped($order))` now goes
through Pulsenote.

#### Copies and attachments

A Mailable that declares `cc`, `bcc`, `replyTo` or attachments goes through unchanged
— including the common case of an invoice PDF:

```php
class InvoiceIssued extends Mailable
{
    public function build(): self
    {
        return $this->subject('Your invoice')
            ->cc('accounts@acme.com')
            ->replyTo('support@acme.com')
            ->attach(storage_path('invoices/2026-08.pdf'))
            ->view('mail.invoice');
    }
}
```

Embedded images (`$message->embed(...)`) arrive inline, so `<img src="cid:...">`
renders as it should.

Limits: 20 attachments and 10 MB per message, and 50 recipients across `to`, `cc`
and `bcc`.

#### Several recipients

Pulsenote models one recipient per message, so `Mail::to(['a@x.com', 'b@x.com'])` is
fanned out through the batch endpoint — one message each. **Recipients therefore do
not see one another in the `To` header.** For transactional mail that is usually what
you want; it is a behaviour change if you were relying on a shared `To`.

That fan-out decides how copies travel: `cc` and `bcc` ride on the **first** message
only, so a cc'd address receives one copy rather than one per recipient. `replyTo`
and attachments go on every message.

#### Delayed mail — `->later()`

The transport has no `sendAt`: a Symfony `Email` carries no send time, and the
transport does not invent a header for one. `Mail::to($user)->later(now()->addHour(),
new TrialEnding())` and a queued Mailable's `delay` work as usual — **as Laravel queue
delays**: the job waits in your queue and the email reaches Pulsenote, and is sent at
once, when a worker runs it. That delay is lost if your queue loses the job, and
cannot be cancelled through Pulsenote. When you need Pulsenote to hold the message —
surviving worker restarts, cancellable by id — send it through the
[notification channel with `->sendAt()`](#scheduled-sending-1) or with
`notifications->send(sendAt: …)`.

## Symfony Mailer

The transport is a Symfony Mailer transport — Laravel just happens to run on Symfony
Mailer too. In a Symfony application, register the factory and point the DSN at it:

> The full walkthrough, including the DSN and what a first send does:
> [Sending email from Symfony](https://pulsenote.eu/send-email/symfony).

```yaml
# config/services.yaml
services:
    Pulsenote\Mailer\PulsenoteTransportFactory:
        tags: ['mailer.transport_factory']
```

```env
MAILER_DSN=pulsenote+api://YOUR_API_KEY@default
```

Every `MailerInterface::send()` in the application now goes through Pulsenote —
Mailables, password resets, verification emails, unchanged.

> **The API key is the DSN *user*, not the password.** Symfony redacts the password in
> `debug:config` output but not the host, and a credential in a slot that gets echoed
> back into logs is how keys leak. `@default` is a placeholder host; pass a real one
> only to target a non-production API.

Outside the framework it works standalone:

```php
$transport = (new Transport([new PulsenoteTransportFactory()]))
    ->fromString('pulsenote+api://YOUR_API_KEY@default');

(new Mailer($transport))->send($email);
```

The same limits apply as everywhere else: `cc`, `bcc`, `replyTo` and attachments are
refused rather than dropped, and several `To` recipients are fanned out through the
batch endpoint.

## Custom HTTP client

Pass any PSR-18 client — useful for middleware, custom timeouts, or tests:

```php
$pulsenote = new Pulsenote(
    apiKey: $key,
    baseUrl: 'https://staging.example.test',
    headers: ['X-Trace-Id' => $traceId],
    httpClient: $myPsr18Client,
    requestFactory: $myPsr17Factory,
    streamFactory: $myPsr17Factory,
);
```

### Moving templates between accounts

```php
$file = $source->templates->export();
$result = $target->templates->import($file->templates);

echo $result->created, ' created, ', $result->skipped, ' skipped', PHP_EOL;
```

Identity inside the file is `slug` + `locale`, not an ID, so importing the same
export twice does nothing the second time. A template that already exists is
**skipped** and the call does **not** throw — read `$result->skipped` (or
`$result->skipped()` for the list) rather than assuming silence means success.

To replace what is there, say so:

```php
use Pulsenote\Enum\ImportConflictPolicy;

$target->templates->import($file->templates, ImportConflictPolicy::Overwrite);
```

Your plan's template limit applies to the import as a whole, counting distinct
slugs — locale variants of one template consume no extra quota. An import that
would take you over the limit is refused before anything is written, so it never
lands half-applied.

## Scope

v1 covers the **data plane** — the endpoints authenticated with your `X-API-Key`
(notifications, templates, domains, suppressions, destinations, and the Pulsecheck
monitors, alert channels, escalation policies and status pages). Account-management endpoints (team, billing,
auth), which use JWT auth, are intentionally out of scope, matching
[`pulsenote-node`](https://github.com/Pulsenote/pulsenote-node).

## Staying in sync with the API

Unlike the Node SDK this client is **hand-written**, so nothing regenerates when the API
changes. Instead, `openapi/pulsenote-api.json` is committed and `tests/SpecCoverageTest.php`
diffs it against the `#[Operation]` attributes on the resource classes. If the API grows,
moves, or renames an endpoint, CI goes red with the exact list.

```bash
make spec    # refresh the spec from the live API, then show the drift
```

A red `SpecCoverageTest` is a to-do list, not a bug: add the method, tag it with
`#[Operation(...)]`, and it goes green.

## Development

```bash
composer install
make check    # phpstan (level 8) + phpunit
```

See [CONTRIBUTING.md](CONTRIBUTING.md) and [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](LICENSE) © GP IT-Tech
