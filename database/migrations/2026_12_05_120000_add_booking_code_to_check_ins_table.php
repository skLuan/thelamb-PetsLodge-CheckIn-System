<?php

use App\Services\BookingCodeBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plan 06 #7 — a human-readable, searchable code per booking (PL-2026-00123).
 *
 * Additive only: a nullable, indexed column plus a backfill of the rows that
 * already exist (the app is live). Not unique — every pet row of a booking
 * shares the code. Rolling back drops the column and loses nothing else.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('check_ins', function (Blueprint $table) {
            $table->string('booking_code', 20)->nullable()->after('id');
            $table->index('booking_code');
        });

        app(BookingCodeBackfill::class)->run();
    }

    public function down(): void
    {
        Schema::table('check_ins', function (Blueprint $table) {
            $table->dropIndex(['booking_code']);
            $table->dropColumn('booking_code');
        });
    }
};
