<?php

namespace Sunlit\Foundation\Admin\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A role an admin created on the Roles page. Roles defined in code are not stored here.
 *
 * @property string $key
 * @property string $label
 * @property ?string $description
 * @property ?string $reports_to
 * @property list<string>|null $abilities
 */
class CustomRole extends Model
{
    protected $table = 'foundation_admin_roles';

    protected $fillable = ['key', 'label', 'description', 'reports_to', 'abilities'];

    protected $casts = ['abilities' => 'array'];
}
