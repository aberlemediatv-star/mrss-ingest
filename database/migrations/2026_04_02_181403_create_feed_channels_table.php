<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feed_channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feed_channel_group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('source_type'); // youtube | drive | gcs | dropbox
            $table->json('source_params')->nullable();
            $table->string('format')->default('mrss'); // mrss | rss2 | atom
            $table->boolean('tmdb_enabled')->default(true);
            $table->string('title_override')->nullable();
            $table->text('description_override')->nullable();
            $table->unsignedSmallInteger('max_items')->default(25);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feed_channels');
    }
};
