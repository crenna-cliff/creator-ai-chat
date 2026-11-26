<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->string('pause_source', 16)->nullable()->after('active_human_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('ai_paused')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('ai_paused');
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn('pause_source');
        });
    }
};
