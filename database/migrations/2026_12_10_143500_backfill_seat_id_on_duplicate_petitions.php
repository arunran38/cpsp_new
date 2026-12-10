<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Backfill missing seat_id values on legacy Duplicate petitions using
     * processed_by_seat_id or their original petition's seat_id so global
     * and seat-wise duplicate counts stay aligned.
     */
    public function up(): void
    {
        $duplicates = DB::table('petitions')
            ->where('status', 'Duplicate')
            ->whereNull('seat_id')
            ->whereNull('deleted_at')
            ->select('petition_id', 'processed_by_seat_id', 'linked_petition_id')
            ->get();

        foreach ($duplicates as $duplicate) {
            $seatId = $duplicate->processed_by_seat_id;

            if (!$seatId && $duplicate->linked_petition_id) {
                $seatId = DB::table('petitions')
                    ->where('petition_id', $duplicate->linked_petition_id)
                    ->value('seat_id');
            }

            if ($seatId) {
                DB::table('petitions')
                    ->where('petition_id', $duplicate->petition_id)
                    ->update(['seat_id' => $seatId]);
            }
        }
    }

    /**
     * Reverse the migration (no-op as this is a one-way data backfill).
     */
    public function down(): void
    {
        // Intentional no-op: do not strip seat assignments from duplicate records.
    }
};
