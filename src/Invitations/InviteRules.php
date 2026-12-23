<?php

namespace Sunlit\Foundation\Invitations;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Sunlit\Foundation\Admin\AdminRoles;
use Sunlit\Foundation\Invitations\Models\Invitation;

/**
 * Where an app plugs into the one invite flow. Extend it, override what differs, and name the
 * class in `foundation.invitations.rules`. $subject is what people are invited into (a household,
 * a campaign), or null for the site. $invitation is null for the reusable link (a join code).
 *
 * What accepting does to the subject stays in `Contracts\AcceptsInvitations::acceptInvitation()`.
 */
class InviteRules
{
    /**
     * Whether $by may invite people into $subject (never null here; the site has its own setting).
     * Nobody may until the app says so.
     */
    public function mayInvite(Model $by, Model $subject): bool
    {
        return false;
    }

    /** Whether $by may turn off or replace the reusable link of $subject. */
    public function mayManageCode(Model $by, Model $subject): bool
    {
        return $this->mayInvite($by, $subject);
    }

    /**
     * What else to pick when inviting. Only offer what $by may give: anything else is refused.
     *
     * @return list<InviteChoice>
     */
    public function choices(Model $by, ?Model $subject): array
    {
        return [];
    }

    /**
     * Change what `Invitations::create()` is given, for example to point the invitation at a
     * record made for this person. Runs in the same transaction.
     *
     * @param  array{name?: ?string, email?: ?string, phone?: ?string, subject?: ?Model, data?: array<string, mixed>}  $attributes
     * @return array<string, mixed>
     */
    public function prepare(array $attributes, Model $by, ?Model $subject): array
    {
        return $attributes;
    }

    /**
     * Which invitations belong in $subject's pending list. $query already holds only usable ones.
     * Whoever may invite into $subject can resend and cancel everything this returns.
     *
     * @param  Builder<Invitation>  $query
     * @return Builder<Invitation>
     */
    public function pending(Builder $query, Model $by, ?Model $subject): Builder
    {
        return $subject
            ? $query->where('subject_type', $subject->getMorphClass())->where('subject_id', (string) $subject->getKey())
            : $query->whereNull('subject_type')->where('inviter_id', (string) $by->getKey());
    }

    /** What to call the invited person in lists, before they have given a name themselves. */
    public function inviteeName(Invitation $invitation): string
    {
        return $invitation->name ?? $invitation->email ?? $invitation->phone ?? __('Anyone with the link');
    }

    /** Whether using this link takes an account. False offers "Continue without an account". */
    public function needsAccount(?Invitation $invitation, ?Model $subject): bool
    {
        return true;
    }

    /**
     * Where someone goes who continues without an account, such as their own page. Called when they
     * press the button, in a transaction with the invitation locked. The invitation stays usable so
     * they can make an account later, which means this can run again: return the same place.
     */
    public function guestUrl(?Invitation $invitation, ?Model $subject): ?string
    {
        return null;
    }

    /** After someone with an account accepted. Return an address to send them elsewhere, or null. */
    public function accepted(Model $user, ?Invitation $invitation, ?Model $subject): ?string
    {
        return null;
    }

    /**
     * Whether $user runs the site or $subject. The reusable link is refused when using it would
     * make this true. Uses the subject's own isAdmin($user) when it has one.
     */
    public function isAdmin(Model $user, ?Model $subject): bool
    {
        $roles = app(AdminRoles::class);

        return $roles->isSystemAdmin($user) || $roles->can($user, 'people.manage')
            || ($subject !== null && method_exists($subject, 'isAdmin') && $subject->isAdmin($user));
    }
}
