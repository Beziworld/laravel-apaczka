# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.1.0] - 2026-12-08

### Added

- `Apaczka::fake()` with `assertSent()`, `assertNotSent()`, `assertSentCount()`, `assertNothingSent()`,
  `assertShipmentCreated()`, `assertLabelRequested()` and `assertPickupOrdered()` for application tests.
- Retries of connection errors, HTTP 429 and 5xx responses of read-only methods with an exponential delay
  (`apaczka.retry`); methods that create or change something are never retried.
- Optional request logging to a log channel without bodies or credentials (`apaczka.log.channel`).
- `apaczka:ping` command and an Apaczka section in `php artisan about`.

## [1.0.0] - 2026-11-04

### Added

- Initial release.
