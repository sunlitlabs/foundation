<?php

namespace Sunlit\Foundation\Feedback\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A saved answer staff insert into a reply. {name} and {number} are filled in when it is used.
 *
 * @property string $title
 * @property string $body
 * @property ?string $type
 */
class CannedReply extends Model
{
    protected $table = 'feedback_canned_replies';

    protected $guarded = [];
}
