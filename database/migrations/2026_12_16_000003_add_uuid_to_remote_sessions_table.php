<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('remote_sessions', function (Blueprint $table) {
            // The gateway and the engine identify a session by a UUID `sid`,
            // while this table was created with an auto-increment key. The uuid
            // is what goes into signed tokens (see RemoteSessionToken), so it
            // must be stable for the lifetime of the row.
            $table->uuid('uuid')->nullable()->unique()->after('id');
        });

        foreach (DB::table('remote_sessions')->whereNull('uuid')->orderBy('id')->get() as $row) {
            DB::table('remote_sessions')
                ->where('id', $row->id)
                ->update(['uuid' => (string) Str::uuid()]);
        }
    }

    public function down(): void
    {
        Schema::table('remote_sessions', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropColumn('uuid');
        });
    }
};
