# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.9.0](https://github.com/Pulsenote/pulsenote-php/compare/1.8.0...1.9.0) (2026-12-27)


### Features

* **laravel:** sendAt on PulsenoteMessage for scheduled sending ([#28](https://github.com/Pulsenote/pulsenote-php/issues/28)) ([3509239](https://github.com/Pulsenote/pulsenote-php/commit/350923904f9cac59c6a6afb33fcf1a9726056df1))

## [1.8.0](https://github.com/Pulsenote/pulsenote-php/compare/1.7.0...1.8.0) (2026-12-27)


### Features

* Pulsecheck monitoring and scheduled sending ([#26](https://github.com/Pulsenote/pulsenote-php/issues/26)) ([f3411e1](https://github.com/Pulsenote/pulsenote-php/commit/f3411e19f48b24555f19db3477433f55c65761de))

## [1.7.0](https://github.com/Pulsenote/pulsenote-php/compare/1.6.0...1.7.0) (2026-11-09)


### Features

* **laravel:** pulsenote-chat notification channel for Slack, Teams, Discord and Google Chat ([#24](https://github.com/Pulsenote/pulsenote-php/issues/24)) ([ce216d2](https://github.com/Pulsenote/pulsenote-php/commit/ce216d232acaffe5449da6b389dd9f8dad34126f))

## [1.6.0](https://github.com/Pulsenote/pulsenote-php/compare/1.5.0...1.6.0) (2026-10-20)


### Features

* destinations and messages — Slack, Teams, Discord, Google Chat and webhooks ([#21](https://github.com/Pulsenote/pulsenote-php/issues/21)) ([52ee9fa](https://github.com/Pulsenote/pulsenote-php/commit/52ee9fae68c1093a3f703fd8026778679850425d))


### Bug Fixes

* default to the production API, not a decommissioned staging host ([#20](https://github.com/Pulsenote/pulsenote-php/issues/20)) ([4bc9418](https://github.com/Pulsenote/pulsenote-php/commit/4bc9418093bc5a87562245d7df25da104f706406))

## [1.5.0](https://github.com/Pulsenote/pulsenote-php/compare/1.4.0...1.5.0) (2026-09-09)


### Features

* **templates:** export and import ([36c35b0](https://github.com/Pulsenote/pulsenote-php/commit/36c35b0d2c21bd728aaf8d7fad5317a9e1c9a05e))


### Bug Fixes

* **ci:** point the spec-drift guard at the public spec ([36dcaac](https://github.com/Pulsenote/pulsenote-php/commit/36dcaac66ab320be2281cccc193c161d7ceeb73e))

## [1.4.0](https://github.com/Pulsenote/pulsenote-php/compare/1.3.0...1.4.0) (2026-09-01)


### Features

* **domains:** expose update() for the per-domain sender identity ([#16](https://github.com/Pulsenote/pulsenote-php/issues/16)) ([6beb5c5](https://github.com/Pulsenote/pulsenote-php/commit/6beb5c5e62625f8919dfcfd431b9e151dd5809b4))

## [1.3.0](https://github.com/Pulsenote/pulsenote-php/compare/1.2.0...1.3.0) (2026-08-30)


### Features

* expose the message stream on send() ([#14](https://github.com/Pulsenote/pulsenote-php/issues/14)) ([c285bdd](https://github.com/Pulsenote/pulsenote-php/commit/c285bdd8949260eeaa675bc35bf5b23c05e3dfa5))
* suppressions resource ([#12](https://github.com/Pulsenote/pulsenote-php/issues/12)) ([3784586](https://github.com/Pulsenote/pulsenote-php/commit/3784586141a2618e1c7dacd3b87e75bdc0a1a97c))

## [1.2.0](https://github.com/Pulsenote/pulsenote-php/compare/1.1.0...1.2.0) (2026-08-26)


### Features

* support cc, bcc, replyTo and attachments ([#8](https://github.com/Pulsenote/pulsenote-php/issues/8)) ([4f63566](https://github.com/Pulsenote/pulsenote-php/commit/4f63566977b1449a4ff0bfd83efbf6ef16971e48))

## [1.1.0] - 2026-08-25

### Added

- **Symfony Mailer bridge** — `PulsenoteTransportFactory` turns a
  `pulsenote+api://KEY@default` DSN into a transport, so a Symfony application routes
  every `MailerInterface::send()` through Pulsenote by registering one tagged service.
  The API key is read from the DSN *user*, not the password, because Symfony redacts
  passwords in `debug:config` but echoes hosts.
- `PulsenoteTransport` now accepts an event dispatcher and logger. Without them Symfony
  Mailer emits no `SentMessage` / `FailedMessage` events and logs nothing, so anything
  built on those hooks silently stops working.

### Changed

- The transport moved from `Pulsenote\Laravel\PulsenoteTransport` to
  `Pulsenote\Mailer\PulsenoteTransport`. It was never Laravel-specific — Laravel runs
  on Symfony Mailer — and a Symfony application should not have to reference a Laravel
  namespace.

### Deprecated

- `Pulsenote\Laravel\PulsenoteTransport`, kept as a subclass because it shipped in
  1.0.0. Behaviour is identical; use `Pulsenote\Mailer\PulsenoteTransport`.

## [1.0.0] - 2026-08-25

### Added

- **Laravel mail transport** — `MAIL_MAILER=pulsenote`. Registers a `pulsenote` mail
  driver so every existing Mailable, password reset and verification email routes
  through the API without touching application code; the notification channel, by
  contrast, requires a `toPulsenote()` method on each notification.

  The transport **refuses** `cc`, `bcc`, `replyTo` and attachments rather than dropping
  them, since the API has no field for any of them and a silently missing attachment is
  a worse failure than an exception. Several `To` recipients are fanned out through the
  batch endpoint, so they do not see one another in the header.
- Sandbox results on `send()` / `sendBatch()`. With no verified sending domain the API
  renders the message without delivering it and returns `status: SANDBOX` with
  `sandbox: true` and an explanatory `message`, instead of raising. `SendEmailResponse`
  gains `$sandbox` and `$message`, and `NotificationStatus` gains `Sandbox` (terminal —
  nothing will move it).

  **This was a hard failure before.** `Payload::enum()` rejects unknown values, so a
  `SANDBOX` status made `send()` throw `TransportException` — on a new user's very first
  send, which is exactly the case sandbox exists to serve.
- `Notifications::sendBatch()` — `POST /api/v1/notifications/batch`, up to 500 messages
  per call. New `BatchMessage` input object (same arguments as `send()`) and
  `BatchSendResult` / `BatchMessageResult` / `BatchMessageStatus` for the per-message
  outcome. The batch is partial-success: it returns `202` with rejections rather than
  throwing, so check `rejected` / `isCompletelySuccessful()`.
- `Notifications::list()` and `all()` accept `search` — matches recipient or subject,
  case-insensitive.
- `Notification` now exposes `templateName` and `fromAddress`, which the API returns but
  the model silently dropped.

### Changed

- `scripts/fetch-spec.php` defaults to the public spec at `https://pulsenote.eu/openapi.json`;
  the internal `pulsenote-api.sysgp.eu` host it used before is not reliably reachable.
- `Notification`'s constructor gained two parameters after `$templateId`. Positional
  construction of the model shifts accordingly; `fromArray()` and named arguments are
  unaffected.

## [0.1.0] - 2026-07-28

### Added

- Initial release. Hand-written PHP client (8.2+) for the Pulsenote data-plane API
  (`X-API-Key` auth), covering all 17 operations across notifications, templates, and
  domains.
- `Pulsenote` client with `notifications`, `templates`, and `domains` groups; named
  arguments in, typed models out. `Pulsenote::fromEnvironment()` for env-driven wiring.
- PSR-18/PSR-17 transport with auto-discovery — bring your own HTTP client.
- Typed exception hierarchy under `PulsenoteException`: `ValidationException`,
  `AuthenticationException`, `NotFoundException`, `ConflictException`,
  `RateLimitException` (with `Retry-After`), `ServerException`, `TransportException`.
- Backed enums for `NotificationStatus`, `DomainStatus`, `DnsRecordType`.
- `Notifications::all()` — lazy generator across every page.
- Laravel integration (auto-discovered): service provider, publishable
  `config/pulsenote.php`, `Pulsenote` facade, and a `pulsenote` notification channel with
  `PulsenoteMessage`.
- `SpecCoverageTest` — diffs the SDK against the committed OpenAPI spec so API drift
  fails CI. `make spec` refreshes the spec from the live API.

[Unreleased]: https://github.com/Pulsenote/pulsenote-php/compare/1.1.0...HEAD
[1.1.0]: https://github.com/Pulsenote/pulsenote-php/compare/1.0.0...1.1.0
[1.0.0]: https://github.com/Pulsenote/pulsenote-php/compare/0.1.0...1.0.0
[0.1.0]: https://github.com/Pulsenote/pulsenote-php/releases/tag/0.1.0
