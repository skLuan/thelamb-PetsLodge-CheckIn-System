<?php

namespace App\Services;

use App\Models\CheckIn;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Gives every existing `check_ins` row without a `booking_code` the code of the
 * booking it belongs to (Plan 06 #7). Run once by the migration that adds the
 * column; idempotent, so it is safe to run again.
 *
 * There is no booking table, so a booking is reconstructed the same ways the
 * rest of the app already does:
 *
 * - the owner's OPEN rows (`CheckIn::scopeOpen`) are the current booking — the
 *   definition `/view-check-in`, Edit and drop-in use;
 * - closed rows (history) of one owner created within BOOKING_WINDOW_MINUTES of
 *   the booking's first row are one booking — the window the confirmation email
 *   already uses to coalesce a multi-pet submission.
 *
 * The code is always derived from the booking's first (lowest-id) row; a row
 * that already has a code is never changed, and an open booking that already
 * has one (rows created after the deploy) shares it with its uncoded rows.
 */
class BookingCodeBackfill
{
    public const BOOKING_WINDOW_MINUTES = 30;

    /** @return int Rows updated. */
    public function run(): int
    {
        $closedStatusIds = DB::table('statuses')->whereIn('name', CheckIn::CLOSED_STATUSES)->pluck('id')->map(fn ($id) => (int) $id)->all();

        $userIds = DB::table('check_ins')->whereNull('booking_code')->distinct()->pluck('user_id');

        $updated = 0;
        foreach ($userIds as $userId) {
            $rows = DB::table('check_ins')
                ->where('user_id', $userId)
                ->orderBy('id')
                ->get(['id', 'check_in', 'check_out', 'status_id', 'created_at', 'booking_code']);

            [$open, $closed] = $rows->partition(
                fn ($row) => $row->check_out === null && ! in_array((int) $row->status_id, $closedStatusIds, true)
            );

            $updated += $this->codeGroup($open);

            foreach ($this->historyGroups($closed) as $group) {
                $updated += $this->codeGroup($group);
            }
        }

        return $updated;
    }

    /** @param  Collection<int, object>  $closed  Ordered by id. */
    private function historyGroups(Collection $closed): array
    {
        $groups = [];
        $current = null;

        foreach ($closed as $row) {
            $created = Carbon::parse($row->created_at ?? $row->check_in);

            if ($current === null || $created->diffInMinutes($current['start'], true) > self::BOOKING_WINDOW_MINUTES) {
                $groups[] = collect();
                $current = ['start' => $created];
            }

            $groups[array_key_last($groups)]->push($row);
        }

        return $groups;
    }

    /** @param  Collection<int, object>  $group  One booking, ordered by id. */
    private function codeGroup(Collection $group): int
    {
        $uncoded = $group->whereNull('booking_code');
        if ($uncoded->isEmpty()) {
            return 0;
        }

        $anchor = $group->first();
        $code = $group->whereNotNull('booking_code')->first()?->booking_code
            ?? CheckIn::codeFor($anchor->id, Carbon::parse($anchor->check_in ?? $anchor->created_at));

        return DB::table('check_ins')->whereIn('id', $uncoded->pluck('id'))->update(['booking_code' => $code]);
    }
}
