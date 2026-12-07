<?php

use App\Services\BookingCodeBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Plan 06 #7, second take: booking codes went from sequential
 * (PL-2026-00031 — guessable, leaked volume) to random (PL-ACG5GK).
 *
 * Clears every code still in the old `PL-YYYY-NNNNN` shape and lets the
 * backfill regroup those rows into bookings with fresh random codes. Done
 * while production held no real bookings (user's call, 2026-12-06), so no
 * client ever received one of the old codes.
 *
 * Not reversible: the old codes are not worth restoring. down() is a no-op.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('check_ins')
            ->where('booking_code', 'like', 'PL-____-%')
            ->update(['booking_code' => null]);

        app(BookingCodeBackfill::class)->run();
    }

    public function down(): void
    {
        // Intentionally empty — see the class comment.
    }
};
