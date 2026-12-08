<?php

namespace Sunlit\Foundation\Feedback\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One person's vote for an idea.
 *
 * @property int $ticket_id
 * @property string $user_id
 */
class Vote extends Model
{
    protected $table = 'feedback_votes';

    protected $guarded = [];
}
