<?php

namespace Sunlit\Foundation\Feedback\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Sunlit\Foundation\Admin\Admins;

/**
 * A note staff keep about an account (a person, or a household or group the app names). Never shown to the account.
 *
 * @property string $noteable_type
 * @property string $noteable_id
 * @property ?string $author_id
 * @property string $body
 * @property bool $pinned
 */
class AccountNote extends Model
{
    use SoftDeletes;

    protected $table = 'feedback_account_notes';

    protected $guarded = [];

    protected $casts = ['pinned' => 'boolean'];

    /** @return BelongsTo<Model, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(app(Admins::class)->model(), 'author_id');
    }
}
