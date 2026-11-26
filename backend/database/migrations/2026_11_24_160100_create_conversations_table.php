<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fan_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('creator_id')->constrained('users')->cascadeOnDelete();
            $table->string('reply_mode', 16)->default('ai');
            $table->foreignId('active_human_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('locale', 16)->default('en');
            $table->string('origin_country', 2)->nullable();
            $table->string('origin_country_source', 32)->nullable();
            $table->timestamps();

            $table->unique(['fan_id', 'creator_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
