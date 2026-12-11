# Specification: studeo/identity-dev

The observable contract of the package. Where this and the code disagree, the code is right and this document is wrong.

## Table of Contents

<!-- generated:contents -->
- [Environment](#environment)
- [Client preview](#client-preview)
- [Second factor and email verification](#second-factor-and-email-verification)
- [Password confirmation](#password-confirmation)
- [The seeder](#the-seeder)
- [The sanitising command](#the-sanitising-command)
- [The toolbar](#the-toolbar)
- [The test helper](#the-test-helper)
<!-- /generated:contents -->

## Environment

- The provider runs only in the `local` environment: the environment name must be exactly `local` (no wildcard, no folding of case).
- In any other environment, `testing` included, registering the provider throws `Studeo\IdentityDev\Exceptions\NotLocalEnvironmentException` before the provider registers anything. The message names the environment, the one environment that is allowed and the fix.
- In `local` with debug off, the provider registers and does nothing: no route, middleware, listener, binding or seeder.
- Local mode reads no configuration file and has no setting that changes any of this.

## Client preview

- `Studeo\IdentityDev\IdentityPreviewServiceProvider` runs only in the `preview` environment (exact match). In any other environment it throws `Studeo\IdentityDev\Exceptions\NotPreviewEnvironmentException` before registering anything.
- Preview mode works with debug off, never registers `identity-dev:sanitize`, and fails closed (registering no command, binding, route, or middleware) unless `config/identity-dev.php` supplies `preview.secret` (`IDENTITY_DEV_PREVIEW_SECRET`, at least thirty-two characters), `preview.host` (`IDENTITY_DEV_PREVIEW_HOST`, one exact single hostname with no wildcards, lists, schemes, ports, or whitespace, matched against the raw `Host` header), and a non-blank `app.key`.
- In active `preview` mode, `identity-dev:preview-link` accepts `--expires=1d`, `--expires=2d`, or `--expires=3d` (one to three days; default one day) and outputs a host-bound, HMAC-SHA256-signed `#grant=<exp>.<sig>` unlock URL and its UTC expiry timestamp; outside `preview`, when inactive, or on any other `--expires` value, it refuses with `PreviewLinkRefusedException` and exits non-zero.
- `PreviewGate` enforces distinct signing scopes for link grants versus cookie grants, binds grants to the single configured host, secret, and `app.key`, verifies both `now < exp` and the three-day ceiling server-side, and issues `HttpOnly`, `SameSite=Lax` cookies (`__Host-identity_dev_preview` on HTTPS, `identity_dev_preview` on HTTP) aligned to the exact grant expiry timestamp.
- Active `preview` mode registers six routes behind single-host checks (`RequirePreviewHost` on the unlock routes, `RequirePreviewGrant` before session start on the toolbar and lock routes, returning `404` when invalid or expired): `GET identity-dev/unlock` (`identity-dev.preview.unlock.show`, `X-Robots-Tag: noindex, nofollow`, `Cache-Control: no-store, private`, CSP-nonced HTML accepting `#grant=` fragment auto-submit wiped via `history.replaceState` or manual paste), `POST identity-dev/unlock` (`identity-dev.preview.unlock.store`, `web` + `throttle:5,10` + CSRF, setting the aligned `HttpOnly` cookie), `POST identity-dev/lock` (`identity-dev.preview.lock`, expiring the cookie, logging out, invalidating the session, and regenerating the CSRF token), and `identity-dev.users`, `identity-dev.login`, and `identity-dev.logout` (where logout ends the user session while preserving the preview unlock cookie). Both preview cookie names are excluded from `EncryptCookies`.
- `InjectToolbar` runs in `preview` only when the request carries a valid non-expired preview cookie on the configured host (emitting zero bytes otherwise and never injecting onto the unlock page), prefixes the pill with `Preview:` (`data-label="Preview"`), and renders a `Lock` button (`data-lock`) beside `Sign out`.
- `RelaxIdentityForPreview` is prepended to `web` and `api` after session start and session authentication and before restriction and confirmation checks; only when the request carries a valid preview cookie on the configured host and any authenticated user is under `@identity-dev.test`, it temporarily sets `identity.require_second_factor` and `identity.require_verified_email` to `false` inside `try/finally` config restoration and stamps `auth.password_confirmed_at` when an authenticated session is present. Non-`@identity-dev.test` accounts, suspended accounts, stateless API requests without a session, and expired or secret-rotated grants remain restricted.

## Second factor and email verification

- In `local` with debug on, after every provider of the application has booted, the provider sets `identity.require_second_factor` and `identity.require_verified_email` to `false`. It does so whatever value the host's configuration, or a provider that boots later, gave the keys.
- Identity reads both keys when a request arrives, so the values apply to every request, including those of a user who signed in earlier.
- In `local` with debug off the provider does not touch either key.
- The package relies on these meanings in Identity: both keys exist, `false` means nobody for the second factor and no restriction for the email verification, and the keys are read when the requirement is asked, not when it is built. Its tests fail when Identity changes any of them.

## Password confirmation

- In `local` with debug on, a middleware is appended to the `web` group and to the `api` group through the HTTP kernel. On a request that has a session it writes the current time under `auth.password_confirmed_at`, the key that Laravel's password confirmation reads, so every route of Identity that asks for the password again finds it fresh.
- The stamp runs after the session starts and before the route's own middleware: the `web` group starts the session itself; the `api` group has a session only when the host gives it one (a stateful API), and the stamp is appended after what the host put there.
- An expired confirmation is replaced; the stamp is written on every request that has a session, whether or not a user is signed in.
- A request without a session is passed on untouched and is answered as before: the API of Identity answers it with 423, because a token client can never confirm a password. The package does not start a session for the API.
- In `local` with debug off the package adds no middleware.

## The seeder

- `IdentityDevSeeder` is called by the host's seeder. In any environment whose name is not exactly `local` it throws `Studeo\IdentityDev\Exceptions\SeederRefusedException` before it writes anything; the message names the environment, the one that is allowed and the fix. In `local` with debug off it does nothing and does not refuse.
- The users, all with an address of the form `<local part>@identity-dev.test` and the password `SeededUser::PASSWORD`: the Owner (`owner`), a Global Admin (`global-admin`), a Domain Admin for each domain of the ability catalogue (`domain-admin-<domain>`, an underscore of the domain written as a hyphen), an ordinary user (`user`), a suspended user (`suspended`) and an unverified user (`unverified`). The others are verified; the suspended user is suspended by Identity's Action.
- It goes through the Actions of Identity only: the roles seeder, `DefineRolesAction`, `CreateAdminAction` for the Owner, `RegisterUserAction` for the others, then `AssignRoleAction` and `SuspendUserAction` with the seeded Owner as the actor. The one other call is Laravel's `markEmailAsVerified()` on a user model that implements `MustVerifyEmail`.
- Identity applies its own rules to the password. A host whose rules reject the known password gets Identity's validation error.
- The roles of the tiers are `identity-dev-global-admin` (tier global admin) and `identity-dev-domain-admin-<domain>` (tier domain admin, with the domain), with no ability mapped. A role that exists is never defined again, so a role of the host with such a slug stays as it is.
- With no domain in the catalogue the seeder seeds no Domain Admin and writes a warning.
- The seeder acts as the seeded user that holds the owner role (found with one query through the owner role, whatever the number of users under the reserved domain): an existing one (a rerun, or after a handover to another seeded user), or the Owner it makes when no owner exists. When the owner role is held by a user whose address is not under the reserved domain it throws `RealOwnerExistsException` and writes nothing.
- Idempotent: a user that exists is not registered again, and its name, email and password are never changed. The tier role, the host's roles, the verification and the suspension are ensured for every seeded user; a role is never revoked and a user never reinstated.
- A host extends the seeder (the class is not `final`) and overrides `users()`, which returns the list besides the Owner, and `domains()`. An address with a local part that is not lower case letters, digits, dots, hyphens and underscores (starting with a letter or a digit) throws `InvalidSeededUserException`, so no seeded user can lie outside the domain.
- It works on a user model with an integer, a UUID or a ULID key, on Postgres and on MySQL.

## The sanitising command

- `identity-dev:sanitize` is registered by the provider in `local` with debug on and not otherwise: with debug off the command does not exist. The command also checks that the environment name is exactly `local` before anything else and refuses with `SanitizeRefusedException` (a message that names the environment and the fix).
- It refuses with `RemoteDatabaseException` when the host of any connection that it writes to is not this machine: the connection of the user model, the connection of the default database, the session connection when the session driver is `database`, and the connection of the password broker's table when the broker has one. This machine is `localhost`, an address of `127.0.0.0/8`, `::1`, a directory or a socket, or a SQLite file; the hosts of `read` and `write` sections count; a connection that names no host and no socket is refused. No setting changes this.
- It refuses without a terminal. It prints the database, driver, host, port and the number of users, and asks for the name of the database; anything but the exact name changes nothing. `--dry-run` asks nothing, writes nothing and prints the same counts that a real run reports.
- Each user, with the model's global scopes ignored, gets: the address `<key lower-cased>@identity-dev.test` unless the address is already under that domain (in any case); the hash of `SeededUser::PASSWORD`, one hash for all users; the second-factor secret, recovery codes and confirmation set to null and the remember token set to null, each only when the column exists.
- In the same transaction on the connection of the user model: the two password marks of every profile (`password_unchecked_at`, `password_change_required_at`) are cleared; the pending email changes, the passkeys and the table `personal_access_tokens` (when it exists) are emptied. Afterwards, outside that transaction, the session table (driver `database`) and the reset-token table (driver not `cache`) are emptied; a session driver other than `database` and a reset-token cache are named in the output as not touched.
- It uses the query builder: no model event or notification runs. It calls no Action of Identity.
- It never changes roles, the holders of roles, the verification, the suspension, names, usernames, profiles or username reservations, nor any table that this list does not name. It is idempotent: a second run changes the hash only.
- After it, the seeder finds the owner among the users under the reserved domain with one query through the owner role and acts as that user.
- It works on a user model with an integer, a UUID or a ULID key, and on a user table without the columns of Fortify, on Postgres and on MySQL.

## The toolbar

- In `local` with debug on the provider registers three routes in the `web` group, under the prefix `identity-dev` and with the names `identity-dev.users`, `identity-dev.login` and `identity-dev.logout`, and puts a middleware first in the `web` group. With debug off, or in any other environment, none of this exists.
- A local request is one whose connection comes from this machine (`127.0.0.0/8`, `::1`, or an IPv4 address mapped into IPv6) and whose raw `Host` header, without its port, is `localhost`, a name under `.localhost` or `.test`, an IPv4 address of `127.0.0.0/8`, or `[::1]`. The connection is read from the socket and the host from the header itself: a forwarded address or host never counts, also when the application trusts its proxies. There is no setting. A request that is not local is answered 403 by every route of the toolbar, before the session starts, with a message that names the fix.
- `GET identity-dev/users?q=` answers JSON: `current` (the address of the signed-in user of the guard that `fortify.guard` names, or null), `seeded` and `found`. Each user has `who` (the local part of the address), `name`, `email`, `label` and `roles` (the slugs of the roles the user holds). `seeded` holds the users of the default roster (the Owner, a Global Admin, a Domain Admin for each domain of the ability catalogue, an ordinary, a suspended and an unverified user) that exist, in that order, with the tier or state as the label; `found` holds up to twenty other users, by address, and has an empty label. A term, cut at sixty-four characters, narrows both by a part of the name, the address or the slug of a role, in any case; its `%` and `_` are taken literally.
- Every query holds the reserved domain as a fixed condition: only users whose address ends in `@identity-dev.test` are ever listed or signed in. A user of the host that the seeder did not make is found by the search.
- `POST identity-dev/login` takes one field, `who`: the local part of an address (lower-case letters, digits, dots, hyphens and underscores, starting with a letter or a digit, at most sixty-four characters). The package completes it with the reserved domain and finds the one user with that address; another value is 422, no such user is 404. No other field of the request is read. It signs in through the guard that `fortify.guard` names with `login()`, so the session is regenerated and the `Login` event fires; a guard without `login()` is refused with `GuardCannotSignInException`. A suspended user is signed in and refused by Identity's own middleware on the next request. It answers `{"who": ...}`.
- `POST identity-dev/logout` signs the guard out, ends the session and gives a new token.
- Both POST routes are in the `web` group and so need the CSRF token of the framework; the toolbar sends it from the `XSRF-TOKEN` cookie in the `X-XSRF-TOKEN` header.
- The middleware adds the toolbar to a response only when the request is a GET that does not ask for JSON and is not a visit of Inertia or a request of Livewire, and the response is not a redirect, empty or a download, has the content type `text/html` or none yet (which is how the page of an error reaches a middleware), and has a closing body tag. It inserts the element and its script before the last closing body tag, never twice, and removes the length of the body. A stream, a file and a JSON response are left as they are. Being first in the group, it also sees the answer of a middleware of the group that refuses, such as Identity's answer to a suspended user.
- The element carries the paths of the three routes and the address of the signed-in user as attributes. Its script is written into the page and carries the nonce of the Content Security Policy when there is one: the one that `Vite::cspNonce()` holds, otherwise the one that the policy in the response's header allows script elements. The package serves no file and loads no external address.
- The script defines the element once, builds a shadow root with a constructed stylesheet (no inline style), shows a closed pill at the bottom left, draggable to any corner (remembered in local storage, opening above or below to stay inside the viewport), that opens a panel with a search box and the two groups, marks the current user, and offers a sign-out. It keeps whether the panel is open and its docked corner in the browser's local storage, inside a `try` block. It builds every line of text with `textContent`. Choosing a user posts to the sign-in route and reloads the page.
- The toolbar survives a Livewire `wire:navigate` swap (the element is made again and reads its state from the browser) and the page changes of an Inertia host (it is outside the element that the app renders).
- The routes are registered by the provider, so a host that caches its routes loses them until it clears the cache.

## The test helper

- `Studeo\IdentityDev\Testing\InteractsWithIdentity` is a trait for a test case of the host (one that has `actingAs` and `withSession`, as every test case of Laravel does). It has one method, `actingAsIdentity(Authenticatable $user, ?string $guard = null)`, which returns the test.
- The call sets `identity.require_second_factor` and `identity.require_verified_email` to `false`, puts the time now under `auth.password_confirmed_at` in the session of the test, and signs the user in with `actingAs` on the guard it is given, or on the guard that `fortify.guard` names. It does these three things and no other: the user is not changed, no role is added, the environment is not changed and the provider of this package is not needed or registered.
- It works for one test. The application of a test is made again for the next one, so neither key keeps its value and the next test sees the configuration of the host. A plain `actingAs` in another test, or in the same test before the call, meets the real restrictions: 428 for an administrator without a second factor and for an unverified address, 423 for a route that asks for the password again.
- The confirmation is a value in the session, so a test that sends a request with no session (a token client of an API whose group starts none) is still answered 423, as a real client would be. A test that ends the session, by a logout, calls the helper again afterwards. The stamp is the time of the call, so a test that moves the clock beyond the password timeout meets the confirmation again.
- A host that wants every test relaxed calls the helper in its own base test case. The `testing` environment is never relaxed as a whole.
- The trait is loaded by tests only. It is in the package's autoload, so a host needs no registration for it: it uses the trait in a test case or in a Pest `uses()` line.
