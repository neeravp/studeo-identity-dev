# Changelog

Breaking and notable changes per release, following [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). While the version is `0.x`, a minor release may break.

## [Unreleased]

## [0.2.0]

- Added `IdentityPreviewServiceProvider` for isolated `preview` environments (`APP_DEBUG=false`), `config/identity-dev.php` (`preview.secret` and single-hostname `preview.host`), fail-closed `PreviewHost` / `PreviewConfig` / `PreviewGate` HMAC-SHA256 grant verification, and `identity-dev:preview-link` (`--expires=1d`..`3d`) with `NotPreviewEnvironmentException` and `PreviewLinkRefusedException`.
- Added preview unlock and lock routes (`GET`/`POST /identity-dev/unlock` and `POST /identity-dev/lock`) with single-host and cookie-grant middleware (`RequirePreviewHost`, `RequirePreviewGrant`), `HttpOnly` aligned preview cookies excluded from cookie encryption, gated `InjectToolbar` + `Preview:` / `Lock` toolbar UI, and per-request scoped `RelaxIdentityForPreview` middleware with `try/finally` configuration restoration.
- Updated `IdentityDevSeeder` to support active `preview` mode (allowing `APP_DEBUG=false`, assigning unique random forty-character throwaway passwords per user so password login stays closed, staying silent when preview config is missing or invalid, and refusing when a real non-reserved owner exists) and added a `protected afterSeed(): void` hook invoked only when seeding ran.
- Added `routesAreCached()` guard and `config:cache` / `route:cache` compatibility verification for `IdentityPreviewServiceProvider`.

## [0.1.1]

- Defaulted the toolbar pill to the bottom-left corner so it stays clear of right-hand inspector drawers and footer action bars, and made the pill draggable to snap and persist to any of the four viewport corners via constructed `CSSStyleSheet` positioning (zero inline styles).

## [0.1.0]

First release: local-only development conveniences for `studeo/identity`. Includes the non-discovered `IdentityDevServiceProvider` that refuses to boot outside `local` and does nothing when debug is off; second-factor and email-verification relaxation and session password-confirmation stamping; `IdentityDevSeeder` and `SeededRoster` for seeded tier users under `identity-dev.test`; the `identity-dev:sanitize` command for safely sanitizing local database copies; a shadow-DOM footer toolbar with loopback/host guards, CSRF protection, and CSP nonce support; and the `InteractsWithIdentity::actingAsIdentity` test helper. Tested on PostgreSQL and MySQL.
