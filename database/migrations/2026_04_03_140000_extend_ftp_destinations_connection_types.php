<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ftp_destinations', function (Blueprint $table) {
            $table->text('password')->nullable()->change();
        });

        Schema::table('ftp_destinations', function (Blueprint $table) {
            $table->text('private_key')->nullable()->after('password');
            $table->text('passphrase')->nullable()->after('private_key');
            $table->boolean('use_ssh_agent')->default(false)->after('passphrase');
            $table->string('host_fingerprint', 512)->nullable()->after('use_ssh_agent');
            $table->boolean('ftp_utf8')->default(false)->after('use_ssl');
            $table->boolean('ignore_passive_address')->nullable()->after('ftp_utf8');
        });

        if (Schema::hasTable('ftp_destinations')) {
            DB::table('ftp_destinations')
                ->where('driver', 'ftp')
                ->where('use_ssl', true)
                ->update(['driver' => 'ftps_explicit']);
        }
    }

    public function down(): void
    {
        Schema::table('ftp_destinations', function (Blueprint $table) {
            $table->dropColumn([
                'private_key',
                'passphrase',
                'use_ssh_agent',
                'host_fingerprint',
                'ftp_utf8',
                'ignore_passive_address',
            ]);
        });
    }
};
