<?php

namespace Sunlit\Foundation\Invitations;

use Illuminate\Auth\Events\Registered;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Sunlit\Foundation\Admin\Admins;
use Sunlit\Foundation\Registration\Registration;
use Sunlit\Foundation\Registration\RegistrationMode;

/**
 * Self sign-up, for every app's register page: who may, and making the account.
 *
 * ```php
 * abort_unless(app(Signup::class)->allowed(), 404);        // in mount() and on submit
 * $result = app(Signup::class)->register($validated);      // name, email, password, phone?
 * if (! $result->approved) { ...say an admin will approve it... }
 * $this->redirect($result->url);                           // where the invitation leads
 * ```
 */
class Signup
{
    public function __construct(
        private readonly Registration $registration,
        private readonly Invitations $invitations,
        private readonly Admins $admins,
    ) {}

    /** Whether this visitor may make an account right now. */
    public function allowed(): bool
    {
        return $this->registration->open()
            || ($this->invitations->enabled() && $this->invitations->waitingOpensSignup())
            // A fresh install with no setup page is never locked out by its own mode.
            || (! config('foundation.setup.routes') && ! $this->admins->model()::query()->exists());
    }

    /** Invited people skip approval. */
    public function needsApproval(): bool
    {
        return $this->registration->mode() === RegistrationMode::Approval
            && ! ($this->invitations->enabled() && $this->invitations->waitingOpensSignup());
    }

    /**
     * Make the account, use any waiting invitation and sign them in (unless an admin has to
     * approve them first).
     *
     * @param  array{name: string, email: string, password: string, phone?: ?string}  $data
     *
     * @throws InvitationException when sign-up is closed to them or the invitation is for another email
     */
    public function register(array $data): SignupResult
    {
        if (! $this->allowed()) {
            throw InvitationException::closed();
        }

        $invitation = $this->invitations->enabled() ? $this->invitations->waiting() : null;
        if ($invitation && ! $invitation->isForEmail($data['email'])) {
            throw InvitationException::wrongEmail();
        }

        $approved = ! $this->needsApproval();
        $model = $this->admins->model();

        [$user, $url] = DB::transaction(function () use ($data, $approved, $model): array {
            /** @var Model $user */
            $user = new $model;
            $table = $user->getTable();
            $user->forceFill([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
            ]);
            if (filled($data['phone'] ?? null) && Schema::hasColumn($table, 'phone')) {
                $user->forceFill(['phone' => $data['phone']]);
            }
            if ($approved && Schema::hasColumn($table, 'approved_at')) {
                $user->forceFill(['approved_at' => now()]);
            }
            $user->save();

            return [$user, $this->invitations->redeem($user, newAccount: true)];
        });

        event(new Registered($user));

        if ($approved) {
            Auth::login($user);
            session()->regenerate();
        }

        return new SignupResult($user, $approved, $url ?? $this->invitations->home());
    }
}
