<?php

namespace Sunlit\Foundation\Feedback\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A file on a ticket: a screenshot the widget took, or something the person (or staff) added.
 * Served only through the app, to people who may see the ticket.
 *
 * @property int $id
 * @property int $ticket_id
 * @property string $kind
 * @property string $disk
 * @property string $path
 * @property string $name
 * @property ?string $mime
 * @property int $size
 */
class Attachment extends Model
{
    public const SCREENSHOT = 'screenshot';

    public const FILE = 'file';

    protected $table = 'feedback_attachments';

    protected $guarded = [];

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticket_id')->withTrashed();
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }

    public function exists(): bool
    {
        return Storage::disk($this->disk)->exists($this->path);
    }

    protected static function booted(): void
    {
        static::deleting(function (Attachment $attachment): void {
            Storage::disk($attachment->disk)->delete($attachment->path);
        });
    }
}
