<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_link_shares', function (Blueprint $table) {
            $table->string('origin_country', 2)->nullable()->after('message_id');
            $table->string('origin_country_source', 32)->nullable()->after('origin_country');
            $table->string('title')->nullable()->after('marketplace_country');
            $table->text('description')->nullable()->after('title');
            $table->string('link_label')->nullable()->after('description');
            $table->string('original_creator_url', 2048)->nullable()->after('destination_url');
        });
    }

    public function down(): void
    {
        Schema::table('public_link_shares', function (Blueprint $table) {
            $table->dropColumn(['origin_country', 'origin_country_source', 'title', 'description', 'link_label', 'original_creator_url']);
        });
    }
};
