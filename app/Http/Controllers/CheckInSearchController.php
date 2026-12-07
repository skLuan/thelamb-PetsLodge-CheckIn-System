<?php

namespace App\Http\Controllers;

use App\Models\CheckIn;
use App\Services\CheckInSearch;
use App\Services\CheckInTransformer;
use Illuminate\Http\Request;

/**
 * Plan 09 — staff search over bookings and the read-only booking page.
 * Routed under `auth` + `pet.staff.only` (PET_STAFF and SUPER_ADMIN).
 */
class CheckInSearchController extends Controller
{
    public function index(Request $request, CheckInSearch $search)
    {
        $q = trim((string) $request->query('q', ''));

        // A code that can only be a code, and exists, goes straight to its booking, whatever its age.
        if (($code = $search->unambiguousCode($q)) && CheckIn::where('booking_code', $code)->exists()) {
            return redirect()->route('petstaff.check-ins.show', $code);
        }

        $result = $search->search($q, (int) $request->query('months', CheckInSearch::MONTHS_STEP));

        return view('petstaff.check-ins.index', [
            'q' => $q,
            'bookings' => $result['bookings'],
            'hasOlder' => $result['hasOlder'],
            'months' => $result['months'],
            'step' => CheckInSearch::MONTHS_STEP,
        ]);
    }

    public function show(string $code, CheckInSearch $search, CheckInTransformer $transformer)
    {
        $rows = $search->booking($code);
        abort_if($rows->isEmpty(), 404);

        return view('petstaff.check-ins.show', [
            'code' => $code,
            'rows' => $rows,
            'owner' => $rows->first()->user,
            'summary' => $transformer->transformCheckInsToCookieFormat($rows),
        ]);
    }
}
