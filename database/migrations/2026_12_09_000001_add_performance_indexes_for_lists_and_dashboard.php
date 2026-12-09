<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the columns the list pages, the dashboard and the fleet panel
 * actually filter, join, sort and count on.
 *
 * SQLite (local) creates no index for a foreign key column at all, and Postgres
 * does not either, so every `where category_id = ?`, every `orWhereHas` and
 * every dashboard `group by` was a full table scan. It does not show yet with
 * a few dozen assets, which is exactly why it is added now: the cost appears
 * as a silent slowdown once the register grows.
 *
 * Guarded with hasIndex so this is safe to re-run on a database that already
 * has an index by the same columns, and the down() only drops what it added.
 */
return new class extends Migration
{
    /**
     * table => list of indexed column lists.
     *
     * @var array<string, list<list<string>>>
     */
    private const INDEXES = [
        'assets' => [
            // The list page default: active rows, newest first.
            ['is_active', 'updated_at'],
            // Filters and the dashboard group-by joins.
            ['asset_status_id'],
            ['category_id'],
            ['company_id'],
            ['location_id'],
            ['current_user_id'],
            // Dashboard warnings.
            ['warranty_until'],
            ['serial_number'],
        ],
        'activity_logs' => [
            // Recent activity is ordered by this; reports filter a range.
            ['created_at'],
            ['action'],
            ['source'],
            ['actor_id'],
        ],
        'asset_audits' => [
            ['asset_id'],
            ['result'],
            ['audit_date'],
        ],
        'asset_transfers' => [
            ['transfer_date'],
            ['asset_id'],
        ],
        'agent_api_tokens' => [
            // Fleet online/stale counts.
            ['is_active', 'last_used_at'],
        ],
        'agent_commands' => [
            // Pending-command badge; the existing composite starts with the token.
            ['status'],
        ],
        'asset_repairs' => [
            ['status'],
        ],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($indexes as $columns) {
                if (Schema::hasIndex($table, $columns)) {
                    continue;
                }

                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index($columns));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($indexes as $columns) {
                if (! Schema::hasIndex($table, $columns)) {
                    continue;
                }

                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($columns));
            }
        }
    }
};
