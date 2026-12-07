<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feedback: bug reports, feature requests and support requests (foundation.feedback.enabled).
 *
 * Types, statuses, priorities and tags are plain strings or JSON, defined in config, so adding a
 * status or a kind of ticket never needs a migration. Every reference to a user is a string, so any
 * key type works. Tickets, messages and notes are soft-deleted: staff can still see (and restore) what
 * a person deleted, and what was changed is kept in feedback_revisions.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('feedback_tickets')) {
            Schema::create('feedback_tickets', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('number')->unique();
                $table->string('type', 24);
                $table->string('status', 32);
                $table->string('priority', 16)->default('normal');
                $table->string('category', 64)->nullable();
                $table->string('subject', 200);
                $table->text('body');
                $table->text('expected')->nullable();

                $table->string('user_id', 64)->nullable();
                $table->string('account_type', 120)->nullable();
                $table->string('account_id', 64)->nullable();
                $table->string('assigned_to', 64)->nullable();

                $table->text('page_url')->nullable();
                $table->string('app_version', 120)->nullable();
                $table->string('source', 24)->default('form');
                $table->json('context')->nullable();
                $table->json('tags')->nullable();

                $table->boolean('is_public')->default(false);
                $table->unsignedInteger('votes_count')->default(0);

                $table->unsignedTinyInteger('rating')->nullable();
                $table->text('rating_comment')->nullable();
                $table->timestamp('rated_at')->nullable();

                $table->unsignedBigInteger('merged_into_id')->nullable();

                $table->timestamp('first_response_at')->nullable();
                $table->timestamp('last_user_activity_at')->nullable();
                $table->timestamp('last_staff_activity_at')->nullable();
                $table->timestamp('last_activity_at')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->timestamp('edited_at')->nullable();

                $table->string('deleted_by', 64)->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['type', 'status']);
                $table->index('user_id');
                $table->index('assigned_to');
                $table->index(['account_type', 'account_id']);
                $table->index('last_activity_at');
                $table->index(['is_public', 'type']);
            });
        }

        if (! Schema::hasTable('feedback_messages')) {
            Schema::create('feedback_messages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ticket_id');
                $table->string('user_id', 64)->nullable();
                // reply: what the person and the team say to each other; note: staff only; event: the timeline.
                $table->string('kind', 12)->default('reply');
                $table->boolean('is_staff')->default(false);
                $table->text('body')->nullable();
                $table->json('data')->nullable();
                $table->string('via', 12)->default('web');
                $table->timestamp('edited_at')->nullable();
                $table->string('deleted_by', 64)->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['ticket_id', 'kind']);
            });
        }

        if (! Schema::hasTable('feedback_attachments')) {
            Schema::create('feedback_attachments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ticket_id');
                $table->unsignedBigInteger('message_id')->nullable();
                $table->string('user_id', 64)->nullable();
                $table->string('kind', 12)->default('file');
                $table->string('disk', 40);
                $table->string('path');
                $table->string('name');
                $table->string('mime', 120)->nullable();
                $table->unsignedBigInteger('size')->default(0);
                $table->timestamps();

                $table->index('ticket_id');
            });
        }

        if (! Schema::hasTable('feedback_votes')) {
            Schema::create('feedback_votes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ticket_id');
                $table->string('user_id', 64);
                $table->timestamps();

                $table->unique(['ticket_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('feedback_watchers')) {
            Schema::create('feedback_watchers', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ticket_id');
                $table->string('user_id', 64);
                $table->string('reason', 16)->default('manual');
                $table->timestamps();

                $table->unique(['ticket_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('feedback_revisions')) {
            Schema::create('feedback_revisions', function (Blueprint $table) {
                $table->id();
                $table->string('revisable_type', 24);
                $table->unsignedBigInteger('revisable_id');
                $table->string('user_id', 64)->nullable();
                $table->json('before');
                $table->timestamp('created_at')->nullable();

                $table->index(['revisable_type', 'revisable_id']);
            });
        }

        if (! Schema::hasTable('feedback_account_notes')) {
            Schema::create('feedback_account_notes', function (Blueprint $table) {
                $table->id();
                $table->string('noteable_type', 120);
                $table->string('noteable_id', 64);
                $table->string('author_id', 64)->nullable();
                $table->text('body');
                $table->boolean('pinned')->default(false);
                $table->timestamps();
                $table->softDeletes();

                $table->index(['noteable_type', 'noteable_id']);
            });
        }

        if (! Schema::hasTable('feedback_canned_replies')) {
            Schema::create('feedback_canned_replies', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->text('body');
                $table->string('type', 24)->nullable();
                $table->string('created_by', 64)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach (['canned_replies', 'account_notes', 'revisions', 'watchers', 'votes', 'attachments', 'messages', 'tickets'] as $table) {
            Schema::dropIfExists('feedback_'.$table);
        }
    }
};
