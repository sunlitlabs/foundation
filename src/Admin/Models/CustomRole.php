<?php

namespace Sunlit\Foundation\Admin\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A role stored on the Roles page: one an admin created, or the edits to (or the removal of) a role
 * defined in code, which share its key.
 *
 * @property string $key
 * @property string $label
 * @property ?string $description
 * @property ?string $reports_to
 * @property list<string>|null $abilities
 * @property bool $removed
 */
class CustomRole extends Model
{
    protected $table = 'foundation_admin_roles';

    protected $fillable = ['key', 'label', 'description', 'reports_to', 'abilities', 'removed'];

    protected $casts = ['abilities' => 'array', 'removed' => 'boolean'];
}
