<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fan_message_id')->constrained('messages')->cascadeOnDelete();
            $table->unsignedSmallInteger('attempt')->default(1);
            $table->string('status', 16)->default('pending');
            $table->string('outcome', 24)->nullable();
            $table->string('provider_mode', 16);
            $table->string('persona_version', 32)->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['fan_message_id', 'attempt']);
            $table->index(['conversation_id', 'id']);
        });

        DB::statement(
            "create unique index generations_one_pending_per_conversation on generations (conversation_id) where status = 'pending'"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};
