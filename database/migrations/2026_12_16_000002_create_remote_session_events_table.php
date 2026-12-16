<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remote_session_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('remote_session_id')->constrained('remote_sessions')->onDelete('cascade');
            $table->enum('event_type', ['connection_started', 'connection_ended', 'frame_sent', 'input_received', 'error']);
            $table->string('detail')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['remote_session_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remote_session_events');
    }
};
