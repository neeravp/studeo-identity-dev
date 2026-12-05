<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Http;

use Illuminate\Auth\AuthManager;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Studeo\IdentityDev\Exceptions\GuardCannotSignInException;
use Studeo\IdentityDev\Support\ReservedUsers;
use Studeo\IdentityDev\Support\SeededUser;
use Studeo\IdentityDev\Support\ToolbarUser;

/**
 * The three things the toolbar asks of the server: the list of users, a sign-in as one of them and a sign-out. Every request has been through
 * `RefuseNonLocalRequest` and the `web` group, so it comes from this machine and a request that changes something carries the token of the framework.
 */
final class ToolbarController
{
    public function __construct(private readonly ReservedUsers $users, private readonly AuthManager $auth) {}

    public function users(Request $request): JsonResponse
    {
        $term = $request->query('q');
        $listing = $this->users->listing(is_string($term) ? $term : '');

        return response()->json([
            'current' => $this->currentAddress(),
            'seeded' => array_map(fn (ToolbarUser $user): array => $user->toArray(), $listing['seeded']),
            'found' => array_map(fn (ToolbarUser $user): array => $user->toArray(), $listing['found']),
        ]);
    }

    public function login(Request $request): JsonResponse
    {
        $who = $this->localPart($request);
        $user = $this->users->find($who) ?? abort(404, 'No user of the toolbar has the local part "'.$who.'". The toolbar signs in only as a user under the reserved domain.');

        $this->sessionGuard()->login($user);

        return response()->json(['who' => $who]);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->sessionGuard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['ok' => true]);
    }

    private function localPart(Request $request): string
    {
        $valid = $request->validate(['who' => ['required', 'string', 'max:'.ReservedUsers::TERM_LENGTH, 'regex:'.SeededUser::LOCAL_PART_PATTERN]]);

        return (string) $valid['who'];
    }

    private function currentAddress(): ?string
    {
        $email = data_get($this->guard()->user(), 'email');

        return is_string($email) ? $email : null;
    }

    private function guard(): Guard
    {
        return $this->auth->guard($this->guardName());
    }

    private function sessionGuard(): StatefulGuard
    {
        $guard = $this->guard();

        return $guard instanceof StatefulGuard ? $guard : throw new GuardCannotSignInException((string) ($this->guardName() ?? config('auth.defaults.guard')));
    }

    private function guardName(): ?string
    {
        $name = config('fortify.guard');

        return is_string($name) && $name !== '' ? $name : null;
    }
}
