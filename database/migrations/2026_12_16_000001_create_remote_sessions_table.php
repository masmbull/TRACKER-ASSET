<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remote_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->nullable()->constrained('assets')->onDelete('cascade');
            $table->foreignId('agent_api_token_id')->nullable()->constrained('agent_api_tokens')->onDelete('cascade');
            $table->string('session_token')->unique();
            $table->string('role')->default('viewer'); // viewer, controller
            $table->boolean('view_only')->default(true);
            $table->boolean('active')->default(true);
            $table->timestamp('expires_at')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamps();

            $table->index(['asset_id', 'active']);
            $table->index(['session_token']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remote_sessions');
    }
};
