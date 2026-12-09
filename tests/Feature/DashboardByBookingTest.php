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
 * Plan 11 — the staff dashboard shows one card per booking in each column.
 */
class DashboardByBookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StatusSeeder::class);
        $this->seed(GenderSeeder::class);
        $this->seed(KindOfPetSeeder::class);
        $this->seed(CastratedSeeder::class);

        // Not a bare Event::fake(): that would silence the booking-code hook.
        Event::fake([CheckInCompleted::class, PetDroppedIn::class, PetDroppedOut::class]);
    }

    private function checkIn(User $owner, string $petName): CheckIn
    {
        $pet = Pet::create([
            'name' => $petName,
            'birth_date' => '2020-01-01',
            'race' => 'Labrador',
            'color' => 'Golden',
            'gender_id' => Gender::first()->id,
            'kind_of_pet_id' => KindOfPet::first()->id,
            'castrated_id' => Castrated::first()->id,
            'user_id' => $owner->id,
        ]);

        return CheckIn::create([
            'check_in' => now(),
            'pet_id' => $pet->id,
            'user_id' => $owner->id,
            'status_id' => Status::where('name', 'CHECKED_IN')->value('id'),
        ]);
    }

    private function dropIn(CheckIn $checkIn): void
    {
        $checkIn->update(['status_id' => Status::where('name', 'DROPPED_IN')->value('id'), 'check_out' => now()]);
    }

    private function dashboard()
    {
        return $this->actingAs(User::factory()->petStaff()->create())->get(route('petstaff.dashboard'));
    }

    /** @test */
    public function pets_of_one_booking_share_one_card(): void
    {
        $owner = User::factory()->create(['phone' => '5550001000']);
        $rex = $this->checkIn($owner, 'Rex');
        $luna = $this->checkIn($owner, 'Luna');
        $other = $this->checkIn(User::factory()->create(['phone' => '5550002000']), 'Toby');
        $this->assertSame($rex->fresh()->booking_code, $luna->fresh()->booking_code);

        $response = $this->dashboard()->assertOk();

        $bookings = $response->viewData('checkedInBookings');
        $this->assertCount(2, $bookings);
        $this->assertEqualsCanonicalizing(
            [$rex->id, $luna->id],
            $bookings[$rex->fresh()->booking_code]->pluck('id')->all()
        );
        $this->assertSame([$other->id], $bookings[$other->fresh()->booking_code]->pluck('id')->all());

        // The code is printed once per card, not once per pet (the "Drop all" URL aside).
        $this->assertSame(1, substr_count($response->getContent(), '>'.$rex->fresh()->booking_code.'</p>'));
        $response->assertSee('Rex')->assertSee('Luna');
    }

    /** @test */
    public function a_started_booking_lists_its_pending_pets_in_the_dropped_in_warning_only(): void
    {
        $owner = User::factory()->create(['phone' => '5550001000']);
        $rex = $this->checkIn($owner, 'Rex');
        $luna = $this->checkIn($owner, 'Luna');
        $milo = $this->checkIn($owner, 'Milo');
        $this->dropIn($rex);
        $code = $rex->fresh()->booking_code;

        $response = $this->dashboard()->assertOk();

        $this->assertSame([$rex->id], $response->viewData('droppedInBookings')[$code]->pluck('id')->all());
        // No second card in the Checked-In column…
        $this->assertFalse($response->viewData('checkedInBookings')->has($code));
        // …the pending pets are in the warning box instead, each with its own drop-in action.
        $this->assertEqualsCanonicalizing(
            [$luna->id, $milo->id],
            $response->viewData('pendingPets')[$code]->pluck('id')->all()
        );
        $this->assertSame(2, $response->viewData('pendingCounts')[$code]);

        $response->assertSee('2 pets of this check-in have not been dropped in yet')
            ->assertSee('data-drop-in-url="'.route('petstaff.dropped-in', $luna->id).'"', false)
            ->assertSee('data-drop-in-url="'.route('petstaff.dropped-in', $milo->id).'"', false);
    }

    /** @test */
    public function drop_all_pets_drops_in_every_checked_in_row_of_the_booking_only(): void
    {
        $owner = User::factory()->create(['phone' => '5550001000']);
        $rex = $this->checkIn($owner, 'Rex');
        $luna = $this->checkIn($owner, 'Luna');
        $other = $this->checkIn(User::factory()->create(['phone' => '5550002000']), 'Toby');
        $code = $rex->fresh()->booking_code;

        $this->dashboard()->assertSee('Drop all pets (2)')
            ->assertSee(route('petstaff.booking.dropped-in', $code), false);

        $this->post(route('petstaff.booking.dropped-in', $code))
            ->assertRedirect(route('petstaff.dashboard'))
            ->assertSessionHas('success', '2 pets dropped in.');

        $droppedIn = Status::where('name', 'DROPPED_IN')->value('id');
        $this->assertSame($droppedIn, $rex->fresh()->status_id);
        $this->assertSame($droppedIn, $luna->fresh()->status_id);
        $this->assertNotSame($droppedIn, $other->fresh()->status_id);
        Event::assertDispatchedTimes(PetDroppedIn::class, 2);

        // Nothing left to drop in.
        $this->post(route('petstaff.booking.dropped-in', $code))->assertNotFound();
    }

    /** @test */
    public function a_single_pet_drops_in_over_json_for_the_warning_box(): void
    {
        $owner = User::factory()->create(['phone' => '5550001000']);
        $rex = $this->checkIn($owner, 'Rex');

        $this->actingAs(User::factory()->petStaff()->create())
            ->postJson(route('petstaff.dropped-in', $rex->id))
            ->assertOk()
            ->assertJson(['success' => true, 'id' => $rex->id]);

        $this->assertSame(Status::where('name', 'DROPPED_IN')->value('id'), $rex->fresh()->status_id);
    }

    /** @test */
    public function drop_all_is_for_pet_staff_only(): void
    {
        $rex = $this->checkIn(User::factory()->create(['phone' => '5550001000']), 'Rex');

        $this->actingAs(User::factory()->create(['role' => 'CLIENT']))
            ->post(route('petstaff.booking.dropped-in', $rex->fresh()->booking_code))
            ->assertRedirect('/');
        $this->assertSame(Status::where('name', 'CHECKED_IN')->value('id'), $rex->fresh()->status_id);
    }

    /** @test */
    public function no_warning_once_every_pet_is_dropped_in(): void
    {
        $owner = User::factory()->create(['phone' => '5550001000']);
        $rex = $this->checkIn($owner, 'Rex');
        $luna = $this->checkIn($owner, 'Luna');
        $this->dropIn($rex);
        $this->dropIn($luna);

        $this->dashboard()
            ->assertOk()
            ->assertDontSee('not been dropped in yet');
    }

    /** @test */
    public function one_pending_pet_is_singular(): void
    {
        $owner = User::factory()->create(['phone' => '5550001000']);
        $rex = $this->checkIn($owner, 'Rex');
        $this->checkIn($owner, 'Luna');
        $this->dropIn($rex);

        $this->dashboard()->assertSee('1 pet of this check-in has not been dropped in yet');
    }
}
