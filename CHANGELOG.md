# Changelog

All notable changes to this project are documented in this file. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.1.4] - 2027-01-01

### Changed

- Accepts keycloak-bridge-core 0.4 and keycloak-php-client 0.10 and 0.11 as well, for the Yii3 bridge's migration
  (keycloak-cluster TASK-095). The middleware uses only API that all of them have. No code changed.

## [0.1.3] - 2026-12-30

### Changed

- Accepts keycloak-bridge-core 0.3 as well (`^0.1 || ^0.2 || ^0.3`), for the Yii3 bridge on the core's scheduled
  jobs (keycloak-cluster TASK-082). The middleware uses only API that all three have. No code changed.

### Documentation

- The README says what the middleware answers while Keycloak is down (keycloak-cluster post-M7 audit C5).

## [0.1.2] - 2026-12-30

### Fixed

- A request without a bearer token is answered `{"message": "Authentication required."}` (401), as the Symfony
  bundle and the Laravel bridge answer it. 0.1.0 and 0.1.1 answered `{"message": "Authentication failed.",
  "reason": "token_not_provided"}`. Found by the stand's three-app parity check (keycloak-cluster TASK-079).

## [0.1.1] - 2026-12-30

### Changed

- Accepts keycloak-bridge-core 0.2 as well as 0.1 (`^0.1 || ^0.2`), so it installs next to the Yii3 bridge,
  which builds on the core 0.2's `BridgeServices` (keycloak-cluster TDD-006 §4.6). No code changed.

## [0.1.0] - 2026-12-29

### Added

- `KeycloakAuthenticationMiddleware` (PSR-15) on keycloak-bridge-core's `JwtRequestAuthenticator`
  (keycloak-cluster TDD-006 §4.3.1, TASK-077):
  - an accepted request goes on with the attribute `AcceptedToken::class`;
  - a refusal answers `{"message": "Authentication failed.", "reason": "<code>"}` as JSON, with the core's status
    code (401, or 403, 429, 502 and 503 for Keycloak failures; 401 for all when they are hidden), as the Symfony
    bundle and the Laravel bridge do;
  - `withIdentity($attribute, $resolve)` also sets an identity of the app's choice; no local user answers
    `local_user_not_found` (401).
- `KeycloakWebhookHandler` (PSR-15) on the core's `WebhookRequestHandler` (TDD-006 §4.3.2): the signed events
  webhook of keycloak-event-delivery, with the body read up to one byte over the 64 KiB bound.

[Unreleased]: https://github.com/apacheborys/keycloak-psr15-middleware/compare/0.1.4...HEAD
[0.1.4]: https://github.com/apacheborys/keycloak-psr15-middleware/compare/0.1.3...0.1.4
[0.1.3]: https://github.com/apacheborys/keycloak-psr15-middleware/compare/0.1.2...0.1.3
[0.1.2]: https://github.com/apacheborys/keycloak-psr15-middleware/compare/0.1.1...0.1.2
[0.1.1]: https://github.com/apacheborys/keycloak-psr15-middleware/compare/0.1.0...0.1.1
[0.1.0]: https://github.com/apacheborys/keycloak-psr15-middleware/releases/tag/0.1.0
