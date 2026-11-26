<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('author_type', 16);
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->uuid('client_request_id')->nullable();
            $table->foreignId('origin_fan_message_id')->nullable()->constrained('messages')->cascadeOnDelete();
            $table->unsignedBigInteger('handoff_id')->nullable();
            $table->timestamps();

            $table->unique(['conversation_id', 'client_request_id']);
            $table->unique('origin_fan_message_id');
            $table->index(['conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
