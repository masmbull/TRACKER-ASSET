<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Centrally managed tracker-remote-engine.exe builds.
 *
 * Same shape as agent_releases: the server holds the binary, agents download
 * it on demand when a Rust Remote session starts. Without a current row the
 * remote_engine command has nothing to fetch and the session cannot start.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remote_engine_releases', function (Blueprint $table) {
            $table->id();
            $table->string('version', 64);
            $table->string('notes', 500)->nullable();
            $table->string('file_path');
            $table->unsignedBigInteger('file_size');
            $table->string('sha256', 64);
            $table->boolean('is_current')->default(false);
            $table->timestamp('released_at')->useCurrent();
            $table->timestamps();

            $table->unique('version');
            $table->index('is_current');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remote_engine_releases');
    }
};
