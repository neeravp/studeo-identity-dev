# Changelog

Breaking and notable changes per release, following [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). While the version is `0.x`, a minor release may break.

## [Unreleased]

## [0.1.0]

First release: local-only development conveniences for `studeo/identity`. Includes the non-discovered `IdentityDevServiceProvider` that refuses to boot outside `local` and does nothing when debug is off; second-factor and email-verification relaxation and session password-confirmation stamping; `IdentityDevSeeder` and `SeededRoster` for seeded tier users under `identity-dev.test`; the `identity-dev:sanitize` command for safely sanitizing local database copies; a shadow-DOM footer toolbar with loopback/host guards, CSRF protection, and CSP nonce support; and the `InteractsWithIdentity::actingAsIdentity` test helper. Tested on PostgreSQL and MySQL.
