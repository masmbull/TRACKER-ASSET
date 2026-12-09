<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A user's home base.
 *
 * The office is spread over several sites (Head Office / PIK 2, Pabrik
 * Bitung, ...) and documents have to print the branch a person belongs to.
 * Until now the register only knew a user's company, so the document form
 * could not prefill "Cabang/Lokasi" from the person who was selected.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('location_id')
                ->nullable()
                ->after('company')
                ->constrained('locations')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('location_id');
        });
    }
};
