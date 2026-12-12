<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('foundation_invitations', function (Blueprint $table) {
            $table->id();
            $table->string('token', 64)->unique();
            $table->string('inviter_id', 40)->nullable()->index();
            $table->string('name')->nullable();
            $table->string('email')->nullable()->index();
            $table->string('phone', 30)->nullable()->index();
            // What accepting it joins (a household, a campaign, a guest record), if anything.
            $table->string('subject_type')->nullable();
            $table->string('subject_id', 40)->nullable();
            $table->json('data')->nullable();
            // Set for an account an admin already made: the link lets its owner choose a password.
            $table->string('account_id', 40)->nullable()->index();
            $table->boolean('created_account')->default(false);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->string('accepted_by', 40)->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('text_pending_at')->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('foundation_invitations');
    }
};
