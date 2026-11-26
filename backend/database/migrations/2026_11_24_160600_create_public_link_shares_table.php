<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_link_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('message_id')->nullable()->constrained()->nullOnDelete();
            $table->string('card_id', 64);
            $table->string('resolved_country', 2)->nullable();
            $table->string('resolved_country_source', 32)->nullable();
            $table->string('marketplace_country', 2)->nullable();
            $table->string('destination_url', 2048);
            $table->timestamp('shared_at');
            $table->timestamps();

            $table->index(['conversation_id', 'shared_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_link_shares');
    }
};
