<?php

namespace Sunlit\Foundation\Tests;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Sunlit\Foundation\Admin\HasAdminFlag;

class User extends Authenticatable
{
    use HasAdminFlag;

    protected $table = 'users';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_admin' => 'boolean'];
    }
}
