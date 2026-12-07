<?php

namespace Sunlit\Foundation\Admin\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One user holding one admin role.
 *
 * @property string $user_id
 * @property string $role
 * @property ?string $assigned_by
 */
class RoleAssignment extends Model
{
    protected $table = 'foundation_admin_role_user';

    protected $fillable = ['user_id', 'role', 'assigned_by'];
}
