<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('handoffs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trigger_message_id')->constrained('messages')->cascadeOnDelete();
            $table->jsonb('context_message_ids');
            $table->string('reason', 32);
            $table->string('target_role', 16);
            $table->string('status', 16)->default('queued');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('queued_at');
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();

            $table->unique('trigger_message_id');
            $table->index(['conversation_id', 'status']);
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->foreign('handoff_id')->references('id')->on('handoffs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropForeign(['handoff_id']);
        });
        Schema::dropIfExists('handoffs');
    }
};
