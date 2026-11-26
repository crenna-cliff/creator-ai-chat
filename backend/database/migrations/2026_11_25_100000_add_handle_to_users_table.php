<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const KNOWN = [
        'nova@demo.test' => 'nova',
        'team@demo.test' => 'sam',
        'fan1@demo.test' => 'demofan1',
        'fan2@demo.test' => 'demofan2',
    ];

    /**
     * Added nullable and backfilled before it becomes required, so a database that already holds accounts migrates in place.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('handle', 30)->nullable()->unique()->after('name');
        });

        $taken = [];

        foreach (DB::table('users')->orderBy('id')->get(['id', 'name', 'email']) as $user) {
            $handle = $this->available(self::KNOWN[$user->email] ?? $this->slug((string) $user->name), (int) $user->id, $taken);
            $taken[$handle] = true;

            DB::table('users')->where('id', $user->id)->update(['handle' => $handle]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('handle', 30)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['handle']);
            $table->dropColumn('handle');
        });
    }

    private function slug(string $name): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9_.]+/', '', strtolower($name)));

        return strlen($slug) >= 3 ? substr($slug, 0, 24) : 'user';
    }

    /**
     * @param  array<string, true>  $taken
     */
    private function available(string $base, int $id, array $taken): string
    {
        $reserved = ['inbox', 'fans', 'dashboard', 'settings', 'api', 'sanctum', 'up', 'ready'];

        return isset($taken[$base]) || in_array($base, $reserved, true) ? $base.$id : $base;
    }
};
