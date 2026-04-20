<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        $defaultCustomerId = (int) DB::table('customers')->insertGetId([
            'name' => 'Standard',
            'slug' => 'default',
            'notes' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('customer_id')
                ->nullable()
                ->after('id')
                ->constrained()
                ->nullOnDelete();
        });

        Schema::table('feed_channel_groups', function (Blueprint $table) {
            $table->foreignId('customer_id')
                ->nullable()
                ->after('id')
                ->constrained()
                ->cascadeOnDelete();
        });

        Schema::table('feed_channels', function (Blueprint $table) {
            $table->foreignId('customer_id')
                ->nullable()
                ->after('id')
                ->constrained()
                ->cascadeOnDelete();
        });

        Schema::table('credential_accounts', function (Blueprint $table) {
            $table->foreignId('customer_id')
                ->nullable()
                ->after('id')
                ->constrained()
                ->cascadeOnDelete();
        });

        Schema::table('ftp_destinations', function (Blueprint $table) {
            $table->foreignId('customer_id')
                ->nullable()
                ->after('id')
                ->constrained()
                ->cascadeOnDelete();
        });

        DB::table('feed_channel_groups')->whereNull('customer_id')->update(['customer_id' => $defaultCustomerId]);
        DB::table('feed_channels')->whereNull('customer_id')->update(['customer_id' => $defaultCustomerId]);
        DB::table('credential_accounts')->whereNull('customer_id')->update(['customer_id' => $defaultCustomerId]);
        DB::table('ftp_destinations')->whereNull('customer_id')->update(['customer_id' => $defaultCustomerId]);

        Schema::table('feed_channel_groups', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->unique(['customer_id', 'slug']);
        });

        DB::table('users')->whereNull('customer_id')->update(['customer_id' => $defaultCustomerId]);

        $firstUserId = DB::table('users')->orderBy('id')->value('id');
        if ($firstUserId !== null) {
            DB::table('users')->where('id', $firstUserId)->update(['customer_id' => null]);
        }
    }

    public function down(): void
    {
        Schema::table('ftp_destinations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
        });

        Schema::table('credential_accounts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
        });

        Schema::table('feed_channels', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
        });

        Schema::table('feed_channel_groups', function (Blueprint $table) {
            $table->dropUnique(['customer_id', 'slug']);
            $table->unique('slug');
            $table->dropConstrainedForeignId('customer_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
        });

        Schema::dropIfExists('customers');
    }
};
