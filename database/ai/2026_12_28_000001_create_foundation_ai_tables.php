<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per request sent to a provider: counts and cost, never what was asked or answered.
        Schema::create('foundation_ai_usage', function (Blueprint $table) {
            $table->id();
            $table->char('month', 7); // UTC
            $table->string('provider', 20);
            $table->string('model', 100);
            $table->string('person', 40)->nullable();
            $table->string('tenant', 191)->nullable();
            $table->boolean('ok');
            $table->boolean('billed');
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedBigInteger('cost'); // millionths of a USD
            $table->dateTime('created_at'); // UTC

            $table->index(['month', 'person']);
            $table->index(['month', 'tenant']);
            $table->index('created_at');
        });

        // A single row every reservation writes first, so limits hold under concurrent calls.
        Schema::create('foundation_ai_gate', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('ticks')->default(0);
        });

        DB::table('foundation_ai_gate')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('foundation_ai_gate');
        Schema::dropIfExists('foundation_ai_usage');
    }
};
