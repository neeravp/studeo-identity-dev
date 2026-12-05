# API: studeo/identity-dev

The classes a host or a test may use, then the ones that are internal. Behaviour is in [SPEC.md](SPEC.md).

## Public

- `Studeo\IdentityDev\IdentityDevServiceProvider`: the provider that the host registers by hand in the `local` environment.
- `Studeo\IdentityDev\Database\Seeders\IdentityDevSeeder`: the seeder of the users, called from the host's seeder in `local`. A host extends it and overrides `users(): list<SeededUser>` and `domains(): list<string>` (both `protected`).
- `Studeo\IdentityDev\Support\SeededUser`: one user of the seeder as data. Named constructors `owner()`, `globalAdmin()`, `domainAdmin(string $domain)` and `ordinary(string $localPart, string $name)`; copies `asUnverified()`, `asSuspended()` and `withRoles(string ...$slugs)`; `email()`, `label()` and `tierRoleSlug()`; the constants `DOMAIN`, `PASSWORD` and `LOCAL_PART_PATTERN`.
- `Studeo\IdentityDev\Support\SeededTier`: the kind of a seeded user (owner, global admin, domain admin, ordinary).
- `Studeo\IdentityDev\Support\SeededRoster`: `forDomains(array $domains)` gives the default users besides the owner and `withOwner(array $domains)` gives them with the owner first; the default of `IdentityDevSeeder::users()` is the first.
- `Studeo\IdentityDev\Support\ReservedAddress`: `forKey(int|string $key)` gives the address `<key>@identity-dev.test` and `isReserved(string $email)` tells whether an address is under the reserved domain.
- `Studeo\IdentityDev\Console\SanitizeCommand`: the command `identity-dev:sanitize` with the option `--dry-run`, registered by the provider in `local` with debug on.
- `Studeo\IdentityDev\Testing\InteractsWithIdentity`: a trait for test cases with `actingAsIdentity(Authenticatable $user, ?string $guard = null): static`, which signs the user in and passes the second-factor, email-verification and password-confirmation gates for that test only.
- `Studeo\IdentityDev\Support\LocalDatabaseHost`: `remoteHosts(array $config)` lists the hosts of a connection that are not this machine.
- `Studeo\IdentityDev\Support\LocalRequestHost`: `allows(string $peer, string $hostHeader)` tells whether a request comes from this machine and was made to a local name; `nameOf(string $hostHeader)` gives the host name of a raw `Host` header, without its port.
- `Studeo\IdentityDev\Support\Loopback`: `isAddress(string $address)` and `isPeer(string $address)`.
- The exceptions of `Studeo\IdentityDev\Exceptions`: `NotLocalEnvironmentException`, `SeederRefusedException`, `RealOwnerExistsException`, `OwnerCannotActException`, `InvalidSeededUserException`, `SanitizeRefusedException`, `RemoteDatabaseException` and `GuardCannotSignInException`.

## Internal

The provider registers these and the contract is in SPEC; a host does not call them.

- The toolbar: `Http\InjectToolbar`, `Http\RefuseNonLocalRequest`, `Http\ToolbarController`, `Support\ReservedUsers`, `Support\ToolbarPage`, `Support\ToolbarScript` and `Support\ToolbarUser`.
- The password confirmation: `Http\StampPasswordConfirmation`.
- The sanitising command: `Console\CopySanitiser` and `Support\SanitizeReport`.
