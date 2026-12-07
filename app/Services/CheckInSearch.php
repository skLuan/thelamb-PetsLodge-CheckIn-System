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
     * $q read as a booking code — any case, with or without the `PL` prefix,
     * spaces or dashes allowed — in its stored form `PL-XXXXXX`; null if it
     * cannot be one (wrong length or a character outside the code alphabet).
     */
    public function exactCode(string $q): ?string
    {
        $compact = preg_replace('/[\s\-_]+/', '', strtoupper($q));
        $random = str_starts_with($compact, 'PL') && strlen($compact) === CheckIn::CODE_LENGTH + 2
            ? substr($compact, 2)
            : $compact;

        if (strlen($random) !== CheckIn::CODE_LENGTH || strspn($random, CheckIn::CODE_ALPHABET) !== CheckIn::CODE_LENGTH) {
            return null;
        }

        return 'PL-'.$random;
    }

    /**
     * A code that can only be a code — typed with the `PL` prefix, or mixing
     * letters and digits — so the search may jump straight to it. A bare
     * "ANDREA" could be a name, and six digits could be a phone fragment.
     */
    public function unambiguousCode(string $q): ?string
    {
        $code = $this->exactCode($q);
        if ($code === null) {
            return null;
        }

        $random = substr($code, 3);
        $prefixed = stripos(ltrim($q), 'PL') === 0 && strlen(preg_replace('/[\s\-_]+/', '', $q)) === CheckIn::CODE_LENGTH + 2;

        return $prefixed || (preg_match('/[A-Z]/', $random) && preg_match('/\d/', $random)) ? $code : null;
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

        $code = $this->exactCode($q);

        // Typed with the PL prefix: it can only be a code.
        if ($code !== null && stripos(ltrim($q), 'PL') === 0) {
            return $query->where('booking_code', $code);
        }

        // 1–3 bare digits match nothing (and must not fall through to an empty
        // condition group, which Laravel drops — that would list everything).
        $digits = preg_replace('/\D+/', '', $q);
        $digitsOnly = $digits !== '' && preg_match('/^[\d\s\-()+]+$/', $q);
        if ($digitsOnly && strlen($digits) < 4 && $code === null) {
            return $query->whereRaw('1 = 0');
        }

        // Without the prefix, six characters may be a code OR a name ("Andrea"
        // only uses code letters) OR phone digits — search all that apply.
        return $query->where(function (Builder $w) use ($q, $code, $digits, $digitsOnly) {
            if ($code !== null) {
                $w->orWhere('booking_code', $code);
            }

            if ($digitsOnly) {
                // Digits only: part of the owner's phone (the last 4 are enough).
                if (strlen($digits) >= 4) {
                    $w->orWhereHas('user', fn ($u) => $u->where('phone', 'like', '%'.$this->escapeLike($digits).'%'));
                }

                return;
            }

            $like = '%'.$this->escapeLike($q).'%';
            // Grouped: a bare orWhere inside whereHas would escape the
            // users.id = check_ins.user_id correlation and match every row.
            $w->orWhereHas('user', fn ($u) => $u->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('email', 'like', $like)))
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
