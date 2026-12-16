<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Default roles (System Admin, Admin, Support and any the app defines in code) can be edited and
 * removed on the Roles page. A row whose key matches a role from code is that role's edits, and a
 * row marked removed hides it; deleting the row puts the default back.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('foundation_admin_roles') && ! Schema::hasColumn('foundation_admin_roles', 'removed')) {
            Schema::table('foundation_admin_roles', function (Blueprint $table) {
                $table->boolean('removed')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('foundation_admin_roles', 'removed')) {
            Schema::table('foundation_admin_roles', function (Blueprint $table) {
                $table->dropColumn('removed');
            });
        }
    }
};
