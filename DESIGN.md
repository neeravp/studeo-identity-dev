# Design: studeo/identity-dev

## Principles

**Absent in production.** The package is a development dependency and the host registers it by hand in the `local` environment only. A deployment built without development dependencies has no code that can relax anything. Where the package is present and finds itself in the `production` environment, it refuses to boot.

**No bypass in Identity.** Identity gains no switch, flag or hook for development. The package reaches the same effect from outside, through the two configuration keys that the restriction check reads on every request and through the session key of the password confirmation. If Identity changed the meaning of those keys, this package's tests would fail first.

**One place to switch on.** Every relaxation is behind one provider. Registering it turns them on; not registering it turns them off. There is no second switch.

**Separate provider for client preview.** Client preview mode lives behind a dedicated `final` provider (`IdentityPreviewServiceProvider`) rather than loosening the `local` provider. Preview mode requires an explicit single hostname and a server-only signing secret, fails closed when unconfigured, never registers the local database sanitising command, and mints short-lived host-bound HMAC grants via `identity-dev:preview-link` (`one to three days`) instead of exposing a shared static token.

**Only users under the reserved domain.** The toolbar offers the users that the package's seeder created and, after the sanitising command, every user of the copy, all found by a reserved address domain, which is a fixed condition of every query. The one thing a request names is the local part of such an address; the package completes it with the domain. A search term only narrows the list inside the domain. A host that needs other kinds of users adds them to the seeder, under the same domain.

**The seeder acts as its own owner.** Identity gives a Global Admin or a Domain Admin only by the Owner, so the seeder makes an Owner and acts as that user through Identity's Actions; it never writes a role link itself. It never acts as a real owner: a database whose owner role is held by someone outside the reserved domain is refused, because it may be a copy of a real one, and adding users with a known password to real data is exactly what the package must not do.

**The real sign-in path.** Becoming a user goes through the guard's own `login()`, so Identity's listeners of the sign-in event run as in a real sign-in, and a suspended user is still refused by Identity's own check. Nothing is faked beyond skipping the credential steps.

**Local only, in depth.** The routes and the toolbar exist only in the `local` environment with debug on, and refuse a request that does not come from this machine and was not made to a name that only this machine answers. The connection and the raw `Host` header decide, never a forwarded one, because a page that a stranger's name sends to this machine carries that name, and a proxy header can be set by that page. The names are `localhost`, an address of this machine and the names under `.localhost` and `.test`, which the standards reserve and the local tools of development use. A cross-site page can never sign anyone in: the route accepts a POST with the CSRF token only.

**A toolbar that cannot break the page.** It is built by a script into a shadow root with a constructed stylesheet, so a host's strict Content Security Policy needs no inline style, and a swap of the page body by Livewire or Inertia only makes the element again. It adds itself to full pages and to nothing else, and is first in the group so that it is also on the page of a refusal.

**A copy of real data is made safe by a command that cannot be pointed at real data.** The sanitising command works only on this machine, only in `local`, and only after the person types the name of the database it is about to rewrite. It writes below the Actions of Identity, because none of them can give another user a known password and the one that changes an address mails the real person; it touches credentials, sessions, tokens and addresses and nothing else, so that a bug that depends on roles can still be reproduced.

**Opt-in in tests.** A test says when it acts as a relaxed user; a plain `actingAs` still meets the real restrictions, so the restrictions stay testable. The relaxations of the provider run in `local`, where a developer is looking at a screen, while the tests of a host run in `testing` and must also assert the restrictions themselves, such as the refusal of an administrator without a second factor or of a route that asks for the password again. If `testing` were relaxed as a whole, those assertions could never fail. A host that wants every test relaxed calls the helper in its own base test case.
