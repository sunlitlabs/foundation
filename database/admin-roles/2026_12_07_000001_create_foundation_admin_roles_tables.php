<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin levels (foundation.admin.roles.enabled). Roles themselves are defined in code, so adding a
 * branch like "Technical support manager" never needs a migration; this table only holds the roles an
 * admin creates on the Roles page, and who holds which. user_id is a string so any key type works.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('foundation_admin_roles')) {
            Schema::create('foundation_admin_roles', function (Blueprint $table) {
                $table->id();
                $table->string('key', 64)->unique();
                $table->string('label');
                $table->text('description')->nullable();
                $table->string('reports_to', 64)->nullable();
                $table->json('abilities')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('foundation_admin_role_user')) {
            Schema::create('foundation_admin_role_user', function (Blueprint $table) {
                $table->id();
                $table->string('user_id', 64);
                $table->string('role', 64);
                $table->string('assigned_by', 64)->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'role']);
                $table->index('role');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('foundation_admin_role_user');
        Schema::dropIfExists('foundation_admin_roles');
    }
};
