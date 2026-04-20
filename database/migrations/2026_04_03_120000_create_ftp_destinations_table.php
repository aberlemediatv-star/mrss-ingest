<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ftp_destinations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('driver', 16)->default('sftp');
            $table->string('host');
            $table->unsignedSmallInteger('port')->nullable();
            $table->string('username');
            $table->text('password');
            $table->string('root_path')->default('');
            $table->boolean('passive')->default(true);
            $table->boolean('use_ssl')->default(false);
            $table->unsignedSmallInteger('timeout')->default(90);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ftp_destinations');
    }
};
