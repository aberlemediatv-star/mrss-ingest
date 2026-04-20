<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('tenant_role', 20)->nullable()->after('customer_id');
        });

        DB::table('users')->whereNotNull('customer_id')->update(['tenant_role' => 'editor']);

        Schema::table('customers', function (Blueprint $table) {
            $table->string('brand_logo_path')->nullable()->after('notes');
            $table->string('brand_primary_color', 7)->nullable()->after('brand_logo_path');
        });

        Schema::table('feed_channels', function (Blueprint $table) {
            $table->boolean('schedule_enabled')->default(false)->after('is_active');
            $table->timestamp('last_refresh_at')->nullable()->after('schedule_enabled');
            $table->unsignedInteger('last_refresh_duration_ms')->nullable()->after('last_refresh_at');
            $table->unsignedSmallInteger('last_tmdb_requests')->nullable()->after('last_refresh_duration_ms');
            $table->text('last_refresh_error')->nullable()->after('last_tmdb_requests');
            $table->timestamp('last_ftp_at')->nullable()->after('last_refresh_error');
            $table->unsignedBigInteger('last_ftp_bytes_uploaded')->nullable()->after('last_ftp_at');
            $table->text('last_ftp_error')->nullable()->after('last_ftp_bytes_uploaded');
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('auditable_type');
            $table->unsignedBigInteger('auditable_id');
            $table->string('event', 32);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['auditable_type', 'auditable_id']);
            $table->index('created_at');
        });

        Schema::table('feed_channels', function (Blueprint $table) {
            $table->index(['customer_id', 'name']);
            $table->index(['customer_id', 'updated_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->index(['customer_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::table('feed_channels', function (Blueprint $table) {
            $table->dropIndex(['customer_id', 'name']);
            $table->dropIndex(['customer_id', 'updated_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['customer_id', 'email']);
        });

        Schema::dropIfExists('audit_logs');

        Schema::table('feed_channels', function (Blueprint $table) {
            $table->dropColumn([
                'schedule_enabled',
                'last_refresh_at',
                'last_refresh_duration_ms',
                'last_tmdb_requests',
                'last_refresh_error',
                'last_ftp_at',
                'last_ftp_bytes_uploaded',
                'last_ftp_error',
            ]);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['brand_logo_path', 'brand_primary_color']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('tenant_role');
        });
    }
};
