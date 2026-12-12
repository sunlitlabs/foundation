<?php

namespace Sunlit\Foundation\Invitations\Contracts;

use Illuminate\Database\Eloquent\Model;
use Sunlit\Foundation\Invitations\Models\Invitation;

/**
 * Something an invitation can lead into: a household, a campaign, a camp, or a guest's own
 * record that an account takes over. Put it on the model an invitation points at, and (for
 * join codes) register the class with `Invitations::codes()`.
 */
interface AcceptsInvitations
{
    /** What the person is invited to, as people would say it: "Oak Street", "the Friday campaign". */
    public function invitationLabel(): string;

    /**
     * Let $user in. $invitation is null when they came by this thing's join code. Return the
     * address to send them to, or null for the usual landing page. Throw InvitationException
     * with a plain sentence when it cannot be done.
     */
    public function acceptInvitation(Model $user, ?Invitation $invitation): ?string;

    /**
     * Whose invitation a join code counts as (the owner), for the per-person limit and the
     * "who can invite" setting. Null counts as the site's own.
     */
    public function invitationHost(): ?Model;
}
