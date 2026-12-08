<?php

namespace Tests\Feature;

use App\Events\CheckInCompleted;
use App\Events\PetDroppedIn;
use App\Events\PetDroppedOut;
use App\Mail\CheckInConfirmationMail;
use App\Mail\DropInMail;
use App\Mail\DropOutMail;
use App\Models\Castrated;
use App\Models\CheckIn;
use App\Models\Gender;
use App\Models\KindOfPet;
use App\Models\Pet;
use App\Models\Status;
use App\Models\User;
use App\Services\BookingCodeBackfill;
use App\Services\CheckInTransformer;
use Database\Seeders\CastratedSeeder;
use Database\Seeders\GenderSeeder;
use Database\Seeders\KindOfPetSeeder;
use Database\Seeders\MomentOfDaySeeder;
use Database\Seeders\StatusSeeder;
use Database\Seeders\TermsAndConditionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Plan 06 #7 — a traceable check-in code.
 *
 * One code per BOOKING (every pet of the visit shares it): `PL-` + 6 random
 * characters without look-alikes (no 0/O, 1/I/L), e.g. PL-ACG5GK — like an
 * airline booking reference, so codes cannot be guessed or walked. A pet added
 * to a still-open booking joins its code; a new visit gets a new one. Stored in
 * `check_ins.booking_code` so staff can search by it.
 */
class BookingCodeTest extends TestCase
{
    use RefreshDatabase;

    private const CODE_PATTERN = '/^PL-[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{6}$/';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StatusSeeder::class);
        $this->seed(GenderSeeder::class);
        $this->seed(KindOfPetSeeder::class);
        $this->seed(CastratedSeeder::class);
        $this->seed(MomentOfDaySeeder::class);
        $this->seed(TermsAndConditionsSeeder::class);

        // Only the app's mail events: a bare Event::fake() also silences Eloquent's
        // `created` event, and with it the hook that assigns the code.
        Event::fake([CheckInCompleted::class, PetDroppedIn::class, PetDroppedOut::class]);
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    private function owner(string $phone = '5550001000'): User
    {
        return User::factory()->create(['phone' => $phone, 'name' => 'Varo Prueba']);
    }

    /** One pet through steps 2–5, exactly as the wizard sends it. Returns the check-in id. */
    private function submitPet(User $owner, string $name): int
    {
        $petId = $this->postJson('/api/checkin/step2/pet-info', [
            'user_id' => $owner->id,
            'pet_info' => ['petName' => $name, 'petType' => 'Dog', 'petBreed' => 'Beagle', 'petColor' => 'Brown'],
        ])->assertOk()->json('data.pet_id');

        $this->postJson('/api/checkin/step3/pet-health', [
            'pet_id' => $petId,
            'health_data' => ['unusualHealthBehavior' => false, 'healthBehaviors' => '', 'warnings' => ''],
            'feeding_data' => [],
            'medication_data' => [],
        ])->assertOk();

        $checkInId = $this->postJson('/api/checkin/step4/checkin-data', [
            'pet_id' => $petId,
            'checkin_data' => ['pets' => []],
        ])->assertOk()->json('data.checkin_id');

        $this->postJson('/api/checkin/step5/extra-info', [
            'checkin_id' => $checkInId,
            'extra_data' => ['inventory' => [], 'grooming' => [], 'privacyAccepted' => true],
        ])->assertOk();

        return $checkInId;
    }

    private function statusId(string $name): int
    {
        return Status::where('name', $name)->value('id');
    }

    private function petFor(User $owner, string $name): Pet
    {
        return Pet::create([
            'name' => $name,
            'birth_date' => '2020-01-01',
            'race' => 'Labrador',
            'color' => 'Golden',
            'gender_id' => Gender::first()->id,
            'kind_of_pet_id' => KindOfPet::first()->id,
            'castrated_id' => Castrated::first()->id,
            'user_id' => $owner->id,
        ]);
    }

    private function checkInFor(User $owner, string $petName, string $status = 'CHECKED_IN'): CheckIn
    {
        return CheckIn::create([
            'check_in' => now(),
            'check_out' => $status === 'CHECKED_OUT' ? now() : null,
            'pet_id' => $this->petFor($owner, $petName)->id,
            'user_id' => $owner->id,
            'status_id' => $this->statusId($status),
        ]);
    }

    /** A row as it exists in production before this feature: no code. */
    private function legacyRow(User $owner, string $petName, string $status, string $createdAt): CheckIn
    {
        $checkIn = CheckIn::withoutEvents(fn () => CheckIn::create([
            'check_in' => $createdAt,
            'check_out' => in_array($status, ['CHECKED_OUT', 'DROPPED_IN'], true) ? $createdAt : null,
            'pet_id' => $this->petFor($owner, $petName)->id,
            'user_id' => $owner->id,
            'status_id' => $this->statusId($status),
        ]));
        DB::table('check_ins')->where('id', $checkIn->id)->update(['created_at' => $createdAt, 'booking_code' => null]);

        return $checkIn->fresh();
    }

    private function codeOf(int $checkInId): ?string
    {
        return CheckIn::whereKey($checkInId)->value('booking_code');
    }

    // ---------------------------------------------------------------------
    // Assignment
    // ---------------------------------------------------------------------

    /** @test */
    public function a_new_check_in_gets_a_random_code(): void
    {
        $id = $this->submitPet($this->owner(), 'Rex');

        $code = CheckIn::findOrFail($id)->booking_code;
        $this->assertMatchesRegularExpression(self::CODE_PATTERN, $code);
        // Not derived from the row id or the date any more.
        $this->assertStringNotContainsString((string) $id, substr($code, 3));
    }

    /** @test */
    public function the_generator_never_hands_out_a_code_that_is_already_taken(): void
    {
        $taken = $this->checkInFor($this->owner(), 'Rex')->fresh()->booking_code;
        $draws = [substr($taken, 3), 'K7M2QX'];

        CheckIn::$randomCodeUsing = function () use (&$draws) {
            return array_shift($draws);
        };

        try {
            $fresh = $this->checkInFor($this->owner('5550002000'), 'Luna')->fresh()->booking_code;
        } finally {
            CheckIn::$randomCodeUsing = null;
        }

        $this->assertSame('PL-K7M2QX', $fresh, 'a collision is retried, not reused');
    }

    /** @test */
    public function codes_use_only_unambiguous_characters(): void
    {
        foreach (range(1, 300) as $i) {
            $this->assertMatchesRegularExpression(self::CODE_PATTERN, CheckIn::newBookingCode());
        }
    }

    /** @test */
    public function every_pet_of_one_booking_shares_the_code(): void
    {
        $owner = $this->owner();
        $first = $this->submitPet($owner, 'Rex');
        $second = $this->submitPet($owner, 'Luna');
        $third = $this->submitPet($owner, 'Toby');

        $this->assertSame($this->codeOf($first), $this->codeOf($second));
        $this->assertSame($this->codeOf($first), $this->codeOf($third));
    }

    /** @test */
    public function a_pet_added_later_to_the_open_booking_joins_its_code(): void
    {
        $owner = $this->owner();
        $first = $this->submitPet($owner, 'Rex');

        $this->travel(3)->hours();
        $added = $this->submitPet($owner, 'Luna');

        $this->assertSame($this->codeOf($first), $this->codeOf($added));
    }

    /** @test */
    public function a_new_visit_after_pickup_gets_a_new_code(): void
    {
        $owner = $this->owner();
        $first = $this->submitPet($owner, 'Rex');
        CheckIn::whereKey($first)->update(['check_out' => now(), 'status_id' => $this->statusId('CHECKED_OUT')]);

        $next = $this->submitPet($owner, 'Rex');

        $this->assertNotSame($first, $next);
        $this->assertNotSame($this->codeOf($first), $this->codeOf($next));
    }

    /** @test */
    public function a_new_visit_after_a_cancellation_gets_a_new_code(): void
    {
        $owner = $this->owner();
        $first = $this->submitPet($owner, 'Rex');
        // Cancel leaves check_out null — the status alone closes the booking.
        CheckIn::whereKey($first)->update(['status_id' => $this->statusId('CANCELLED')]);

        $next = $this->submitPet($owner, 'Rex');

        $this->assertNotSame($this->codeOf($first), $this->codeOf($next));
    }

    /** @test */
    public function two_owners_never_share_a_code(): void
    {
        $a = $this->submitPet($this->owner('5550001000'), 'Rex');
        $b = $this->submitPet(User::factory()->create(['phone' => '5550002000']), 'Rex');

        $this->assertNotSame($this->codeOf($a), $this->codeOf($b));
    }

    /** @test */
    public function a_row_that_is_already_closed_when_created_does_not_join_an_open_booking(): void
    {
        $owner = $this->owner();
        $open = $this->checkInFor($owner, 'Rex');
        $closed = $this->checkInFor($owner, 'Ghost', 'CANCELLED');

        $this->assertNotSame($open->fresh()->booking_code, $closed->fresh()->booking_code);
    }

    // ---------------------------------------------------------------------
    // Backfill of rows that existed before the column
    // ---------------------------------------------------------------------

    /** @test */
    public function the_backfill_codes_existing_rows_by_booking(): void
    {
        $owner = $this->owner();
        $other = User::factory()->create(['phone' => '5550009000']);

        // Two past visits: one 2-pet booking (minutes apart), one a week later.
        $pastA1 = $this->legacyRow($owner, 'Rex', 'CHECKED_OUT', '2026-11-01 10:00:00');
        $pastA2 = $this->legacyRow($owner, 'Luna', 'CHECKED_OUT', '2026-11-01 10:02:00');
        $pastB = $this->legacyRow($owner, 'Rex', 'CHECKED_OUT', '2026-11-08 09:00:00');
        // The current visit: open rows, the second added hours later by an edit.
        $openA = $this->legacyRow($owner, 'Rex', 'CHECKED_IN', '2026-12-01 08:00:00');
        $openB = $this->legacyRow($owner, 'Luna', 'DROPPED_IN', '2026-12-01 08:01:00');
        $openC = $this->legacyRow($owner, 'Toby', 'CHECKED_IN', '2026-12-01 14:00:00');
        // Someone else at the same minute.
        $stranger = $this->legacyRow($other, 'Max', 'CHECKED_IN', '2026-12-01 08:00:00');

        $updated = app(BookingCodeBackfill::class)->run();

        $this->assertSame(7, $updated);
        foreach ([$pastA1, $pastA2, $pastB, $openA, $openB, $openC, $stranger] as $row) {
            $this->assertMatchesRegularExpression(self::CODE_PATTERN, $this->codeOf($row->id));
        }
        $this->assertSame($this->codeOf($pastA1->id), $this->codeOf($pastA2->id), 'same submission → same booking');
        $this->assertNotSame($this->codeOf($pastA1->id), $this->codeOf($pastB->id), 'a later visit is its own booking');
        $this->assertSame($this->codeOf($openA->id), $this->codeOf($openC->id), 'every open row is the current booking');
        $this->assertNotSame($this->codeOf($openA->id), $this->codeOf($stranger->id));
        // DROPPED_IN sets check_out (pre-existing quirk), so it is history to the backfill.
        $this->assertNotSame($this->codeOf($openA->id), $this->codeOf($openB->id));
    }

    /** @test */
    public function the_regenerate_migration_replaces_old_sequential_codes(): void
    {
        $owner = $this->owner();
        $a = $this->legacyRow($owner, 'Rex', 'CHECKED_IN', '2026-12-01 08:00:00');
        $b = $this->legacyRow($owner, 'Luna', 'CHECKED_IN', '2026-12-01 08:01:00');
        DB::table('check_ins')->whereIn('id', [$a->id, $b->id])->update(['booking_code' => 'PL-2026-00031']);

        $migration = require database_path('migrations/2026_12_06_120000_regenerate_booking_codes_as_random.php');
        $migration->up();

        $this->assertMatchesRegularExpression(self::CODE_PATTERN, $this->codeOf($a->id));
        $this->assertSame($this->codeOf($a->id), $this->codeOf($b->id), 'the booking is kept together');
        $this->assertSame(0, DB::table('check_ins')->where('booking_code', 'like', 'PL-____-%')->count());
    }

    /** @test */
    public function the_backfill_leaves_coded_rows_alone_and_can_run_twice(): void
    {
        $owner = $this->owner();
        $coded = $this->checkInFor($owner, 'Rex');
        $codeBefore = $coded->fresh()->booking_code;

        $this->assertSame(0, app(BookingCodeBackfill::class)->run());
        $this->assertSame($codeBefore, $this->codeOf($coded->id));
    }

    // ---------------------------------------------------------------------
    // Where the code is shown
    // ---------------------------------------------------------------------

    /** @test */
    public function view_check_in_shows_the_booking_code_once(): void
    {
        $owner = $this->owner('0123456789');
        $first = $this->checkInFor($owner, 'Leouch');
        $this->checkInFor($owner, 'Mauro');
        $code = $first->fresh()->booking_code;

        $html = $this->get(route('view-check-in', ['phone' => '0123456789']))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, $code));
    }

    /** @test */
    public function the_staff_dashboard_shows_the_code_on_every_card(): void
    {
        $owner = $this->owner();
        $checkedIn = $this->checkInFor($owner, 'Rex');
        $droppedIn = $this->checkInFor($this->owner('5550003000'), 'Luna');
        $droppedIn->update(['status_id' => $this->statusId('DROPPED_IN'), 'check_out' => now()]);
        $this->assertMatchesRegularExpression(self::CODE_PATTERN, (string) $checkedIn->fresh()->booking_code);
        $this->assertMatchesRegularExpression(self::CODE_PATTERN, (string) $droppedIn->fresh()->booking_code);

        $this->actingAs(User::factory()->petStaff()->create())
            ->get(route('petstaff.dashboard'))
            ->assertOk()
            ->assertSee($checkedIn->fresh()->booking_code)
            ->assertSee($droppedIn->fresh()->booking_code);
    }

    /** @test */
    public function the_drop_in_confirmation_shows_the_code(): void
    {
        $owner = $this->owner();
        $checkIn = $this->checkInFor($owner, 'Rex');
        $this->assertMatchesRegularExpression(self::CODE_PATTERN, (string) $checkIn->fresh()->booking_code);

        $this->actingAs(User::factory()->petStaff()->create())
            ->get(route('drop-in.confirmation', ['phone' => $owner->phone]))
            ->assertOk()
            ->assertSee($checkIn->fresh()->booking_code);
    }

    /** @test */
    public function the_printed_summary_carries_the_code(): void
    {
        $owner = $this->owner();
        $checkIn = $this->checkInFor($owner, 'Rex');
        $booking = CheckIn::with(CheckIn::SUMMARY_RELATIONS)->whereKey($checkIn->id)->get();

        $data = app(CheckInTransformer::class)->transformCheckInsToCookieFormat($booking);
        $this->assertSame($checkIn->fresh()->booking_code, $data['bookingCode'] ?? null);

        $html = view('pdf-for-print', ['checkinData' => $data, 'signature' => null])->render();
        $this->assertStringContainsString($data['bookingCode'], $html);
    }

    /** @test */
    public function the_confirmation_and_drop_in_emails_show_the_code_but_the_drop_out_email_does_not(): void
    {
        $owner = $this->owner();
        $checkIn = $this->checkInFor($owner, 'Rex')->fresh();
        $code = $checkIn->booking_code;

        $confirmation = (new CheckInConfirmationMail(collect([$checkIn->load('pet.kindOfPet', 'user', 'extraServices')])))->render();
        $dropIn = (new DropInMail($checkIn->load('pet', 'user')))->render();
        $dropOut = (new DropOutMail($checkIn->load('pet', 'user')))->render();

        $this->assertStringContainsString($code, $confirmation);
        $this->assertStringContainsString($code, $dropIn);
        // Plan 06 #6: the checkout email deliberately shows no check-in id.
        $this->assertStringNotContainsString($code, $dropOut);
    }
}
