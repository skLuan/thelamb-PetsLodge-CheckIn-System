<?php

namespace App\Services;

use App\Models\CheckIn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Staff search over bookings (Plan 09).
 *
 * A booking is every `check_ins` row sharing a `booking_code` (Plan 06 #7).
 * The query is matched against the code, the owner's phone, the owner's name or
 * email, or a pet's name; results are whole bookings, newest first, limited to a
 * window of recent months that staff widen with "Show more".
 */
class CheckInSearch
{
    /** Default window, and how much each "Show more" adds. */
    public const MONTHS_STEP = 6;

    public const MAX_MONTHS = 120;

    public const MAX_BOOKINGS = 50;

    /**
     * A fully typed code (any case, spaces or dashes, with or without zero
     * padding), normalised to the stored form — or null if $q is not one.
     */
    public function exactCode(string $q): ?string
    {
        if (! preg_match('/^\s*PL[\s\-_]*(\d{4})[\s\-_]+(\d{1,9})\s*$/i', $q, $m)) {
            return null;
        }

        return sprintf('PL-%s-%05d', $m[1], (int) $m[2]);
    }

    /**
     * @return array{bookings: Collection<string, Collection<int, CheckIn>>, hasOlder: bool, months: int}
     */
    public function search(string $q, int $months = self::MONTHS_STEP): array
    {
        $months = max(self::MONTHS_STEP, min(self::MAX_MONTHS, $months));
        $since = now()->subMonths($months);

        $matching = fn () => $this->matching(trim($q));

        $codes = $matching()
            ->where('check_in', '>=', $since)
            ->whereNotNull('booking_code')
            ->groupBy('booking_code')
            ->selectRaw('booking_code, MAX(check_in) as latest_check_in')
            ->orderByDesc('latest_check_in')
            ->limit(self::MAX_BOOKINGS)
            ->pluck('booking_code');

        $hasOlder = $matching()->where('check_in', '<', $since)->exists();

        return [
            'bookings' => $this->bookings($codes),
            'hasOlder' => $hasOlder,
            'months' => $months,
        ];
    }

    /**
     * Every row of one booking, oldest first, with what the detail page shows.
     *
     * @return Collection<int, CheckIn>
     */
    public function booking(string $code): Collection
    {
        return CheckIn::with(array_merge(CheckIn::SUMMARY_RELATIONS, ['status', 'signatures']))
            ->where('booking_code', $code)
            ->orderBy('id')
            ->get();
    }

    private function matching(string $q): Builder
    {
        $query = CheckIn::query();

        if ($q === '') {
            return $query;
        }

        if ($code = $this->exactCode($q)) {
            return $query->where('booking_code', $code);
        }

        $digits = preg_replace('/\D+/', '', $q);
        $onlyDigits = $digits !== '' && preg_match('/^[\d\s\-()+]+$/', $q);

        if ($onlyDigits && strlen($digits) >= 7) {
            return $query->whereHas('user', fn ($u) => $u->where('phone', 'like', '%'.$this->escapeLike($digits).'%'));
        }

        if ($onlyDigits) {
            // "123" or "2026-00123": the number part of a code.
            if (preg_match('/^(\d{4})\D+(\d+)$/', trim($q), $m)) {
                return $query->where('booking_code', sprintf('PL-%s-%05d', $m[1], (int) $m[2]));
            }

            return $query->where('booking_code', 'like', 'PL-____-'.sprintf('%05d', (int) $digits));
        }

        $like = '%'.$this->escapeLike($q).'%';

        return $query->where(function (Builder $w) use ($like) {
            // Grouped: a bare orWhere inside whereHas would escape the
            // users.id = check_ins.user_id correlation and match every row.
            $w->whereHas('user', fn ($u) => $u->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('email', 'like', $like)))
                ->orWhereHas('pet', fn ($p) => $p->where('name', 'like', $like));
        });
    }

    /** @return Collection<string, Collection<int, CheckIn>> keyed by code, in $codes order */
    private function bookings(Collection $codes): Collection
    {
        if ($codes->isEmpty()) {
            return collect();
        }

        $rows = CheckIn::with(['pet.kindOfPet', 'user', 'status'])
            ->whereIn('booking_code', $codes)
            ->orderBy('id')
            ->get()
            ->groupBy('booking_code');

        return $codes->mapWithKeys(fn ($code) => [$code => $rows->get($code, collect())]);
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
