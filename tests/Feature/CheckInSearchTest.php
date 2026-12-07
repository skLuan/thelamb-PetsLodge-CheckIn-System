<?php

namespace Tests\Feature;

use App\Events\CheckInCompleted;
use App\Events\PetDroppedIn;
use App\Events\PetDroppedOut;
use App\Models\Castrated;
use App\Models\CheckIn;
use App\Models\Gender;
use App\Models\KindOfPet;
use App\Models\Pet;
use App\Models\Status;
use App\Models\User;
use Database\Seeders\CastratedSeeder;
use Database\Seeders\GenderSeeder;
use Database\Seeders\KindOfPetSeeder;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Plan 09 — staff search over bookings (by booking code, phone or name).
 * Codes are random (`PL-ACG5GK`), so there is no "number" to search by.
 *
 * Results are bookings (every pet row sharing a booking_code), newest first,
 * limited to the last 6 months with a "Show more" step of 6 months. The detail
 * page is read-only plus the existing status actions, which return to it.
 */
class CheckInSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StatusSeeder::class);
        $this->seed(GenderSeeder::class);
        $this->seed(KindOfPetSeeder::class);
        $this->seed(CastratedSeeder::class);

        // Not a bare Event::fake(): that also silences the hook that assigns booking codes.
        Event::fake([CheckInCompleted::class, PetDroppedIn::class, PetDroppedOut::class]);
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    private function staff(string $role = 'PET_STAFF'): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function owner(string $name, string $phone): User
    {
        return User::factory()->create(['name' => $name, 'phone' => $phone]);
    }

    private function statusId(string $name): int
    {
        return Status::where('name', $name)->value('id');
    }

    private function visit(User $owner, array $petNames, string $status = 'CHECKED_IN', $when = null): CheckIn
    {
        $when ??= now();
        $first = null;

        foreach ($petNames as $name) {
            $pet = Pet::create([
                'name' => $name,
                'birth_date' => '2020-01-01',
                'race' => 'Mixed',
                'color' => 'Brown',
                'gender_id' => Gender::first()->id,
                'kind_of_pet_id' => KindOfPet::first()->id,
                'castrated_id' => Castrated::first()->id,
                'user_id' => $owner->id,
            ]);

            // Open while created so every pet joins the same booking code…
            $row = CheckIn::create([
                'check_in' => $when,
                'pet_id' => $pet->id,
                'user_id' => $owner->id,
                'status_id' => $this->statusId('CHECKED_IN'),
            ]);
            $first ??= $row;
        }

        // …then closed if this is a past visit.
        if ($status !== 'CHECKED_IN') {
            CheckIn::where('booking_code', $first->fresh()->booking_code)->update([
                'status_id' => $this->statusId($status),
                'check_out' => in_array($status, ['CHECKED_OUT', 'DROPPED_IN'], true) ? $when : null,
            ]);
        }

        return $first->fresh();
    }

    private function search(string $q, array $extra = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->staff())
            ->get(route('petstaff.check-ins.index', array_merge(['q' => $q], $extra)));
    }

    // ---------------------------------------------------------------------
    // Access
    // ---------------------------------------------------------------------

    /** @test */
    public function guests_and_clients_are_sent_away_and_staff_and_super_admin_get_in(): void
    {
        $this->get(route('petstaff.check-ins.index'))->assertRedirect();
        $this->actingAs($this->staff('CLIENT'))->get(route('petstaff.check-ins.index'))->assertRedirect('/');
        $this->actingAs($this->staff('ADMIN'))->get(route('petstaff.check-ins.index'))->assertRedirect('/');

        $this->actingAs($this->staff('PET_STAFF'))->get(route('petstaff.check-ins.index'))->assertOk();
        $this->actingAs($this->staff('SUPER_ADMIN'))->get(route('petstaff.check-ins.index'))->assertOk();
    }

    /** @test */
    public function the_dashboard_has_the_search_box(): void
    {
        $this->actingAs($this->staff())->get(route('petstaff.dashboard'))
            ->assertOk()
            ->assertSee('action="'.route('petstaff.check-ins.index').'"', false)
            ->assertSee('name="q"', false);
    }

    // ---------------------------------------------------------------------
    // Matching
    // ---------------------------------------------------------------------

    /** @test */
    public function an_exact_code_goes_straight_to_the_booking(): void
    {
        CheckIn::$randomCodeUsing = fn () => 'K7M2QX';
        try {
            $booking = $this->visit($this->owner('Ana Ruiz', '3001112233'), ['Rex', 'Luna']);
        } finally {
            CheckIn::$randomCodeUsing = null;
        }

        $this->search($booking->booking_code)
            ->assertRedirect(route('petstaff.check-ins.show', $booking->booking_code));

        // Typed loosely: lower case, a space instead of the dash, or no prefix at all.
        $random = substr($booking->booking_code, 3);
        foreach (['pl '.strtolower($random), strtolower($random), ' '.$random.' '] as $typed) {
            $this->search($typed)->assertRedirect(route('petstaff.check-ins.show', $booking->booking_code));
        }
    }

    /** @test */
    public function phone_last_digits_owner_name_and_pet_name_all_find_the_booking(): void
    {
        $booking = $this->visit($this->owner('Ana Ruiz', '3001112233'), ['Rex']);
        $this->visit($this->owner('Bruno Diaz', '3009998877'), ['Max']);

        foreach (['3001112233', '1112233', '2233', 'ana ruiz', 'Rex'] as $q) {
            $this->search($q)->assertOk()->assertSee($booking->booking_code)->assertDontSee('Bruno Diaz');
        }
    }

    /** @test */
    public function a_six_letter_name_is_still_searched_as_a_name(): void
    {
        // "ANDREA" only uses code characters, so it is also a valid code shape.
        $booking = $this->visit($this->owner('Andrea Gomez', '3001112233'), ['Rex']);

        $this->search('Andrea')->assertOk()->assertSee($booking->booking_code)->assertSee('Andrea Gomez');
    }

    /** @test */
    public function an_all_letter_code_typed_without_prefix_is_listed_not_jumped_to(): void
    {
        CheckIn::$randomCodeUsing = fn () => 'KMNPQR';
        try {
            $booking = $this->visit($this->owner('Ana Ruiz', '3001112233'), ['Rex']);
        } finally {
            CheckIn::$randomCodeUsing = null;
        }

        $this->search('kmnpqr')->assertOk()->assertSee($booking->booking_code);
        $this->search('PL-KMNPQR')->assertRedirect(route('petstaff.check-ins.show', $booking->booking_code));
    }

    /** @test */
    public function one_to_three_bare_digits_match_nothing(): void
    {
        $this->visit($this->owner('Ana Ruiz', '3001112233'), ['Rex']);

        $this->search('33')->assertOk()->assertSee('No check-ins found');
    }

    /** @test */
    public function one_result_per_booking_and_one_per_visit(): void
    {
        $owner = $this->owner('Ana Ruiz', '3001112233');
        $past = $this->visit($owner, ['Rex', 'Luna'], 'CHECKED_OUT', now()->subMonth());
        $current = $this->visit($owner, ['Rex', 'Luna']);

        $html = $this->search('Ana Ruiz')->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'data-booking-result'), 'two visits → two results, not four pet rows');
        $this->assertStringContainsString($past->booking_code, $html);
        $this->assertStringContainsString($current->booking_code, $html);
        // Newest first.
        $this->assertLessThan(strpos($html, $past->booking_code), strpos($html, $current->booking_code));
    }

    /** @test */
    public function closed_bookings_are_found_and_show_their_status(): void
    {
        $owner = $this->owner('Ana Ruiz', '3001112233');
        $this->visit($owner, ['Rex'], 'CHECKED_OUT', now()->subWeeks(2));
        $this->visit($owner, ['Ghost'], 'CANCELLED', now()->subWeek());

        $this->search('Ana Ruiz')->assertOk()->assertSee('CHECKED_OUT')->assertSee('CANCELLED');
    }

    /** @test */
    public function like_wildcards_in_the_query_are_literal(): void
    {
        $this->visit($this->owner('Ana Ruiz', '3001112233'), ['Rex']);

        $this->search('%')->assertOk()->assertDontSee('Ana Ruiz');
        $this->search('_')->assertOk()->assertDontSee('Ana Ruiz');
    }

    /** @test */
    public function an_unknown_query_says_so(): void
    {
        $this->search('Nobody Here')->assertOk()->assertSee('No check-ins found');
        $this->search('PL-ZZZZZZ')->assertOk()->assertSee('No check-ins found');
    }

    // ---------------------------------------------------------------------
    // The 6-month window and "Show more"
    // ---------------------------------------------------------------------

    /** @test */
    public function only_the_last_six_months_show_until_staff_asks_for_more(): void
    {
        $owner = $this->owner('Ana Ruiz', '3001112233');
        $recent = $this->visit($owner, ['Rex'], 'CHECKED_OUT', now()->subMonths(2));
        $older = $this->visit($owner, ['Rex'], 'CHECKED_OUT', now()->subMonths(8));
        $oldest = $this->visit($owner, ['Rex'], 'CHECKED_OUT', now()->subMonths(14));

        $this->search('Ana Ruiz')->assertOk()
            ->assertSee($recent->booking_code)
            ->assertDontSee($older->booking_code)
            ->assertSee('Show more');

        $this->search('Ana Ruiz', ['months' => 12])->assertOk()
            ->assertSee($older->booking_code)
            ->assertDontSee($oldest->booking_code)
            ->assertSee('Show more');

        $this->search('Ana Ruiz', ['months' => 18])->assertOk()
            ->assertSee($oldest->booking_code)
            ->assertDontSee('Show more');
    }

    /** @test */
    public function an_exact_code_is_found_whatever_its_age(): void
    {
        $old = $this->visit($this->owner('Ana Ruiz', '3001112233'), ['Rex'], 'CHECKED_OUT', now()->subYears(2));

        $this->search($old->booking_code)->assertRedirect(route('petstaff.check-ins.show', $old->booking_code));
    }

    // ---------------------------------------------------------------------
    // Detail page
    // ---------------------------------------------------------------------

    /** @test */
    public function the_detail_page_lists_every_pet_of_the_booking_and_nothing_else(): void
    {
        $owner = $this->owner('Ana Ruiz', '3001112233');
        $this->visit($owner, ['Oldie'], 'CHECKED_OUT', now()->subMonth());
        $booking = $this->visit($owner, ['Rex', 'Luna']);

        $this->actingAs($this->staff())->get(route('petstaff.check-ins.show', $booking->booking_code))
            ->assertOk()
            ->assertSee($booking->booking_code)
            ->assertSee('Ana Ruiz')
            ->assertSee('3001112233')
            ->assertSee('Rex')
            ->assertSee('Luna')
            ->assertDontSee('Oldie');
    }

    /** @test */
    public function an_unknown_code_is_a_404(): void
    {
        $this->actingAs($this->staff())->get('/petstaff/check-ins/PL-ZZZZZZ')->assertNotFound();
        $this->actingAs($this->staff())->get('/petstaff/check-ins/not-a-code')->assertNotFound();
        $this->actingAs($this->staff())->get('/petstaff/check-ins/PL-2026-00031')->assertNotFound();
    }

    /** @test */
    public function the_detail_page_offers_the_actions_that_fit_each_pet(): void
    {
        $booking = $this->visit($this->owner('Ana Ruiz', '3001112233'), ['Rex']);

        $this->actingAs($this->staff())->get(route('petstaff.check-ins.show', $booking->booking_code))
            ->assertOk()
            ->assertSee(route('petstaff.dropped-in', $booking->id), false)
            ->assertSee(route('petstaff.cancel', $booking->id), false)
            ->assertDontSee(route('petstaff.checkout', $booking->id), false);
    }

    /** @test */
    public function an_action_taken_from_the_detail_page_returns_to_it(): void
    {
        $booking = $this->visit($this->owner('Ana Ruiz', '3001112233'), ['Rex']);

        $this->actingAs($this->staff())
            ->post(route('petstaff.dropped-in', $booking->id), ['return_to' => $booking->booking_code])
            ->assertRedirect(route('petstaff.check-ins.show', $booking->booking_code));

        // From the dashboard (no return_to) it still goes back to the dashboard.
        $this->actingAs($this->staff())
            ->post(route('petstaff.checkout', $booking->id))
            ->assertRedirect(route('petstaff.dashboard'));
    }

    /** @test */
    public function a_forged_return_to_cannot_redirect_anywhere_else(): void
    {
        $booking = $this->visit($this->owner('Ana Ruiz', '3001112233'), ['Rex']);

        $this->actingAs($this->staff())
            ->post(route('petstaff.cancel', $booking->id), ['return_to' => 'https://evil.example'])
            ->assertRedirect(route('petstaff.dashboard'));
    }
}
