<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32)->index();
            $table->string('source', 16)->default('live');
            $table->string('unique_key')->unique();
            $table->foreignId('conversation_id')->nullable()->constrained()->cascadeOnDelete();
            $table->jsonb('payload');
            $table->timestamp('occurred_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
