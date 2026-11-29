<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_consents', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20)->unique();
            $table->string('status', 20)->default('pending')->index();
            $table->string('source', 20);
            $table->nullableMorphs('owner');
            $table->unsignedBigInteger('requested_by_id')->nullable();
            $table->string('token', 64)->nullable()->unique();
            $table->text('consent_text')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->string('confirmed_via', 20)->nullable();
            $table->timestamp('opted_out_at')->nullable();
            $table->json('log')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_consents');
    }
};
