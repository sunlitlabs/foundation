<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Sunlit\Foundation\Admin\HasAdminFlag;

class User extends Authenticatable
{
    use HasAdminFlag, Notifiable;

    protected $table = 'users';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_admin' => 'boolean'];
    }
}
