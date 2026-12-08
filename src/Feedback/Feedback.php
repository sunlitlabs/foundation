<?php

namespace Sunlit\Foundation\Feedback;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Sunlit\Foundation\Admin\AdminRoles;
use Sunlit\Foundation\Feedback\Models\Ticket;

/**
 * What kinds of ticket there are and which statuses they pass through (config foundation.feedback),
 * who may see what, and which account a ticket belongs to. The one place the rest of the feature asks.
 *
 * A status belongs to a state the queue understands: open (the team owes an answer), pending (waiting
 * on the person), tracked (accepted and planned or in progress), resolved and closed.
 */
class Feedback
{
    public const OPEN = 'open';

    public const PENDING = 'pending';

    public const TRACKED = 'tracked';

    public const RESOLVED = 'resolved';

    public const CLOSED = 'closed';

    private ?Closure $accountResolver = null;

    /** @var array<string, array{class: class-string<Model>, label: string, name: string}> */
    private array $accountModels = [];

    private ?bool $enabled = null;

    /** Whether feedback is on and its tables exist. */
    public function enabled(): bool
    {
        return $this->enabled ??= (bool) config('foundation.feedback.enabled', false) && Schema::hasTable('feedback_tickets');
    }

    // Types, statuses, priorities -------------------------------------------------------------

    /** @return array<string, array<string, mixed>> */
    public function types(): array
    {
        return (array) config('foundation.feedback.types', []);
    }

    /** @return array<string, mixed>|null */
    public function type(string $key): ?array
    {
        return $this->types()[$key] ?? null;
    }

    /** @return list<string> */
    public function typeKeys(): array
    {
        return array_keys($this->types());
    }

    public function typeLabel(string $key): string
    {
        return __($this->type($key)['label'] ?? ucfirst($key));
    }

    public function typePlural(string $key): string
    {
        return __($this->type($key)['plural'] ?? ($this->type($key)['label'] ?? ucfirst($key)));
    }

    /** @return array<string, array{label: string, state: string}> */
    public function statuses(): array
    {
        return (array) config('foundation.feedback.statuses', []);
    }

    public function statusLabel(string $key): string
    {
        return __($this->statuses()[$key]['label'] ?? ucfirst(str_replace('_', ' ', $key)));
    }

    public function stateOf(string $status): string
    {
        return (string) ($this->statuses()[$status]['state'] ?? self::OPEN);
    }

    /**
     * The status keys that fall in any of these states, across every type.
     *
     * @return list<string>
     */
    public function statusKeysIn(string ...$states): array
    {
        return array_keys(array_filter($this->statuses(), fn (array $status) => in_array($status['state'] ?? self::OPEN, $states, true)));
    }

    /**
     * The statuses a ticket of this type can have, in order.
     *
     * @return list<string>
     */
    public function statusesFor(string $type): array
    {
        return array_values(array_filter(
            (array) ($this->type($type)['statuses'] ?? []),
            fn (string $status) => isset($this->statuses()[$status]),
        ));
    }

    /** The status a type uses for an action: initial, reopen, waiting, resolve or close. */
    public function statusFor(string $type, string $action): string
    {
        $config = $this->type($type) ?? [];

        return (string) ($config[$action] ?? $config['initial'] ?? 'open');
    }

    /** @return array<string, string> */
    public function priorities(): array
    {
        return (array) config('foundation.feedback.priorities', []);
    }

    public function priorityLabel(string $key): string
    {
        return __($this->priorities()[$key] ?? ucfirst($key));
    }

    /** @return list<string> */
    public function categoriesFor(string $type): array
    {
        return array_values((array) (config('foundation.feedback.categories', [])[$type] ?? []));
    }

    // People ----------------------------------------------------------------------------------

    /** Whether this person is on the team for something (see tickets by default). */
    public function isStaff(?object $user, string $ability = 'tickets.view'): bool
    {
        return $user !== null && app(AdminRoles::class)->can($user, $ability);
    }

    /**
     * The people who hold an ability: who is told when a ticket arrives.
     *
     * @return Collection<int, Model>
     */
    public function staff(string $ability = 'tickets.view'): Collection
    {
        return app(AdminRoles::class)->usersWith($ability);
    }

    /** Tickets waiting for the team: what the Admin menu badge counts. */
    public function attentionCount(?object $user = null): int
    {
        $user ??= auth()->user();

        if (! $this->enabled() || ! $this->isStaff($user)) {
            return 0;
        }

        return Ticket::query()->needsAnswer()->count();
    }

    // Visibility ------------------------------------------------------------------------------

    /** Whether someone may open this ticket: its author, the team, and everyone for a public idea. */
    public function canSee(?object $user, Ticket $ticket): bool
    {
        if ($user === null) {
            return false;
        }

        if ($this->isStaff($user)) {
            return true;
        }

        if ($ticket->trashed()) {
            return false;
        }

        if ($this->isAuthor($user, $ticket)) {
            return true;
        }

        return $this->onBoard($ticket);
    }

    public function isAuthor(?object $user, Ticket $ticket): bool
    {
        return $user instanceof Model && $ticket->user_id !== null && (string) $user->getKey() === (string) $ticket->user_id;
    }

    /** Whether an idea is on the board for everyone: public, not folded into another, and the board is on. */
    public function onBoard(Ticket $ticket): bool
    {
        return (bool) config('foundation.feedback.ideas.enabled', true)
            && $ticket->type === 'feature'
            && $ticket->is_public
            && $ticket->merged_into_id === null
            && (bool) ($this->type('feature')['public'] ?? false);
    }

    // Accounts --------------------------------------------------------------------------------

    /**
     * Say which account a person's tickets belong to (a household, a campaign group, a workspace), so
     * staff can see and annotate everything about that account together. Return null for none.
     *
     * @param  Closure(Model): (Model|null)  $resolver
     */
    public function resolveAccountUsing(?Closure $resolver): void
    {
        $this->accountResolver = $resolver;
    }

    public function accountFor(?object $user): ?Model
    {
        if ($this->accountResolver === null || ! $user instanceof Model) {
            return null;
        }

        return ($this->accountResolver)($user);
    }

    /**
     * Name a kind of account, so its notes and tickets have a page: register('household', Household::class, 'Household').
     *
     * @param  class-string<Model>  $class
     */
    public function accountModel(string $key, string $class, string $label, string $nameAttribute = 'name'): void
    {
        $this->accountModels[$key] = ['class' => $class, 'label' => $label, 'name' => $nameAttribute];
    }

    /** @return array<string, array{class: class-string<Model>, label: string, name: string}> */
    public function accountModels(): array
    {
        return $this->accountModels;
    }

    public function accountOf(Ticket $ticket): ?Model
    {
        if ($ticket->account_type === null || $ticket->account_id === null) {
            return null;
        }

        $class = Relation::getMorphedModel($ticket->account_type) ?? $ticket->account_type;

        return class_exists($class) && is_subclass_of($class, Model::class) ? $class::query()->find($ticket->account_id) : null;
    }

    /** The short key an account model is known by on admin URLs, or null if it is not registered. */
    public function accountKeyFor(Model $account): ?string
    {
        foreach ($this->accountModels as $key => $info) {
            if ($account instanceof $info['class']) {
                return $key;
            }
        }

        return null;
    }

    public function flush(): void
    {
        $this->enabled = null;
    }
}
