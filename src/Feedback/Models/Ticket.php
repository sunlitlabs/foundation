<?php

namespace Sunlit\Foundation\Feedback\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Sunlit\Foundation\Admin\Admins;
use Sunlit\Foundation\Feedback\Feedback;

/**
 * One report, idea or question. Found by its number in URLs (#12 is /feedback/12).
 *
 * @property int $id
 * @property int $number
 * @property string $type
 * @property string $status
 * @property string $priority
 * @property ?string $category
 * @property string $subject
 * @property string $body
 * @property ?string $expected
 * @property ?string $user_id
 * @property ?string $assigned_to
 * @property ?array<string, mixed> $context
 * @property list<string>|null $tags
 * @property bool $is_public
 * @property int $votes_count
 */
class Ticket extends Model
{
    use SoftDeletes;

    protected $table = 'feedback_tickets';

    protected $guarded = [];

    protected $casts = [
        'context' => 'array',
        'tags' => 'array',
        'is_public' => 'boolean',
        'votes_count' => 'integer',
        'rated_at' => 'datetime',
        'first_response_at' => 'datetime',
        'last_user_activity_at' => 'datetime',
        'last_staff_activity_at' => 'datetime',
        'last_activity_at' => 'datetime',
        'resolved_at' => 'datetime',
        'closed_at' => 'datetime',
        'edited_at' => 'datetime',
    ];

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    /** @return BelongsTo<Model, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(app(Admins::class)->model(), 'user_id');
    }

    /** @return BelongsTo<Model, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(app(Admins::class)->model(), 'assigned_to');
    }

    /** @return BelongsTo<Ticket, $this> */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id')->withTrashed();
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'ticket_id')->orderBy('id');
    }

    /** What the person sees: replies and the timeline, never staff notes. @return HasMany<Message, $this> */
    public function thread(): HasMany
    {
        return $this->messages()->whereIn('kind', [Message::REPLY, Message::EVENT]);
    }

    /** @return HasMany<Attachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class, 'ticket_id')->orderBy('id');
    }

    /** @return HasMany<Vote, $this> */
    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class, 'ticket_id');
    }

    /** @return HasMany<Watcher, $this> */
    public function watchers(): HasMany
    {
        return $this->hasMany(Watcher::class, 'ticket_id');
    }

    /** @return HasMany<Revision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(Revision::class, 'revisable_id')->where('revisable_type', 'ticket')->latest('id');
    }

    /** The account this was opened for (a household, a campaign group...), when the app names one. */
    public function account(): ?Model
    {
        return app(Feedback::class)->accountOf($this);
    }

    public function state(): string
    {
        return app(Feedback::class)->stateOf($this->status);
    }

    public function statusLabel(): string
    {
        return app(Feedback::class)->statusLabel($this->status);
    }

    public function typeLabel(): string
    {
        return app(Feedback::class)->typeLabel($this->type);
    }

    public function isOpenState(): bool
    {
        return in_array($this->state(), [Feedback::OPEN, Feedback::PENDING, Feedback::TRACKED], true);
    }

    public function isClosedState(): bool
    {
        return in_array($this->state(), [Feedback::RESOLVED, Feedback::CLOSED], true);
    }

    /** Where staff owe an answer: the type's "open" statuses. */
    public function scopeNeedsAnswer(Builder $query): void
    {
        $query->whereIn('status', app(Feedback::class)->statusKeysIn(Feedback::OPEN));
    }

    /** @param  list<string>  $states */
    public function scopeInStates(Builder $query, array $states): void
    {
        $query->whereIn('status', app(Feedback::class)->statusKeysIn(...$states));
    }

    public function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';

        $query->where(function (Builder $q) use ($term, $like) {
            $q->where('subject', 'like', $like)->orWhere('body', 'like', $like);

            if (ctype_digit(ltrim($term, '#'))) {
                $q->orWhere('number', (int) ltrim($term, '#'));
            }
        });
    }

    /** Ideas everyone may see: public, not deleted, not folded into another. */
    public function scopeOnBoard(Builder $query): void
    {
        $query->where('type', 'feature')->where('is_public', true)->whereNull('merged_into_id');
    }
}
