<?php

namespace Sunlit\Foundation\Feedback\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Someone who is told when a ticket changes: its author, its assignee, people who voted or
 * commented on an idea, and anyone who chose to follow it.
 *
 * @property int $ticket_id
 * @property string $user_id
 * @property string $reason
 */
class Watcher extends Model
{
    protected $table = 'feedback_watchers';

    protected $guarded = [];
}
