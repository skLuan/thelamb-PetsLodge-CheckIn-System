<?php

namespace App\Http\Controllers;

use App\Events\PetDroppedIn;
use App\Events\PetDroppedOut;
use App\Models\CheckIn;
use App\Models\Status;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PetStaffDashboardController extends Controller
{
    /**
     * Display the pet staff dashboard with checked-in and dropped-in pets
     */
    public function index()
    {
        $checkedInStatus = Status::where('name', 'CHECKED_IN')->first();
        $droppedInStatus = Status::where('name', 'DROPPED_IN')->first();

        $checkedInPets = CheckIn::where('status_id', $checkedInStatus->id)
            ->with(['pet', 'pet.kindOfPet', 'user'])
            ->orderBy('check_in', 'desc')
            ->get();

        $droppedInPets = CheckIn::where('status_id', $droppedInStatus->id)
            ->with(['pet', 'pet.kindOfPet', 'user'])
            ->orderBy('check_in', 'desc')
            ->get();

        // Plan 11: one card per booking. Once a booking has started dropping in,
        // it lives in the Dropped-In column only: its still-CHECKED_IN pets are
        // listed in that card's warning box (`pendingPets`), not as a second card.
        $droppedInBookings = $this->groupByBooking($droppedInPets);
        $allCheckedIn = $this->groupByBooking($checkedInPets);

        $pendingPets = $allCheckedIn->only($droppedInBookings->keys()->all());
        $checkedInBookings = $allCheckedIn->except($droppedInBookings->keys()->all());

        return view('petstaff.dashboard', [
            'checkedInPets' => $checkedInPets,
            'droppedInPets' => $droppedInPets,
            'checkedInBookings' => $checkedInBookings,
            'droppedInBookings' => $droppedInBookings,
            'pendingPets' => $pendingPets,
            'pendingCounts' => $pendingPets->map->count(),
        ]);
    }

    /**
     * "Drop all pets": every CHECKED_IN row of one booking becomes DROPPED_IN.
     * Same per-row update and notification as dropped_in().
     */
    public function droppedInBooking(Request $request, string $code)
    {
        $checkedIn = Status::where('name', 'CHECKED_IN')->value('id');
        $rows = CheckIn::where('booking_code', $code)->where('status_id', $checkedIn)->get();

        abort_if($rows->isEmpty(), 404);

        foreach ($rows as $checkIn) {
            $this->markDroppedIn($checkIn);
        }

        $message = $rows->count() === 1 ? '1 pet dropped in.' : "{$rows->count()} pets dropped in.";

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $message, 'ids' => $rows->pluck('id')]);
        }

        return $this->backTo($request)->with('success', $message);
    }

    private function markDroppedIn(CheckIn $checkIn): void
    {
        $checkIn->update([
            'status_id' => Status::where('name', 'DROPPED_IN')->value('id'),
            'check_out' => now(),
        ]);

        $this->announce(fn () => PetDroppedIn::dispatch($checkIn), 'drop-in', $checkIn->id);
    }

    /**
     * Rows keyed by booking code (order kept: newest booking first). A legacy
     * row without a code is a booking of its own.
     */
    private function groupByBooking(\Illuminate\Support\Collection $rows): \Illuminate\Support\Collection
    {
        // toBase(): only()/except() on an Eloquent collection of groups would call
        // getKey() on each group (a Collection) and throw.
        return $rows->toBase()->groupBy(fn (CheckIn $c) => $c->booking_code ?: 'check-in-'.$c->id);
    }

    /**
     * Update check-in status to DROPPED_IN with dropIn date
     */
    public function dropped_in(Request $request, $id)
    {
        $checkIn = CheckIn::findOrFail($id);

        $this->markDroppedIn($checkIn);

        // The dashboard's warning box drops a pending pet in without a reload.
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'id' => $checkIn->id]);
        }

        return $this->backTo($request)
            ->with('success', 'Pet Dropped In successfully!');
    }

    /**
     * Update check-in status to CHECKED_OUT with checkout date
     */
    public function checkout(Request $request, $id)
    {
        $checkIn = CheckIn::findOrFail($id);
        $checkedOutStatus = Status::where('name', 'CHECKED_OUT')->first();

        $checkIn->update([
            'status_id' => $checkedOutStatus->id,
            'check_out' => now(),
        ]);

        $this->announce(fn () => PetDroppedOut::dispatch($checkIn), 'drop-out', $checkIn->id);

        return $this->backTo($request)
            ->with('success', 'Pet checked out successfully!');
    }

    /**
     * Where a staff action returns: the booking page it was taken from (Plan 09,
     * `return_to` = that booking's code), otherwise the dashboard. Only a
     * well-formed code is honoured, so the field cannot redirect off-site.
     */
    private function backTo(Request $request)
    {
        $code = (string) $request->input('return_to', '');

        return preg_match('/^'.\App\Models\CheckIn::CODE_PATTERN.'$/', $code)
            ? redirect()->route('petstaff.check-ins.show', $code)
            : redirect()->route('petstaff.dashboard');
    }

    /**
     * Dispatch a client-notification event without ever letting it break the
     * staff action that triggered it.
     *
     * A pet really was dropped in / picked up; a failing mail server must not
     * turn that into an error page for the front desk.
     */
    private function announce(callable $dispatch, string $context, int $checkInId): void
    {
        try {
            $dispatch();
        } catch (\Throwable $e) {
            Log::warning("PetStaffDashboardController: {$context} notification failed to dispatch", [
                'check_in_id' => $checkInId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Cancel a check-in by updating status to CANCELLED
     */
    public function cancel(Request $request, $id)
    {
        $checkIn = CheckIn::findOrFail($id);
        $cancelledStatus = Status::where('name', 'CANCELLED')->first();

        $checkIn->update([
            'status_id' => $cancelledStatus->id,
        ]);

        return $this->backTo($request)
            ->with('success', 'Check-in cancelled successfully!');
    }

    /**
     * Stream a stored check-in summary to an authorized staff member.
     *
     * Plan 07 moved printed summaries onto the private disk, so this is now the
     * only way to read one. Previously they sat on the public disk purely so
     * PrintNode could fetch them over HTTP — which meant owner PII, health notes
     * and the client's signature were served to anyone with the URL.
     */
    public function document(CheckIn $checkIn)
    {
        $disk = \Illuminate\Support\Facades\Storage::disk(\App\Services\PdfService::DISK);

        abort_unless($checkIn->document_path && $disk->exists($checkIn->document_path), 404);

        return $disk->response($checkIn->document_path, null, [
            'Content-Type' => 'application/pdf',
            // Personal data — keep it out of shared caches.
            'Cache-Control' => 'private, max-age=0, no-store',
        ]);
    }

    /**
     * Re-print a check-in document using the stored document_path
     */
    public function reprint(Request $request, $id)
    {
        $checkIn = CheckIn::findOrFail($id);

        if (! $checkIn->document_path) {
            return $this->backTo($request)
                ->with('error', 'No document found for this check-in.');
        }

        try {
            // Plan 07: re-read the stored PDF and upload the bytes. The old flow
            // handed PrintNode `document_url` — an absolute APP_URL-based link
            // that broke as soon as the app changed domain.
            $pdfContents = app(\App\Services\PdfService::class)->pdfBytes($checkIn->document_path);

            if ($pdfContents === null) {
                return $this->backTo($request)
                    ->with('error', 'The stored document for this check-in is missing.');
            }

            // Resolved from the container so PRINTNODE_FAKE covers re-prints too.
            $printService = app(\App\Services\PrintNodeService::class);
            $response = $printService->sendPrintJob($pdfContents, [
                'title' => 'Re-Print: '.$checkIn->pet->name.' - '.$checkIn->user->name,
            ]);

            if ($response['success']) {
                return $this->backTo($request)
                    ->with('success', 'Document re-printed successfully!');
            } else {
                return $this->backTo($request)
                    ->with('error', 'Error re-printing document: '.($response['message'] ?? 'Unknown error'));
            }
        } catch (\Exception $e) {
            return $this->backTo($request)
                ->with('error', 'Unexpected error: '.$e->getMessage());
        }
    }
}
