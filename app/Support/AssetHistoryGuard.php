<?php

namespace App\Support;

use App\Models\Asset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AssetHistoryGuard
{
    private const HISTORY_TABLES = [
        'asset_audits' => 'catatan audit',
        'asset_repairs' => 'catatan perbaikan',
        'asset_transfers' => 'riwayat transfer',
        'asset_assignments' => 'riwayat penugasan',
        'attachments' => 'lampiran',
        'documents' => 'dokumen',
        'ike_bast_inspection_sessions' => 'sesi inspeksi',
    ];

    /**
     * @return array<string, int> Human label => count, only non-empty entries.
     */
    public static function blockingCounts(Asset $asset): array
    {
        $blocking = [];

        foreach (self::HISTORY_TABLES as $table => $label) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $count = DB::table($table)->where('asset_id', $asset->getKey())->count();

            if ($count > 0) {
                $blocking[$label] = $count;
            }
        }

        return $blocking;
    }
}
