# studeo/identity-dev

Development conveniences for `studeo/identity`, for local work and optional isolated client preview deployments: a seeder with one user for each tier, a footer toolbar that makes you any of those users with one click, and the removal of the second-factor, email-verification and password-confirmation friction that Identity rightly imposes in production.

## Status

Published for the maintainer's own use and offered as-is under the MIT license. The version line is `0.x`: a minor release may break, so pin `^0.2`. Issues and pull requests may go unanswered; forks are welcome. Security reports go through the private reporting route in [SECURITY.md](SECURITY.md).

## Table of Contents

<!-- generated:contents -->
- [Status](#status)
- [Why a separate package](#why-a-separate-package)
- [Installation](#installation)
- [Client preview](#client-preview)
- [What it relaxes](#what-it-relaxes)
- [The seeder](#the-seeder)
- [The toolbar](#the-toolbar)
- [A copy of a real database](#a-copy-of-a-real-database)
- [In your tests](#in-your-tests)
- [License](#license)
<!-- /generated:contents -->

## Why a separate package

Identity is strict on purpose: an administrator without a second factor is refused on every route, an unverified address is refused, and every change of a credential or role asks for the password again. That is right in production and a constant friction while a screen is being built. Identity has no switch for it, so that no setting can open the gates by mistake. This package is the switch, and it is installed as a development dependency, so a deployment built without development dependencies does not contain it.

## Installation

Install as a development dependency:

```bash
composer require --dev studeo/identity-dev:^0.2
```

The package does not register itself. Register its provider by hand, inside a block that runs only in the `local` environment, in the host's `AppServiceProvider`:

```php
public function register(): void
{
    if ($this->app->environment('local')) {
        $this->app->register(\Studeo\IdentityDev\IdentityDevServiceProvider::class);
    }
}
```

The provider refuses to boot, with an exception that names this fix, in every environment whose name is not exactly `local`, the `testing` environment included. In `local` with debug off it registers nothing and does not refuse. There is no setting for either; local mode has no configuration file.

Removing that block, or the package, switches every relaxation off.

## Client preview

For isolated client preview deployments (`APP_ENV=preview`, `APP_DEBUG=false`), register `Studeo\IdentityDev\IdentityPreviewServiceProvider` by hand in the host's `AppServiceProvider` while keeping the package in `require-dev` so production builds (`--no-dev`) exclude it completely:

```php
public function register(): void
{
    if ($this->app->environment('preview')) {
        $this->app->register(\Studeo\IdentityDev\IdentityPreviewServiceProvider::class);
    }
}
```

### Environment and configuration

Set the preview environment variables on the preview server (no host configuration file needs to be published; `IdentityPreviewServiceProvider` merges `config/identity-dev.php` automatically):

```dotenv
APP_ENV=preview
APP_DEBUG=false
IDENTITY_DEV_PREVIEW_SECRET=replace-with-a-server-only-random-secret
IDENTITY_DEV_PREVIEW_HOST=preview.example.com
```

Preview mode fails closed unless `preview.secret` (`IDENTITY_DEV_PREVIEW_SECRET`, at least thirty-two characters, kept strictly on the server) and `preview.host` (`IDENTITY_DEV_PREVIEW_HOST`, one exact single hostname with no wildcards, lists, schemes, or ports) are configured in `config/identity-dev.php`, along with a non-blank `app.key`. It never registers `identity-dev:sanitize`.

Because `preview.host` is matched strictly against the raw `Host` header (never `X-Forwarded-Host`), ensure your reverse proxy preserves the preview hostname and terminates HTTPS cleanly (HTTPS requests use the `__Host-` cookie prefix).

### Seeding preview accounts

Include `preview` where the host's `DatabaseSeeder` invokes `IdentityDevSeeder` (or your subclass implementing `afterSeed()`):

```php
if (app()->environment('local', 'preview')) {
    $this->call(\Studeo\IdentityDev\Database\Seeders\IdentityDevSeeder::class);
}
```

When `IdentityDevSeeder` runs in active `preview` mode (`APP_DEBUG=false` is allowed), each newly created account receives a unique random forty-character throwaway password instead of `SeededUser::PASSWORD`, keeping password login closed. `afterSeed()` runs only when seeding actually ran, and unconfigured `preview` environments skip seeding silently.

### Deploying, minting links, and revoking access

Install dev dependencies on the preview host (while keeping `composer install --no-dev` on production), migrate and seed, warm the framework caches, and mint an expiring unlock link for one to three days (`1d`, `2d`, or `3d`):

```bash
composer install
php artisan migrate --force
php artisan db:seed --force
php artisan optimize
php artisan identity-dev:preview-link --expires=1d
```

Opening the printed `#grant=<exp>.<sig>` link unlocks the preview toolbar in an `HttpOnly` cookie aligned to the grant's exact expiry timestamp (`X-Robots-Tag: noindex, nofollow`, `Cache-Control: no-store`). Unauthorized visitors receive zero toolbar bytes and `404` on preview toolbar routes, while unlocked visitors see a `Preview:` pill with a `Lock` button and per-request relaxation scoped strictly to `@identity-dev.test` accounts.

Rotating or clearing `IDENTITY_DEV_PREVIEW_SECRET` revokes all minted links and active cookies immediately. All preview routes bind controller actions and `IdentityPreviewServiceProvider` respects cached configuration and cached routes (`config:cache` and `route:cache` / `php artisan optimize`); after rotating or clearing `IDENTITY_DEV_PREVIEW_SECRET` in an optimized deployment, run `php artisan config:cache` again (and `php artisan route:cache` or `php artisan route:clear` when deactivating preview mode).

## What it relaxes

- The second factor: `identity.require_second_factor` is set to `false`, so an administrator without a second factor is not refused.
- The email verification: `identity.require_verified_email` is set to `false`, so a user whose address is not verified is not refused.
- The password confirmation: on every request that has a session, the confirmation is stamped as fresh, so the routes that ask for the password again do not.

The two configuration values are set after every provider of the application has booted, so they win over the values of the host's own configuration. A host that wants to see the real restriction on a screen removes the registration block for a while.

## The seeder

`Studeo\IdentityDev\Database\Seeders\IdentityDevSeeder` makes the users to sign in as, all under the reserved address domain `identity-dev.test`. In `local` with debug on, accounts get the known password `Studeo\IdentityDev\Support\SeededUser::PASSWORD`; in active `preview` (even with debug off), each newly created account gets a unique random forty-character throwaway password so password login stays closed:

- `owner@identity-dev.test`, the Owner.
- `global-admin@identity-dev.test`, a Global Admin.
- `domain-admin-<domain>@identity-dev.test`, a Domain Admin for each domain of the abilities that the application registered (a domain is the first segment of an ability such as `forum.post.edit`). An application without such an ability gets none, and the seeder says so.
- `user@identity-dev.test`, an ordinary user; `suspended@identity-dev.test`, a suspended user; `unverified@identity-dev.test`, a user whose address is not verified.

Call it from the host's `DatabaseSeeder`, inside a block that runs only in `local` (or `local` and `preview` when using client preview mode):

```php
if (app()->environment('local')) {
    $this->call(\Studeo\IdentityDev\Database\Seeders\IdentityDevSeeder::class);
}
```

It goes only through the Actions of Identity, acting as the seeded Owner, and it runs as often as you like: a user that exists is not made again, and a role, a verification or a suspension that a half-finished run left out is added. It never changes the name or the password of an existing user and never reinstates a suspended one. The roles of the tiers have the slugs `identity-dev-global-admin` and `identity-dev-domain-admin-<domain>`; a role that already has such a slug is left as it is.

It refuses, with an exception that names the fix, in every environment whose name is neither `local` nor `preview` (in `local` with debug off, or in unconfigured `preview`, it does nothing and skips `afterSeed()`). If the owner role is held by a user whose address is not under the reserved domain, it refuses and writes nothing: start from an empty database, for example with `php artisan migrate:fresh --seed`.

To add users of your own, extend the seeder and override `users()`, naming the roles of your application that you have defined before:

```php
final class AppDevSeeder extends IdentityDevSeeder
{
    protected function users(): array
    {
        return [...parent::users(), SeededUser::ordinary('editor', 'Dev Editor')->withRoles('editor')];
    }
}
```

The address of every seeded user is the local part under `identity-dev.test`, so a seeder of the host cannot write outside the domain. Override `domains()` to choose the domains that get a Domain Admin, and override `afterSeed()` to seed host domain data only when seeding actually ran.

## The toolbar

On every page of the browser the toolbar shows a small pill at the bottom left, draggable to any corner (remembered in local storage, opening above or below to stay inside the viewport): `Dev: <address of the signed-in user>` or `Dev: guest`. Click it to open a panel with a search box and two lists. The first is the seeded users, with their tier or state; the second is the other users under `identity-dev.test`, up to twenty (every user of a sanitised copy of a real database is among them). Type a part of a name, an address or the slug of a role to narrow both lists. Click a user to become that user: the page reloads and you are signed in as them. The panel has a sign-out button, closes with Escape, and remembers whether it was open.

It is added to the pages of the `web` group with no setup beyond registering the provider: plain Blade pages, Livewire pages (also across `wire:navigate`), pages of an Inertia host, and the page of an error, so you can change user from a page that a user may not see. It is not added to redirects, JSON, downloads, streams, files, or the requests of Inertia and Livewire. It loads nothing from outside, keeps its styles in a shadow root that needs no inline style, and carries the nonce of your Content Security Policy when your application sets one (through Vite's nonce, or the nonce in the policy's header).

Who can use it:

- Only a request from this machine, made to `localhost`, an address of this machine, or a name under `.localhost` or `.test` (the names that Herd and Valet give your sites). A request through a container's bridge, a shared tunnel or any other name is refused, with a message that names the fix; there is no setting. A page of another site can never use it: the routes need the CSRF token, and a name that a stranger could point at this machine is refused by its host.
- Only the users under `identity-dev.test`. The package completes the address you pick with that domain; no other address, key or role is ever read from the request, and a real user of an unsanitised database is never listed or signed in.
- Signing in goes through the guard that `fortify.guard` names, so Identity's sign-in listeners run, and a suspended user is refused by Identity on the next page, as in a real sign-in. A guard that cannot sign a user in is refused with a message that names the fix.

The routes are registered by the provider: after `php artisan route:cache` they are missing until you clear the cache, which is what you want in `local` anyway.

## A copy of a real database

Most role bugs are reproduced by a seeded user who holds the same roles, so a local application should not point at production. When a bug needs the real data, restore a copy of the database on your own machine and make it safe with the command that the provider registers in `local` with debug on:

```
php artisan identity-dev:sanitize --dry-run
php artisan identity-dev:sanitize
```

It rewrites every user in one transaction: the address becomes `<key>@identity-dev.test` (the key of the user, integer, UUID or ULID, so every address is under the reserved domain), the password becomes the known one of the seeder, and the second-factor secret and recovery codes and the remember token are cleared. It also empties the passkeys, the sessions kept in the database, the password reset tokens, the pending email changes (they hold real addresses) and the access tokens of Sanctum when that table exists, and clears the two marks that make Identity ask for a new password. The roles, who holds them, the verification and the suspension stay, because they are what a bug depends on. A user already under the reserved domain keeps the address and gets the known password. Running it again changes nothing but the hash.

It writes with the query builder, so no model event, observer or notification runs and no mail is sent. It does not call the Actions of Identity: none of them can set a known password for another user, and the one that changes an address mails the real person.

What it refuses, with a message that names the fix:

- an environment whose name is not exactly `local`;
- a database that is not on this machine: the host of every connection it writes to (the user model's, the session table's, the reset tokens') must be `localhost`, an address of `127.0.0.0/8`, `::1`, a socket, or a SQLite file. A name that merely resolves to this machine, such as the service name of a container setup, does not count: use `127.0.0.1` and the published port. There is no setting that allows another host;
- a run without a terminal. It prints the database, the host, the port and the number of users, then asks you to type the name of the database; a wrong name changes nothing. `--dry-run` writes nothing, asks nothing and prints the counts that a real run would report.

An SSH tunnel or a proxy to production on `127.0.0.1` looks local to the check. Read the host, the port and the name that the command prints before you type.

It does not change names, usernames, phone numbers, biographies or avatars: a realistic copy is the point, and these stay personal data. It does not know the other tables of your application that hold credentials or real addresses (OAuth or Passport tokens, social-login links, API keys, queued and failed jobs, notification and audit tables); check them before you run a queue worker or send mail.

After the command, the owner of the real data is `<key>@identity-dev.test`, so the seeder goes on as that user and adds the seeded tiers.

### A small copy of a big database

For a large production database, restore only what the bug needs, from a backup or a replica and never from the live database:

1. Choose the users: the 1000 most recently created, by `created_at` (the keys of UUIDs are not ordered), and every holder of the owner role and of the administrator roles, however old, so that the seeder has an owner to act as and the role rules can be reproduced.
2. Copy all rows of the role tables (`roles`, `role_ability`), and for the chosen users their rows in the users table, in `user_profiles` and in `role_user`. Leave out the passkeys, the sessions, the reset tokens and the access tokens: the command would empty them.
3. Restore into a database on your machine, set its host to `127.0.0.1`, run `identity-dev:sanitize --dry-run`, then the command itself.
4. Do not pass the restored data around before the command has run on it: until then it holds real addresses and credentials.

## In your tests

Your tests run in the `testing` environment, where the provider is not registered (it refuses to boot there), so the restrictions of Identity stay in force and you can assert them. When a test needs a user who meets none of them, use the helper:

```php
use Studeo\IdentityDev\Testing\InteractsWithIdentity;

uses(InteractsWithIdentity::class);

it('lists the sessions of an administrator without a second factor', function () {
    $this->actingAsIdentity($administrator)->getJson('/api/identity/sessions')->assertOk();
});
```

(In a class-based test case, `use InteractsWithIdentity;` inside the class.) `actingAsIdentity($user)` signs the user in, as `actingAs` does, on the guard that `fortify.guard` names, or on a guard you pass as the second argument. It also sets `identity.require_second_factor` and `identity.require_verified_email` to `false` and marks the password as confirmed in the session, for that test only: the next test starts from the configuration of your application. A plain `actingAs` meets the real restrictions, so the same suite can also assert the 428 of an administrator without a second factor and the 423 of a route that asks for the password again.

The confirmation lives in the session. A test whose request has no session (a token client of an API whose group starts none) is still answered 423, as in production. A test that logs out calls the helper again afterwards. To relax every test, call the helper in your base test case; the package never relaxes the `testing` environment itself.

## License

MIT. See [LICENSE](LICENSE).
