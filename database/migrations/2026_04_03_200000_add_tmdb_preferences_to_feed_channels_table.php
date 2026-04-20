<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feed_channels', function (Blueprint $table) {
            $table->string('tmdb_language', 16)->nullable()->after('tmdb_enabled');
            $table->string('tmdb_match', 24)->default('popularity')->after('tmdb_language');
            $table->boolean('tmdb_poster_thumbnail')->default(true)->after('tmdb_match');
        });
    }

    public function down(): void
    {
        Schema::table('feed_channels', function (Blueprint $table) {
            $table->dropColumn(['tmdb_language', 'tmdb_match', 'tmdb_poster_thumbnail']);
        });
    }
};
