<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Sunlit\Foundation\Admin\HasAdminFlag;
use Sunlit\Foundation\Support\Concerns\HasTimezone;

class User extends Authenticatable
{
    use HasAdminFlag, HasTimezone, Notifiable;

    protected $table = 'users';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_admin' => 'boolean'];
    }
}
