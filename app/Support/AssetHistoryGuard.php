<?php

namespace App\Support;

use App\Models\Asset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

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

    /**
     * Delete the history that blocks a permanent delete.
     *
     * Only called after the operator typed the asset id to confirm, because
     * these rows are the machine's audit trail. Files behind documents and
     * attachments are removed from their disk first: a row without its file
     * is an orphan the next audit cannot explain.
     *
     * @return array<string, int> Human label => rows removed.
     */
    public static function purge(Asset $asset): array
    {
        $removed = [];

        foreach (self::HISTORY_TABLES as $table => $label) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $rows = DB::table($table)->where('asset_id', $asset->getKey())->get();

            if ($rows->isEmpty()) {
                continue;
            }

            foreach ($rows as $row) {
                $path = $row->file_path ?? null;

                if (is_string($path) && $path !== '') {
                    foreach (['local', 'public'] as $disk) {
                        try {
                            if (Storage::disk($disk)->exists($path)) {
                                Storage::disk($disk)->delete($path);

                                break;
                            }
                        } catch (\Throwable) {
                            // A disk that is not configured must not stop the purge.
                        }
                    }
                }
            }

            DB::table($table)->where('asset_id', $asset->getKey())->delete();
            $removed[$label] = $rows->count();
        }

        return $removed;
    }
}
