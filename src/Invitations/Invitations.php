<?php

namespace Sunlit\Foundation\Invitations;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Sunlit\Foundation\Admin\AdminRoles;
use Sunlit\Foundation\Invitations\Concerns\HasJoinCode;
use Sunlit\Foundation\Invitations\Contracts\AcceptsInvitations;
use Sunlit\Foundation\Invitations\Models\Invitation;
use Sunlit\Foundation\Registration\Registration;
use Sunlit\Foundation\Registration\RegistrationMode;
use Sunlit\Foundation\Settings\SettingsStore;
use Sunlit\Foundation\Sms\ConsentSource;
use Sunlit\Foundation\Sms\PhoneNumber;
use Sunlit\Foundation\Sms\Sms;

/**
 * Who may invite, and what an invitation does. Turned on with `foundation.invitations.enabled`.
 *
 * ```php
 * $invitations = app(Invitations::class);
 * $invitation = $invitations->create($user, ['email' => $email, 'subject' => $household]);
 * $invitations->send($invitation);       // email and/or text, as far as each is possible
 * $invitation->url();                    // or share the link yourself
 * ```
 *
 * Admins (`people.manage`) can always invite, in every sign-up mode. Everyone else only when
 * the "who can invite" setting says so, sign-up is not closed and they have invitations left.
 * Join codes (register the class with `codes()`) count as their host's invitation.
 */
class Invitations
{
    public const ADMINS = 'admins';

    public const MEMBERS = 'members';

    private const INVITERS = 'registration.inviters';

    private const LIMIT = 'registration.invite_limit';

    private const GUESTS = 'registration.guest_accounts';

    /** @var list<class-string<Model&AcceptsInvitations>> */
    private static array $codeClasses = [];

    public function __construct(
        private readonly SettingsStore $settings,
        private readonly Registration $registration,
        private readonly AdminRoles $roles,
        private readonly Sms $sms,
    ) {}

    /** Let join codes of this model (with HasJoinCode) invite people. Call from a service provider. */
    public static function codes(string $class): void
    {
        if (! in_array($class, self::$codeClasses, true)) {
            self::$codeClasses[] = $class;
        }
    }

    public function enabled(): bool
    {
        return (bool) config('foundation.invitations.enabled', false);
    }

    /** Whether the app has turned on the one invite flow (`foundation.invitations.one_flow`). */
    public function oneFlow(): bool
    {
        return $this->enabled() && (bool) config('foundation.invitations.one_flow', false);
    }

    /** The app's hooks. */
    public function rules(): InviteRules
    {
        return app(config('foundation.invitations.rules') ?: InviteRules::class);
    }

    // Settings, edited on Admin → Site.

    public function inviters(): string
    {
        $stored = $this->settings->get(self::INVITERS);

        return in_array($stored, [self::ADMINS, self::MEMBERS], true)
            ? $stored
            : (string) config('foundation.invitations.inviters', self::ADMINS);
    }

    public function setInviters(string $who): void
    {
        $this->settings->set(self::INVITERS, $who === self::MEMBERS ? self::MEMBERS : self::ADMINS);
    }

    /** How many accounts one person (not an admin) may bring in. 0 means no limit. */
    public function limit(): int
    {
        return max(0, (int) ($this->settings->get(self::LIMIT) ?? config('foundation.invitations.limit', 0)));
    }

    public function setLimit(int $limit): void
    {
        $this->settings->set(self::LIMIT, max(0, $limit));
    }

    /** Whether someone using a personal link without an account may turn it into one. */
    public function guestsMayUpgrade(): bool
    {
        $stored = $this->settings->get(self::GUESTS);

        return $stored === null ? (bool) config('foundation.invitations.guest_accounts', true) : (bool) (int) $stored;
    }

    public function setGuestsMayUpgrade(bool $may): void
    {
        $this->settings->set(self::GUESTS, $may ? 1 : 0);
    }

    // Who may invite.

    /** Admins who may add people: they can always invite, with no limit. */
    public function manages(?Model $user): bool
    {
        return $user !== null && $this->roles->can($user, 'people.manage');
    }

    /** Whether $user may invite new people to the site (whatever they have left). */
    public function mayInvite(?Model $user): bool
    {
        if (! $this->enabled() || $user === null) {
            return false;
        }

        return $this->manages($user)
            || ($this->inviters() === self::MEMBERS && $this->registration->mode() !== RegistrationMode::Closed);
    }

    /** Whether $user may invite into $subject, or to the site when it is null. */
    public function mayInviteTo(?Model $user, ?Model $subject): bool
    {
        if ($subject === null) {
            return $this->mayInvite($user);
        }

        return $this->enabled() && $user !== null && $this->rules()->mayInvite($user, $subject);
    }

    /** Invitations $user has left, or null for no limit. */
    public function remaining(Model $user): ?int
    {
        if ($this->manages($user) || $this->limit() === 0) {
            return null;
        }

        // Accounts they brought in, plus invitations to the site still out there.
        $taken = Invitation::query()->where('inviter_id', (string) $user->getKey())->whereNull('account_id')
            ->where(fn ($q) => $q->where('created_account', true)->orWhere(fn ($q) => $q->usable()->whereNull('subject_type')))
            ->count();

        return max(0, $this->limit() - $taken);
    }

    /** Whether $user still has room to bring in one more account. */
    private function hasRoom(Model $user): bool
    {
        return $this->limit() === 0
            || Invitation::query()->where('inviter_id', (string) $user->getKey())->where('created_account', true)->count() < $this->limit();
    }

    // Making and finding.

    /**
     * Make an invitation. Without a subject it invites to the site, which $by must be allowed
     * to do; with one, the app has already checked $by may let people into that subject.
     * $by null is the site itself.
     *
     * @param  array{name?: ?string, email?: ?string, phone?: ?string, subject?: ?Model, data?: array<string, mixed>, expires_at?: ?CarbonInterface}  $attributes
     */
    public function create(?Model $by, array $attributes = []): Invitation
    {
        $subject = $attributes['subject'] ?? null;

        if ($by !== null && $subject === null) {
            if (! $this->mayInvite($by)) {
                throw InvitationException::notAllowed();
            }
            if ($this->remaining($by) === 0) {
                throw InvitationException::noneLeft();
            }
        }

        $days = (int) config('foundation.invitations.expires_days', 14);
        $phone = $attributes['phone'] ?? null;

        return Invitation::query()->create([
            'token' => Str::random(48),
            'inviter_id' => $by ? (string) $by->getKey() : null,
            'name' => filled($attributes['name'] ?? null) ? trim($attributes['name']) : null,
            'email' => filled($attributes['email'] ?? null) ? mb_strtolower(trim($attributes['email'])) : null,
            'phone' => filled($phone) ? (PhoneNumber::normalize($phone) ?? trim($phone)) : null,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject ? (string) $subject->getKey() : null,
            'data' => $attributes['data'] ?? null,
            'expires_at' => array_key_exists('expires_at', $attributes) ? $attributes['expires_at'] : ($days > 0 ? now()->addDays($days) : null),
        ]);
    }

    /**
     * What the "Invite someone" form does. Text, email, link and QR are only ways to hand over the
     * same invitation: $via decides which contact detail is kept, and nothing else.
     *
     * @param  'text'|'email'|'link'|'qr'  $via
     * @param  array{name?: ?string, email?: ?string, phone?: ?string, choices?: array<string, mixed>}  $input
     */
    public function invite(Model $by, ?Model $subject, string $via, array $input = []): Invitation
    {
        if (! $this->mayInviteTo($by, $subject)) {
            throw InvitationException::notAllowed();
        }
        if ($subject === null && $this->remaining($by) === 0) {
            throw InvitationException::noneLeft();
        }

        $rules = $this->rules();
        $data = [];
        $chosen = [];

        foreach ($rules->choices($by, $subject) as $choice) {
            $value = $input['choices'][$choice->name] ?? $choice->default;
            $value = is_scalar($value) ? (string) $value : '';

            if ($value === '' && ! $choice->required) {
                continue;
            }
            if (! $choice->offers($value)) {
                throw new InvitationException(__('Pick one of the choices for ":label".', ['label' => $choice->label]));
            }

            $data[$choice->name] = $value;
            $chosen[] = $choice->options[$value];
        }

        if ($chosen !== []) {
            $data['chosen'] = $chosen;
        }

        return DB::transaction(fn (): Invitation => $this->create($by, $rules->prepare([
            'name' => $input['name'] ?? null,
            'email' => $via === 'email' ? ($input['email'] ?? null) : null,
            'phone' => $via === 'text' ? ($input['phone'] ?? null) : null,
            'subject' => $subject,
            'data' => $data ?: null,
        ], $by, $subject)));
    }

    /**
     * The invitations waiting to be used, for $subject or (null) the ones $by made to the site.
     *
     * @return \Illuminate\Database\Eloquent\Builder<Invitation>
     */
    public function pending(Model $by, ?Model $subject = null): \Illuminate\Database\Eloquent\Builder
    {
        $query = Invitation::query()->usable()->whereNull('account_id')->whereNull('data->guest');

        return $this->rules()->pending($query, $by, $subject);
    }

    /** The invitation already waiting for this subject (matching $data), else a new one. */
    public function firstOrCreate(Model $subject, ?Model $by = null, array $data = []): Invitation
    {
        $existing = Invitation::query()->usable()
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', (string) $subject->getKey())
            ->latest('id')->get()
            ->first(fn (Invitation $invitation) => array_intersect_key($invitation->data ?? [], $data) == $data);

        return $existing ?? $this->create($by, ['subject' => $subject, 'data' => $data]);
    }

    /**
     * A link for the owner of an account an admin made: it lets them choose their password. It
     * stops working once the password changes any other way, and replaces earlier such links.
     */
    public function claimFor(Model $account, ?Model $by = null): Invitation
    {
        Invitation::query()->usable()->where('account_id', (string) $account->getKey())->update(['revoked_at' => now()]);

        $invitation = $this->create(null, [
            'name' => $account->name,
            'email' => $account->email,
            'phone' => $account->phone ?? null,
            'data' => ['password' => sha1((string) $account->getAuthPassword())],
        ]);
        $invitation->forceFill(['account_id' => (string) $account->getKey(), 'inviter_id' => $by ? (string) $by->getKey() : null])->save();

        return $invitation;
    }

    public function find(?string $token): ?Invitation
    {
        return $token && $this->enabled() ? Invitation::query()->usable()->where('token', $token)->first() : null;
    }

    public function revoke(Invitation $invitation): void
    {
        $invitation->forceFill(['revoked_at' => now(), 'text_pending_at' => null])->save();
    }

    public function findCode(string $code): ?AcceptsInvitations
    {
        foreach (self::$codeClasses as $class) {
            if ($found = $class::findByJoinCode($code)) {
                return $found;
            }
        }

        return null;
    }

    /** Whether $subject has a reusable link people can be invited with (a registered join code). */
    public function hasCode(?Model $subject): bool
    {
        return $subject instanceof AcceptsInvitations
            && in_array(HasJoinCode::class, class_uses_recursive($subject), true)
            && collect(self::$codeClasses)->contains(fn (string $class) => $subject instanceof $class);
    }

    // Whether something lets a new person make an account.

    public function opensSignup(Invitation $invitation): bool
    {
        if (! $invitation->isUsable() || $invitation->isClaim()) {
            return false;
        }

        // A guest's own link: governed by the guest setting, whatever the sign-up mode.
        if ($invitation->data['guest'] ?? false) {
            return $this->guestsMayUpgrade() || ($invitation->data['required'] ?? false);
        }

        return $this->hostOpens($invitation->inviter_id === null ? null : $invitation->inviter, $invitation->inviter_id !== null);
    }

    public function codeOpensSignup(AcceptsInvitations $subject): bool
    {
        $host = $subject->invitationHost();

        return $this->hostOpens($host, $host !== null);
    }

    private function hostOpens(?Model $host, bool $named): bool
    {
        if ($host === null) {
            // The site's own invitation works; one from a deleted account does not.
            return ! $named;
        }

        return $this->manages($host) || ($this->mayInvite($host) && $this->hasRoom($host));
    }

    // Following a link, and using what waits for someone.

    /** The invitation this visitor arrived with, while it is still usable. */
    public function waiting(): ?Invitation
    {
        return $this->find(PendingInvite::get('token'));
    }

    /** What this visitor was invited into, by either kind of link. */
    public function waitingSubject(): ?AcceptsInvitations
    {
        $subject = $this->waiting()?->subject;
        if ($subject instanceof AcceptsInvitations) {
            return $subject;
        }

        $code = PendingInvite::get();

        return $code !== null ? $this->findCode($code) : null;
    }

    /** Whether what is waiting lets this visitor make an account. */
    public function waitingOpensSignup(): bool
    {
        if (($invitation = $this->waiting()) && $this->opensSignup($invitation)) {
            return true;
        }

        $code = PendingInvite::get();

        return $code !== null && ($subject = $this->findCode($code)) !== null && $this->codeOpensSignup($subject);
    }

    /** Open an invitation link: a signed-in person accepts it; anyone else signs up or logs in first. */
    public function follow(string $token): RedirectResponse
    {
        if ($this->oneFlow()) {
            return redirect()->route('foundation.invite', $token);
        }

        $invitation = $this->find($token);

        if (! $invitation) {
            return Auth::check() ? $this->toHome(InvitationException::unusable()->getMessage()) : $this->toLogin(InvitationException::unusable()->getMessage());
        }

        if ($user = Auth::user()) {
            try {
                return redirect()->to($this->accept($invitation, $user) ?? $this->home())->with('status', __('Invitation accepted.'));
            } catch (InvitationException $e) {
                return $this->toHome($e->getMessage());
            }
        }

        PendingInvite::remember($token, 'token');

        return $this->toSignupOrLogin($this->opensSignup($invitation));
    }

    /** The same for a join code; call it from the app's /join/{code} route (no auth middleware). */
    public function followCode(string $code): RedirectResponse
    {
        if ($this->oneFlow()) {
            return redirect()->route('foundation.invite.code', JoinCode::normalize($code));
        }

        $subject = $this->findCode($code);

        if (! $subject) {
            return Auth::check() ? $this->toHome(InvitationException::unusable()->getMessage()) : $this->toLogin(InvitationException::unusable()->getMessage());
        }

        if ($user = Auth::user()) {
            try {
                return redirect()->to($this->acceptCode($subject, $user) ?? $this->home());
            } catch (InvitationException $e) {
                return $this->toHome($e->getMessage());
            }
        }

        PendingInvite::remember($code);

        return $this->toSignupOrLogin($this->codeOpensSignup($subject));
    }

    /** Use an invitation for $user. Returns where to send them (null: the usual place). */
    public function accept(Invitation $invitation, Model $user, bool $newAccount = false): ?string
    {
        return DB::transaction(function () use ($invitation, $user, $newAccount): ?string {
            $fresh = Invitation::query()->lockForUpdate()->findOrFail($invitation->getKey());

            if (! $fresh->isUsable() || $fresh->isClaim()) {
                throw InvitationException::unusable();
            }
            if (! $fresh->isForEmail((string) $user->email)) {
                throw InvitationException::wrongEmail();
            }

            $subject = $fresh->subject;
            $url = $subject instanceof AcceptsInvitations ? $subject->acceptInvitation($user, $fresh) : null;
            $url = $this->rules()->accepted($user, $fresh, $subject) ?? $url;

            $fresh->forceFill([
                'accepted_at' => now(),
                'accepted_by' => (string) $user->getKey(),
                'created_account' => $newAccount,
                'text_pending_at' => null,
            ])->save();

            return $url;
        });
    }

    /**
     * Let $user in by a reusable link. Returns where to send them (null: the usual place). In the
     * one invite flow it is undone when it would make them an admin of the site or the subject.
     */
    public function acceptCode(AcceptsInvitations $subject, Model $user): ?string
    {
        $model = $subject instanceof Model ? $subject : null;
        $use = fn (): ?string => $this->withHook($subject->acceptInvitation($user, null), $user, $model);

        if (! $this->oneFlow()) {
            return $use();
        }

        return DB::transaction(function () use ($use, $user, $model): ?string {
            $admin = $this->rules()->isAdmin($user, $model);
            $url = $use();

            if (! $admin) {
                $this->roles->flush();
                if ($this->rules()->isAdmin($user->fresh() ?? $user, $model?->fresh())) {
                    $this->roles->flush();
                    throw InvitationException::noAdmin();
                }
            }

            return $url;
        });
    }

    private function withHook(?string $url, Model $user, ?Model $subject): ?string
    {
        return $this->rules()->accepted($user, null, $subject) ?? $url;
    }

    /** Whether this link offers "Continue without an account". */
    public function allowsGuest(?Invitation $invitation, ?Model $subject): bool
    {
        return $this->oneFlow() && ! $this->rules()->needsAccount($invitation, $subject);
    }

    /**
     * Go on without an account. Returns the app's address for them. The invitation stays usable,
     * so an account can still be made from it later.
     */
    public function continueAsGuest(?Invitation $invitation, ?Model $subject): string
    {
        return DB::transaction(function () use ($invitation, $subject): string {
            if ($invitation) {
                $invitation = Invitation::query()->lockForUpdate()->findOrFail($invitation->getKey());
                $subject = $invitation->subject;
                if (! $invitation->isUsable() || $invitation->isClaim()) {
                    throw InvitationException::unusable();
                }
            }

            $url = $this->allowsGuest($invitation, $subject) ? $this->rules()->guestUrl($invitation, $subject) : null;
            if ($url === null) {
                throw InvitationException::needsAccount();
            }

            if ($invitation && ! isset($invitation->data['guest_at'])) {
                $invitation->forceFill(['data' => ($invitation->data ?? []) + ['guest_at' => now()->toIso8601String()]])->save();
            }

            return $url;
        });
    }

    /**
     * Use whatever is waiting in the session for someone who has just signed in or signed up.
     * An invitation that opens sign-up also approves an account still waiting for approval.
     */
    public function redeem(Model $user, bool $newAccount = false): ?string
    {
        if (! $this->enabled()) {
            return null;
        }

        $invitation = $this->waiting();
        $code = PendingInvite::get();
        PendingInvite::forget('token');
        PendingInvite::forget();

        $url = null;
        $vouched = false;
        $counted = false;

        if ($invitation) {
            $opens = $this->opensSignup($invitation);
            try {
                $url = $this->accept($invitation, $user, $newAccount);
                $vouched = $opens;
                $counted = true;
            } catch (InvitationException) {
                // Used up or meant for someone else; a code below may still work. In the one
                // invite flow its own page says which.
                $url = $this->oneFlow() ? $invitation->url() : null;
            }
        }

        if ($code !== null && ($subject = $this->findCode($code))) {
            $opens = $this->codeOpensSignup($subject);
            try {
                $url = $this->acceptCode($subject, $user) ?? $url;
                $vouched = $vouched || $opens;
                if ($newAccount && ! $counted && ($host = $subject->invitationHost())) {
                    $this->countCodeSignup($host, $subject, $user);
                }
            } catch (InvitationException) {
                // Turned off since the link was shared.
            }
        }

        if ($vouched && Schema::hasColumn($user->getTable(), 'approved_at') && $user->approved_at === null) {
            $user->forceFill(['approved_at' => now()])->save();
        }

        return $url;
    }

    /** A join code made an account: record it, so it counts against the host like any invitation. */
    private function countCodeSignup(Model $host, AcceptsInvitations $subject, Model $user): void
    {
        $record = $this->create(null, ['email' => $user->email, 'subject' => $subject instanceof Model ? $subject : null]);
        $record->forceFill([
            'inviter_id' => (string) $host->getKey(),
            'accepted_at' => now(),
            'accepted_by' => (string) $user->getKey(),
            'created_account' => true,
        ])->save();
    }

    // Sending.

    /**
     * Send the link by email and/or text, as far as each is possible. A text to a number that has
     * not agreed to texts first asks it, and follows when they reply YES.
     *
     * @return array{email: ?string, text: ?string} each "sent", "waiting", "failed" or null
     */
    public function send(Invitation $invitation, bool $email = true, bool $text = true): array
    {
        $result = ['email' => null, 'text' => null];

        if ($email && $invitation->email) {
            try {
                Notification::route('mail', $invitation->email)->notify(new InvitationNotification($invitation));
                $result['email'] = 'sent';
            } catch (\Throwable $e) {
                report($e);
                $result['email'] = 'failed';
            }
        }

        if ($text && $invitation->phone && $this->canSendTexts()) {
            if ($this->sms->canText($invitation->phone)) {
                $result['text'] = $this->sms->send($invitation->phone, $this->message($invitation)) ? 'sent' : 'failed';
            } else {
                $consent = $this->sms->requestConsent($invitation->phone, ConsentSource::Invited, requestedBy: $invitation->inviter, inviter: $invitation->inviter?->name);
                $waiting = $consent !== null && ! $consent->isOptedOut();
                $invitation->forceFill(['text_pending_at' => $waiting ? now() : null])->save();
                $result['text'] = $waiting ? 'waiting' : 'failed';
            }
        }

        return $result;
    }

    /** Someone agreed to texts: send what was waiting for them to. */
    public function sendWaitingTexts(string $phone): void
    {
        if (! $this->enabled()) {
            return;
        }

        Invitation::query()->usable()->whereNotNull('text_pending_at')->where('phone', PhoneNumber::normalize($phone) ?? $phone)->get()
            ->each(function (Invitation $invitation): void {
                $this->sms->send($invitation->phone, $this->message($invitation));
                $invitation->forceFill(['text_pending_at' => null])->save();
            });
    }

    public function canSendTexts(): bool
    {
        return config('foundation.sms.routes') && $this->sms->sends();
    }

    /** The words and link together, for texts and the sms: and mailto: links. */
    public function message(Invitation $invitation): string
    {
        return $this->words($invitation).' '.$invitation->url();
    }

    public function words(Invitation $invitation): string
    {
        $site = $this->registration->name();

        if ($invitation->isClaim()) {
            return __('Your :site account is ready. Choose your password here:', ['site' => $site]);
        }

        $subject = $invitation->subject;
        $where = $subject instanceof AcceptsInvitations ? $subject->invitationLabel() : null;
        $from = $invitation->inviter?->name;

        return match (true) {
            $from !== null && $where !== null => __(':from invited you to :where on :site:', ['from' => $from, 'where' => $where, 'site' => $site]),
            $from !== null => __(':from invited you to :site:', ['from' => $from, 'site' => $site]),
            $where !== null => __('You are invited to :where on :site:', ['where' => $where, 'site' => $site]),
            default => __('You are invited to :site:', ['site' => $site]),
        };
    }

    /** "Ada invited you to Oak Street", for the landing page. $invitation null: a reusable link. */
    public function headline(?Invitation $invitation, ?AcceptsInvitations $subject): string
    {
        $where = $subject?->invitationLabel() ?? $this->registration->name();
        $from = ($invitation ? $invitation->inviter : $subject?->invitationHost())?->name;

        return $from !== null
            ? __(':from invited you to :where', ['from' => $from, 'where' => $where])
            : __('You are invited to :where', ['where' => $where]);
    }

    public function home(): string
    {
        $route = (string) config('foundation.invitations.home', 'dashboard');

        return Route::has($route) ? route($route) : url('/');
    }

    private function toSignupOrLogin(bool $opens): RedirectResponse
    {
        if (Route::has('register') && ($opens || app(Signup::class)->allowed())) {
            return redirect()->route('register');
        }

        return $this->toLogin(__('This link does not open a new account. Log in if you have one, or ask whoever runs this site for an invitation.'));
    }

    private function toHome(string $status): RedirectResponse
    {
        return redirect()->to($this->home())->with('status', $status);
    }

    private function toLogin(string $status): RedirectResponse
    {
        return redirect()->to(Route::has('login') ? route('login') : url('/'))->with('status', $status);
    }
}
