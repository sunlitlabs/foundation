<?php

namespace Sunlit\Foundation\Feedback\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Sunlit\Foundation\Admin\Admins;

/**
 * A reply (seen by the person and the team), a note (team only) or an event (the timeline).
 *
 * @property int $id
 * @property int $ticket_id
 * @property ?string $user_id
 * @property string $kind
 * @property bool $is_staff
 * @property ?string $body
 * @property ?array<string, mixed> $data
 */
class Message extends Model
{
    use SoftDeletes;

    public const REPLY = 'reply';

    public const NOTE = 'note';

    public const EVENT = 'event';

    protected $table = 'feedback_messages';

    protected $guarded = [];

    protected $casts = ['data' => 'array', 'is_staff' => 'boolean', 'edited_at' => 'datetime'];

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticket_id')->withTrashed();
    }

    /** @return BelongsTo<Model, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(app(Admins::class)->model(), 'user_id');
    }

    /** @return HasMany<Attachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class, 'message_id');
    }

    /** @return HasMany<Revision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(Revision::class, 'revisable_id')->where('revisable_type', 'message')->latest('id');
    }
}
