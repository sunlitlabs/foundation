<?php

namespace Sunlit\Foundation\Notifications;

use Closure;

/**
 * Kinds of notification that foundation features add (feedback replies, new tickets for the team), so
 * they get a switch on the notification page without every app listing them. A kind can be limited to
 * the people it applies to, so only the team is offered "New tickets".
 */
class NotificationKinds
{
    /** @var array<string, array{label: string, applies: ?Closure}> */
    private array $kinds = [];

    /** @param  (Closure(object): bool)|null  $appliesTo */
    public function register(string $kind, string $label, ?Closure $appliesTo = null): void
    {
        $this->kinds[$kind] = ['label' => $label, 'applies' => $appliesTo];
    }

    /** @return list<string> the kinds that apply to this person */
    public function forUser(object $user): array
    {
        return array_keys(array_filter($this->kinds, fn (array $kind) => $kind['applies'] === null || ($kind['applies'])($user)));
    }

    public function label(string $kind): ?string
    {
        return isset($this->kinds[$kind]) ? __($this->kinds[$kind]['label']) : null;
    }
}
