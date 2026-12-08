<?php

namespace Sunlit\Foundation\Feedback\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Sunlit\Foundation\Admin\Admins;

/**
 * What a ticket or a message said before someone edited it, so staff can always see the original.
 *
 * @property string $revisable_type
 * @property int $revisable_id
 * @property ?string $user_id
 * @property array<string, mixed> $before
 */
class Revision extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'feedback_revisions';

    protected $guarded = [];

    protected $casts = ['before' => 'array'];

    /** @return BelongsTo<Model, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(app(Admins::class)->model(), 'user_id');
    }
}
